<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** SQL for editions. No business rules here: see EditionService. */
final class EditionRepository {

	/** @return array<string, mixed>|null */
	public function find( int $id ): ?array {
		global $wpdb;
		$table = Tables::editions();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $row ) ? $row : null;
	}

	/** @return array<string, mixed>|null */
	public function find_by_slug( string $slug ): ?array {
		global $wpdb;
		$table = Tables::editions();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s LIMIT 1", $slug ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $row ) ? $row : null;
	}

	/** @return array<string, mixed>|null */
	public function find_by_year( int $year ): ?array {
		global $wpdb;
		$table = Tables::editions();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE edition_year = %d ORDER BY is_current DESC, id DESC LIMIT 1", $year ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $row ) ? $row : null;
	}

	/** @return array<int, array<string, mixed>> newest first */
	public function all(): array {
		global $wpdb;
		$table = Tables::editions();
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY edition_year DESC, id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/** @return array<string, mixed>|null */
	public function current(): ?array {
		global $wpdb;
		$table = Tables::editions();
		$row   = $wpdb->get_row( "SELECT * FROM {$table} WHERE is_current = 1 LIMIT 1", ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $row ) ? $row : null;
	}

	public function slug_exists( string $slug ): bool {
		global $wpdb;
		$table = Tables::editions();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s LIMIT 1", $slug ) ); // phpcs:ignore WordPress.DB
	}

	/** @param array<string, mixed> $data */
	public function insert( array $data ): int {
		global $wpdb;
		$ok = $wpdb->insert( Tables::editions(), $data );
		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Optimistic-locking update: succeeds only if row_version still equals what the user loaded.
	 *
	 * @param array<string, mixed> $data
	 */
	public function update_versioned( int $id, array $data, int $expected_version ): bool {
		global $wpdb;
		$data['row_version'] = $expected_version + 1;
		$rows                = $wpdb->update( Tables::editions(), $data, array( 'id' => $id, 'row_version' => $expected_version ) );
		return 1 === $rows;
	}

	public function update_status( int $id, string $status ): bool {
		global $wpdb;
		$table = Tables::editions();
		$rows  = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %s, row_version = row_version + 1, updated_at = %s WHERE id = %d", $status, Time::now_utc(), $id ) ); // phpcs:ignore WordPress.DB
		return 1 === $rows;
	}

	/** Make one edition the current public edition. The unique key on is_current guarantees only one. */
	public function set_current( int $id ): bool {
		global $wpdb;
		$table = Tables::editions();
		$wpdb->query( 'START TRANSACTION' );
		$cleared = $wpdb->query( "UPDATE {$table} SET is_current = NULL WHERE is_current = 1" ); // phpcs:ignore WordPress.DB
		$set     = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET is_current = 1 WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
		if ( false === $cleared || 1 !== $set ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( 'COMMIT' );
		return true;
	}

	/** Choose which scoring ruleset applies to an edition (null = none). */
	public function set_scoring_ruleset( int $edition_id, ?int $ruleset_id ): bool {
		global $wpdb;
		return false !== $wpdb->update( Tables::editions(), array( 'scoring_ruleset_id' => $ruleset_id ), array( 'id' => $edition_id ) );
	}

	public function clear_current_for( int $id ): void {
		global $wpdb;
		$table = Tables::editions();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET is_current = NULL WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
	}
}
