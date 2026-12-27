<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Append-only by design: there is intentionally no update or delete method.
 * Corrections are recorded as new entries.
 */
final class AuditRepository {

	/** @param array<string, mixed> $data */
	public function insert( array $data ): void {
		global $wpdb;
		$wpdb->insert( Tables::audit_log(), $data );
	}

	/** @return array<int, array<string, mixed>> newest first */
	public function recent( int $limit, int $offset = 0 ): array {
		global $wpdb;
		$table = Tables::audit_log();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	public function total(): int {
		global $wpdb;
		$table = Tables::audit_log();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB
	}
}
