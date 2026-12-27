<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

final class StartListRepository {

	public function for_round( int $round_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE round_id = %d ORDER BY heat, lane', Tables::start_list(), $round_id ), ARRAY_A );
	}

	/** @param array<int, array{round: int, heat: int, lane: int}> $rows keyed by start list id */
	public function move( array $rows ): bool {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$ok = true;
		foreach ( $rows as $id => $r ) {
			$ok = $ok && false !== $wpdb->update( Tables::start_list(), array( 'round_id' => $r['round'], 'heat' => $r['heat'], 'lane' => $r['lane'] ), array( 'id' => $id ) );
		}
		$wpdb->query( $ok ? 'COMMIT' : 'ROLLBACK' );
		return $ok;
	}

	/** @param array<int, array{id: int, house: int, heat: int, lane: int}> $rows */
	public function replace( int $round_id, array $rows ): bool {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$ok = false !== $wpdb->delete( Tables::start_list(), array( 'round_id' => $round_id ) );
		foreach ( $rows as $r ) {
			$ok = $ok && $wpdb->insert( Tables::start_list(), array( 'round_id' => $round_id, 'competitor_id' => $r['id'], 'house_id' => $r['house'], 'heat' => $r['heat'], 'lane' => $r['lane'] ) );
		}
		$wpdb->query( $ok ? 'COMMIT' : 'ROLLBACK' );
		return $ok;
	}
}
