<?php
namespace SchoolSportsMeet\Domain;

defined( 'ABSPATH' ) || defined( 'SSM_UNIT_TEST' ) || exit;

/** Splits competitors into heats and lanes, spreading each house across heats. Pure PHP. */
final class Draw {

	/**
	 * @param array<int, int> $competitors competitor id => house id
	 * @param callable        $shuffle     takes a list, returns it in random order
	 * @return array<int, array{id: int, house: int, heat: int, lane: int}>
	 */
	public static function heats( array $competitors, int $lanes, callable $shuffle ): array {
		if ( ! $competitors || $lanes < 1 ) {
			return array();
		}
		$houses = array();
		foreach ( $competitors as $id => $house ) {
			$houses[ $house ][] = $id;
		}
		$order = array();
		foreach ( $shuffle( array_keys( $houses ) ) as $house ) {
			foreach ( $shuffle( $houses[ $house ] ) as $id ) {
				$order[] = array( 'id' => $id, 'house' => $house );
			}
		}
		$count = (int) ceil( count( $order ) / $lanes );
		$heats = array();
		foreach ( $order as $i => $c ) {
			$heats[ $i % $count ][] = $c;
		}
		$out = array();
		foreach ( $heats as $h => $list ) {
			foreach ( $shuffle( $list ) as $lane => $c ) {
				$out[] = $c + array( 'heat' => $h + 1, 'lane' => $lane + 1 );
			}
		}
		return $out;
	}
}
