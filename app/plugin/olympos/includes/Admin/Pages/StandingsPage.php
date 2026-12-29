<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\ResultSetRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Services\ResultService;
use SchoolSportsMeet\Services\RulesetService;
use SchoolSportsMeet\Services\StandingsService;
use SchoolSportsMeet\Support\NameFormatter;
use SchoolSportsMeet\Support\Performance;

defined( 'ABSPATH' ) || exit;

/** House standings, the medal table and the approved results, from APPROVED results only. */
final class StandingsPage extends AbstractPage {

	private const PAGE = 'ssm-standings';

	public function __construct(
		private EditionRepository $editions,
		private StandingsService $standings,
		private ResultRepository $results,
		private ResultSetRepository $sets,
		private RoundRepository $rounds,
		private LookupRepository $event_types
	) {}

	public function render(): void {
		$this->require_cap( Capabilities::ACCESS );

		echo '<div class="wrap ssm-wrap"><h1>Standings</h1>';
		[ $edition, $all ] = $this->resolve_edition( $this->editions );
		if ( null === $edition ) {
			echo '<p>Create an edition first.</p></div>';
			return;
		}
		$edition_id = (int) $edition['id'];
		$this->render_edition_picker( self::PAGE, $all, $edition_id );

		$data     = $this->standings->for_edition( $edition_id );
		$scoring  = 0;
		foreach ( $this->rounds->for_edition( $edition_id ) as $round ) {
			$scoring += (int) $round['counts_for_scoring'];
		}
		$approved = count( $this->sets->published_by_round( $edition_id ) );
		echo '<p class="description">Only <strong>approved</strong> results count. ' . esc_html( (string) $approved ) . ' round(s) have approved results. Championship rule: ' . esc_html( RulesetService::BASES[ $data['basis'] ] ?? $data['basis'] ) . '.</p>';

		echo '<h2>House standings</h2>';
		$this->render_table( $data['standings'], true );
		echo '<h2>Medal table</h2>';
		$this->render_table( $data['medals'], false );

		$this->render_recap( $edition );
		echo '</div>';
	}

	/** @param array<int, array<string, mixed>> $rows */
	private function render_table( array $rows, bool $points_first ): void {
		if ( ! $rows ) {
			echo '<p>No houses yet.</p>';
			return;
		}
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>Rank</th><th>House</th>' . ( $points_first ? '<th>Points</th>' : '' ) . '<th>Gold</th><th>Silver</th><th>Bronze</th>' . ( $points_first ? '' : '<th>Points</th>' ) . '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $row['rank'] . ( $row['tied'] ? ' (tied)' : '' ) ) . '</td>';
			echo '<td><span class="ssm-swatch" style="background:' . esc_attr( (string) $row['colour'] ) . '"></span> <strong>' . esc_html( (string) $row['name'] ) . '</strong></td>';
			$points = '<td>' . esc_html( ScoringPage::fmt( (int) $row['points'] ) ) . '</td>';
			echo $points_first ? $points : ''; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td>' . esc_html( (string) $row['gold'] ) . '</td><td>' . esc_html( (string) $row['silver'] ) . '</td><td>' . esc_html( (string) $row['bronze'] ) . '</td>';
			echo $points_first ? '' : $points; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/** @param array<string, mixed> $edition */
	private function render_recap( array $edition ): void {
		$rows = $this->results->published_detailed( (int) $edition['id'] );
		echo '<h2>Approved results</h2>';
		if ( ! $rows ) {
			echo '<p>No results have been approved yet.</p>';
			return;
		}
		$types   = array();
		foreach ( $this->event_types->for_edition( (int) $edition['id'] ) as $type ) {
			$types[ (int) $type['id'] ] = (string) $type['measure'];
		}
		$view    = current_user_can( Capabilities::VIEW_PARTICIPANTS );
		$mode    = (string) $edition['name_display'];
		$grouped = array();
		foreach ( $rows as $row ) {
			$grouped[ (int) $row['round_id'] ][] = $row;
		}
		foreach ( $grouped as $round_rows ) {
			$first = $round_rows[0];
			echo '<h3>' . esc_html( $first['event_name'] . ' — ' . $first['round_name'] ) . ( (int) $first['counts_for_scoring'] ? '' : ' (no house points)' ) . '</h3>';
			echo '<table class="widefat striped"><thead><tr><th>Place</th><th>Competitor</th><th>Result</th><th>Points</th><th>Medal</th></tr></thead><tbody>';
			foreach ( $round_rows as $row ) {
				$name = $row['team_name'] ?: (string) $row['athlete_name'];
				if ( ! $row['team_name'] && ! $view ) {
					$name = NameFormatter::display( $name, $mode );
				}
				$measure = $types[ (int) $row['event_type_id'] ] ?? 'none';
				echo '<tr><td>' . esc_html( null === $row['position'] ? '—' : (string) $row['position'] ) . '</td><td>' . esc_html( $name . ( 'finished' !== $row['outcome'] ? ' (' . strtolower( ResultService::OUTCOMES[ $row['outcome'] ] ?? $row['outcome'] ) . ')' : '' ) ) . '</td>';
				echo '<td>' . esc_html( null === $row['performance_value'] ? '—' : Performance::format( (int) $row['performance_value'], $measure ) ) . '</td>';
				echo '<td>' . esc_html( null === $row['awarded_points'] ? '—' : ScoringPage::fmt( (int) round( (float) $row['awarded_points'] * 100 ) ) ) . '</td><td>' . esc_html( $row['medal'] ? ucfirst( (string) $row['medal'] ) : '—' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}
}
