<?php
namespace SchoolSportsMeet\Domain\Scoring;

defined( 'ABSPATH' ) || defined( 'SSM_UNIT_TEST' ) || exit;

/** Ranks athletes in each group by golds, then silvers, then bronzes. Equal tallies share a rank. */
final class Champions {

	/**
	 * @param array<int, array{group: string, id: int, medal: string}> $medals
	 * @return array<string, array<int, array{id: int, gold: int, silver: int, bronze: int, rank: int}>>
	 */
	public static function rank( array $medals ): array {
		$tally = array();
		foreach ( $medals as $m ) {
			if ( ! in_array( $m['medal'], array( 'gold', 'silver', 'bronze' ), true ) ) {
				continue;
			}
			$tally[ $m['group'] ][ $m['id'] ] ??= array( 'id' => $m['id'], 'gold' => 0, 'silver' => 0, 'bronze' => 0 );
			++$tally[ $m['group'] ][ $m['id'] ][ $m['medal'] ];
		}
		$out = array();
		foreach ( $tally as $group => $rows ) {
			$key = fn( $r ) => array( $r['gold'], $r['silver'], $r['bronze'] );
			usort( $rows, fn( $a, $b ) => ( $key( $b ) <=> $key( $a ) ) ?: ( $a['id'] <=> $b['id'] ) );
			foreach ( $rows as $i => $r ) {
				$rows[ $i ]['rank'] = $i && $key( $r ) === $key( $rows[ $i - 1 ] ) ? $rows[ $i - 1 ]['rank'] : $i + 1;
			}
			$out[ $group ] = $rows;
		}
		return $out;
	}
}
