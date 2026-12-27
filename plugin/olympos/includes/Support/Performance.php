<?php
namespace SchoolSportsMeet\Support;

// Pure helper: no WordPress calls, so it is unit-tested with plain PHP.
if ( ! defined( 'ABSPATH' ) && ! defined( 'SSM_UNIT_TEST' ) ) {
	exit;
}

/**
 * Times, distances and heights as officials write them, stored as whole numbers:
 * times in MILLISECONDS, distances and heights in MILLIMETRES, points as they are.
 */
final class Performance {

	/**
	 * @return array{0: int|null, 1: string|null} the stored value (null when empty) and an error message
	 */
	public static function parse( string $text, string $measure ): array {
		$text = trim( str_replace( ',', '.', $text ) );
		if ( '' === $text ) {
			return array( null, null );
		}
		switch ( $measure ) {
			case 'time':
				return self::parse_time( $text );
			case 'distance':
			case 'height':
				return self::parse_length( $text );
			case 'points':
				if ( 1 !== preg_match( '/^\d{1,6}$/', $text ) ) {
					return array( null, 'Enter the points as a whole number.' );
				}
				return array( (int) $text, null );
			default:
				return array( null, 'This event is not measured, so leave the result empty.' );
		}
	}

	/** @return array{0: int|null, 1: string|null} */
	private static function parse_time( string $text ): array {
		$text  = (string) preg_replace( '/\s*s$/i', '', $text );
		$parts = explode( ':', $text );
		if ( count( $parts ) > 3 ) {
			return array( null, 'Enter a time like 11.52 or 1:02.45.' );
		}
		$seconds = array_pop( $parts );
		if ( 1 !== preg_match( '/^\d{1,2}(\.\d{1,3})?$/', $seconds ) ) {
			return array( null, 'Enter a time like 11.52 or 1:02.45.' );
		}
		$minutes = $parts ? array_pop( $parts ) : '0';
		$hours   = $parts ? array_pop( $parts ) : '0';
		if ( 1 !== preg_match( '/^\d{1,2}$/', $minutes ) || 1 !== preg_match( '/^\d{1,2}$/', $hours ) ) {
			return array( null, 'Enter a time like 11.52 or 1:02.45.' );
		}
		$has_larger = '0' !== $minutes || '0' !== $hours || count( explode( ':', $text ) ) > 1;
		if ( ( $has_larger && (float) $seconds >= 60 ) || ( count( explode( ':', $text ) ) > 2 && (int) $minutes >= 60 ) ) {
			return array( null, 'Seconds and minutes must be below 60.' );
		}
		$ms = (int) round( ( ( (int) $hours * 60 + (int) $minutes ) * 60 + (float) $seconds ) * 1000 );
		if ( $ms <= 0 ) {
			return array( null, 'A time must be more than zero.' );
		}
		return array( $ms, null );
	}

	/** @return array{0: int|null, 1: string|null} metres as typed, kept as millimetres */
	private static function parse_length( string $text ): array {
		$text = (string) preg_replace( '/\s*m$/i', '', $text );
		if ( 1 !== preg_match( '/^\d{1,3}(\.\d{1,3})?$/', $text ) ) {
			return array( null, 'Enter metres like 5.43 or 1.85.' );
		}
		$mm = (int) round( (float) $text * 1000 );
		if ( $mm <= 0 ) {
			return array( null, 'A distance or height must be more than zero.' );
		}
		return array( $mm, null );
	}

	/** Show a stored value the way officials write it. */
	public static function format( int $value, string $measure ): string {
		switch ( $measure ) {
			case 'time':
				$hours   = intdiv( $value, 3600000 );
				$minutes = intdiv( $value % 3600000, 60000 );
				$rest    = $value % 60000;
				$seconds = rtrim( rtrim( sprintf( '%.3f', $rest / 1000 ), '0' ), '.' );
				if ( false === strpos( $seconds, '.' ) ) {
					$seconds .= '.00';
				} elseif ( 1 === strlen( substr( $seconds, strpos( $seconds, '.' ) + 1 ) ) ) {
					$seconds .= '0';
				}
				if ( $hours > 0 ) {
					return sprintf( '%d:%02d:%s', $hours, $minutes, strlen( $seconds ) < 5 ? '0' . $seconds : $seconds );
				}
				if ( $minutes > 0 ) {
					return sprintf( '%d:%s', $minutes, strlen( $seconds ) < 5 ? '0' . $seconds : $seconds );
				}
				return $seconds;
			case 'distance':
			case 'height':
				$metres = rtrim( rtrim( sprintf( '%.3f', $value / 1000 ), '0' ), '.' );
				if ( false === strpos( $metres, '.' ) ) {
					$metres .= '.00';
				} elseif ( 1 === strlen( substr( $metres, strpos( $metres, '.' ) + 1 ) ) ) {
					$metres .= '0';
				}
				return $metres . ' m';
			default:
				return (string) $value;
		}
	}
}
