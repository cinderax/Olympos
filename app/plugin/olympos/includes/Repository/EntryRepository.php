<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

final class EntryRepository {

	public function athlete_by_ref( int $edition_id, string $ref ): ?array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE edition_id = %d AND school_ref = %s', Tables::participants(), $edition_id, $ref ), ARRAY_A );
	}

	public function set_birth( int $athlete_id, string $dob ): void {
		global $wpdb;
		$wpdb->update( Tables::participants(), array( 'date_of_birth' => $dob ), array( 'id' => $athlete_id ) );
	}

	public function for_house( int $edition_id, int $house_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT e.*, p.display_name, p.school_ref, p.date_of_birth, p.division_id AS athlete_division, ev.age_group_id AS event_age_group, ev.division_id AS event_division, ev.name AS event_name, ev.entries_locked_at FROM %i e JOIN %i p ON p.id = e.participant_id JOIN %i ev ON ev.id = e.event_id WHERE e.edition_id = %d AND e.house_id = %d ORDER BY ev.name, p.display_name', Tables::entries(), Tables::participants(), Tables::events(), $edition_id, $house_id ), ARRAY_A );
	}

	public function insert( array $row ): bool {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true ); // A duplicate is an expected answer.
		// One statement, so an entry cannot slip in after the event is locked.
		$sql = 'INSERT INTO %i (edition_id, event_id, participant_id, house_id, status, created_by, created_at) SELECT %d, id, %d, %d, %s, %d, %s FROM %i WHERE id = %d AND entries_locked_at IS NULL';
		$ok  = (bool) $wpdb->query( $wpdb->prepare( $sql, Tables::entries(), $row['edition_id'], $row['participant_id'], $row['house_id'], $row['status'], $row['created_by'], $row['created_at'], Tables::events(), $row['event_id'] ) );
		$wpdb->suppress_errors( $quiet );
		return $ok;
	}

	/** Only draft or returned entries of this house, in an unlocked event, can be removed. */
	public function delete_editable( int $id, int $house_id ): bool {
		global $wpdb;
		return (bool) $wpdb->query( $wpdb->prepare( "DELETE e FROM %i e JOIN %i ev ON ev.id = e.event_id WHERE e.id = %d AND e.house_id = %d AND e.status IN ('draft','returned') AND ev.entries_locked_at IS NULL", Tables::entries(), Tables::events(), $id, $house_id ) );
	}

	/** Moves this house's entries from one state to another, skipping locked events. $id 0 means all of them. */
	public function move( int $house_id, string $from, string $to, int $id = 0, string $note = '' ): int {
		global $wpdb;
		$sql = 'UPDATE %i e JOIN %i ev ON ev.id = e.event_id SET e.status = %s, e.return_note = %s WHERE e.house_id = %d AND e.status = %s AND ev.entries_locked_at IS NULL AND (%d = 0 OR e.id = %d)';
		return (int) $wpdb->query( $wpdb->prepare( $sql, Tables::entries(), Tables::events(), $to, $note, $house_id, $from, $id, $id ) );
	}

	/** Locks or unlocks one event. False if it was already that way or is not in this edition. */
	public function set_event_lock( int $edition_id, int $event_id, ?string $at ): bool {
		global $wpdb;
		$sql = null === $at
			? $wpdb->prepare( 'UPDATE %i SET entries_locked_at = NULL WHERE id = %d AND edition_id = %d AND entries_locked_at IS NOT NULL', Tables::events(), $event_id, $edition_id )
			: $wpdb->prepare( 'UPDATE %i SET entries_locked_at = %s WHERE id = %d AND edition_id = %d AND entries_locked_at IS NULL', Tables::events(), $at, $event_id, $edition_id );
		return 1 === $wpdb->query( $sql );
	}

	/** @return array<int, array<string, int>> event id => status => number of entries. No names. */
	public function counts_by_event( int $edition_id ): array {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT event_id, status, COUNT(*) AS n FROM %i WHERE edition_id = %d GROUP BY event_id, status', Tables::entries(), $edition_id ), ARRAY_A ) as $r ) {
			$out[ (int) $r['event_id'] ][ $r['status'] ] = (int) $r['n'];
		}
		return $out;
	}

	/** @return array<int, int> athlete id => house id */
	public function approved_for_event( int $event_id ): array {
		global $wpdb;
		return array_map( 'intval', array_column( $wpdb->get_results( $wpdb->prepare( "SELECT participant_id, house_id FROM %i WHERE event_id = %d AND status = 'approved'", Tables::entries(), $event_id ), ARRAY_A ), 'house_id', 'participant_id' ) );
	}

	/** @return array<int, int[]> athlete id => event ids, from individual entries and teams */
	public function events_by_athlete( int $edition_id, int $house_id = 0 ): array {
		global $wpdb;
		$sql = 'SELECT participant_id, event_id FROM %i WHERE edition_id = %d AND (%d = 0 OR house_id = %d) UNION SELECT m.participant_id, t.event_id FROM %i m JOIN %i t ON t.id = m.team_id WHERE t.edition_id = %d AND (%d = 0 OR t.house_id = %d)';
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( $sql, Tables::entries(), $edition_id, $house_id, $house_id, Tables::team_members(), Tables::teams(), $edition_id, $house_id, $house_id ), ARRAY_A ) as $r ) {
			$out[ (int) $r['participant_id'] ][] = (int) $r['event_id'];
		}
		return $out;
	}

	/** $column is fixed by the caller, never user input. */
	public function count_for( string $column, int $id ): int {
		global $wpdb;
		$column = 'participant_id' === $column ? 'participant_id' : 'event_id';
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i = %d', Tables::entries(), $column, $id ) );
	}

	public function find( int $id ): ?array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Tables::entries(), $id ), ARRAY_A );
	}

	/** One entry at a time per house, so two phones cannot both take the last place. */
	public function lock( int $house_id, bool $on ): bool {
		global $wpdb;
		$name = $wpdb->prefix . 'ssm_entry_' . $house_id;
		return (bool) $wpdb->get_var( $on ? $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) : $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}
}
