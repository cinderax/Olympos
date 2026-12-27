<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\ResultSetRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Repository\TeamRepository;
use SchoolSportsMeet\Services\ResultService;
use SchoolSportsMeet\Support\NameFormatter;
use SchoolSportsMeet\Support\Performance;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** The results board for the whole meet, and the entry / review screen for one round. */
final class ResultsPage extends AbstractPage {

	private const PAGE = 'ssm-results';

	/** @param array<string, LookupRepository> $lookups */
	public function __construct(
		private EditionRepository $editions,
		private EventRepository $events,
		private RoundRepository $rounds,
		private ScheduleRepository $schedule,
		private ResultSetRepository $sets,
		private ResultRepository $results,
		private ParticipantRepository $participants,
		private TeamRepository $teams,
		private HouseRepository $houses,
		private array $lookups,
		private ResultService $service
	) {}

	public function register(): void {
		foreach ( array( 'start', 'save', 'withdraw', 'approve', 'return', 'reject', 'discard' ) as $action ) {
			add_action( 'admin_post_ssm_result_' . $action, array( $this, 'handle_' . $action ) );
		}
	}

	private function round_url( int $round_id, array $extra = array() ): string {
		return $this->url( self::PAGE, array_merge( array( 'view' => 'round', 'round_id' => $round_id ), $extra ) );
	}

	public function render(): void {
		$this->require_cap( Capabilities::ACCESS );
		echo '<div class="wrap ssm-wrap"><h1>Results</h1>';
		Flash::render();
		if ( 'round' === $this->get_key( 'view' ) && $this->get_int( 'round_id' ) ) {
			$this->render_round( $this->get_int( 'round_id' ) );
		} else {
			$this->render_board();
		}
		echo '</div>';
	}

	// ---------------------------------------------------------------- board

	private function render_board(): void {
		[ $edition, $all ] = $this->resolve_edition( $this->editions );
		if ( null === $edition ) {
			echo '<p>Create an edition first.</p>';
			return;
		}
		$edition_id = (int) $edition['id'];
		$tz         = (string) $edition['timezone'];
		$this->render_edition_picker( self::PAGE, $all, $edition_id );
		if ( ! in_array( $edition['status'], array( 'active', 'completed' ), true ) ) {
			echo '<div class="notice notice-info inline"><p>Results can only be entered while the edition is <strong>Active</strong>. Mark it Active on the Editions screen when the Sports Meet starts.</p></div>';
		}

		$events    = array();
		foreach ( $this->events->for_edition( $edition_id ) as $event ) {
			$events[ (int) $event['id'] ] = $event;
		}
		$latest    = $this->sets->latest_by_round( $edition_id );
		$published = $this->sets->published_by_round( $edition_id );
		$starts    = array();
		foreach ( $this->schedule->for_edition_detailed( $edition_id ) as $entry ) {
			$starts[ (int) $entry['round_id'] ] = $starts[ (int) $entry['round_id'] ] ?? (string) $entry['starts_at'];
		}

		$items  = array();
		$counts = array( 'none' => 0, 'draft' => 0, 'submitted' => 0, 'returned' => 0, 'approved' => 0, 'rejected' => 0 );
		foreach ( $this->rounds->for_edition( $edition_id ) as $round ) {
			$event = $events[ (int) $round['event_id'] ] ?? null;
			if ( null === $event || 'active' !== $event['status'] ) {
				continue;
			}
			$set    = $latest[ (int) $round['id'] ] ?? null;
			$status = $set ? (string) $set['status'] : 'none';
			if ( isset( $counts[ $status ] ) ) {
				++$counts[ $status ];
			}
			$items[] = array( 'round' => $round, 'event' => $event, 'set' => $set, 'status' => $status, 'published' => $published[ (int) $round['id'] ] ?? null, 'start' => $starts[ (int) $round['id'] ] ?? null );
		}
		usort(
			$items,
			static fn( $a, $b ) => array( $a['start'] ?? '9999', (int) $a['event']['sort_order'], (int) $a['round']['sequence'] ) <=> array( $b['start'] ?? '9999', (int) $b['event']['sort_order'], (int) $b['round']['sequence'] )
		);

		$filter = $this->get_key( 'status' );
		$labels = array( 'none' => 'Not started' ) + ResultService::STATUSES;
		echo '<p><strong>' . esc_html( (string) $counts['submitted'] ) . '</strong> waiting for approval &middot; <strong>' . esc_html( (string) $counts['approved'] ) . '</strong> approved &middot; <strong>' . esc_html( (string) ( $counts['draft'] + $counts['returned'] ) ) . '</strong> being entered &middot; <strong>' . esc_html( (string) $counts['none'] ) . '</strong> not started</p>';
		echo '<form method="get" class="ssm-filters"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '">';
		echo '<select name="status"><option value="">All rounds</option>' . $this->options_html( array_diff_key( $labels, array( 'superseded' => 1 ) ), $filter ) . '</select> <button class="button">Filter</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput

		if ( ! $items ) {
			echo '<p>There are no events yet.</p>';
			return;
		}
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>Starts</th><th>Event</th><th>Round</th><th>Results</th><th>Updated</th><th></th></tr></thead><tbody>';
		$shown = 0;
		foreach ( $items as $item ) {
			if ( '' !== $filter && $item['status'] !== $filter ) {
				continue;
			}
			++$shown;
			$set   = $item['set'];
			$label = $labels[ $item['status'] ] ?? $item['status'];
			if ( $item['published'] && in_array( $item['status'], ResultSetRepository::OPEN_STATUSES, true ) ) {
				$label = 'Correction: ' . strtolower( $label );
			}
			echo '<tr><td>' . esc_html( Time::format_utc( $item['start'], $tz, 'D g:i A' ) ) . '</td>';
			echo '<td><strong>' . esc_html( (string) $item['event']['name'] ) . '</strong> <code>' . esc_html( (string) $item['event']['code'] ) . '</code></td>';
			echo '<td>' . esc_html( (string) $item['round']['name'] ) . '</td>';
			echo '<td><span class="ssm-status ssm-status-' . esc_attr( $item['status'] ) . '">' . esc_html( $label ) . '</span></td>';
			echo '<td>' . esc_html( $set ? Time::format_utc( $set['updated_at'], $tz, 'D g:i A' ) : '—' ) . '</td>';
			echo '<td><a class="button button-small" href="' . esc_url( $this->round_url( (int) $item['round']['id'] ) ) . '">Open</a></td></tr>';
		}
		if ( 0 === $shown ) {
			echo '<tr><td colspan="6">No rounds match.</td></tr>';
		}
		echo '</tbody></table>';
	}

	// ---------------------------------------------------------------- one round

	private function render_round( int $round_id ): void {
		$round   = $this->rounds->find( $round_id );
		$event   = $round ? $this->events->find( (int) $round['event_id'] ) : null;
		$edition = $event ? $this->editions->find( (int) $event['edition_id'] ) : null;
		$type    = $event ? $this->lookups['event_types']->find( (int) $event['event_type_id'] ) : null;
		if ( null === $round || null === $event || null === $edition || null === $type ) {
			echo '<div class="notice notice-error"><p>That round does not exist.</p></div>';
			return;
		}
		$edition_id = (int) $edition['id'];
		$tz         = (string) $edition['timezone'];

		$ctx         = $this->service->context( $round_id );
		$editable    = is_array( $ctx );
		$can_enter   = $editable && current_user_can( Capabilities::ENTER_RESULTS );
		$can_approve = $editable && current_user_can( Capabilities::APPROVE_RESULTS );

		echo '<p><a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) ) . '">&larr; All rounds</a></p>';
		echo '<h2>' . esc_html( $event['name'] . ' — ' . $round['name'] ) . ' <code>' . esc_html( (string) $event['code'] ) . '</code></h2>';
		echo '<p>' . esc_html( ( (int) $type['is_relay'] ? 'Relay' : 'Individual' ) . ' · measured by ' . strtolower( preg_replace( '/ \(.*/', '', \SchoolSportsMeet\Services\LookupService::MEASURES[ $type['measure'] ] ?? $type['measure'] ) ) . ' · ' . ( (int) $round['counts_for_scoring'] ? 'earns house points' : 'does not earn house points (heat / qualifier)' ) ) . '</p>';
		if ( ! $editable ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( (string) $ctx ) . '</p></div>';
		}

		$open      = $this->sets->open_for_round( $round_id );
		$published = $this->sets->published_for_round( $round_id );
		$history   = $this->sets->for_round( $round_id );
		$mode      = (string) $edition['name_display'];

		if ( $published ) {
			echo '<h3>Approved results (version ' . esc_html( (string) $published['version'] ) . ')</h3>';
			$this->render_rows_table( $event, $type, $edition, $this->results->for_set( (int) $published['id'] ), null, true );
		}

		if ( $open ) {
			$this->render_open_set( $ctx, $round, $event, $type, $edition, $open, $can_enter, $can_approve, $editable );
		} elseif ( $can_enter ) {
			$this->render_start_buttons( $round_id, $published, $history );
		} elseif ( ! $published ) {
			echo '<p>No results have been entered for this round yet.</p>';
		}

		if ( $history ) {
			echo '<h3>History</h3><table class="widefat striped"><thead><tr><th>Version</th><th>Status</th><th>Submitted</th><th>Reviewed</th><th>Reason given</th></tr></thead><tbody>';
			foreach ( $history as $set ) {
				echo '<tr><td>' . esc_html( (string) $set['version'] ) . '</td><td>' . esc_html( ResultService::STATUSES[ $set['status'] ] ?? (string) $set['status'] ) . '</td>';
				echo '<td>' . esc_html( $set['submitted_by'] ? $this->user_name( (int) $set['submitted_by'] ) . ', ' . Time::format_utc( $set['submitted_at'], $tz, 'D g:i A' ) : '—' ) . '</td>';
				echo '<td>' . esc_html( $set['reviewed_by'] ? $this->user_name( (int) $set['reviewed_by'] ) . ', ' . Time::format_utc( $set['reviewed_at'], $tz, 'D g:i A' ) : '—' ) . '</td>';
				echo '<td>' . esc_html( (string) ( $set['review_note'] ?: '—' ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	private function user_name( int $user_id ): string {
		$user = get_userdata( $user_id );
		return $user ? $user->display_name : 'Unknown user';
	}

	/**
	 * @param array<int, array<string, mixed>>|null $published
	 * @param array<int, array<string, mixed>>      $history
	 */
	private function render_start_buttons( int $round_id, ?array $published, array $history ): void {
		echo '<div class="ssm-card">';
		if ( $published ) {
			echo '<h3>Need to correct these results?</h3><p>This copies the approved results into a new draft. Until the correction is approved, the approved results above stay in force.</p>';
			$this->action_button( 'ssm_result_start', 'ssm_result_start', array( 'round_id' => $round_id, 'copy_from' => (int) $published['id'] ), 'Start a correction', 'button button-primary' );
		} elseif ( $history ) {
			$last = $history[0];
			echo '<h3>Start again</h3><p>The last version was ' . esc_html( strtolower( ResultService::STATUSES[ $last['status'] ] ?? $last['status'] ) ) . '.</p>';
			$this->action_button( 'ssm_result_start', 'ssm_result_start', array( 'round_id' => $round_id, 'copy_from' => (int) $last['id'] ), 'Start a new version (copy the last one)', 'button button-primary' );
			echo ' ';
			$this->action_button( 'ssm_result_start', 'ssm_result_start', array( 'round_id' => $round_id ), 'Start empty', 'button' );
		} else {
			echo '<h3>No results yet</h3>';
			$this->action_button( 'ssm_result_start', 'ssm_result_start', array( 'round_id' => $round_id ), 'Start entering results', 'button button-primary' );
		}
		echo '</div>';
	}

	/**
	 * @param array<string, mixed>|string $ctx
	 * @param array<string, mixed>        $round
	 * @param array<string, mixed>        $event
	 * @param array<string, mixed>        $type
	 * @param array<string, mixed>        $edition
	 * @param array<string, mixed>        $set
	 */
	private function render_open_set( $ctx, array $round, array $event, array $type, array $edition, array $set, bool $can_enter, bool $can_approve, bool $editable ): void {
		$round_id = (int) $round['id'];
		$set_id   = (int) $set['id'];
		$rows     = $this->results->for_set( $set_id );
		$status   = (string) $set['status'];
		$title    = 'Version ' . $set['version'] . ' — ' . strtolower( ResultService::STATUSES[ $status ] ?? $status );

		echo '<h3>' . esc_html( $title ) . '</h3>';
		if ( 'returned' === $status && $set['review_note'] ) {
			echo '<div class="notice notice-warning inline"><p><strong>Returned for correction:</strong> ' . esc_html( (string) $set['review_note'] ) . '</p></div>';
		}

		if ( in_array( $status, array( 'draft', 'returned' ), true ) ) {
			if ( $can_enter ) {
				$this->render_entry_form( $round, $event, $type, $edition, $set, $rows );
			} else {
				echo '<p>These results are being entered.</p>';
				$this->render_rows_table( $event, $type, $edition, $rows, null, false );
			}
			return;
		}

		// Submitted: waiting for approval.
		$preview = $editable ? $this->service->preview( $set_id ) : null;
		$this->render_rows_table( $event, $type, $edition, $rows, $preview, false );
		if ( null === $preview && $editable ) {
			echo '<p class="description">Set up the scoring rules before these can be approved.</p>';
		}
		echo '<p class="description">Points and medals shown are what these results will earn once approved.</p>';

		if ( $can_enter ) {
			$this->action_button( 'ssm_result_withdraw', 'ssm_result_withdraw', array( 'set_id' => $set_id, 'round_id' => $round_id ), 'Withdraw to edit again', 'button' );
		}
		if ( ! $can_approve ) {
			return;
		}
		$own = (int) $set['submitted_by'] === get_current_user_id();
		echo '<div class="ssm-card"><h3>Review</h3>';
		if ( $own && ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			echo '<p>You submitted this result set, so someone else must approve it.</p></div>';
			return;
		}
		if ( $own ) {
			echo '<div class="notice notice-warning inline"><p>You submitted these results yourself. As an administrator you may approve them; this is recorded in the audit history.</p></div>';
		}
		echo '<p>Check the places, results and points above against the officials\' sheet.</p>';
		$this->action_button( 'ssm_result_approve', 'ssm_result_approve', array( 'set_id' => $set_id, 'round_id' => $round_id ), 'Approve and publish', 'button button-primary', 'Approve these results? They will count towards the house standings.' );
		foreach ( array( 'return' => array( 'Return for correction', 'What needs fixing?' ), 'reject' => array( 'Reject', 'Why are these rejected?' ) ) as $action => $meta ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-review-form"><input type="hidden" name="action" value="ssm_result_' . esc_attr( $action ) . '">';
			wp_nonce_field( 'ssm_result_' . $action );
			echo '<input type="hidden" name="set_id" value="' . esc_attr( (string) $set_id ) . '"><input type="hidden" name="round_id" value="' . esc_attr( (string) $round_id ) . '">';
			echo '<p><label>' . esc_html( $meta[1] ) . '<br><textarea name="note" rows="2" class="large-text" required maxlength="500"></textarea></label></p>';
			echo '<button class="button">' . esc_html( $meta[0] ) . '</button></form>';
		}
		echo '</div>';
	}

	/**
	 * Read-only table of a set's rows.
	 *
	 * @param array<string, mixed>                 $event
	 * @param array<string, mixed>                 $type
	 * @param array<string, mixed>                 $edition
	 * @param array<int, array<string, mixed>>     $rows
	 * @param array{scored: array, counts: bool}|null $preview  what approval would award (for submitted sets)
	 */
	private function render_rows_table( array $event, array $type, array $edition, array $rows, ?array $preview, bool $stored_scores ): void {
		if ( ! $rows ) {
			echo '<p>No rows.</p>';
			return;
		}
		$people = $this->participants->find_many( array_filter( array_column( $rows, 'participant_id' ) ) );
		$houses = array();
		foreach ( $this->houses->for_edition( (int) $edition['id'] ) as $house ) {
			$houses[ (int) $house['id'] ] = (string) $house['name'];
		}
		$show_points = $stored_scores || null !== $preview;
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>Place</th><th>' . esc_html( (int) $type['is_relay'] ? 'Team' : 'Athlete' ) . '</th><th>House</th><th>Result</th>' . ( $show_points ? '<th>Points</th><th>Medal</th><th>Note</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$outcome = (string) $row['outcome'];
			echo '<tr><td>' . esc_html( null === $row['position'] ? '—' : (string) $row['position'] ) . '</td>';
			echo '<td>' . esc_html( $this->competitor_name( $row, $people, $edition ) ) . ( 'finished' !== $outcome ? ' <em>(' . esc_html( strtolower( ResultService::OUTCOMES[ $outcome ] ?? $outcome ) ) . ')</em>' : '' ) . '</td>';
			echo '<td>' . esc_html( $houses[ (int) $row['house_id'] ] ?? '—' ) . '</td>';
			echo '<td>' . esc_html( null === $row['performance_value'] ? '—' : Performance::format( (int) $row['performance_value'], (string) $type['measure'] ) ) . '</td>';
			if ( $show_points ) {
				if ( $stored_scores ) {
					$points = null === $row['awarded_points'] ? null : (int) round( (float) $row['awarded_points'] * 100 );
					$medal  = $row['medal'];
					$note   = (string) $row['score_note'];
				} else {
					$scored = $preview['scored'][ (int) $row['id'] ] ?? null;
					$points = $scored && $preview['counts'] ? $scored->points : 0;
					$medal  = $scored && $preview['counts'] ? $scored->medal : null;
					$note   = $scored && ! $preview['counts'] ? 'no_score' : (string) ( $scored->reason ?? '' );
				}
				$notes = array( 'cap' => 'Over the limit per house: ignored', 'unplaced' => 'No place, no points', 'no_score' => 'This round does not earn points' );
				echo '<td>' . esc_html( null === $points ? '—' : ScoringPage::fmt( $points ) ) . '</td><td>' . esc_html( $medal ? ucfirst( (string) $medal ) : '—' ) . '</td><td>' . esc_html( $notes[ $note ] ?? '' ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * @param array<string, mixed>             $row
	 * @param array<int, array<string, mixed>> $people
	 * @param array<string, mixed>             $edition
	 */
	private function competitor_name( array $row, array $people, array $edition ): string {
		if ( $row['team_id'] ) {
			$team = $this->teams->find( (int) $row['team_id'] );
			return (string) ( $team['name'] ?? 'Team' );
		}
		$name = (string) ( $people[ (int) $row['participant_id'] ]['display_name'] ?? '?' );
		return current_user_can( Capabilities::VIEW_PARTICIPANTS ) ? $name : NameFormatter::display( $name, (string) $edition['name_display'] );
	}

	/**
	 * @param array<string, mixed>             $round
	 * @param array<string, mixed>             $event
	 * @param array<string, mixed>             $type
	 * @param array<string, mixed>             $edition
	 * @param array<string, mixed>             $set
	 * @param array<int, array<string, mixed>> $rows
	 */
	private function render_entry_form( array $round, array $event, array $type, array $edition, array $set, array $rows ): void {
		$relay      = (bool) (int) $type['is_relay'];
		$edition_id = (int) $edition['id'];
		$set_id     = (int) $set['id'];
		$measure    = (string) $type['measure'];

		$typed = Flash::pull_input( 'results' );
		if ( null !== $typed ) {
			$values = $typed;
		} else {
			$values = array();
			foreach ( $rows as $row ) {
				$values[] = array(
					'competitor'  => (int) ( $row['team_id'] ?: $row['participant_id'] ),
					'position'    => null === $row['position'] ? '' : (string) $row['position'],
					'outcome'     => (string) $row['outcome'],
					'performance' => null === $row['performance_value'] ? '' : Performance::format( (int) $row['performance_value'], $measure ),
				);
			}
		}
		$n = min( 60, max( 8, count( $values ) + 2, $this->get_int( 'n' ) ) );

		$selected = array_filter( array_map( fn( $v ) => (int) ( $v['competitor'] ?? 0 ), $values ) );
		$options  = $this->competitor_options( $event, $relay, $edition_id, $selected );
		$hints    = array( 'time' => 'e.g. 11.52 or 1:02.45', 'distance' => 'metres, e.g. 5.43', 'height' => 'metres, e.g. 1.85', 'points' => 'points', 'none' => '' );
		$outcomes = ResultService::OUTCOMES;

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-form ssm-entry"><input type="hidden" name="action" value="ssm_result_save">';
		wp_nonce_field( 'ssm_result_save' );
		echo '<input type="hidden" name="set_id" value="' . esc_attr( (string) $set_id ) . '"><input type="hidden" name="round_id" value="' . esc_attr( (string) $round['id'] ) . '"><input type="hidden" name="row_version" value="' . esc_attr( (string) $set['row_version'] ) . '"><input type="hidden" name="rows_n" value="' . esc_attr( (string) $n ) . '">';
		echo '<p class="description">Choose who ran and what happened. Give each finisher a place, <strong>or</strong> leave every place empty and enter every result, and the places are worked out for you (ties are shared). Blank rows are ignored.</p>';
		echo '<table class="widefat ssm-entry-table"><thead><tr><th>#</th><th>' . esc_html( $relay ? 'Team' : 'Athlete' ) . '</th><th>Place</th><th>What happened</th><th>Result</th></tr></thead><tbody>';
		for ( $i = 0; $i < $n; $i++ ) {
			$v = $values[ $i ] ?? array();
			echo '<tr><td>' . esc_html( (string) ( $i + 1 ) ) . '</td>';
			$chosen = (int) ( $v['competitor'] ?? 0 );
			$marked = $chosen > 0 ? str_replace( '<option value="' . $chosen . '">', '<option value="' . $chosen . '" selected="selected">', $options ) : $options;
			echo '<td><select name="rows[' . esc_attr( (string) $i ) . '][competitor]"><option value="0">—</option>' . $marked . '</select></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td><input type="number" min="1" max="999" name="rows[' . esc_attr( (string) $i ) . '][position]" value="' . esc_attr( (string) ( $v['position'] ?? '' ) ) . '" style="width:4.5em"></td>';
			echo '<td><select name="rows[' . esc_attr( (string) $i ) . '][outcome]">' . $this->options_html( $outcomes, (string) ( $v['outcome'] ?? 'finished' ) ) . '</select></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td><input type="text" inputmode="decimal" autocomplete="off" name="rows[' . esc_attr( (string) $i ) . '][performance]" value="' . esc_attr( (string) ( $v['performance'] ?? '' ) ) . '" placeholder="' . esc_attr( $hints[ $measure ] ?? '' ) . '" style="width:9em"></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="ssm-entry-buttons"><button class="button" name="do" value="save">Save draft</button> <button class="button" name="do" value="more">Save and add 4 rows</button> <button class="button button-primary" name="do" value="submit">Save and submit for approval</button></p></form>';
		$this->action_button( 'ssm_result_discard', 'ssm_result_discard', array( 'set_id' => $set_id, 'round_id' => (int) $round['id'] ), 'Discard this draft', 'button-link button-link-delete', 'Discard this draft? Anything not saved to an approved version is lost.' );
	}

	/**
	 * @param array<string, mixed> $event
	 * @param int[]                $selected
	 */
	private function competitor_options( array $event, bool $relay, int $edition_id, array $selected ): string {
		$html = '';
		if ( $relay ) {
			$houses = array();
			foreach ( $this->houses->for_edition( $edition_id ) as $house ) {
				$houses[ (int) $house['id'] ] = (string) $house['name'];
			}
			foreach ( $this->teams->for_event( (int) $event['id'] ) as $team ) {
				$html .= '<option value="' . esc_attr( (string) $team['id'] ) . '">' . esc_html( $team['name'] . ' (' . ( $houses[ (int) $team['house_id'] ] ?? '' ) . ')' ) . '</option>';
			}
			return $html;
		}
		[ $athletes ] = $this->participants->search( $edition_id, array( 'status' => 'active' ), 3000, 0 );
		$extra        = $this->participants->find_many( $selected );
		foreach ( $extra as $id => $row ) {
			if ( ! (int) $row['is_active'] ) {
				$athletes[] = $row;
			}
		}
		$view_names = current_user_can( Capabilities::VIEW_PARTICIPANTS );
		$mode       = (string) ( $this->editions->find( $edition_id )['name_display'] ?? 'full' );
		$by_house   = array();
		foreach ( $athletes as $athlete ) {
			if ( ! empty( $event['age_group_id'] ) && ! empty( $athlete['age_group_id'] ) && (int) $event['age_group_id'] !== (int) $athlete['age_group_id'] ) {
				continue;
			}
			if ( ! empty( $event['division_id'] ) && ! empty( $athlete['division_id'] ) && (int) $event['division_id'] !== (int) $athlete['division_id'] ) {
				continue;
			}
			$by_house[ (int) $athlete['house_id'] ][] = $athlete;
		}
		foreach ( $this->houses->for_edition( $edition_id ) as $house ) {
			$list = $by_house[ (int) $house['id'] ] ?? array();
			if ( ! $list ) {
				continue;
			}
			$html .= '<optgroup label="' . esc_attr( (string) $house['name'] ) . '">';
			foreach ( $list as $athlete ) {
				$name  = $view_names ? (string) $athlete['display_name'] : NameFormatter::display( (string) $athlete['display_name'], $mode );
				$html .= '<option value="' . esc_attr( (string) $athlete['id'] ) . '">' . esc_html( $name ) . '</option>';
			}
			$html .= '</optgroup>';
		}
		return $html;
	}

	// ---------------------------------------------------------------- handlers

	public function handle_start(): void {
		$this->require_cap( Capabilities::ENTER_RESULTS );
		check_admin_referer( 'ssm_result_start' );
		$round_id = $this->post_int( 'round_id' );
		$copy     = $this->post_int( 'copy_from' );
		$result   = $this->service->start( $round_id, $copy ?: null );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'A new draft was started.' : $result->errors );
		$this->redirect( $this->round_url( $round_id ) );
	}

	public function handle_save(): void {
		$this->require_cap( Capabilities::ENTER_RESULTS );
		check_admin_referer( 'ssm_result_save' );

		$set_id   = $this->post_int( 'set_id' );
		$round_id = $this->post_int( 'round_id' );
		$n        = $this->post_int( 'rows_n' );
		$do       = $this->post( 'do', 'save' );

		$rows = array();
		// phpcs:ignore WordPress.Security.NonceVerification
		$posted = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : array();
		foreach ( $posted as $index => $row ) {
			if ( ! is_array( $row ) || ! is_numeric( $index ) ) {
				continue;
			}
			$rows[ (int) $index ] = array(
				'competitor'  => isset( $row['competitor'] ) && is_scalar( $row['competitor'] ) ? absint( $row['competitor'] ) : 0,
				'position'    => isset( $row['position'] ) && is_scalar( $row['position'] ) ? sanitize_text_field( (string) $row['position'] ) : '',
				'outcome'     => isset( $row['outcome'] ) && is_scalar( $row['outcome'] ) ? sanitize_key( (string) $row['outcome'] ) : 'finished',
				'performance' => isset( $row['performance'] ) && is_scalar( $row['performance'] ) ? sanitize_text_field( (string) $row['performance'] ) : '',
			);
		}
		ksort( $rows );

		$result = $this->service->save( $set_id, $rows, $this->post_int( 'row_version' ) );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			Flash::store_input( 'results', array_values( $rows ) );
			$this->redirect( $this->round_url( $round_id, array( 'n' => $n ) ) );
		}
		if ( 'submit' === $do ) {
			$submitted = $this->service->submit( $set_id );
			Flash::add( $submitted->ok ? 'success' : 'error', $submitted->ok ? 'Submitted. Waiting for someone to approve it.' : $submitted->errors );
			$this->redirect( $this->round_url( $round_id ) );
		}
		Flash::add( 'success', 'Draft saved.' );
		$this->redirect( $this->round_url( $round_id, 'more' === $do ? array( 'n' => $n + 4 ) : array() ) );
	}

	public function handle_withdraw(): void {
		$this->require_cap( Capabilities::ENTER_RESULTS );
		check_admin_referer( 'ssm_result_withdraw' );
		$result = $this->service->withdraw( $this->post_int( 'set_id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Withdrawn: you can edit it again.' : $result->errors );
		$this->redirect( $this->round_url( $this->post_int( 'round_id' ) ) );
	}

	public function handle_approve(): void {
		$this->require_cap( Capabilities::APPROVE_RESULTS );
		check_admin_referer( 'ssm_result_approve' );
		$result = $this->service->approve( $this->post_int( 'set_id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Approved. These results now count towards the standings.' : $result->errors );
		$this->redirect( $this->round_url( $this->post_int( 'round_id' ) ) );
	}

	public function handle_return(): void {
		$this->require_cap( Capabilities::APPROVE_RESULTS );
		check_admin_referer( 'ssm_result_return' );
		$result = $this->service->return_for_correction( $this->post_int( 'set_id' ), $this->post_textarea( 'note' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Returned for correction.' : $result->errors );
		$this->redirect( $this->round_url( $this->post_int( 'round_id' ) ) );
	}

	public function handle_reject(): void {
		$this->require_cap( Capabilities::APPROVE_RESULTS );
		check_admin_referer( 'ssm_result_reject' );
		$result = $this->service->reject( $this->post_int( 'set_id' ), $this->post_textarea( 'note' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Rejected.' : $result->errors );
		$this->redirect( $this->round_url( $this->post_int( 'round_id' ) ) );
	}

	public function handle_discard(): void {
		$this->require_cap( Capabilities::ENTER_RESULTS );
		check_admin_referer( 'ssm_result_discard' );
		$result = $this->service->discard( $this->post_int( 'set_id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'The draft was discarded.' : $result->errors );
		$this->redirect( $this->round_url( $this->post_int( 'round_id' ) ) );
	}
}
