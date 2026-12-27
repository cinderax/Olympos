<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

final class AttemptRepository {

	/** @return array<int, string[]> competitor id => attempts as typed */
	public function for_set( int $set_id ): array {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT competitor_id, marks FROM %i WHERE set_id = %d', Tables::attempts(), $set_id ), ARRAY_A ) as $r ) {
			$out[ (int) $r['competitor_id'] ] = explode( '|', $r['marks'] );
		}
		return $out;
	}

	public function save( int $set_id, int $competitor_id, array $marks ): void {
		global $wpdb;
		$wpdb->replace( Tables::attempts(), array( 'set_id' => $set_id, 'competitor_id' => $competitor_id, 'marks' => mb_substr( implode( '|', $marks ), 0, 190 ) ) );
	}
}
