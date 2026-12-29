<?php
namespace SchoolSportsMeet\Support;

defined( 'ABSPATH' ) || exit;

/**
 * How a student's name is shown, following the edition's "student names" setting.
 * Public pages must always go through this, never print display_name directly.
 */
final class NameFormatter {

	/**
	 * full     -> "Amal Kumara Perera"
	 * initials -> "A. K. Perera"   (initials of every name except the last, then the last name)
	 * hidden   -> "Athlete"
	 */
	public static function display( string $name, string $mode ): string {
		$name = trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
		if ( 'hidden' === $mode ) {
			return 'Athlete';
		}
		if ( 'initials' !== $mode ) {
			return $name;
		}
		$parts = explode( ' ', $name );
		if ( count( $parts ) < 2 ) {
			return $name;
		}
		$last     = array_pop( $parts );
		$initials = array_map( fn( $part ) => mb_strtoupper( mb_substr( $part, 0, 1 ) ) . '.', $parts );
		return implode( ' ', $initials ) . ' ' . $last;
	}
}
