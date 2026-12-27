<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

final class ParticipantRepository extends BaseRepository {

	protected function table(): string {
		return Tables::participants();
	}

	/**
	 * Paged search for the athlete list.
	 *
	 * @param array<string, mixed> $filters house_id, age_group_id, division_id, status (active|inactive), search
	 * @return array{0: array<int, array<string, mixed>>, 1: int} rows, total matching
	 */
	public function search( int $edition_id, array $filters, int $limit, int $offset ): array {
		global $wpdb;
		$table = $this->table();
		$where = 'edition_id = %d';
		$args  = array( $edition_id );
		foreach ( array( 'house_id', 'age_group_id', 'division_id' ) as $column ) {
			if ( ! empty( $filters[ $column ] ) ) {
				$where .= " AND {$column} = %d";
				$args[] = (int) $filters[ $column ];
			}
		}
		if ( 'active' === ( $filters['status'] ?? '' ) ) {
			$where .= ' AND is_active = 1';
		} elseif ( 'inactive' === ( $filters['status'] ?? '' ) ) {
			$where .= ' AND is_active = 0';
		}
		if ( '' !== trim( (string) ( $filters['search'] ?? '' ) ) ) {
			$like   = '%' . $wpdb->esc_like( trim( (string) $filters['search'] ) ) . '%';
			$where .= ' AND (display_name LIKE %s OR school_ref LIKE %s)';
			$args[] = $like;
			$args[] = $like;
		}

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", ...$args ) ); // phpcs:ignore WordPress.DB
		$args[] = $limit;
		$args[] = $offset;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY display_name ASC, id ASC LIMIT %d OFFSET %d", ...$args ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array( is_array( $rows ) ? $rows : array(), $total );
	}

	/** @return array<int, array<string, mixed>> */
	public function for_house( int $edition_id, int $house_id, bool $active_only = true ): array {
		global $wpdb;
		$table = $this->table();
		$where = $active_only ? ' AND is_active = 1' : '';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE edition_id = %d AND house_id = %d{$where} ORDER BY display_name ASC, id ASC", $edition_id, $house_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/** @return array<int, array<string, mixed>> by id */
	public function find_many( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$table = $this->table();
		$in    = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id IN ({$in})", ...$ids ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['id'] ] = $row;
		}
		return $out;
	}

	public function ref_exists( int $edition_id, string $ref, int $exclude_id = 0 ): bool {
		global $wpdb;
		$table = $this->table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE edition_id = %d AND school_ref = %s AND id <> %d LIMIT 1", $edition_id, $ref, $exclude_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Same name, house, age group and division already in this edition (used to skip repeated CSV rows). */
	public function same_exists( int $edition_id, string $name, int $house_id, ?int $age_group_id, ?int $division_id ): bool {
		global $wpdb;
		$table = $this->table();
		$sql   = "SELECT id FROM {$table} WHERE edition_id = %d AND display_name = %s AND house_id = %d AND age_group_id " . ( $age_group_id ? '= %d' : 'IS NULL AND %d = 0' ) . ' AND division_id ' . ( $division_id ? '= %d' : 'IS NULL AND %d = 0' ) . ' LIMIT 1';
		return (bool) $wpdb->get_var( $wpdb->prepare( $sql, $edition_id, $name, $house_id, (int) $age_group_id, (int) $division_id ) ); // phpcs:ignore WordPress.DB
	}

	public function count_for_edition( int $edition_id ): int {
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE edition_id = %d", $edition_id ) ); // phpcs:ignore WordPress.DB
	}

	/** @return array<int, int> house_id => athletes */
	public function counts_by_house( int $edition_id ): array {
		global $wpdb;
		$table = $this->table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT house_id, COUNT(*) AS total FROM {$table} WHERE edition_id = %d AND is_active = 1 GROUP BY house_id", $edition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['house_id'] ] = (int) $row['total'];
		}
		return $out;
	}

	/** How many athletes reference a house / age group / division. */
	public function count_using( string $column, int $id ): int {
		if ( ! in_array( $column, array( 'house_id', 'age_group_id', 'division_id' ), true ) ) {
			throw new \InvalidArgumentException( 'Unsupported column.' );
		}
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$column} = %d", $id ) ); // phpcs:ignore WordPress.DB
	}
}
