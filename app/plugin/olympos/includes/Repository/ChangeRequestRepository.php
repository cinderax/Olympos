<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

final class ChangeRequestRepository extends BaseRepository {

	protected function table(): string {
		return Tables::change_requests();
	}

	public function has_pending( int $entry_id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE entry_id = %d AND status = 'pending' LIMIT 1", $this->table(), $entry_id ) );
	}

	/** @return array<int, string> entry id => status of its latest request */
	public function latest_for_house( int $house_id ): array {
		global $wpdb;
		return array_column( $wpdb->get_results( $wpdb->prepare( 'SELECT entry_id, status FROM %i WHERE house_id = %d ORDER BY id', $this->table(), $house_id ), ARRAY_A ), 'status', 'entry_id' );
	}

	public function has_pending_team( int $team_id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE team_id = %d AND status = 'pending' LIMIT 1", $this->table(), $team_id ) );
	}

	/** @return array<int, string> team id => status of its latest request */
	public function latest_teams( int $house_id ): array {
		global $wpdb;
		return array_column( $wpdb->get_results( $wpdb->prepare( 'SELECT team_id, status FROM %i WHERE house_id = %d AND team_id > 0 ORDER BY id', $this->table(), $house_id ), ARRAY_A ), 'status', 'team_id' );
	}

	/** Whether this athlete or team already has result rows in the event. */
	public function has_results( int $event_id, int $participant_id, int $team_id ): bool {
		global $wpdb;
		$column = $team_id ? 'team_id' : 'participant_id';
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT r.id FROM %i r JOIN %i s ON s.id = r.result_set_id JOIN %i ro ON ro.id = s.round_id WHERE ro.event_id = %d AND r.%i = %d LIMIT 1', Tables::results(), Tables::result_sets(), Tables::rounds(), $event_id, $column, $team_id ?: $participant_id ) );
	}

	/** Waiting requests with names, for people allowed to see athletes. */
	public function pending( int $edition_id ): array {
		global $wpdb;
		$sql = "SELECT c.*, ev.name AS event_name, h.name AS house_name, t.name AS team_name, o.display_name AS old_name, o.school_ref AS old_ref, n.display_name AS new_name, n.school_ref AS new_ref FROM %i c JOIN %i ev ON ev.id = c.event_id JOIN %i h ON h.id = c.house_id LEFT JOIN %i o ON o.id = c.participant_id LEFT JOIN %i n ON n.id = c.new_participant_id LEFT JOIN %i t ON t.id = c.team_id WHERE c.edition_id = %d AND c.status = 'pending' ORDER BY c.id";
		return $wpdb->get_results( $wpdb->prepare( $sql, $this->table(), Tables::events(), Tables::houses(), Tables::participants(), Tables::participants(), Tables::teams(), $edition_id ), ARRAY_A );
	}

	/**
	 * Marks a pending request decided and, if approved, changes the entry or team and any start list.
	 * All or nothing. $members is the new running order for a relay replacement.
	 */
	public function decide( array $request, string $status, int $user_id, string $now, array $members = array() ): bool {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$ok = 1 === $wpdb->update( $this->table(), array( 'status' => $status, 'decided_by' => $user_id, 'decided_at' => $now ), array( 'id' => $request['id'], 'status' => 'pending' ) );
		if ( $ok && 'approved' === $status ) {
			$team  = (int) $request['team_id'];
			$new   = (int) $request['new_participant_id'];
			$quiet = $wpdb->suppress_errors( true );
			if ( $team && $new ) {
				$ok = false !== $wpdb->delete( Tables::team_members(), array( 'team_id' => $team ) );
				foreach ( $members as $i => $id ) {
					$ok = $ok && $wpdb->insert( Tables::team_members(), array( 'team_id' => $team, 'participant_id' => $id, 'leg_order' => $i + 1 ) );
				}
			} elseif ( $team ) {
				$ok = false !== $wpdb->delete( Tables::team_members(), array( 'team_id' => $team ) ) && 1 === $wpdb->delete( Tables::teams(), array( 'id' => $team ) );
			} else {
				$where = array( 'id' => $request['entry_id'], 'participant_id' => $request['participant_id'], 'status' => 'approved' );
				$ok    = 1 === ( $new ? $wpdb->update( Tables::entries(), array( 'participant_id' => $new ), $where ) : $wpdb->delete( Tables::entries(), $where ) );
			}
			// A team keeps its place when a runner changes; otherwise the start list follows the change.
			if ( $ok && ! ( $team && $new ) ) {
				$sql = $team || ! $new
					? $wpdb->prepare( 'DELETE l FROM %i l JOIN %i r ON r.id = l.round_id WHERE r.event_id = %d AND l.competitor_id = %d', Tables::start_list(), Tables::rounds(), $request['event_id'], $team ?: $request['participant_id'] )
					: $wpdb->prepare( 'UPDATE %i l JOIN %i r ON r.id = l.round_id SET l.competitor_id = %d WHERE r.event_id = %d AND l.competitor_id = %d', Tables::start_list(), Tables::rounds(), $new, $request['event_id'], $request['participant_id'] );
				$ok  = false !== $wpdb->query( $sql );
			}
			$wpdb->suppress_errors( $quiet );
		}
		$wpdb->query( $ok ? 'COMMIT' : 'ROLLBACK' );
		return $ok;
	}
}
