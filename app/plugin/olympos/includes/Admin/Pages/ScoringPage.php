<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Domain\Scoring\Entry;
use SchoolSportsMeet\Domain\Scoring\ScoreEngine;
use SchoolSportsMeet\Domain\Scoring\Standings;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ScoringRepository;
use SchoolSportsMeet\Services\RulesetService;

defined( 'ABSPATH' ) || exit;

/** Scoring rules: view them, change them (administrators), and try them on made-up results in the simulator. */
final class ScoringPage extends AbstractPage {

	private const PAGE      = 'ssm-scoring';
	private const SIM_ROWS  = 8;

	public function __construct(
		private EditionRepository $editions,
		private ScoringRepository $rulesets,
		private LookupRepository $age_groups,
		private HouseRepository $houses,
		private RulesetService $service
	) {}

	public function register(): void {
		add_action( 'admin_post_ssm_save_ruleset', array( $this, 'handle_save' ) );
		add_action( 'admin_post_ssm_activate_ruleset', array( $this, 'handle_activate' ) );
		add_action( 'admin_post_ssm_new_ruleset_version', array( $this, 'handle_new_version' ) );
		add_action( 'admin_post_ssm_delete_ruleset', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_ssm_create_standard_ruleset', array( $this, 'handle_create_standard' ) );
	}

	/** Format whole hundredths as "5", "2.5" or "3.33". */
	public static function fmt( int $hundredths ): string {
		$text = rtrim( rtrim( number_format( $hundredths / 100, 2, '.', '' ), '0' ), '.' );
		return '' === $text ? '0' : $text;
	}

	public function render(): void {
		$this->require_cap( Capabilities::ACCESS );

		echo '<div class="wrap ssm-wrap"><h1>Scoring</h1>';
		Flash::render();

		[ $edition, $all ] = $this->resolve_edition( $this->editions );
		if ( null === $edition ) {
			echo '<p>Create an edition first.</p></div>';
			return;
		}
		$edition_id = (int) $edition['id'];
		$read_only  = 'archived' === $edition['status'];
		$can        = current_user_can( Capabilities::MANAGE_SCORING ) && ! $read_only;

		$this->render_edition_picker( self::PAGE, $all, $edition_id );
		if ( $read_only ) {
			echo '<div class="notice notice-info inline"><p>This edition is archived and read-only.</p></div>';
		}

		if ( 'edit' === $this->get_key( 'view' ) && $can ) {
			$this->render_edit( $edition, $this->get_int( 'id' ) );
		} else {
			$this->render_overview( $edition, $can );
		}
		echo '</div>';
	}

	/** @param array<string, mixed> $edition */
	private function render_overview( array $edition, bool $can ): void {
		$edition_id = (int) $edition['id'];
		$active_id  = (int) ( $edition['scoring_ruleset_id'] ?? 0 );
		$rulesets   = $this->rulesets->for_edition( $edition_id );

		echo '<p class="description">These rules decide how many points each place earns and who wins the championship. Only the points and medals of <em>approved</em> results will ever count.</p>';

		if ( ! $rulesets ) {
			echo '<div class="ssm-card"><h2>No scoring rules yet</h2>';
			if ( $can ) {
				echo '<p>Start from the standard rules (<strong>5, 3, 2, 1</strong> points for places 1 to 4, ties share the full points, no limit per house, most points wins). <strong>These are placeholders:</strong> check every setting with the school before the Sports Meet, then change what differs.</p>';
				$this->action_button( 'ssm_create_standard_ruleset', 'ssm_create_standard_ruleset', array( 'edition_id' => $edition_id ), 'Create the standard rules', 'button button-primary' );
			} else {
				echo '<p>An administrator has not set them up yet.</p>';
			}
			echo '</div>';
			return;
		}

		echo '<table class="wp-list-table widefat striped"><thead><tr><th>Rules</th><th>Championship</th><th>Ties</th><th>Limit per house</th><th>Status</th>' . ( $can ? '<th>Actions</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( $rulesets as $row ) {
			$id     = (int) $row['id'];
			$locked = ! empty( $row['locked_at'] );
			echo '<tr><td><strong>' . esc_html( $row['name'] . ' (version ' . $row['version'] . ')' ) . '</strong></td>';
			echo '<td>' . esc_html( RulesetService::BASES[ $row['basis'] ] ?? (string) $row['basis'] ) . '</td>';
			echo '<td>' . esc_html( RulesetService::TIES[ $row['tie_policy'] ] ?? (string) $row['tie_policy'] ) . '</td>';
			echo '<td>' . esc_html( null === $row['entrant_cap'] ? 'No limit' : (string) $row['entrant_cap'] ) . '</td>';
			echo '<td>' . esc_html( ( $id === $active_id ? 'Active' : 'Not active' ) . ( $locked ? ', locked' : '' ) ) . '</td>';
			if ( $can ) {
				echo '<td class="ssm-actions">';
				if ( ! $locked ) {
					echo '<a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'view' => 'edit', 'id' => $id ) ) ) . '">Edit</a>';
				}
				if ( $id !== $active_id ) {
					$this->action_button( 'ssm_activate_ruleset', 'ssm_activate_ruleset', array( 'id' => $id, 'edition_id' => $edition_id ), 'Make active', 'button-link', 'Make these the rules that apply to this edition?' );
				}
				$this->action_button( 'ssm_new_ruleset_version', 'ssm_new_ruleset_version', array( 'id' => $id, 'edition_id' => $edition_id ), 'New version' );
				if ( ! $locked && $id !== $active_id ) {
					$this->action_button( 'ssm_delete_ruleset', 'ssm_delete_ruleset', array( 'id' => $id, 'edition_id' => $edition_id ), 'Delete', 'button-link button-link-delete', 'Delete these scoring rules?' );
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		if ( $can ) {
			echo '<p class="description">Rules that have been used to score approved results are <strong>locked</strong> so past results can never change silently. To change them, create a new version.</p>';
		}

		if ( $active_id ) {
			$this->render_points_table( $edition_id, $active_id );
			$this->render_simulator( $edition_id );
		}
	}

	private function render_points_table( int $edition_id, int $ruleset_id ): void {
		$grid  = $this->service->grid( $ruleset_id );
		$names = $this->age_names( $edition_id );
		echo '<h2>Points for the active rules</h2>';
		foreach ( RulesetService::SCOPES as $scope => $label ) {
			$columns = array( 0 => 'All age groups' );
			foreach ( $names as $age_id => $name ) {
				if ( ! empty( $grid[ $scope ][ $age_id ] ) ) {
					$columns[ $age_id ] = $name;
				}
			}
			echo '<h3>' . esc_html( $label ) . '</h3><table class="widefat striped ssm-points"><thead><tr><th>Place</th>';
			foreach ( $columns as $name ) {
				echo '<th>' . esc_html( $name ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			for ( $pos = 1; $pos <= RulesetService::MAX_POSITIONS; $pos++ ) {
				echo '<tr><td>' . esc_html( (string) $pos ) . '</td>';
				foreach ( array_keys( $columns ) as $age_id ) {
					echo '<td>' . esc_html( $grid[ $scope ][ $age_id ][ $pos ] ?? '0' ) . '</td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p class="description">An age group with its own column uses only that column; every other age group uses "All age groups". Places not listed earn 0. Medals go to places 1, 2 and 3.</p>';
	}

	/** @return array<int, string> */
	private function age_names( int $edition_id ): array {
		$out = array();
		foreach ( $this->age_groups->for_edition( $edition_id ) as $row ) {
			$out[ (int) $row['id'] ] = (string) $row['name'];
		}
		return $out;
	}

	/** Try the rules on made-up finishing orders. Nothing is saved. */
	private function render_simulator( int $edition_id ): void {
		$ruleset = $this->service->active_domain( $edition_id );
		if ( null === $ruleset ) {
			return;
		}
		$houses = array();
		foreach ( $this->houses->for_edition( $edition_id, false ) as $house ) {
			$houses[ (int) $house['id'] ] = (string) $house['name'];
		}
		if ( ! $houses ) {
			echo '<h2>Try the rules</h2><p>Add houses first.</p>';
			return;
		}
		$scope = $this->get_key( 'sim_scope', 'individual' );
		if ( ! isset( RulesetService::SCOPES[ $scope ] ) ) {
			$scope = 'individual';
		}
		$age       = $this->get_int( 'sim_age' );
		$sim_pos   = $this->get_int_list( 'sim_pos' );
		$sim_house = $this->get_int_list( 'sim_house' );
		$sim_state = isset( $_GET['sim_status'] ) && is_array( $_GET['sim_status'] ) ? array_map( fn( $v ) => is_scalar( $v ) ? sanitize_key( (string) $v ) : '', wp_unslash( $_GET['sim_status'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
		$statuses  = array( 'finished' => 'Finished', 'dns' => 'Did not start', 'dnf' => 'Did not finish', 'dq' => 'Disqualified' );

		echo '<h2>Try the rules</h2><p class="description">Enter a made-up finishing order to see exactly how points and medals would be given. Use the same place twice to try a tie. Nothing is saved.</p>';
		echo '<form method="get" class="ssm-form"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '"><input type="hidden" name="sim" value="1">';
		echo '<p><label>Event type <select name="sim_scope">' . $this->options_html( RulesetService::SCOPES, $scope ) . '</select></label> '; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label>Age group <select name="sim_age"><option value="0">None / any</option>' . $this->options_html( $this->age_names( $edition_id ), $age ) . '</select></label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<table class="widefat striped ssm-sim"><thead><tr><th>Row</th><th>House</th><th>Place</th><th>Outcome</th></tr></thead><tbody>';
		for ( $i = 0; $i < self::SIM_ROWS; $i++ ) {
			echo '<tr><td>' . esc_html( (string) ( $i + 1 ) ) . '</td>';
			echo '<td><select name="sim_house[]"><option value="0">— not used —</option>' . $this->options_html( $houses, $sim_house[ $i ] ?? 0 ) . '</select></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td><input type="number" min="1" max="99" name="sim_pos[]" value="' . esc_attr( (string) ( ( $sim_pos[ $i ] ?? 0 ) ?: '' ) ) . '" placeholder="' . esc_attr( (string) ( $i + 1 ) ) . '" style="width:5em"></td>';
			echo '<td><select name="sim_status[]">' . $this->options_html( $statuses, $sim_state[ $i ] ?? 'finished' ) . '</select></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table><p><button class="button button-primary">Show points</button></p></form>';

		if ( '1' !== ( isset( $_GET['sim'] ) && is_scalar( $_GET['sim'] ) ? (string) $_GET['sim'] : '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$entries = array();
		for ( $i = 0; $i < self::SIM_ROWS; $i++ ) {
			$house = (int) ( $sim_house[ $i ] ?? 0 );
			if ( $house <= 0 || ! isset( $houses[ $house ] ) ) {
				continue;
			}
			$status    = isset( $statuses[ $sim_state[ $i ] ?? '' ] ) ? $sim_state[ $i ] : 'finished';
			$place     = (int) ( $sim_pos[ $i ] ?? 0 ) ?: $i + 1;
			$entries[] = new Entry( $i + 1, $house, 'finished' === $status ? $place : null, $status );
		}
		if ( ! $entries ) {
			echo '<p>Choose a house for at least one row.</p>';
			return;
		}
		$scored = ScoreEngine::score_round( $ruleset, $scope, $age, $entries );

		echo '<h3>Result of this event</h3><table class="widefat striped"><thead><tr><th>Row</th><th>House</th><th>Counts as place</th><th>Points</th><th>Medal</th><th>Note</th></tr></thead><tbody>';
		foreach ( $scored as $s ) {
			$note = 'unplaced' === $s->reason ? 'Did not finish, so no place and no points' : ( 'cap' === $s->reason ? 'Over the limit per house, so ignored' : '' );
			echo '<tr><td>' . esc_html( (string) $s->key ) . '</td><td>' . esc_html( $houses[ $s->house_id ] ) . '</td><td>' . esc_html( null === $s->rank ? '—' : (string) $s->rank ) . '</td><td>' . esc_html( self::fmt( $s->points ) ) . '</td><td>' . esc_html( $s->medal ? ucfirst( $s->medal ) : '—' ) . '</td><td>' . esc_html( $note ) . '</td></tr>';
		}
		echo '</tbody></table>';

		$ranked = Standings::rank( Standings::aggregate( $scored, array_keys( $houses ) ), $this->basis_of( $edition_id ) );
		echo '<h3>House standings from this one event</h3><table class="widefat striped"><thead><tr><th>Rank</th><th>House</th><th>Points</th><th>Gold</th><th>Silver</th><th>Bronze</th></tr></thead><tbody>';
		foreach ( $ranked as $r ) {
			echo '<tr><td>' . esc_html( $r['rank'] . ( $r['tied'] ? ' (tied)' : '' ) ) . '</td><td>' . esc_html( $houses[ $r['house_id'] ] ) . '</td><td>' . esc_html( self::fmt( $r['points'] ) ) . '</td><td>' . esc_html( (string) $r['gold'] ) . '</td><td>' . esc_html( (string) $r['silver'] ) . '</td><td>' . esc_html( (string) $r['bronze'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private function basis_of( int $edition_id ): string {
		$edition = $this->editions->find( $edition_id );
		$row     = ! empty( $edition['scoring_ruleset_id'] ) ? $this->rulesets->find( (int) $edition['scoring_ruleset_id'] ) : null;
		return (string) ( $row['basis'] ?? 'points' );
	}

	/** @param array<string, mixed> $edition */
	private function render_edit( array $edition, int $id ): void {
		$edition_id = (int) $edition['id'];
		$ruleset    = $id ? $this->rulesets->find( $id ) : null;
		if ( null === $ruleset || (int) $ruleset['edition_id'] !== $edition_id ) {
			echo '<div class="notice notice-error"><p>Those scoring rules do not exist.</p></div>';
			return;
		}
		if ( ! empty( $ruleset['locked_at'] ) ) {
			echo '<div class="notice notice-warning inline"><p>These rules are locked because results were scored with them. Go back and create a new version to change them.</p></div>';
			return;
		}

		$stored = Flash::pull_input( 'ruleset' );
		$values = $stored ?? array(
			'name'        => $ruleset['name'],
			'basis'       => $ruleset['basis'],
			'tie_policy'  => $ruleset['tie_policy'],
			'entrant_cap' => null === $ruleset['entrant_cap'] ? '' : (string) $ruleset['entrant_cap'],
			'points'      => $this->service->grid( $id ),
		);
		$names = $this->age_names( $edition_id );
		$ages  = array();
		foreach ( $names as $age_id => $name ) {
			$active = (int) ( $this->age_groups->find( $age_id )['is_active'] ?? 0 );
			if ( $active || ! empty( $values['points']['individual'][ $age_id ] ) || ! empty( $values['points']['relay'][ $age_id ] ) ) {
				$ages[ $age_id ] = $name;
			}
		}

		echo '<h2>Edit scoring rules</h2><p><a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) ) . '">&larr; Back to scoring</a></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-form"><input type="hidden" name="action" value="ssm_save_ruleset">';
		wp_nonce_field( 'ssm_save_ruleset' );
		echo '<input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '"><input type="hidden" name="row_version" value="' . esc_attr( (string) $ruleset['row_version'] ) . '">';
		echo '<table class="form-table" role="presentation">';
		$this->row_text( 'name', 'Name', (string) $values['name'], 'required maxlength="100"' );
		$this->row_select( 'basis', 'Who wins the championship', RulesetService::BASES, (string) $values['basis'] );
		$this->row_select( 'tie_policy', 'When athletes tie', RulesetService::TIES, (string) $values['tie_policy'], 'Medals are never split: everyone tied for a place gets that place\'s medal, and the next place is skipped (1st, 1st, then 3rd).' );
		$this->row_text( 'entrant_cap', 'Limit per house', (string) $values['entrant_cap'], 'min="1" max="' . RulesetService::MAX_CAP . '" style="width:6em"', 'The most entrants of one house that can score in one event. Leave empty for no limit. Extra entrants compete but earn nothing, and the next scorer moves up a place.', 'number' );
		echo '</table>';

		foreach ( RulesetService::SCOPES as $scope => $label ) {
			echo '<h3>' . esc_html( $label ) . '</h3><table class="widefat ssm-points"><thead><tr><th>Place</th><th>All age groups</th>';
			foreach ( $ages as $name ) {
				echo '<th>' . esc_html( $name ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			for ( $pos = 1; $pos <= RulesetService::MAX_POSITIONS; $pos++ ) {
				echo '<tr><td>' . esc_html( (string) $pos ) . '</td>';
				foreach ( array_merge( array( 0 ), array_keys( $ages ) ) as $age_id ) {
					$value = (string) ( $values['points'][ $scope ][ $age_id ][ $pos ] ?? '' );
					echo '<td><input type="text" inputmode="decimal" size="4" name="points[' . esc_attr( $scope ) . '][' . esc_attr( (string) $age_id ) . '][' . esc_attr( (string) $pos ) . ']" value="' . esc_attr( $value ) . '"></td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p class="description">Fill an age group\'s column only if that age group scores differently: it then replaces "All age groups" for that age group completely. Leave a place empty for 0 points.</p>';
		submit_button( 'Save scoring rules' );
		echo '</form>';
	}

	public function handle_save(): void {
		$this->require_cap( Capabilities::MANAGE_SCORING );
		check_admin_referer( 'ssm_save_ruleset' );

		$edition_id = $this->post_int( 'edition_id' );
		$id         = $this->post_int( 'id' );

		$age_ids = array( 0 );
		foreach ( $this->age_groups->for_edition( $edition_id ) as $row ) {
			$age_ids[] = (int) $row['id'];
		}
		$grid = array();
		foreach ( array_keys( RulesetService::SCOPES ) as $scope ) {
			foreach ( $age_ids as $age_id ) {
				for ( $pos = 1; $pos <= RulesetService::MAX_POSITIONS; $pos++ ) {
					$raw = $_POST['points'][ $scope ][ $age_id ][ $pos ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification
					$raw = is_scalar( $raw ) ? sanitize_text_field( wp_unslash( (string) $raw ) ) : '';
					if ( '' !== $raw ) {
						$grid[ $scope ][ $age_id ][ $pos ] = $raw;
					}
				}
			}
		}
		$input = array(
			'name'        => $this->post( 'name' ),
			'basis'       => $this->post( 'basis' ),
			'tie_policy'  => $this->post( 'tie_policy' ),
			'entrant_cap' => $this->post( 'entrant_cap' ),
			'points'      => $grid,
		);

		$result = $id ? $this->service->update( $id, $input, $this->post_int( 'row_version' ) ) : $this->service->create( $edition_id, $input );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			Flash::store_input( 'ruleset', $input );
			$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'view' => 'edit', 'id' => $id ) ) );
		}
		Flash::add( 'success', 'Scoring rules saved.' );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) );
	}

	public function handle_activate(): void {
		$this->require_cap( Capabilities::MANAGE_SCORING );
		check_admin_referer( 'ssm_activate_ruleset' );

		$result = $this->service->set_active( $this->post_int( 'id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'These rules are now active.' : $result->errors );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ) ) ) );
	}

	public function handle_new_version(): void {
		$this->require_cap( Capabilities::MANAGE_SCORING );
		check_admin_referer( 'ssm_new_ruleset_version' );

		$edition_id = $this->post_int( 'edition_id' );
		$result     = $this->service->new_version( $this->post_int( 'id' ) );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) );
		}
		Flash::add( 'success', 'A new version was created. It is not active yet: edit it, then choose "Make active".' );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'view' => 'edit', 'id' => (int) $result->data['id'] ) ) );
	}

	public function handle_delete(): void {
		$this->require_cap( Capabilities::MANAGE_SCORING );
		check_admin_referer( 'ssm_delete_ruleset' );

		$result = $this->service->delete( $this->post_int( 'id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Deleted.' : $result->errors );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ) ) ) );
	}

	public function handle_create_standard(): void {
		$this->require_cap( Capabilities::MANAGE_SCORING );
		check_admin_referer( 'ssm_create_standard_ruleset' );

		$result = $this->service->create_standard( $this->post_int( 'edition_id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'The standard rules were created and activated. Please check them with the school.' : $result->errors );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ) ) ) );
	}
}
