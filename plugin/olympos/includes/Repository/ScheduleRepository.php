<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

final class ScheduleRepository extends BaseRepository {

	protected function table(): string {
		return Tables::schedule_entries();
	}

	/** @return array<int, array<string, mixed>> */
	public function for_round( int $round_id ): array {
		global $wpdb;
		$table = $this->table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE round_id = %d ORDER BY starts_at ASC, sequence ASC, id ASC", $round_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Timetable rows for an edition, with event, round and venue names, in time order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function for_edition_detailed( int $edition_id ): array {
		global $wpdb;
		$s      = $this->table();
		$rounds = Tables::rounds();
		$events = Tables::events();
		$types  = Tables::lookup( 'event_types' );
		$ages   = Tables::lookup( 'age_groups' );
		$divs   = Tables::lookup( 'divisions' );
		$venues = Tables::lookup( 'venues' );
		$sql    = "SELECT s.*, r.name AS round_name, r.kind AS round_kind, r.event_id AS event_id,
				e.code AS event_code, e.name AS event_name, e.status AS event_status,
				e.event_type_id AS event_type_id, e.age_group_id AS age_group_id, e.division_id AS division_id,
				et.name AS event_type_name, ag.name AS age_group_name, dv.name AS division_name,
				v.name AS venue_name
			FROM {$s} s
			INNER JOIN {$rounds} r ON r.id = s.round_id
			INNER JOIN {$events} e ON e.id = r.event_id
			LEFT JOIN {$types} et ON et.id = e.event_type_id
			LEFT JOIN {$ages} ag ON ag.id = e.age_group_id
			LEFT JOIN {$divs} dv ON dv.id = e.division_id
			LEFT JOIN {$venues} v ON v.id = s.venue_id
			WHERE e.edition_id = %d
			ORDER BY s.starts_at ASC, s.sequence ASC, e.sort_order ASC, s.id ASC";
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $edition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	public function count_for_round( int $round_id ): int {
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE round_id = %d", $round_id ) ); // phpcs:ignore WordPress.DB
	}

	public function count_for_edition( int $edition_id ): int {
		global $wpdb;
		$s      = $this->table();
		$rounds = Tables::rounds();
		$events = Tables::events();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$s} s INNER JOIN {$rounds} r ON r.id = s.round_id INNER JOIN {$events} e ON e.id = r.event_id WHERE e.edition_id = %d", $edition_id ) ); // phpcs:ignore WordPress.DB
	}

	public function count_using_venue( int $venue_id ): int {
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE venue_id = %d", $venue_id ) ); // phpcs:ignore WordPress.DB
	}

	/** True if the round already has an entry starting at exactly this UTC time. */
	public function exists_at( int $round_id, string $starts_at_utc, int $exclude_id = 0 ): bool {
		global $wpdb;
		$table = $this->table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE round_id = %d AND starts_at = %s AND id <> %d LIMIT 1", $round_id, $starts_at_utc, $exclude_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Detect another entry at the same venue overlapping this time range. */
	public function has_conflict( int $edition_id, int $venue_id, string $starts_at, string $ends_at, int $exclude_id = 0 ): bool {
		global $wpdb;
		$s = $this->table();
		$r = Tables::rounds();
		$e = Tables::events();
		$row = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT s.id FROM {$s} s
				 INNER JOIN {$r} r ON r.id = s.round_id
				 INNER JOIN {$e} e ON e.id = r.event_id
				 WHERE e.edition_id = %d AND s.venue_id = %d AND s.id <> %d
				   AND s.status NOT IN ('cancelled','postponed')
				   AND s.starts_at < %s
				   AND COALESCE(s.ends_at, DATE_ADD(s.starts_at, INTERVAL 30 MINUTE)) > %s
				 LIMIT 1",
				$edition_id,
				$venue_id,
				$exclude_id,
				$ends_at,
				$starts_at
			)
		); // phpcs:ignore WordPress.DB
		return null !== $row;
	}
}
