<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

final class EventRepository extends BaseRepository {

	protected function table(): string {
		return Tables::events();
	}

	/**
	 * @param array<string, mixed> $filters event_type_id, age_group_id, division_id, status
	 * @return array<int, array<string, mixed>>
	 */
	public function for_edition( int $edition_id, array $filters = array() ): array {
		global $wpdb;
		$table = $this->table();
		$sql   = "SELECT * FROM {$table} WHERE edition_id = %d";
		$args  = array( $edition_id );
		foreach ( array( 'event_type_id', 'age_group_id', 'division_id' ) as $column ) {
			if ( ! empty( $filters[ $column ] ) ) {
				$sql   .= " AND {$column} = %d";
				$args[] = (int) $filters[ $column ];
			}
		}
		if ( ! empty( $filters['status'] ) ) {
			$sql   .= ' AND status = %s';
			$args[] = (string) $filters['status'];
		}
		$sql .= ' ORDER BY sort_order ASC, code ASC';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/** @return array<string, mixed>|null */
	public function find_by_code( int $edition_id, string $code ): ?array {
		global $wpdb;
		$table = $this->table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE edition_id = %d AND code = %s LIMIT 1", $edition_id, $code ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $row ) ? $row : null;
	}

	public function code_exists( int $edition_id, string $code, int $exclude_id = 0 ): bool {
		global $wpdb;
		$table = $this->table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE edition_id = %d AND code = %s AND id <> %d LIMIT 1", $edition_id, $code, $exclude_id ) ); // phpcs:ignore WordPress.DB
	}

	/** @return array<string, int> upper-cased code => event id */
	public function codes_for_edition( int $edition_id ): array {
		$map = array();
		foreach ( $this->for_edition( $edition_id ) as $row ) {
			$map[ strtoupper( (string) $row['code'] ) ] = (int) $row['id'];
		}
		return $map;
	}

	public function next_sort_order( int $edition_id ): int {
		global $wpdb;
		$table = $this->table();
		$max   = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sort_order) FROM {$table} WHERE edition_id = %d", $edition_id ) ); // phpcs:ignore WordPress.DB
		return null === $max ? 1 : (int) $max + 1;
	}

	public function count_for_edition( int $edition_id ): int {
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE edition_id = %d", $edition_id ) ); // phpcs:ignore WordPress.DB
	}

	/** How many events reference a setup-list row (column is whitelisted). */
	public function count_using( string $column, int $id ): int {
		if ( ! in_array( $column, array( 'event_type_id', 'age_group_id', 'division_id' ), true ) ) {
			throw new \InvalidArgumentException( 'Unsupported column.' );
		}
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$column} = %d", $id ) ); // phpcs:ignore WordPress.DB
	}

	/** Delete an event together with its rounds and schedule entries, all or nothing. */
	public function delete_cascade( int $id ): bool {
		global $wpdb;
		$events   = $this->table();
		$rounds   = Tables::rounds();
		$schedule = Tables::schedule_entries();
		$teams    = Tables::teams();
		$members  = Tables::team_members();

		$wpdb->query( 'START TRANSACTION' );
		$wpdb->query( $wpdb->prepare( "DELETE m FROM {$members} m INNER JOIN {$teams} t ON t.id = m.team_id WHERE t.event_id = %d", $id ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$teams} WHERE event_id = %d", $id ) ); // phpcs:ignore WordPress.DB
		$a = $wpdb->query( $wpdb->prepare( "DELETE s FROM {$schedule} s INNER JOIN {$rounds} r ON r.id = s.round_id WHERE r.event_id = %d", $id ) ); // phpcs:ignore WordPress.DB
		$b = $wpdb->query( $wpdb->prepare( "DELETE FROM {$rounds} WHERE event_id = %d", $id ) ); // phpcs:ignore WordPress.DB
		$c = $wpdb->query( $wpdb->prepare( "DELETE FROM {$events} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
		if ( false === $a || false === $b || 1 !== $c ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( 'COMMIT' );
		return true;
	}
}
