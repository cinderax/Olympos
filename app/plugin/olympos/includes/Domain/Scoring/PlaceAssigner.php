<?php
namespace SchoolSportsMeet\Domain\Scoring;

if ( ! defined( 'ABSPATH' ) && ! defined( 'SSM_UNIT_TEST' ) ) {
	exit;
}

/** Works out finishing places from measured performances, when officials record times or distances but not places. */
final class PlaceAssigner {

	/**
	 * Equal performances tie and share a place; the next place is skipped (1, 1, 3).
	 *
	 * @param array<int|string, int> $performances key => value (milliseconds, millimetres or points)
	 * @param bool                   $lowest_wins  true for times, false for distances, heights and points
	 * @return array<int|string, int> key => place
	 */
	public static function from_performances( array $performances, bool $lowest_wins ): array {
		$places = array();
		foreach ( $performances as $key => $value ) {
			$better = 0;
			foreach ( $performances as $other ) {
				if ( $lowest_wins ? $other < $value : $other > $value ) {
					++$better;
				}
			}
			$places[ $key ] = $better + 1;
		}
		return $places;
	}
}
