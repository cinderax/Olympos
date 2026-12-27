<?php
namespace SchoolSportsMeet\Domain\Scoring;

if ( ! defined( 'ABSPATH' ) && ! defined( 'SSM_UNIT_TEST' ) ) {
	exit;
}

/** House totals and the championship order. */
final class Standings {

	/**
	 * Add up scored entries from any number of rounds.
	 *
	 * @param ScoredEntry[] $scored
	 * @param int[]         $house_ids houses that must appear even with nothing scored
	 * @return array<int, array{house_id: int, points: int, gold: int, silver: int, bronze: int}>
	 */
	public static function aggregate( array $scored, array $house_ids = array() ): array {
		$totals = array();
		foreach ( $house_ids as $house_id ) {
			$totals[ $house_id ] = array( 'house_id' => $house_id, 'points' => 0, 'gold' => 0, 'silver' => 0, 'bronze' => 0 );
		}
		foreach ( $scored as $entry ) {
			if ( ! $entry->scored ) {
				continue;
			}
			$h = $entry->house_id;
			$totals[ $h ] = $totals[ $h ] ?? array( 'house_id' => $h, 'points' => 0, 'gold' => 0, 'silver' => 0, 'bronze' => 0 );
			$totals[ $h ]['points'] += $entry->points;
			if ( null !== $entry->medal ) {
				++$totals[ $h ][ $entry->medal ];
			}
		}
		return $totals;
	}

	/** Adds bonus points (hundredths) to houses already listed. Medals never change. */
	public static function add_awards( array $totals, array $awards ): array {
		foreach ( $awards as $house_id => $points ) {
			if ( isset( $totals[ $house_id ] ) ) {
				$totals[ $house_id ]['points'] += $points;
			}
		}
		return $totals;
	}

	/** "5" or "2.5" to whole hundredths, or null. No floats. */
	public static function points_from_text( string $text ): ?int {
		if ( 1 !== preg_match( '/^(\d{1,4})(?:\.(\d{1,2}))?$/', trim( $text ), $m ) ) {
			return null;
		}
		return (int) $m[1] * 100 + (int) str_pad( $m[2] ?? '', 2, '0' );
	}

	/**
	 * Order houses by the championship basis. Houses that are level on every criterion share a rank (1, 1, 3).
	 *
	 * @param array<int, array{house_id: int, points: int, gold: int, silver: int, bronze: int}> $totals
	 * @return array<int, array{house_id: int, points: int, gold: int, silver: int, bronze: int, rank: int, tied: bool}>
	 */
	public static function rank( array $totals, string $basis ): array {
		$criteria = static function ( array $row ) use ( $basis ): array {
			switch ( $basis ) {
				case Ruleset::BASIS_MEDALS:
					return array( $row['gold'], $row['silver'], $row['bronze'] );
				case Ruleset::BASIS_MEDALS_THEN_POINTS:
					return array( $row['gold'], $row['silver'], $row['bronze'], $row['points'] );
				case Ruleset::BASIS_POINTS_THEN_MEDALS:
					return array( $row['points'], $row['gold'], $row['silver'], $row['bronze'] );
				default:
					return array( $row['points'] );
			}
		};

		$rows = array_values( $totals );
		usort(
			$rows,
			static function ( array $a, array $b ) use ( $criteria ): int {
				$cmp = $criteria( $b ) <=> $criteria( $a ); // Higher is better.
				return 0 !== $cmp ? $cmp : $a['house_id'] <=> $b['house_id'];
			}
		);

		$ranked = array();
		foreach ( $rows as $i => $row ) {
			$level = $i > 0 && $criteria( $row ) === $criteria( $rows[ $i - 1 ] );
			$rank  = $level ? $ranked[ $i - 1 ]['rank'] : $i + 1;
			$row['rank'] = $rank;
			$row['tied'] = false;
			if ( $level ) {
				$ranked[ $i - 1 ]['tied'] = true;
				$row['tied']              = true;
			}
			$ranked[] = $row;
		}
		return $ranked;
	}
}
