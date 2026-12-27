<?php
namespace SchoolSportsMeet\Domain\Scoring;

// Pure domain code: no WordPress functions, so it can be unit-tested with plain PHP.
if ( ! defined( 'ABSPATH' ) && ! defined( 'SSM_UNIT_TEST' ) ) {
	exit;
}

/**
 * The scoring rules of one edition, as the engine sees them.
 *
 * All points are whole HUNDREDTHS (5 points = 500) so no floating point error can creep into totals.
 */
final class Ruleset {

	public const TIE_SHARE_FULL = 'share_full';
	public const TIE_SPLIT      = 'split_average';

	public const BASIS_POINTS              = 'points';
	public const BASIS_POINTS_THEN_MEDALS  = 'points_then_medals';
	public const BASIS_MEDALS              = 'medals';
	public const BASIS_MEDALS_THEN_POINTS  = 'medals_then_points';

	public const SCOPE_INDIVIDUAL = 'individual';
	public const SCOPE_RELAY      = 'relay';

	/**
	 * @param string|null                                     $tie_policy  TIE_SHARE_FULL or TIE_SPLIT
	 * @param int|null                                        $entrant_cap most entrants of one house that can score in one event (null = no limit)
	 * @param array<string, array<int, array<int, int>>>      $points      scope => age_group_id (0 = all age groups) => position => hundredths
	 */
	public function __construct(
		public readonly string $tie_policy,
		public readonly ?int $entrant_cap,
		public readonly string $basis,
		private array $points
	) {}

	/** "5" or "2.5" to hundredths. */
	public static function to_hundredths( $points ): int {
		return (int) round( ( (float) $points ) * 100 );
	}

	/**
	 * Points for a place. An age group that has its own column uses ONLY that column; otherwise the
	 * "all age groups" column applies. A place with no entry is worth nothing.
	 */
	public function points_for( string $scope, int $age_group_id, int $position ): int {
		$by_age = $this->points[ $scope ] ?? array();
		if ( $age_group_id > 0 && ! empty( $by_age[ $age_group_id ] ) ) {
			return (int) ( $by_age[ $age_group_id ][ $position ] ?? 0 );
		}
		return (int) ( ( $by_age[0] ?? array() )[ $position ] ?? 0 );
	}
}
