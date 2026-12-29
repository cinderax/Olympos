<?php
namespace SchoolSportsMeet\Domain\Scoring;

defined( 'ABSPATH' ) || defined( 'SSM_UNIT_TEST' ) || exit;

/** Places for horizontal jumps and throws: best mark, then second best, and so on. */
final class Attempts {

	/**
	 * @param array<int, int[]> $marks competitor => legal marks in millimetres
	 * @return array<int, int> competitor => place; those with no legal mark are left out
	 */
	public static function places( array $marks ): array {
		$marks = array_filter( $marks );
		foreach ( $marks as &$list ) {
			rsort( $list );
		}
		unset( $list );
		$places = array();
		foreach ( $marks as $id => $mine ) {
			$better = 0;
			foreach ( $marks as $other ) {
				$length = max( count( $mine ), count( $other ) );
				$better += array_pad( $other, $length, 0 ) > array_pad( $mine, $length, 0 ) ? 1 : 0;
			}
			$places[ $id ] = $better + 1;
		}
		return $places;
	}
}
