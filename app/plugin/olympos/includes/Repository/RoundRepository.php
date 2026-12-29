<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

final class RoundRepository extends BaseRepository {

	protected function table(): string {
		return Tables::rounds();
	}

	/** @return array<int, array<string, mixed>> */
	public function for_event( int $event_id ): array {
		global $wpdb;
		$table = $this->table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d ORDER BY sequence ASC, id ASC", $event_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/** @return array<int, array<string, mixed>> every round of an edition, in event order */
	public function for_edition( int $edition_id ): array {
		global $wpdb;
		$rounds = $this->table();
		$events = Tables::events();
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT r.* FROM {$rounds} r INNER JOIN {$events} e ON e.id = r.event_id WHERE e.edition_id = %d ORDER BY e.sort_order ASC, e.code ASC, r.sequence ASC", $edition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	public function count_for_edition( int $edition_id ): int {
		global $wpdb;
		$rounds = $this->table();
		$events = Tables::events();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$rounds} r INNER JOIN {$events} e ON e.id = r.event_id WHERE e.edition_id = %d", $edition_id ) ); // phpcs:ignore WordPress.DB
	}

	public function max_sequence( int $event_id ): int {
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sequence) FROM {$table} WHERE event_id = %d", $event_id ) ); // phpcs:ignore WordPress.DB
	}

	public function name_exists( int $event_id, string $name, int $exclude_id = 0 ): bool {
		global $wpdb;
		$table = $this->table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE event_id = %d AND name = %s AND id <> %d LIMIT 1", $event_id, $name, $exclude_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Delete all rounds and dependent schedule entries for an event. Used only while Setup is empty. */
	public function delete_cascade_for_event( int $event_id ): bool {
		global $wpdb;
		$rounds = $this->table();
		$schedule = Tables::schedule_entries();
		$wpdb->query( 'START TRANSACTION' );
		$round_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$rounds} WHERE event_id = %d", $event_id ) );
		$ok = true;
		if ( $round_ids ) {
			$placeholders = implode( ',', array_fill( 0, count( $round_ids ), '%d' ) );
			$ok = false !== $wpdb->query( $wpdb->prepare( "DELETE FROM {$schedule} WHERE round_id IN ({$placeholders})", ...array_map( 'intval', $round_ids ) ) );
		}
		if ( $ok ) {
			$ok = false !== $wpdb->query( $wpdb->prepare( "DELETE FROM {$rounds} WHERE event_id = %d", $event_id ) );
		}
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( 'COMMIT' );
		return true;
	}
}
