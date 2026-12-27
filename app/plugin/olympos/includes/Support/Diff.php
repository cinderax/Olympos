<?php
namespace SchoolSportsMeet\Support;

defined( 'ABSPATH' ) || exit;

final class Diff {

	/**
	 * Which of the given fields differ between the stored row and the new data.
	 *
	 * @param array<string, mixed> $existing
	 * @param array<string, mixed> $data
	 * @param string[]             $fields
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} old values, new values
	 */
	public static function changed( array $existing, array $data, array $fields ): array {
		$old = array();
		$new = array();
		foreach ( $fields as $field ) {
			if ( (string) ( $existing[ $field ] ?? '' ) !== (string) ( $data[ $field ] ?? '' ) ) {
				$old[ $field ] = $existing[ $field ] ?? null;
				$new[ $field ] = $data[ $field ] ?? null;
			}
		}
		return array( $old, $new );
	}
}
