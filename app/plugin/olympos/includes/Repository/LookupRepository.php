<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** Event types, age groups, divisions and venues: one shape, four tables. */
final class LookupRepository extends BaseRepository {

	public function __construct( private string $key ) {}

	protected function table(): string {
		return Tables::lookup( $this->key );
	}

	/** @return array<int, array<string, mixed>> */
	public function for_edition( int $edition_id, bool $include_inactive = true ): array {
		global $wpdb;
		$table = $this->table();
		$where = $include_inactive ? '' : ' AND is_active = 1';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE edition_id = %d{$where} ORDER BY sort_order ASC, name ASC", $edition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/** @return array<string, array<string, mixed>> lower-cased name => row (for matching CSV values) */
	public function by_name( int $edition_id ): array {
		$map = array();
		foreach ( $this->for_edition( $edition_id ) as $row ) {
			$map[ mb_strtolower( trim( (string) $row['name'] ) ) ] = $row;
		}
		return $map;
	}

	public function name_exists( int $edition_id, string $name, int $exclude_id = 0 ): bool {
		global $wpdb;
		$table = $this->table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE edition_id = %d AND name = %s AND id <> %d LIMIT 1", $edition_id, $name, $exclude_id ) ); // phpcs:ignore WordPress.DB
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
}
