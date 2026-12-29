<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

final class TeamRepository extends BaseRepository {

	protected function table(): string {
		return Tables::teams();
	}

	/** @return array<int, array<string, mixed>> */
	public function for_event( int $event_id ): array {
		global $wpdb;
		$table = $this->table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d ORDER BY name ASC, id ASC", $event_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/** @return array<int, array<string, mixed>> one house's teams with event name and lock */
	public function for_house( int $house_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT t.*, ev.name AS event_name, ev.event_type_id, ev.entries_locked_at FROM %i t JOIN %i ev ON ev.id = t.event_id WHERE t.house_id = %d ORDER BY ev.name', $this->table(), Tables::events(), $house_id ), ARRAY_A );
	}

	public function approve( int $id ): bool {
		global $wpdb;
		return 1 === $wpdb->update( $this->table(), array( 'status' => 'approved' ), array( 'id' => $id, 'status' => 'submitted' ) );
	}

	public function name_exists( int $event_id, string $name, int $exclude_id = 0 ): bool {
		global $wpdb;
		$table = $this->table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE event_id = %d AND name = %s AND id <> %d LIMIT 1", $event_id, $name, $exclude_id ) ); // phpcs:ignore WordPress.DB
	}

	public function count_for_edition( int $edition_id ): int {
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE edition_id = %d", $edition_id ) ); // phpcs:ignore WordPress.DB
	}

	/** @return array<int, int> participant ids in leg order */
	public function member_ids( int $team_id ): array {
		global $wpdb;
		$members = Tables::team_members();
		$ids     = $wpdb->get_col( $wpdb->prepare( "SELECT participant_id FROM {$members} WHERE team_id = %d ORDER BY leg_order ASC", $team_id ) ); // phpcs:ignore WordPress.DB
		return array_map( 'intval', (array) $ids );
	}

	/** @return array<int, array<int, int>> team_id => participant ids in leg order */
	public function members_for_teams( array $team_ids ): array {
		global $wpdb;
		$team_ids = array_values( array_filter( array_map( 'intval', $team_ids ) ) );
		if ( ! $team_ids ) {
			return array();
		}
		$members = Tables::team_members();
		$in      = implode( ',', array_fill( 0, count( $team_ids ), '%d' ) );
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT team_id, participant_id FROM {$members} WHERE team_id IN ({$in}) ORDER BY team_id ASC, leg_order ASC", ...$team_ids ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out     = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['team_id'] ][] = (int) $row['participant_id'];
		}
		return $out;
	}

	/** The team (if any) in this event that already includes the athlete. */
	public function team_of_participant( int $event_id, int $participant_id, int $exclude_team_id = 0 ): ?array {
		global $wpdb;
		$teams   = $this->table();
		$members = Tables::team_members();
		$row     = $wpdb->get_row( $wpdb->prepare( "SELECT t.* FROM {$teams} t INNER JOIN {$members} m ON m.team_id = t.id WHERE t.event_id = %d AND m.participant_id = %d AND t.id <> %d LIMIT 1", $event_id, $participant_id, $exclude_team_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $row ) ? $row : null;
	}

	public function count_with_participant( int $participant_id ): int {
		global $wpdb;
		$members = Tables::team_members();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$members} WHERE participant_id = %d", $participant_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Replace a team's members as one all-or-nothing change. Leg order follows the list order, from 1. */
	public function replace_members( int $team_id, array $participant_ids ): bool {
		global $wpdb;
		$members = Tables::team_members();
		$wpdb->query( 'START TRANSACTION' );
		$ok = false !== $wpdb->query( $wpdb->prepare( "DELETE FROM {$members} WHERE team_id = %d", $team_id ) ); // phpcs:ignore WordPress.DB
		$leg = 1;
		foreach ( $participant_ids as $participant_id ) {
			if ( ! $ok ) {
				break;
			}
			$ok = false !== $wpdb->insert( $members, array( 'team_id' => $team_id, 'participant_id' => (int) $participant_id, 'leg_order' => $leg++ ) );
		}
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( 'COMMIT' );
		return true;
	}

	/** Delete a team and its members together. */
	public function delete_with_members( int $team_id ): bool {
		global $wpdb;
		$members = Tables::team_members();
		$wpdb->query( 'START TRANSACTION' );
		$a = $wpdb->query( $wpdb->prepare( "DELETE FROM {$members} WHERE team_id = %d", $team_id ) ); // phpcs:ignore WordPress.DB
		$b = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $this->table() . ' WHERE id = %d', $team_id ) ); // phpcs:ignore WordPress.DB
		if ( false === $a || 1 !== $b ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( 'COMMIT' );
		return true;
	}
}
