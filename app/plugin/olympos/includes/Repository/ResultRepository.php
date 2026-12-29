<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** The rows of result sets, and the read queries that standings are built from. */
final class ResultRepository extends BaseRepository {

	protected function table(): string {
		return Tables::results();
	}

	/** @return array<int, array<string, mixed>> placed rows first, in place order */
	public function for_set( int $set_id ): array {
		global $wpdb;
		$table = $this->table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE result_set_id = %d ORDER BY (position IS NULL), position ASC, sort_order ASC, id ASC", $set_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Replace every row of a set, all or nothing.
	 *
	 * @param array<int, array<string, mixed>> $rows
	 */
	public function replace_rows( int $set_id, array $rows ): bool {
		global $wpdb;
		$table = $this->table();
		$wpdb->query( 'START TRANSACTION' );
		$ok = false !== $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE result_set_id = %d", $set_id ) ); // phpcs:ignore WordPress.DB
		foreach ( array_values( $rows ) as $i => $row ) {
			if ( ! $ok ) {
				break;
			}
			$row['result_set_id'] = $set_id;
			$row['sort_order']    = $i + 1;
			$ok                   = false !== $wpdb->insert( $table, $row );
		}
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( 'COMMIT' );
		return true;
	}

	/** Copy the entered facts (not the scoring) of one set into another, for corrections. */
	public function copy_rows( int $from_set, int $to_set ): bool {
		$copy = array();
		foreach ( $this->for_set( $from_set ) as $row ) {
			$copy[] = array(
				'participant_id'    => $row['participant_id'],
				'team_id'           => $row['team_id'],
				'house_id'          => $row['house_id'],
				'position'          => $row['position'],
				'outcome'           => $row['outcome'],
				'performance_value' => $row['performance_value'],
			);
		}
		return $this->replace_rows( $to_set, $copy );
	}

	private function count_where( string $column, int $id ): int {
		global $wpdb;
		$table = $this->table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$column} = %d", $id ) ); // phpcs:ignore WordPress.DB
	}

	public function count_for_participant( int $id ): int {
		return $this->count_where( 'participant_id', $id );
	}

	public function count_for_team( int $id ): int {
		return $this->count_where( 'team_id', $id );
	}

	public function count_for_house( int $id ): int {
		return $this->count_where( 'house_id', $id );
	}

	public function count_for_event( int $event_id ): int {
		global $wpdb;
		$results = $this->table();
		$sets    = Tables::result_sets();
		$rounds  = Tables::rounds();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$results} r INNER JOIN {$sets} s ON s.id = r.result_set_id INNER JOIN {$rounds} ro ON ro.id = s.round_id WHERE ro.event_id = %d", $event_id ) ); // phpcs:ignore WordPress.DB
	}

	public function count_for_event_type( int $event_type_id ): int {
		global $wpdb;
		$results = $this->table();
		$sets    = Tables::result_sets();
		$rounds  = Tables::rounds();
		$events  = Tables::events();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$results} r INNER JOIN {$sets} s ON s.id = r.result_set_id INNER JOIN {$rounds} ro ON ro.id = s.round_id INNER JOIN {$events} e ON e.id = ro.event_id WHERE e.event_type_id = %d", $event_type_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Points and medals per house from PUBLISHED result sets of scoring rounds only.
	 *
	 * @return array<int, array{house_id: int, points: int, gold: int, silver: int, bronze: int}> points in hundredths
	 */
	public function totals_for_edition( int $edition_id ): array {
		global $wpdb;
		$results = $this->table();
		$sets    = Tables::result_sets();
		$rounds  = Tables::rounds();
		$events  = Tables::events();
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT r.house_id, ROUND(SUM(COALESCE(r.awarded_points, 0)) * 100) AS points, SUM(CASE WHEN r.medal = 'gold' THEN 1 ELSE 0 END) AS gold, SUM(CASE WHEN r.medal = 'silver' THEN 1 ELSE 0 END) AS silver, SUM(CASE WHEN r.medal = 'bronze' THEN 1 ELSE 0 END) AS bronze FROM {$results} r INNER JOIN {$sets} s ON s.id = r.result_set_id AND s.published_flag = 1 INNER JOIN {$rounds} ro ON ro.id = s.round_id AND ro.counts_for_scoring = 1 INNER JOIN {$events} e ON e.id = ro.event_id WHERE e.edition_id = %d GROUP BY r.house_id", $edition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out     = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['house_id'] ] = array(
				'house_id' => (int) $row['house_id'],
				'points'   => (int) $row['points'],
				'gold'     => (int) $row['gold'],
				'silver'   => (int) $row['silver'],
				'bronze'   => (int) $row['bronze'],
			);
		}
		return $out;
	}

	/**
	 * Every row of every published result set, with event, round and competitor names, for the results recap.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function published_detailed( int $edition_id ): array {
		global $wpdb;
		$results = $this->table();
		$sets    = Tables::result_sets();
		$rounds  = Tables::rounds();
		$events  = Tables::events();
		$types   = Tables::lookup( 'event_types' );
		$ages    = Tables::lookup( 'age_groups' );
		$divs    = Tables::lookup( 'divisions' );
		$houses  = Tables::houses();
		$people  = Tables::participants();
		$teams   = Tables::teams();
		$sql     = "SELECT r.*, s.round_id AS round_id, s.reviewed_at AS approved_at,
				ro.name AS round_name, ro.sequence AS round_sequence, ro.counts_for_scoring AS counts_for_scoring,
				e.id AS event_id, e.code AS event_code, e.name AS event_name,
				e.event_type_id AS event_type_id, e.age_group_id AS age_group_id, e.division_id AS division_id,
				et.name AS event_type_name, et.measure AS event_measure,
				ag.name AS age_group_name, dv.name AS division_name,
				h.name AS house_name, h.short_code AS house_code, h.colour AS house_colour,
				p.display_name AS athlete_name, t.name AS team_name
			FROM {$results} r
			INNER JOIN {$sets} s ON s.id = r.result_set_id AND s.published_flag = 1
			INNER JOIN {$rounds} ro ON ro.id = s.round_id
			INNER JOIN {$events} e ON e.id = ro.event_id
			LEFT JOIN {$types} et ON et.id = e.event_type_id
			LEFT JOIN {$ages} ag ON ag.id = e.age_group_id
			LEFT JOIN {$divs} dv ON dv.id = e.division_id
			LEFT JOIN {$houses} h ON h.id = r.house_id
			LEFT JOIN {$people} p ON p.id = r.participant_id
			LEFT JOIN {$teams} t ON t.id = r.team_id
			WHERE e.edition_id = %d
			ORDER BY e.sort_order ASC, e.code ASC, ro.sequence ASC, (r.position IS NULL), r.position ASC, r.sort_order ASC";
		$rows    = $wpdb->get_results( $wpdb->prepare( $sql, $edition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/** Every approved, scoring result row with its event's type and group. Points in hundredths. */
	public function approved_for_champions( int $edition_id ): array {
		global $wpdb;
		$t   = '\\SchoolSportsMeet\\Database\\Tables';
		$sql = 'SELECT ev.event_type_id, ev.age_group_id, ev.division_id, r.participant_id, r.team_id, r.house_id, r.medal, ROUND(COALESCE(r.awarded_points, 0) * 100) AS points FROM %i r JOIN %i s ON s.id = r.result_set_id JOIN %i ro ON ro.id = s.round_id JOIN %i ev ON ev.id = ro.event_id WHERE ev.edition_id = %d AND s.published_flag = 1 AND ro.counts_for_scoring = 1';
		return $wpdb->get_results( $wpdb->prepare( $sql, $t::results(), $t::result_sets(), $t::rounds(), $t::events(), $edition_id ), ARRAY_A );
	}
}
