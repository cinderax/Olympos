<?php
namespace SchoolSportsMeet\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Times are stored in UTC ('Y-m-d H:i:s') and converted using the edition's timezone for
 * display and for form input.
 */
final class Time {

	public static function now_utc(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	public static function is_valid_timezone( string $timezone ): bool {
		return in_array( $timezone, timezone_identifiers_list(), true );
	}

	/** Convert a value typed in the edition's timezone to a UTC string; null if empty or invalid. */
	public static function local_to_utc( string $local, string $timezone ): ?string {
		$local = trim( $local );
		if ( '' === $local ) {
			return null;
		}
		try {
			$zone = new \DateTimeZone( $timezone );
		} catch ( \Exception $e ) {
			return null;
		}
		foreach ( array( 'Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i', 'd/m/Y H:i', 'd/m/Y H:i:s' ) as $format ) {
			$date = \DateTimeImmutable::createFromFormat( '!' . $format, $local, $zone );
			if ( ! $date instanceof \DateTimeImmutable ) {
				continue;
			}
			$errors = \DateTimeImmutable::getLastErrors();
			if ( is_array( $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) {
				continue; // Rejects things like 31 February.
			}
			return $date->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		}
		return null;
	}

	/** Value for an <input type="datetime-local"> in the given timezone. */
	public static function utc_to_input( ?string $utc, string $timezone ): string {
		return self::format_utc( $utc, $timezone, 'Y-m-d\TH:i', '' );
	}

	public static function format_utc( ?string $utc, string $timezone, string $format = 'j M Y, g:i A', string $empty = '—' ): string {
		if ( null === $utc || '' === $utc || '0000-00-00 00:00:00' === $utc ) {
			return $empty;
		}
		try {
			$date = new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) );
			return $date->setTimezone( new \DateTimeZone( $timezone ) )->format( $format );
		} catch ( \Exception $e ) {
			return $empty;
		}
	}
}
