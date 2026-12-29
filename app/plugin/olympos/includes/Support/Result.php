<?php
namespace SchoolSportsMeet\Support;

defined( 'ABSPATH' ) || exit;

/** Return value for service operations: success with data, or failure with messages. */
final class Result {

	/**
	 * @param array<string, mixed> $data
	 * @param string[]             $errors
	 */
	private function __construct(
		public readonly bool $ok,
		public readonly array $data,
		public readonly array $errors
	) {}

	/** @param array<string, mixed> $data */
	public static function success( array $data = array() ): self {
		return new self( true, $data, array() );
	}

	/** @param string|string[] $errors */
	public static function failure( $errors ): self {
		return new self( false, array(), array_map( 'strval', (array) $errors ) );
	}
}
