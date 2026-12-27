<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

final class HouseRepository {

	/** @return array<string, mixed>|null */
	public function find( int $id ): ?array {
		global $wpdb;
		$table = Tables::houses();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $row ) ? $row : null;
	}

	/** @return array<int, array<string, mixed>> */
	public function for_edition( int $edition_id, bool $include_inactive = true ): array {
		global $wpdb;
		$table = Tables::houses();
		$where = $include_inactive ? '' : ' AND is_active = 1';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE edition_id = %d{$where} ORDER BY sort_order ASC, name ASC", $edition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/** @return array<int, int> edition_id => number of houses */
	public function counts_by_edition(): array {
		global $wpdb;
		$table  = Tables::houses();
		$rows   = $wpdb->get_results( "SELECT edition_id, COUNT(*) AS total FROM {$table} GROUP BY edition_id", ARRAY_A ); // phpcs:ignore WordPress.DB
		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row['edition_id'] ] = (int) $row['total'];
		}
		return $counts;
	}

	public function code_exists( int $edition_id, string $code, int $exclude_id = 0 ): bool {
		global $wpdb;
		$table = Tables::houses();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE edition_id = %d AND short_code = %s AND id <> %d LIMIT 1", $edition_id, $code, $exclude_id ) ); // phpcs:ignore WordPress.DB
	}

	public function name_exists( int $edition_id, string $name, int $exclude_id = 0 ): bool {
		global $wpdb;
		$table = Tables::houses();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE edition_id = %d AND name = %s AND id <> %d LIMIT 1", $edition_id, $name, $exclude_id ) ); // phpcs:ignore WordPress.DB
	}

	public function next_sort_order( int $edition_id ): int {
		global $wpdb;
		$table = Tables::houses();
		$max   = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sort_order) FROM {$table} WHERE edition_id = %d", $edition_id ) ); // phpcs:ignore WordPress.DB
		return null === $max ? 1 : (int) $max + 1;
	}

	/** @param array<string, mixed> $data */
	public function insert( array $data ): int {
		global $wpdb;
		$ok = $wpdb->insert( Tables::houses(), $data );
		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	/** @param array<string, mixed> $data */
	public function update_versioned( int $id, array $data, int $expected_version ): bool {
		global $wpdb;
		$data['row_version'] = $expected_version + 1;
		$rows                = $wpdb->update( Tables::houses(), $data, array( 'id' => $id, 'row_version' => $expected_version ) );
		return 1 === $rows;
	}

	public function delete( int $id ): bool {
		global $wpdb;
		return 1 === $wpdb->delete( Tables::houses(), array( 'id' => $id ) );
	}
}
