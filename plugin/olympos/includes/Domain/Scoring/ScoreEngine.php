<?php
namespace SchoolSportsMeet\Domain\Scoring;

if ( ! defined( 'ABSPATH' ) && ! defined( 'SSM_UNIT_TEST' ) ) {
	exit;
}

/**
 * Turns the officials' finishing places for one round into points and medals.
 *
 * Rules (all of which are covered by tests/unit):
 *  1. Only entries that FINISHED with a place of 1 or more can score. Everyone else gets nothing and does
 *     not take a place.
 *  2. If the ruleset has an entrant cap per house, only that house's best-placed entrants count. The rest
 *     are IGNORED: they earn nothing and do not take a scoring place, so the next scorer moves up.
 *     (If two entrants of one house are tied across the cap boundary, the one listed first in the input wins.)
 *  3. Equal places are a tie. Places then continue as 1, 1, 3 (never 1, 1, 2).
 *  4. Tie policy "share_full": every tied entry gets the full points of the place.
 *     Tie policy "split_average": tied entries share the points of all the places they occupy, rounded to the
 *     nearest hundredth (so a three-way tie for first on 5, 3, 2 gives 3.33 each).
 *  5. Medals follow the scoring place: 1 gold, 2 silver, 3 bronze. Tied entries all get the medal of the place
 *     they share, and the next place after a tie for first is third.
 */
final class ScoreEngine {

	/**
	 * @param Entry[] $entries
	 * @return ScoredEntry[] scoring entries in place order first, then the ones that did not score
	 */
	public static function score_round( Ruleset $ruleset, string $scope, int $age_group_id, array $entries ): array {
		$unscored = array();
		$placed   = array();

		foreach ( array_values( $entries ) as $index => $entry ) {
			if ( 'finished' !== $entry->outcome || null === $entry->position || $entry->position < 1 ) {
				$unscored[] = new ScoredEntry( $entry->key, $entry->house_id, $entry->position, null, 0, null, false, 'unplaced' );
				continue;
			}
			$placed[] = array( 'entry' => $entry, 'index' => $index );
		}

		usort(
			$placed,
			static fn( array $a, array $b ): int => array( $a['entry']->position, $a['index'] ) <=> array( $b['entry']->position, $b['index'] )
		);

		$cap     = $ruleset->entrant_cap;
		$counts  = array();
		$groups  = array();
		foreach ( $placed as $row ) {
			$house = $row['entry']->house_id;
			$counts[ $house ] = ( $counts[ $house ] ?? 0 ) + 1;
			if ( null !== $cap && $counts[ $house ] > $cap ) {
				$unscored[] = new ScoredEntry( $row['entry']->key, $house, $row['entry']->position, null, 0, null, false, 'cap' );
				continue;
			}
			$groups[ $row['entry']->position ][] = $row['entry'];
		}
		ksort( $groups );

		$scored = array();
		$rank   = 1;
		foreach ( $groups as $group ) {
			$size = count( $group );
			if ( Ruleset::TIE_SPLIT === $ruleset->tie_policy ) {
				$sum = 0;
				for ( $place = $rank; $place < $rank + $size; $place++ ) {
					$sum += $ruleset->points_for( $scope, $age_group_id, $place );
				}
				$each = (int) round( $sum / $size );
			} else {
				$each = $ruleset->points_for( $scope, $age_group_id, $rank );
			}
			$medal = 1 === $rank ? 'gold' : ( 2 === $rank ? 'silver' : ( 3 === $rank ? 'bronze' : null ) );
			foreach ( $group as $entry ) {
				$scored[] = new ScoredEntry( $entry->key, $entry->house_id, $entry->position, $rank, $each, $medal, true, null );
			}
			$rank += $size;
		}

		return array_merge( $scored, $unscored );
	}
}
