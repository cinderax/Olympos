<?php
namespace SchoolSportsMeet\Repository;

defined( 'ABSPATH' ) || exit;

/** Shared find / insert / versioned update / delete. Subclasses add their own queries. */
abstract class BaseRepository {

	abstract protected function table(): string;

	/** @return array<string, mixed>|null */
	public function find( int $id ): ?array {
		global $wpdb;
		$table = $this->table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $row ) ? $row : null;
	}

	/** @param array<string, mixed> $data */
	public function insert( array $data ): int {
		global $wpdb;
		$ok = $wpdb->insert( $this->table(), $data );
		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Succeeds only if row_version still equals what the user loaded (optimistic locking).
	 *
	 * @param array<string, mixed> $data
	 */
	public function update_versioned( int $id, array $data, int $expected_version ): bool {
		global $wpdb;
		$data['row_version'] = $expected_version + 1;
		$rows                = $wpdb->update( $this->table(), $data, array( 'id' => $id, 'row_version' => $expected_version ) );
		return 1 === $rows;
	}

	public function delete( int $id ): bool {
		global $wpdb;
		return 1 === $wpdb->delete( $this->table(), array( 'id' => $id ) );
	}
}
