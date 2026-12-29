<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

final class AwardRepository extends BaseRepository {

	protected function table(): string {
		return Tables::house_awards();
	}

	public function for_edition( int $edition_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE edition_id = %d ORDER BY id', $this->table(), $edition_id ), ARRAY_A );
	}

	/** @return array<int, int> house id => hundredths */
	public function totals( int $edition_id ): array {
		$out = array();
		foreach ( $this->for_edition( $edition_id ) as $a ) {
			$out[ (int) $a['house_id'] ] = ( $out[ (int) $a['house_id'] ] ?? 0 ) + (int) $a['points'];
		}
		return $out;
	}

	public function add( array $row ): bool {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true ); // A repeated champion award is refused by the unique key.
		$id    = $this->insert( $row );
		$wpdb->suppress_errors( $quiet );
		return $id > 0;
	}
}
