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

	/** Waiting requests with names, for people allowed to see athletes. */
	public function pending( int $edition_id ): array {
		global $wpdb;
		$sql = "SELECT c.*, ev.name AS event_name, h.name AS house_name, o.display_name AS old_name, o.school_ref AS old_ref, n.display_name AS new_name, n.school_ref AS new_ref FROM %i c JOIN %i ev ON ev.id = c.event_id JOIN %i h ON h.id = c.house_id LEFT JOIN %i o ON o.id = c.participant_id LEFT JOIN %i n ON n.id = c.new_participant_id WHERE c.edition_id = %d AND c.status = 'pending' ORDER BY c.id";
		return $wpdb->get_results( $wpdb->prepare( $sql, $this->table(), Tables::events(), Tables::houses(), Tables::participants(), Tables::participants(), $edition_id ), ARRAY_A );
	}

	/** Marks a pending request decided and, if approved, changes the entry. All or nothing. */
	public function decide( array $request, string $status, int $user_id, string $now ): bool {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$ok = 1 === $wpdb->update( $this->table(), array( 'status' => $status, 'decided_by' => $user_id, 'decided_at' => $now ), array( 'id' => $request['id'], 'status' => 'pending' ) );
		if ( $ok && 'approved' === $status ) {
			$where = array( 'id' => $request['entry_id'], 'participant_id' => $request['participant_id'], 'status' => 'approved' );
			$quiet = $wpdb->suppress_errors( true );
			$ok    = 1 === ( (int) $request['new_participant_id']
				? $wpdb->update( Tables::entries(), array( 'participant_id' => $request['new_participant_id'] ), $where )
				: $wpdb->delete( Tables::entries(), $where ) );
			$wpdb->suppress_errors( $quiet );
		}
		$wpdb->query( $ok ? 'COMMIT' : 'ROLLBACK' );
		return $ok;
	}
}
