<?php
namespace SchoolSportsMeet\Domain\Scoring;

defined( 'ABSPATH' ) || defined( 'SSM_UNIT_TEST' ) || exit;

/** High jump order: highest height cleared, then fewest failures at it, then fewest failures up to it. */
final class HighJump {

	public const MARKS = array( '', 'o', 'xo', 'xxo', 'x', 'xx', 'xxx', '-', 'x-', 'xx-' );

	/**
	 * @param array<int, array<int, string>> $cards competitor => height in mm => mark
	 * @return array<int, array{best: int, place: int}> only those who cleared something
	 */
	public static function rank( array $cards ): array {
		$keys = array();
		foreach ( $cards as $id => $card ) {
			$cleared = array_keys( array_filter( $card, fn( $m ) => str_ends_with( $m, 'o' ) ) );
			if ( ! $cleared ) {
				continue;
			}
			$best  = max( $cleared );
			$total = 0;
			foreach ( $card as $height => $mark ) {
				$total += $height <= $best ? substr_count( $mark, 'x' ) : 0;
			}
			$keys[ $id ] = array( -$best, substr_count( $card[ $best ], 'x' ), $total );
		}
		$out = array();
		foreach ( $keys as $id => $mine ) {
			$out[ $id ] = array( 'best' => -$mine[0], 'place' => 1 + count( array_filter( $keys, fn( $k ) => $k < $mine ) ) );
		}
		return $out;
	}
}
