<?php
namespace SchoolSportsMeet\Domain;

defined( 'ABSPATH' ) || defined( 'SSM_UNIT_TEST' ) || exit;

/** Finds athletes entered in two events whose timetable slots overlap. */
final class Clashes {

	/**
	 * @param array<int, int[]>                                     $athletes athlete => event ids
	 * @param array<int, array{event: int, start: int, end: int}>   $slots
	 * @return array<int, array{athlete: int, a: int, b: int}>
	 */
	public static function find( array $athletes, array $slots ): array {
		$by = array();
		foreach ( $slots as $s ) {
			$by[ $s['event'] ][] = $s;
		}
		$out = array();
		foreach ( $athletes as $id => $events ) {
			$events = array_values( array_unique( $events ) );
			sort( $events );
			foreach ( $events as $i => $a ) {
				foreach ( array_slice( $events, $i + 1 ) as $b ) {
					foreach ( $by[ $a ] ?? array() as $x ) {
						foreach ( $by[ $b ] ?? array() as $y ) {
							if ( $x['start'] < $y['end'] && $y['start'] < $x['end'] ) {
								$out[] = array( 'athlete' => $id, 'a' => $a, 'b' => $b );
								continue 3;
							}
						}
					}
				}
			}
		}
		return $out;
	}
}
