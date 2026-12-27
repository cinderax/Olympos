<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Repository\TeamRepository;
use SchoolSportsMeet\Services\EventService;
use SchoolSportsMeet\Services\RoundService;
use SchoolSportsMeet\Services\ScheduleService;
use SchoolSportsMeet\Services\TeamService;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Events list, event form, and the event detail screen (rounds and timetable entries). */
final class EventsPage extends AbstractPage {

	private const PAGE = 'ssm-events';

	/** @param array<string, LookupRepository> $lookups */
	public function __construct(
		private EditionRepository $editions,
		private EventRepository $events,
		private RoundRepository $rounds,
		private ScheduleRepository $schedule,
		private array $lookups,
		private EventService $event_service,
		private RoundService $round_service,
		private ScheduleService $schedule_service,
		private TeamRepository $teams,
		private ParticipantRepository $participants,
		private HouseRepository $houses,
		private TeamService $team_service
	) {}

	public function register(): void {
		add_action( 'admin_post_ssm_save_event', array( $this, 'handle_save_event' ) );
		add_action( 'admin_post_ssm_event_status', array( $this, 'handle_event_status' ) );
		add_action( 'admin_post_ssm_delete_event', array( $this, 'handle_delete_event' ) );
		add_action( 'admin_post_ssm_duplicate_event', array( $this, 'handle_duplicate_event' ) );
		add_action( 'admin_post_ssm_save_round', array( $this, 'handle_save_round' ) );
		add_action( 'admin_post_ssm_delete_round', array( $this, 'handle_delete_round' ) );
		add_action( 'admin_post_ssm_save_entry', array( $this, 'handle_save_entry' ) );
		add_action( 'admin_post_ssm_delete_entry', array( $this, 'handle_delete_entry' ) );
		add_action( 'admin_post_ssm_save_team', array( $this, 'handle_save_team' ) );
		add_action( 'admin_post_ssm_delete_team', array( $this, 'handle_delete_team' ) );
	}

	public function render(): void {
		$this->require_cap( Capabilities::ACCESS );

		$view = $this->get_key( 'view', 'list' );
		echo '<div class="wrap ssm-wrap">';
		Flash::render();

		if ( in_array( $view, array( 'detail', 'edit' ), true ) ) {
			$event = $this->get_int( 'id' ) ? $this->events->find( $this->get_int( 'id' ) ) : null;
			if ( null === $event ) {
				echo '<h1>Events</h1><div class="notice notice-error"><p>That event does not exist.</p></div></div>';
				return;
			}
			$edition = $this->editions->find( (int) $event['edition_id'] );
			if ( 'edit' === $view && current_user_can( Capabilities::MANAGE_EVENTS ) && 'archived' !== $edition['status'] ) {
				$this->render_event_form( $edition, $event );
			} else {
				$this->render_detail( $edition, $event );
			}
		} else {
			[ $edition, $all ] = $this->resolve_edition( $this->editions );
			if ( null === $edition ) {
				echo '<h1>Events</h1><p>Create an edition first.</p></div>';
				return;
			}
			if ( 'new' === $view && current_user_can( Capabilities::MANAGE_EVENTS ) && 'archived' !== $edition['status'] ) {
				$this->render_event_form( $edition, null );
			} else {
				$this->render_list( $edition, $all );
			}
		}
		echo '</div>';
	}

	/** @return array<int, string> id => name */
	private function names( string $kind, int $edition_id, bool $active_only = false ): array {
		$out = array();
		foreach ( $this->lookups[ $kind ]->for_edition( $edition_id, ! $active_only ) as $row ) {
			$out[ (int) $row['id'] ] = (string) $row['name'];
		}
		return $out;
	}

	/**
	 * @param array<string, mixed>             $edition
	 * @param array<int, array<string, mixed>> $all
	 */
	private function render_list( array $edition, array $all ): void {
		$edition_id = (int) $edition['id'];
		$can        = current_user_can( Capabilities::MANAGE_EVENTS ) && 'archived' !== $edition['status'];
		$types      = $this->names( 'event_types', $edition_id );
		$ages       = $this->names( 'age_groups', $edition_id );
		$divisions  = $this->names( 'divisions', $edition_id );

		$filters = array(
			'event_type_id' => $this->get_int( 'type_id' ),
			'age_group_id'  => $this->get_int( 'age_id' ),
			'division_id'   => $this->get_int( 'div_id' ),
			'status'        => $this->get_key( 'status' ),
		);
		$events = $this->events->for_edition( $edition_id, $filters );

		$round_counts = array();
		foreach ( $this->rounds->for_edition( $edition_id ) as $round ) {
			$round_counts[ (int) $round['event_id'] ] = ( $round_counts[ (int) $round['event_id'] ] ?? 0 ) + 1;
		}
		$entry_counts = array();
		foreach ( $this->schedule->for_edition_detailed( $edition_id ) as $entry ) {
			$entry_counts[ (int) $entry['event_id'] ] = ( $entry_counts[ (int) $entry['event_id'] ] ?? 0 ) + 1;
		}

		echo '<h1 class="wp-heading-inline">Events</h1>';
		if ( $can ) {
			echo ' <a href="' . esc_url( $this->url( self::PAGE, array( 'view' => 'new', 'edition_id' => $edition_id ) ) ) . '" class="page-title-action">Add event</a>';
			echo ' <a href="' . esc_url( $this->url( 'ssm-import', array( 'edition_id' => $edition_id ) ) ) . '" class="page-title-action">Import CSV</a>';
		}
		echo '<hr class="wp-header-end">';

		$this->render_edition_picker( self::PAGE, $all, $edition_id );

		echo '<form method="get" class="ssm-filters"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '">';
		echo '<select name="type_id"><option value="0">All event types</option>' . $this->options_html( $types, $filters['event_type_id'] ) . '</select> '; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<select name="age_id"><option value="0">All age groups</option>' . $this->options_html( $ages, $filters['age_group_id'] ) . '</select> '; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<select name="div_id"><option value="0">All divisions</option>' . $this->options_html( $divisions, $filters['division_id'] ) . '</select> '; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<select name="status"><option value="">Any status</option>' . $this->options_html( EventService::STATUSES, $filters['status'] ) . '</select> '; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<button class="button">Filter</button></form>';

		if ( ! $events ) {
			echo '<p>No events found.' . ( $can ? ' Add events one by one, import a CSV, or copy last year\'s setup from <a href="' . esc_url( $this->url( 'ssm-setup', array( 'edition_id' => $edition_id ) ) ) . '">Event Setup</a>.' : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}

		echo '<p>' . esc_html( (string) count( $events ) ) . ' event(s).</p>';
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>Code</th><th>Event</th><th>Type</th><th>Age group</th><th>Division</th><th>Rounds</th><th>Timetable</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
		foreach ( $events as $event ) {
			$id = (int) $event['id'];
			echo '<tr><td><code>' . esc_html( (string) $event['code'] ) . '</code></td>';
			echo '<td><a href="' . esc_url( $this->url( self::PAGE, array( 'view' => 'detail', 'id' => $id ) ) ) . '"><strong>' . esc_html( (string) $event['name'] ) . '</strong></a></td>';
			echo '<td>' . esc_html( $types[ (int) $event['event_type_id'] ] ?? '—' ) . '</td>';
			echo '<td>' . esc_html( $ages[ (int) $event['age_group_id'] ] ?? '—' ) . '</td>';
			echo '<td>' . esc_html( $divisions[ (int) $event['division_id'] ] ?? '—' ) . '</td>';
			echo '<td>' . esc_html( (string) ( $round_counts[ $id ] ?? 0 ) ) . '</td><td>' . esc_html( (string) ( $entry_counts[ $id ] ?? 0 ) ) . '</td>';
			echo '<td>' . esc_html( EventService::STATUSES[ $event['status'] ] ?? (string) $event['status'] ) . '</td><td class="ssm-actions">';
			echo '<a href="' . esc_url( $this->url( self::PAGE, array( 'view' => 'detail', 'id' => $id ) ) ) . '">Open</a>';
			if ( $can ) {
				echo '<a href="' . esc_url( $this->url( self::PAGE, array( 'view' => 'edit', 'id' => $id ) ) ) . '">Edit</a>';
				$this->action_button( 'ssm_event_status', 'ssm_event_status', array( 'id' => $id, '_return' => $this->current_url(), 'status' => 'active' === $event['status'] ? 'cancelled' : 'active' ), 'active' === $event['status'] ? 'Cancel' : 'Restore' );
				if ( 'setup' === $edition['status'] ) {
					$this->action_button( 'ssm_duplicate_event', 'ssm_duplicate_event', array( 'id' => $id, 'edition_id' => $edition_id ), 'Duplicate' );
					$this->action_button( 'ssm_delete_event', 'ssm_delete_event', array( 'id' => $id, 'edition_id' => $edition_id ), 'Delete', 'button-link button-link-delete', 'Delete this event and its rounds?' );
				}
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * @param array<string, mixed>      $edition
	 * @param array<string, mixed>|null $event
	 */
	private function render_event_form( array $edition, ?array $event ): void {
		$edition_id = (int) $edition['id'];
		$types      = $this->names( 'event_types', $edition_id, true );
		if ( $event && ! isset( $types[ (int) $event['event_type_id'] ] ) ) {
			$types = $this->names( 'event_types', $edition_id ); // Keep a currently-used inactive type selectable.
		}

		echo '<h1>' . esc_html( $event ? 'Edit event' : 'Add event' ) . '</h1>';
		if ( ! $types ) {
			echo '<div class="notice notice-warning inline"><p>Add at least one event type in <a href="' . esc_url( $this->url( 'ssm-setup', array( 'edition_id' => $edition_id ) ) ) . '">Event Setup</a> first.</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}

		$values = Flash::pull_input( 'event' ) ?? array(
			'code'          => $event['code'] ?? '',
			'name'          => $event['name'] ?? '',
			'event_type_id' => $event['event_type_id'] ?? '',
			'age_group_id'  => $event['age_group_id'] ?? 0,
			'division_id'   => $event['division_id'] ?? 0,
			'sort_order'    => $event['sort_order'] ?? '',
			'notes'         => $event['notes'] ?? '',
		);
		$id = $event ? (int) $event['id'] : 0;

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-form"><input type="hidden" name="action" value="ssm_save_event">';
		wp_nonce_field( 'ssm_save_event' );
		echo '<input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '"><input type="hidden" name="row_version" value="' . esc_attr( (string) ( $event['row_version'] ?? 0 ) ) . '">';
		echo '<table class="form-table" role="presentation">';
		$this->row_text( 'code', 'Event code', (string) $values['code'], 'required maxlength="20" style="text-transform:uppercase"', 'Short and unique, for example 100M-U13B. Used in CSV files.' );
		$this->row_select( 'event_type_id', 'Event type', array( '' => '— choose —' ) + $types, (string) $values['event_type_id'] );
		$this->row_select( 'age_group_id', 'Age group', array( 0 => '— none —' ) + $this->names( 'age_groups', $edition_id, true ), (string) $values['age_group_id'] );
		$this->row_select( 'division_id', 'Division', array( 0 => '— none —' ) + $this->names( 'divisions', $edition_id, true ), (string) $values['division_id'] );
		$this->row_text( 'name', 'Display name', (string) $values['name'], 'maxlength="190"', 'Leave empty to build it from the age group, division and event type (for example "Under 13 Boys 100 m").' );
		$this->row_text( 'sort_order', 'Display order', (string) $values['sort_order'], 'min="0"', 'Lower numbers first. Leave empty to add at the end.', 'number' );
		$this->row_textarea( 'notes', 'Notes', (string) $values['notes'], 'Internal notes, not shown publicly.' );
		echo '</table>';
		submit_button( $event ? 'Save event' : 'Add event' );
		echo '<a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) ) . '">Cancel</a></form>';
	}

	/**
	 * @param array<string, mixed> $edition
	 * @param array<string, mixed> $event
	 */
	private function render_detail( array $edition, array $event ): void {
		$event_id   = (int) $event['id'];
		$edition_id = (int) $edition['id'];
		$tz         = (string) $edition['timezone'];
		$can        = current_user_can( Capabilities::MANAGE_EVENTS ) && 'archived' !== $edition['status'];
		$types      = $this->names( 'event_types', $edition_id );
		$venues     = $this->names( 'venues', $edition_id );
		$rounds     = $this->rounds->for_event( $event_id );

		echo '<h1>' . esc_html( (string) $event['name'] ) . ' <code>' . esc_html( (string) $event['code'] ) . '</code></h1>';
		echo '<p><a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) ) . '">&larr; All events</a>';
		echo ' &middot; ' . esc_html( $types[ (int) $event['event_type_id'] ] ?? '' ) . ' &middot; ' . esc_html( EventService::STATUSES[ $event['status'] ] ?? '' ) . ' &middot; times shown in ' . esc_html( $tz ) . '</p>';

		echo '<h2>Rounds and timetable</h2><table class="wp-list-table widefat striped"><thead><tr><th>#</th><th>Round</th><th>Type</th><th>Counts for scoring</th><th>Timetable entries</th>' . ( $can ? '<th>Actions</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( $rounds as $round ) {
			$round_id = (int) $round['id'];
			echo '<tr><td>' . esc_html( (string) $round['sequence'] ) . '</td><td><strong>' . esc_html( (string) $round['name'] ) . '</strong></td>';
			echo '<td>' . esc_html( RoundService::KINDS[ $round['kind'] ] ?? (string) $round['kind'] ) . '</td><td>' . ( (int) $round['counts_for_scoring'] ? 'Yes' : 'No' ) . '</td><td>';
			$entries = $this->schedule->for_round( $round_id );
			if ( ! $entries ) {
				echo '—';
			}
			foreach ( $entries as $entry ) {
				$end = $entry['ends_at'] ? ' – ' . Time::format_utc( $entry['ends_at'], $tz, 'g:i A' ) : '';
				echo '<div class="ssm-entry">' . esc_html( Time::format_utc( $entry['starts_at'], $tz, 'D j M, g:i A' ) . $end . ( $entry['venue_id'] ? ' · ' . ( $venues[ (int) $entry['venue_id'] ] ?? '' ) : '' ) . ' · ' . ( ScheduleService::STATUSES[ $entry['status'] ] ?? $entry['status'] ) );
				echo '</div>';
				if ( $can ) {
					echo '<div class="ssm-entry-actions"><a href="' . esc_url( $this->url( self::PAGE, array( 'view' => 'detail', 'id' => $event_id, 'entry_id' => (int) $entry['id'] ) ) ) . '#ssm-entry-form">Edit time</a>';
					$this->action_button( 'ssm_delete_entry', 'ssm_delete_entry', array( 'id' => (int) $entry['id'], 'event_id' => $event_id ), 'Delete', 'button-link button-link-delete', 'Delete this timetable entry?' );
					echo '</div>';
				}
			}
			echo '</td>';
			if ( $can ) {
				echo '<td class="ssm-actions"><a href="' . esc_url( $this->url( self::PAGE, array( 'view' => 'detail', 'id' => $event_id, 'round_id' => $round_id ) ) ) . '#ssm-round-form">Edit</a>';
				$this->action_button( 'ssm_delete_round', 'ssm_delete_round', array( 'id' => $round_id, 'event_id' => $event_id ), 'Delete', 'button-link button-link-delete', 'Delete this round?' );
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';

		$this->render_teams( $edition, $event );

		if ( $can ) {
			$this->render_round_form( $event, $rounds );
			$this->render_entry_form( $edition, $event, $rounds );
		}
	}

	/**
	 * Relay teams (only for relay events, and only for people allowed to see athletes).
	 *
	 * @param array<string, mixed> $edition
	 * @param array<string, mixed> $event
	 */
	private function render_teams( array $edition, array $event ): void {
		$type = $this->lookups['event_types']->find( (int) $event['event_type_id'] );
		if ( null === $type || ! (int) $type['is_relay'] || ! current_user_can( Capabilities::VIEW_PARTICIPANTS ) ) {
			return;
		}
		$event_id   = (int) $event['id'];
		$edition_id = (int) $edition['id'];
		$can        = current_user_can( Capabilities::MANAGE_PARTICIPANTS ) && 'archived' !== $edition['status'] && 'active' === $event['status'];

		$teams   = $this->teams->for_event( $event_id );
		$members = $this->teams->members_for_teams( array_column( $teams, 'id' ) );
		$people  = $this->participants->find_many( array_merge( array(), ...array_values( $members ) ) );
		$houses  = array();
		foreach ( $this->houses->for_edition( $edition_id ) as $house ) {
			$houses[ (int) $house['id'] ] = (string) $house['name'];
		}

		echo '<h2>Relay teams</h2>';
		if ( ! $teams ) {
			echo '<p>No teams yet.</p>';
		} else {
			echo '<table class="wp-list-table widefat striped"><thead><tr><th>Team</th><th>House</th><th>Runners (in running order)</th>' . ( $can ? '<th>Actions</th>' : '' ) . '</tr></thead><tbody>';
			foreach ( $teams as $team ) {
				$tid   = (int) $team['id'];
				$legs  = array();
				foreach ( $members[ $tid ] ?? array() as $i => $pid ) {
					$legs[] = ( $i + 1 ) . '. ' . ( $people[ $pid ]['display_name'] ?? '?' );
				}
				echo '<tr><td><strong>' . esc_html( (string) $team['name'] ) . '</strong></td><td>' . esc_html( $houses[ (int) $team['house_id'] ] ?? '—' ) . '</td><td>' . esc_html( implode( '   ', $legs ) ) . '</td>';
				if ( $can ) {
					echo '<td class="ssm-actions"><a href="' . esc_url( $this->url( self::PAGE, array( 'view' => 'detail', 'id' => $event_id, 'team_id' => $tid ) ) ) . '#ssm-team-form">Edit</a>';
					$this->action_button( 'ssm_delete_team', 'ssm_delete_team', array( 'id' => $tid, 'event_id' => $event_id ), 'Delete', 'button-link button-link-delete', 'Delete this team?' );
					echo '</td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		if ( ! $can ) {
			return;
		}

		$team_id = $this->get_int( 'team_id' );
		$team    = $team_id ? $this->teams->find( $team_id ) : null;
		if ( null !== $team && (int) $team['event_id'] !== $event_id ) {
			$team = null;
		}
		$house_id = $team ? (int) $team['house_id'] : $this->get_int( 'team_house' );

		echo '<div class="ssm-card" id="ssm-team-form"><h2>' . esc_html( $team ? 'Edit team' : 'Add a team' ) . '</h2>';
		$active_houses = array();
		foreach ( $this->houses->for_edition( $edition_id, false ) as $house ) {
			$active_houses[ (int) $house['id'] ] = (string) $house['name'];
		}
		if ( ! $house_id || ! isset( $houses[ $house_id ] ) ) {
			echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="view" value="detail"><input type="hidden" name="id" value="' . esc_attr( (string) $event_id ) . '">';
			echo '<label for="ssm-team-house">House </label><select id="ssm-team-house" name="team_house"><option value="">— choose —</option>' . $this->options_html( $active_houses, '' ) . '</select> '; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<button class="button">Choose runners</button></form></div>';
			return;
		}

		$current = $team ? $this->teams->member_ids( (int) $team['id'] ) : array();
		$values  = Flash::pull_input( 'team' ) ?? array( 'name' => $team['name'] ?? '', 'members' => $current );
		$chosen  = array_values( array_map( 'intval', (array) $values['members'] ) );

		$choices = array( 0 => '— none —' );
		foreach ( $this->participants->for_house( $edition_id, $house_id, true ) as $athlete ) {
			if ( ! empty( $event['age_group_id'] ) && ! empty( $athlete['age_group_id'] ) && (int) $event['age_group_id'] !== (int) $athlete['age_group_id'] ) {
				continue;
			}
			if ( ! empty( $event['division_id'] ) && ! empty( $athlete['division_id'] ) && (int) $event['division_id'] !== (int) $athlete['division_id'] ) {
				continue;
			}
			$choices[ (int) $athlete['id'] ] = (string) $athlete['display_name'];
		}
		foreach ( $this->participants->find_many( $current ) as $pid => $athlete ) {
			$choices[ $pid ] = $choices[ $pid ] ?? (string) $athlete['display_name'];
		}

		echo '<p>House: <strong>' . esc_html( $houses[ $house_id ] ) . '</strong>. Only active athletes of this house whose age group and division fit the event are listed.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-form"><input type="hidden" name="action" value="ssm_save_team">';
		wp_nonce_field( 'ssm_save_team' );
		echo '<input type="hidden" name="event_id" value="' . esc_attr( (string) $event_id ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) ( $team['id'] ?? 0 ) ) . '"><input type="hidden" name="team_house" value="' . esc_attr( (string) $house_id ) . '"><input type="hidden" name="row_version" value="' . esc_attr( (string) ( $team['row_version'] ?? 0 ) ) . '">';
		echo '<table class="form-table" role="presentation">';
		$this->row_text( 'name', 'Team name', (string) $values['name'], 'maxlength="100"', 'Leave empty to use the house name.' );
		$legs = min( TeamService::MAX_MEMBERS, max( 4, count( $chosen ) ) );
		for ( $i = 0; $i < $legs; $i++ ) {
			echo '<tr><th><label for="ssm-leg-' . esc_attr( (string) $i ) . '">Leg ' . esc_html( (string) ( $i + 1 ) ) . '</label></th><td><select id="ssm-leg-' . esc_attr( (string) $i ) . '" name="members[]">' . $this->options_html( $choices, (string) ( $chosen[ $i ] ?? 0 ) ) . '</select></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</table>';
		submit_button( $team ? 'Save team' : 'Add team' );
		echo '<a href="' . esc_url( $this->detail_url( $event_id ) ) . '">Cancel</a></form></div>';
	}

	/**
	 * @param array<string, mixed>             $event
	 * @param array<int, array<string, mixed>> $rounds
	 */
	private function render_round_form( array $event, array $rounds ): void {
		$round_id = $this->get_int( 'round_id' );
		$round    = null;
		foreach ( $rounds as $candidate ) {
			if ( (int) $candidate['id'] === $round_id ) {
				$round = $candidate;
			}
		}
		$values = Flash::pull_input( 'round' ) ?? array(
			'kind'               => $round['kind'] ?? 'heat',
			'name'               => $round['name'] ?? '',
			'counts_for_scoring' => $round ? (int) $round['counts_for_scoring'] : 0,
			'sequence'           => $round['sequence'] ?? '',
		);

		echo '<div class="ssm-card" id="ssm-round-form"><h2>' . esc_html( $round ? 'Edit round' : 'Add a round (heat, semi-final or final)' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-form"><input type="hidden" name="action" value="ssm_save_round">';
		wp_nonce_field( 'ssm_save_round' );
		echo '<input type="hidden" name="event_id" value="' . esc_attr( (string) $event['id'] ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) ( $round['id'] ?? 0 ) ) . '"><input type="hidden" name="row_version" value="' . esc_attr( (string) ( $round['row_version'] ?? 0 ) ) . '">';
		echo '<table class="form-table" role="presentation">';
		$this->row_select( 'kind', 'Round type', RoundService::KINDS, (string) $values['kind'], 'An event with a "Single round" cannot have other rounds: change that round to Final first.' );
		$this->row_text( 'name', 'Name', (string) $values['name'], 'maxlength="100"', 'Leave empty for Heat 1, Heat 2, Semi-final 1, Final.' );
		echo '<tr><th>Scoring</th><td><label><input type="checkbox" name="counts_for_scoring" value="1"' . checked( (bool) $values['counts_for_scoring'], true, false ) . '> Results of this round earn house points</label><p class="description">Usually the final (or single round) only. Heats usually do not score.</p></td></tr>';
		$this->row_text( 'sequence', 'Order', (string) $values['sequence'], 'min="1"', 'Leave empty to add after the others.', 'number' );
		echo '</table>';
		submit_button( $round ? 'Save round' : 'Add round' );
		if ( $round ) {
			echo '<a href="' . esc_url( $this->url( self::PAGE, array( 'view' => 'detail', 'id' => (int) $event['id'] ) ) ) . '">Cancel</a>';
		}
		echo '</form></div>';
	}

	/**
	 * @param array<string, mixed>             $edition
	 * @param array<string, mixed>             $event
	 * @param array<int, array<string, mixed>> $rounds
	 */
	private function render_entry_form( array $edition, array $event, array $rounds ): void {
		$tz       = (string) $edition['timezone'];
		$entry_id = $this->get_int( 'entry_id' );
		$entry    = $entry_id ? $this->schedule->find( $entry_id ) : null;
		$round_choices = array();
		foreach ( $rounds as $round ) {
			$round_choices[ (int) $round['id'] ] = $round['name'];
			if ( $entry && (int) $entry['round_id'] === (int) $round['id'] ) {
				$entry_round_ok = true;
			}
		}
		if ( $entry && empty( $entry_round_ok ) ) {
			$entry = null; // The entry belongs to another event.
		}

		$values = Flash::pull_input( 'entry' ) ?? array(
			'round_id'    => $entry['round_id'] ?? '',
			'venue_id'    => $entry['venue_id'] ?? 0,
			'starts_at'   => $entry ? Time::utc_to_input( $entry['starts_at'], $tz ) : '',
			'ends_at'     => $entry ? Time::utc_to_input( $entry['ends_at'], $tz ) : '',
			'status'      => $entry['status'] ?? 'scheduled',
			'public_note' => $entry['public_note'] ?? '',
		);

		echo '<div class="ssm-card" id="ssm-entry-form"><h2>' . esc_html( $entry ? 'Edit timetable entry' : 'Add a timetable entry' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-form"><input type="hidden" name="action" value="ssm_save_entry">';
		wp_nonce_field( 'ssm_save_entry' );
		echo '<input type="hidden" name="event_id" value="' . esc_attr( (string) $event['id'] ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) ( $entry['id'] ?? 0 ) ) . '"><input type="hidden" name="row_version" value="' . esc_attr( (string) ( $entry['row_version'] ?? 0 ) ) . '">';
		echo '<table class="form-table" role="presentation">';
		if ( $entry ) {
			echo '<tr><th>Round</th><td>' . esc_html( (string) $round_choices[ (int) $entry['round_id'] ] ) . '<input type="hidden" name="round_id" value="' . esc_attr( (string) $entry['round_id'] ) . '"></td></tr>';
		} else {
			$this->row_select( 'round_id', 'Round', $round_choices, (string) $values['round_id'] );
		}
		$this->row_select( 'venue_id', 'Venue', array( 0 => '— none —' ) + $this->names( 'venues', (int) $edition['id'], true ), (string) $values['venue_id'] );
		$this->row_text( 'starts_at', 'Starts', (string) $values['starts_at'], 'required', 'In ' . $tz . '.', 'datetime-local' );
		$this->row_text( 'ends_at', 'Ends', (string) $values['ends_at'], '', 'Optional.', 'datetime-local' );
		$this->row_select( 'status', 'Status', ScheduleService::STATUSES, (string) $values['status'] );
		$this->row_text( 'public_note', 'Public note', (string) $values['public_note'], 'maxlength="255"', 'Optional. Shown with the timetable entry, for example "Moved to the main ground".' );
		echo '</table>';
		submit_button( $entry ? 'Save entry' : 'Add entry' );
		if ( $entry ) {
			echo '<a href="' . esc_url( $this->url( self::PAGE, array( 'view' => 'detail', 'id' => (int) $event['id'] ) ) ) . '">Cancel</a>';
		}
		echo '</form></div>';
	}

	private function detail_url( int $event_id ): string {
		return $this->url( self::PAGE, array( 'view' => 'detail', 'id' => $event_id ) );
	}

	public function handle_save_event(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_save_event' );

		$edition_id = $this->post_int( 'edition_id' );
		$id         = $this->post_int( 'id' );
		$input      = array(
			'code'          => $this->post( 'code' ),
			'name'          => $this->post( 'name' ),
			'event_type_id' => $this->post_int( 'event_type_id' ),
			'age_group_id'  => $this->post_int( 'age_group_id' ),
			'division_id'   => $this->post_int( 'division_id' ),
			'sort_order'    => $this->post( 'sort_order' ),
			'notes'         => $this->post_textarea( 'notes' ),
		);
		$result = $id ? $this->event_service->update( $id, $input, $this->post_int( 'row_version' ) ) : $this->event_service->create( $edition_id, $input );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			Flash::store_input( 'event', $input );
			$this->redirect( $this->url( self::PAGE, $id ? array( 'view' => 'edit', 'id' => $id ) : array( 'view' => 'new', 'edition_id' => $edition_id ) ) );
		}
		Flash::add( 'success', $id ? 'Event updated.' : 'Event added. It starts with a single round called Final.' );
		$this->redirect( $this->detail_url( (int) $result->data['id'] ) );
	}

	public function handle_event_status(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_event_status' );

		$result = $this->event_service->set_status( $this->post_int( 'id' ), $this->post( 'status' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Event updated.' : $result->errors );
		$this->return_to( $this->url( self::PAGE ) );
	}

	public function handle_delete_event(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_delete_event' );
		$result = $this->event_service->delete( $this->post_int( 'id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Event deleted.' : $result->errors );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ) ) ) );
	}

	public function handle_duplicate_event(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_duplicate_event' );
		$result = $this->event_service->duplicate( $this->post_int( 'id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Event duplicated with its round structure.' : $result->errors );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ) ) ) );
	}

	public function handle_save_round(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_save_round' );

		$event_id = $this->post_int( 'event_id' );
		$id       = $this->post_int( 'id' );
		$input    = array(
			'kind'               => $this->post( 'kind' ),
			'name'               => $this->post( 'name' ),
			'counts_for_scoring' => $this->post_bool( 'counts_for_scoring' ) ? 1 : 0,
			'sequence'           => $this->post( 'sequence' ),
		);
		$result = $id ? $this->round_service->update( $id, $input, $this->post_int( 'row_version' ) ) : $this->round_service->add( $event_id, $input );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			Flash::store_input( 'round', $input );
			$this->redirect( $this->url( self::PAGE, array_filter( array( 'view' => 'detail', 'id' => $event_id, 'round_id' => $id ) ) ) . '#ssm-round-form' );
		}
		Flash::add( 'success', $id ? 'Round updated.' : 'Round added.' );
		$this->redirect( $this->detail_url( $event_id ) );
	}

	public function handle_delete_round(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_delete_round' );

		$result = $this->round_service->delete( $this->post_int( 'id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Round deleted.' : $result->errors );
		$this->redirect( $this->detail_url( $this->post_int( 'event_id' ) ) );
	}

	public function handle_save_entry(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_save_entry' );

		$event_id = $this->post_int( 'event_id' );
		$id       = $this->post_int( 'id' );
		$round_id = $this->post_int( 'round_id' );
		$input    = array(
			'round_id'    => $round_id,
			'venue_id'    => $this->post_int( 'venue_id' ),
			'starts_at'   => $this->post( 'starts_at' ),
			'ends_at'     => $this->post( 'ends_at' ),
			'status'      => $this->post( 'status', 'scheduled' ),
			'public_note' => $this->post( 'public_note' ),
		);

		// The round must belong to the event shown on this screen.
		$round = $this->rounds->find( $round_id );
		if ( null === $round || (int) $round['event_id'] !== $event_id ) {
			Flash::add( 'error', 'Choose one of this event\'s rounds.' );
			$this->redirect( $this->detail_url( $event_id ) );
		}

		$result = $id ? $this->schedule_service->update( $id, $input, $this->post_int( 'row_version' ) ) : $this->schedule_service->create( $round_id, $input );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			Flash::store_input( 'entry', $input );
			$this->redirect( $this->url( self::PAGE, array_filter( array( 'view' => 'detail', 'id' => $event_id, 'entry_id' => $id ) ) ) . '#ssm-entry-form' );
		}
		Flash::add( 'success', $id ? 'Timetable entry updated.' : 'Timetable entry added.' );
		$this->redirect( $this->detail_url( $event_id ) );
	}

	public function handle_delete_entry(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_delete_entry' );

		$result = $this->schedule_service->delete( $this->post_int( 'id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Timetable entry deleted.' : $result->errors );
		$this->redirect( $this->detail_url( $this->post_int( 'event_id' ) ) );
	}

	public function handle_save_team(): void {
		$this->require_cap( Capabilities::MANAGE_PARTICIPANTS );
		check_admin_referer( 'ssm_save_team' );

		$event_id = $this->post_int( 'event_id' );
		$id       = $this->post_int( 'id' );
		$house_id = $this->post_int( 'team_house' );
		$name     = $this->post( 'name' );
		$members  = $this->post_int_list( 'members' );

		$result = $id ? $this->team_service->update( $id, $name, $members, $this->post_int( 'row_version' ) ) : $this->team_service->create( $event_id, $house_id, $name, $members );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			Flash::store_input( 'team', array( 'name' => $name, 'members' => $members ) );
			$this->redirect( $this->url( self::PAGE, array_filter( array( 'view' => 'detail', 'id' => $event_id, 'team_id' => $id, 'team_house' => $id ? 0 : $house_id ) ) ) . '#ssm-team-form' );
		}
		Flash::add( 'success', $id ? 'Team updated.' : 'Team added.' );
		$this->redirect( $this->detail_url( $event_id ) );
	}

	public function handle_delete_team(): void {
		$this->require_cap( Capabilities::MANAGE_PARTICIPANTS );
		check_admin_referer( 'ssm_delete_team' );

		$result = $this->team_service->delete( $this->post_int( 'id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Team deleted.' : $result->errors );
		$this->redirect( $this->detail_url( $this->post_int( 'event_id' ) ) );
	}
}
