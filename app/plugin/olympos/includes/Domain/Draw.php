<?php
namespace SchoolSportsMeet\Domain;

defined( 'ABSPATH' ) || defined( 'SSM_UNIT_TEST' ) || exit;

/** Splits competitors into heats and lanes, spreading each house across heats. Pure PHP. */
final class Draw {

	/**
	 * Top $per_heat places from each heat, then the $fastest best of the rest. Ties at a cut all go through.
	 *
	 * @param array<int, array<int, array{id: int, house: int, place: ?int, value: ?int}>> $heats finishers only
	 * @return array<int, int> competitor id => house id
	 */
	public static function qualifiers( array $heats, int $per_heat, int $fastest, bool $lower_wins ): array {
		$through = array();
		$rest    = array();
		foreach ( $heats as $heat ) {
			foreach ( $heat as $r ) {
				if ( null !== $r['place'] && $r['place'] <= $per_heat ) {
					$through[ $r['id'] ] = $r['house'];
				} elseif ( null !== $r['value'] ) {
					$rest[] = $r;
				}
			}
		}
		usort( $rest, fn( $a, $b ) => $lower_wins ? $a['value'] <=> $b['value'] : $b['value'] <=> $a['value'] );
		if ( $fastest > 0 && $rest ) {
			$cut = $rest[ min( $fastest, count( $rest ) ) - 1 ]['value'];
			foreach ( $rest as $r ) {
				if ( $lower_wins ? $r['value'] <= $cut : $r['value'] >= $cut ) {
					$through[ $r['id'] ] = $r['house'];
				}
			}
		}
		return $through;
	}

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
