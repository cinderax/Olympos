<?php
namespace SchoolSportsMeet\Domain\Scoring;

defined( 'ABSPATH' ) || defined( 'SSM_UNIT_TEST' ) || exit;

/** Ranks athletes in each group by golds, then silvers, then bronzes. Equal tallies share a rank. */
final class Champions {

	/**
	 * @param array<int, array{group: string, id: int, medal: ?string, points?: int}> $results
	 * @param string $method    'firsts' or 'points' (then firsts, seconds, thirds)
	 * @param int    $min_first firsts needed to qualify
	 * @return array<string, array<int, array{id: int, gold: int, silver: int, bronze: int, points: int, rank: int}>>
	 */
	public static function rank( array $results, string $method = 'firsts', int $min_first = 0 ): array {
		$tally = array();
		foreach ( $results as $m ) {
			$medal = in_array( $m['medal'], array( 'gold', 'silver', 'bronze' ), true ) ? $m['medal'] : null;
			if ( ! $medal && ( 'points' !== $method || empty( $m['points'] ) ) ) {
				continue;
			}
			$tally[ $m['group'] ][ $m['id'] ] ??= array( 'id' => $m['id'], 'gold' => 0, 'silver' => 0, 'bronze' => 0, 'points' => 0 );
			$tally[ $m['group'] ][ $m['id'] ]['points'] += $m['points'] ?? 0;
			if ( $medal ) {
				++$tally[ $m['group'] ][ $m['id'] ][ $medal ];
			}
		}
		$key = fn( $r ) => 'points' === $method ? array( $r['points'], $r['gold'], $r['silver'], $r['bronze'] ) : array( $r['gold'], $r['silver'], $r['bronze'] );
		$out = array();
		foreach ( $tally as $group => $rows ) {
			$rows = array_values( array_filter( $rows, fn( $r ) => $r['gold'] >= $min_first ) );
			if ( ! $rows ) {
				continue;
			}
			usort( $rows, fn( $a, $b ) => ( $key( $b ) <=> $key( $a ) ) ?: ( $a['id'] <=> $b['id'] ) );
			foreach ( $rows as $i => $r ) {
				$rows[ $i ]['rank'] = $i && $key( $r ) === $key( $rows[ $i - 1 ] ) ? $rows[ $i - 1 ]['rank'] : $i + 1;
			}
			$out[ $group ] = $rows;
		}
		return $out;
	}
}
