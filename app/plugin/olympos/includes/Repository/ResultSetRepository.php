<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Result sets: one version of the results of one round. */
final class ResultSetRepository extends BaseRepository {

	public const OPEN_STATUSES = array( 'draft', 'submitted', 'returned' );

	protected function table(): string {
		return Tables::result_sets();
	}

	/** @return array<int, array<string, mixed>> newest version first */
	public function for_round( int $round_id ): array {
		global $wpdb;
		$table = $this->table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE round_id = %d ORDER BY version DESC", $round_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/** The unfinished set of a round (draft, submitted or returned), if any. A round has at most one. */
	public function open_for_round( int $round_id ): ?array {
		global $wpdb;
		$table = $this->table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE round_id = %d AND status IN ('draft','submitted','returned') ORDER BY version DESC LIMIT 1", $round_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $row ) ? $row : null;
	}

	/** @return array<string, mixed>|null the approved set that counts right now */
	public function published_for_round( int $round_id ): ?array {
		global $wpdb;
		$table = $this->table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE round_id = %d AND published_flag = 1 LIMIT 1", $round_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $row ) ? $row : null;
	}

	public function max_version( int $round_id ): int {
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(version) FROM {$table} WHERE round_id = %d", $round_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Sets waiting for the meet teacher, oldest first. */
	public function waiting( int $edition_id ): array {
		global $wpdb;
		$sql = "SELECT s.id, s.round_id, ro.name AS round_name, ev.name AS event_name, ev.event_type_id, ev.id AS event_id FROM %i s JOIN %i ro ON ro.id = s.round_id JOIN %i ev ON ev.id = ro.event_id WHERE ev.edition_id = %d AND s.status = 'submitted' ORDER BY s.id";
		return $wpdb->get_results( $wpdb->prepare( $sql, $this->table(), Tables::rounds(), Tables::events(), $edition_id ), ARRAY_A );
	}

	public function count_for_round( int $round_id ): int {
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE round_id = %d", $round_id ) ); // phpcs:ignore WordPress.DB
	}

	/** @return array<int, array<string, mixed>> round_id => newest set */
	public function latest_by_round( int $edition_id ): array {
		global $wpdb;
		$sets   = $this->table();
		$rounds = Tables::rounds();
		$events = Tables::events();
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT s.* FROM {$sets} s INNER JOIN (SELECT round_id, MAX(version) AS mv FROM {$sets} GROUP BY round_id) m ON m.round_id = s.round_id AND m.mv = s.version INNER JOIN {$rounds} r ON r.id = s.round_id INNER JOIN {$events} e ON e.id = r.event_id WHERE e.edition_id = %d", $edition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out    = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['round_id'] ] = $row;
		}
		return $out;
	}

	/** @return array<int, array<string, mixed>> round_id => published set */
	public function published_by_round( int $edition_id ): array {
		global $wpdb;
		$sets   = $this->table();
		$rounds = Tables::rounds();
		$events = Tables::events();
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT s.* FROM {$sets} s INNER JOIN {$rounds} r ON r.id = s.round_id INNER JOIN {$events} e ON e.id = r.event_id WHERE e.edition_id = %d AND s.published_flag = 1", $edition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out    = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['round_id'] ] = $row;
		}
		return $out;
	}

	/**
	 * Change a set's status only if it is currently in one of the allowed statuses (so two people clicking
	 * at once cannot both succeed). Returns false when nothing changed.
	 *
	 * @param string[]             $from
	 * @param array<string, mixed> $fields columns to set (null = NULL)
	 */
	public function transition( int $id, array $from, array $fields ): bool {
		global $wpdb;
		$table = $this->table();
		$sets  = array();
		$args  = array();
		foreach ( $fields as $column => $value ) {
			if ( null === $value ) {
				$sets[] = "{$column} = NULL";
			} else {
				$sets[] = "{$column} = %s";
				$args[] = (string) $value;
			}
		}
		$sets[] = 'row_version = row_version + 1';
		$sets[] = 'updated_at = %s';
		$args[] = Time::now_utc();
		$in     = implode( ',', array_fill( 0, count( $from ), '%s' ) );
		$sql    = "UPDATE {$table} SET " . implode( ', ', $sets ) . " WHERE id = %d AND status IN ({$in})";
		$args[] = $id;
		$args   = array_merge( $args, $from );
		return 1 === $wpdb->query( $wpdb->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Approve a submitted set and publish it, all or nothing: write the score onto every row, retire the previously
	 * published set of the round, and mark this one approved and published.
	 *
	 * @param array<int, array<string, mixed>> $score_rows result id => columns (rank_value, awarded_points, medal, score_note)
	 * @param array<string, mixed>             $fields     reviewed_by, reviewed_at, ruleset_id
	 */
	public function approve_atomic( int $id, int $round_id, array $score_rows, array $fields ): bool {
		global $wpdb;
		$sets    = $this->table();
		$results = Tables::results();
		$now     = Time::now_utc();

		$wpdb->query( 'START TRANSACTION' );
		$ok = false !== $wpdb->query( $wpdb->prepare( "UPDATE {$sets} SET published_flag = NULL, status = 'superseded', row_version = row_version + 1, updated_at = %s WHERE round_id = %d AND published_flag = 1 AND id <> %d", $now, $round_id, $id ) ); // phpcs:ignore WordPress.DB
		foreach ( $score_rows as $result_id => $columns ) {
			if ( ! $ok ) {
				break;
			}
			$ok = false !== $wpdb->update( $results, $columns, array( 'id' => (int) $result_id ) );
		}
		if ( $ok ) {
			$rows = $wpdb->query( $wpdb->prepare( "UPDATE {$sets} SET status = 'approved', published_flag = 1, reviewed_by = %d, reviewed_at = %s, ruleset_id = %d, row_version = row_version + 1, updated_at = %s WHERE id = %d AND status = 'submitted'", (int) $fields['reviewed_by'], (string) $fields['reviewed_at'], (int) $fields['ruleset_id'], $now, $id ) ); // phpcs:ignore WordPress.DB
			$ok   = 1 === $rows;
		}
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( 'COMMIT' );
		return true;
	}

	public function delete_with_rows( int $id ): bool {
		global $wpdb;
		$results = Tables::results();
		$wpdb->query( 'START TRANSACTION' );
		$a = $wpdb->query( $wpdb->prepare( "DELETE FROM {$results} WHERE result_set_id = %d", $id ) ); // phpcs:ignore WordPress.DB
		$b = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $this->table() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
		if ( false === $a || 1 !== $b ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( 'COMMIT' );
		return true;
	}
}
