<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Scoring rulesets (this table) and their points rows. */
final class ScoringRepository extends BaseRepository {

	protected function table(): string {
		return Tables::scoring_rulesets();
	}

	/** @return array<int, array<string, mixed>> */
	public function for_edition( int $edition_id ): array {
		global $wpdb;
		$table = $this->table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE edition_id = %d ORDER BY version ASC, id ASC", $edition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	public function max_version( int $edition_id ): int {
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(version) FROM {$table} WHERE edition_id = %d", $edition_id ) ); // phpcs:ignore WordPress.DB
	}

	/** @return array<int, array<string, mixed>> scope, age_group_id, position, points (decimal string) */
	public function points_for( int $ruleset_id ): array {
		global $wpdb;
		$points = Tables::scoring_points();
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT scope, age_group_id, position, points FROM {$points} WHERE ruleset_id = %d ORDER BY scope, age_group_id, position", $ruleset_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Replace the whole points table of a ruleset, all or nothing.
	 *
	 * @param array<int, array{scope: string, age_group_id: int, position: int, points: string}> $rows
	 */
	public function replace_points( int $ruleset_id, array $rows ): bool {
		global $wpdb;
		$points = Tables::scoring_points();
		$wpdb->query( 'START TRANSACTION' );
		$ok = false !== $wpdb->query( $wpdb->prepare( "DELETE FROM {$points} WHERE ruleset_id = %d", $ruleset_id ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $row ) {
			if ( ! $ok ) {
				break;
			}
			$ok = false !== $wpdb->insert(
				$points,
				array(
					'ruleset_id'   => $ruleset_id,
					'scope'        => $row['scope'],
					'age_group_id' => (int) $row['age_group_id'],
					'position'     => (int) $row['position'],
					'points'       => $row['points'],
				)
			);
		}
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( 'COMMIT' );
		return true;
	}

	/** How many rulesets give this age group its own points column. */
	public function count_using_age_group( int $age_group_id ): int {
		global $wpdb;
		$points = Tables::scoring_points();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT ruleset_id) FROM {$points} WHERE age_group_id = %d", $age_group_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Lock a ruleset so its rules can never change under results that were scored with it. */
	public function lock( int $id ): bool {
		global $wpdb;
		$table = $this->table();
		return false !== $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET locked_at = %s WHERE id = %d AND locked_at IS NULL", Time::now_utc(), $id ) ); // phpcs:ignore WordPress.DB
	}

	public function delete_with_points( int $id ): bool {
		global $wpdb;
		$points = Tables::scoring_points();
		$wpdb->query( 'START TRANSACTION' );
		$a = $wpdb->query( $wpdb->prepare( "DELETE FROM {$points} WHERE ruleset_id = %d", $id ) ); // phpcs:ignore WordPress.DB
		$b = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $this->table() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
		if ( false === $a || 1 !== $b ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( 'COMMIT' );
		return true;
	}
}
