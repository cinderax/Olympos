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
		return $wpdb->get_results( $wpdb->prepare( 'SELECT e.*, p.display_name, p.school_ref, ev.name AS event_name FROM %i e JOIN %i p ON p.id = e.participant_id JOIN %i ev ON ev.id = e.event_id WHERE e.edition_id = %d AND e.house_id = %d ORDER BY ev.name, p.display_name', Tables::entries(), Tables::participants(), Tables::events(), $edition_id, $house_id ), ARRAY_A );
	}

	public function insert( array $row ): bool {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true ); // A duplicate is an expected answer.
		$ok    = (bool) $wpdb->insert( Tables::entries(), $row );
		$wpdb->suppress_errors( $quiet );
		return $ok;
	}

	public function delete_pending( int $id, int $house_id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( Tables::entries(), array( 'id' => $id, 'house_id' => $house_id, 'status' => 'pending' ) );
	}

	/** One entry at a time per house, so two phones cannot both take the last place. */
	public function lock( int $house_id, bool $on ): bool {
		global $wpdb;
		$name = $wpdb->prefix . 'ssm_entry_' . $house_id;
		return (bool) $wpdb->get_var( $on ? $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) : $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}
}
