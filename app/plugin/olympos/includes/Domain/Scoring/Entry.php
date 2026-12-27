<?php
namespace SchoolSportsMeet\Domain\Scoring;

if ( ! defined( 'ABSPATH' ) && ! defined( 'SSM_UNIT_TEST' ) ) {
	exit;
}

/** One competitor (an athlete, or a relay team) in one round, as reported by the officials. */
final class Entry {

	/**
	 * @param int|string $key      anything that identifies the row to the caller
	 * @param int|null   $position the finishing place given by the officials; equal places mean a tie
	 * @param string     $outcome  finished, dns, dnf, dq or nr; only "finished" can score
	 */
	public function __construct(
		public readonly int|string $key,
		public readonly int $house_id,
		public readonly ?int $position,
		public readonly string $outcome = 'finished'
	) {}
}
