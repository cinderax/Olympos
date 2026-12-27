<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** SQL for edition announcements. No business rules here: see AnnouncementService. */
final class AnnouncementRepository extends BaseRepository {

	protected function table(): string {
		return Tables::announcements();
	}

	/** @return array<int, array<string, mixed>> newest first for admin listing */
	public function for_edition( int $edition_id ): array {
		global $wpdb;
		$table = $this->table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE edition_id = %d ORDER BY COALESCE(publish_at, created_at) DESC, id DESC",
				$edition_id
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Published and currently active announcements for public display.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function published_for_edition( int $edition_id, string $now_utc ): array {
		global $wpdb;
		$table = $this->table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE edition_id = %d
					AND status = 'published'
					AND (publish_at IS NULL OR publish_at <= %s)
					AND (expires_at IS NULL OR expires_at > %s)
				ORDER BY is_pinned DESC,
					(CASE priority WHEN 'urgent' THEN 0 WHEN 'important' THEN 1 ELSE 2 END) ASC,
					COALESCE(publish_at, created_at) DESC,
					id DESC",
				$edition_id,
				$now_utc,
				$now_utc
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}
}
