<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Domain\Clashes;
use SchoolSportsMeet\Repository\{EntryRepository, ScheduleRepository};

defined( 'ABSPATH' ) || exit;

/** Athletes booked in two places at once, from entries, teams and the timetable. */
final class ClashService {

	/** A slot with no end time is treated as this long. */
	private const DEFAULT_SECONDS = 1800;

	/** @return array<int, array{athlete: int, a: string, b: string}> $house_id 0 means every house */
	public static function for_edition( int $edition_id, int $house_id = 0 ): array {
		$slots = array();
		$names = array();
		foreach ( ( new ScheduleRepository() )->for_edition_detailed( $edition_id ) as $s ) {
			if ( in_array( $s['status'], array( 'cancelled', 'postponed' ), true ) ) {
				continue;
			}
			$start   = (int) strtotime( $s['starts_at'] . ' UTC' );
			$slots[] = array( 'event' => (int) $s['event_id'], 'start' => $start, 'end' => $s['ends_at'] ? (int) strtotime( $s['ends_at'] . ' UTC' ) : $start + self::DEFAULT_SECONDS );
			$names[ (int) $s['event_id'] ] = $s['event_name'];
		}
		$athletes = ( new EntryRepository() )->events_by_athlete( $edition_id, $house_id );
		return array_map( fn( $c ) => array( 'athlete' => $c['athlete'], 'a' => $names[ $c['a'] ], 'b' => $names[ $c['b'] ] ), Clashes::find( $athletes, $slots ) );
	}
}
