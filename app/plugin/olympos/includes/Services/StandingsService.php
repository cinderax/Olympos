<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Domain\Scoring\Standings;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\ScoringRepository;

defined( 'ABSPATH' ) || exit;

/** House standings and the medal table, from APPROVED results only. */
final class StandingsService {

	public function __construct(
		private ResultRepository $results,
		private HouseRepository $houses,
		private EditionRepository $editions,
		private ScoringRepository $rulesets
	) {}

	/**
	 * @return array{basis: string, standings: array<int, array<string, mixed>>, medals: array<int, array<string, mixed>>}
	 */
	public function for_edition( int $edition_id ): array {
		$edition = $this->editions->find( $edition_id );
		$ruleset = ! empty( $edition['scoring_ruleset_id'] ) ? $this->rulesets->find( (int) $edition['scoring_ruleset_id'] ) : null;
		$basis   = (string) ( $ruleset['basis'] ?? 'points' );

		$names   = array();
		$colour  = array();
		$codes   = array();
		$emblems = array();
		$totals  = $this->results->totals_for_edition( $edition_id );
		foreach ( $this->houses->for_edition( $edition_id ) as $house ) {
			$id             = (int) $house['id'];
			$names[ $id ]   = (string) $house['name'];
			$colour[ $id ]  = (string) $house['colour'];
			$codes[ $id ]   = (string) $house['short_code'];
			$emblems[ $id ] = (int) ( $house['emblem_id'] ?? 0 );
			if ( (int) $house['is_active'] && ! isset( $totals[ $id ] ) ) {
				$totals[ $id ] = array( 'house_id' => $id, 'points' => 0, 'gold' => 0, 'silver' => 0, 'bronze' => 0 );
			}
		}

		$totals = Standings::add_awards( $totals, ( new \SchoolSportsMeet\Repository\AwardRepository() )->totals( $edition_id ) );

		$decorate = static function ( array $rows ) use ( $names, $colour, $codes, $emblems ): array {
			foreach ( $rows as &$row ) {
				$hid               = (int) $row['house_id'];
				$row['name']       = $names[ $hid ] ?? 'House ' . $hid;
				$row['colour']     = $colour[ $hid ] ?? '#888888';
				$row['short_code'] = $codes[ $hid ] ?? '';
				$row['emblem_id']  = $emblems[ $hid ] ?? 0;
			}
			unset( $row );
			return $rows;
		};

		return array(
			'basis'     => $basis,
			'standings' => $decorate( Standings::rank( $totals, $basis ) ),
			'medals'    => $decorate( Standings::rank( $totals, 'medals' ) ),
		);
	}
}
