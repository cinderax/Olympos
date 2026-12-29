<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Domain\Scoring\Champions;
use SchoolSportsMeet\Repository\{LookupRepository, ResultRepository};

defined( 'ABSPATH' ) || exit;

/** Champion categories set by the school in WP Admin, and who currently leads each. */
final class ChampionService {

	/** @return array<int, array{name: string, who: string, types: int[], split: int, method: string, min_first: int}> */
	public static function categories( int $edition_id ): array {
		$saved = get_option( 'ssm_champions_' . $edition_id );
		if ( is_array( $saved ) ) {
			return $saved;
		}
		$types = array( 0 => array(), 1 => array() );
		foreach ( ( new LookupRepository( 'event_types' ) )->for_edition( $edition_id, false ) as $t ) {
			$types[ (int) $t['is_relay'] ][] = (int) $t['id'];
		}
		return array(
			array( 'name' => 'Individual champion', 'who' => 'athlete', 'types' => $types[0], 'split' => 1, 'method' => 'firsts', 'min_first' => 0 ),
			array( 'name' => 'Team champion', 'who' => 'house', 'types' => $types[1], 'split' => 0, 'method' => 'points', 'min_first' => 0 ),
		);
	}

	public function save( int $edition_id, array $input ): string {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return 'Only an administrator can change champion rules.';
		}
		$out = array();
		foreach ( $input as $key => $c ) {
			$name  = sanitize_text_field( (string) ( $c['name'] ?? '' ) );
			$types = array_values( array_filter( array_map( 'absint', (array) ( $c['types'] ?? array() ) ) ) );
			if ( '' === $name || ! $types ) {
				continue;
			}
			$out[ absint( $key ) ] = array( 'name' => $name, 'who' => 'house' === ( $c['who'] ?? '' ) ? 'house' : 'athlete', 'types' => $types, 'split' => empty( $c['split'] ) ? 0 : 1, 'method' => 'points' === ( $c['method'] ?? '' ) ? 'points' : 'firsts', 'min_first' => absint( $c['min_first'] ?? 0 ) );
		}
		update_option( 'ssm_champions_' . $edition_id, $out, false );
		return '';
	}

	/** @return array<string, array> group ('age:division', or 'all') => ranked rows; ids are athletes or houses */
	public static function leaders( int $edition_id, array $category ): array {
		$rows = array();
		foreach ( ( new ResultRepository() )->approved_for_champions( $edition_id ) as $r ) {
			$id = (int) ( 'house' === $category['who'] ? $r['house_id'] : $r['participant_id'] );
			if ( $id && in_array( (int) $r['event_type_id'], $category['types'], true ) ) {
				$rows[] = array( 'group' => $category['split'] ? $r['age_group_id'] . ':' . $r['division_id'] : 'all', 'id' => $id, 'medal' => $r['medal'], 'points' => (int) $r['points'] );
			}
		}
		return Champions::rank( $rows, $category['method'], (int) $category['min_first'] );
	}
}
