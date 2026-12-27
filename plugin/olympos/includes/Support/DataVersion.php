<?php
namespace SchoolSportsMeet\Support;

defined( 'ABSPATH' ) || exit;

/**
 * A counter per edition that goes up whenever anything the PUBLIC can see changes (a result set is approved,
 * the timetable changes...). Public pages (milestone 6) key their cached output on it, so a thousand visitors on
 * event day cost almost nothing and the cache clears itself the moment a result is approved.
 */
final class DataVersion {

	private static function option( int $edition_id ): string {
		return 'ssm_dv_' . $edition_id;
	}

	public static function get( int $edition_id ): int {
		return (int) get_option( self::option( $edition_id ), 1 );
	}

	public static function bump( int $edition_id ): int {
		$next = self::get( $edition_id ) + 1;
		update_option( self::option( $edition_id ), $next, false );
		return $next;
	}
}
