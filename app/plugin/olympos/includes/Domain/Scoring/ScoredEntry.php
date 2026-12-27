<?php
namespace SchoolSportsMeet\Domain\Scoring;

if ( ! defined( 'ABSPATH' ) && ! defined( 'SSM_UNIT_TEST' ) ) {
	exit;
}

/** What the engine decided for one entry. */
final class ScoredEntry {

	/**
	 * @param int|null    $rank    the place that counts for scoring (differs from the reported position when entrants beyond the house cap are ignored)
	 * @param int         $points  hundredths
	 * @param string|null $reason  why it did not score: "unplaced" (did not finish / no place) or "cap" (beyond the per-house limit)
	 */
	public function __construct(
		public readonly int|string $key,
		public readonly int $house_id,
		public readonly ?int $reported_position,
		public readonly ?int $rank,
		public readonly int $points,
		public readonly ?string $medal,
		public readonly bool $scored,
		public readonly ?string $reason
	) {}
}
