<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Repository\ResultSetRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Repository\ScoringRepository;
use SchoolSportsMeet\Services\EditionService;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

final class DashboardPage extends AbstractPage {

	public function __construct(
		private EditionRepository $editions,
		private HouseRepository $houses,
		private EventRepository $events,
		private RoundRepository $rounds,
		private ScheduleRepository $schedule,
		private ParticipantRepository $participants,
		private ScoringRepository $scoring,
		private ResultSetRepository $result_sets
	) {}

	public function render(): void {
		$this->require_cap( Capabilities::ACCESS );

		$current = $this->editions->current();

		echo '<div class="wrap ssm-wrap"><h1>Sports Meet</h1>';
		Flash::render();

		if ( null === $current ) {
			echo '<div class="ssm-card"><h2>No current edition yet</h2><p>Create the first Sports Meet edition to get started.</p>';
			if ( current_user_can( Capabilities::MANAGE_EDITIONS ) ) {
				echo '<p><a class="button button-primary" href="' . esc_url( $this->url( 'ssm-editions', array( 'view' => 'new' ) ) ) . '">Create an edition</a></p>';
			}
			echo '</div>';
		} else {
			$timezone     = (string) $current['timezone'];
			$active_count = count( $this->houses->for_edition( (int) $current['id'], false ) );
			echo '<div class="ssm-card"><h2>' . esc_html( (string) $current['title'] ) . '</h2><table class="ssm-facts">';
			$this->fact( 'Status', EditionService::STATUSES[ $current['status'] ] ?? (string) $current['status'] );
			$this->fact( 'Starts', Time::format_utc( $current['starts_at'], $timezone ) );
			$this->fact( 'Ends', Time::format_utc( $current['ends_at'], $timezone ) );
			$this->fact( 'Timezone', $timezone );
			$this->fact( 'Public pages', $current['public_visible'] ? 'Visible' : 'Hidden' );
			$this->fact( 'Active houses', (string) $active_count );
			$ruleset = ! empty( $current['scoring_ruleset_id'] ) ? $this->scoring->find( (int) $current['scoring_ruleset_id'] ) : null;
			$this->fact( 'Scoring rules', $ruleset ? $ruleset['name'] . ' (version ' . $ruleset['version'] . ')' : 'Not set up yet' );
			$latest   = $this->result_sets->latest_by_round( (int) $current['id'] );
			$waiting  = count( array_filter( $latest, fn( $set ) => 'submitted' === $set['status'] ) );
			$approved = count( $this->result_sets->published_by_round( (int) $current['id'] ) );
			$this->fact( 'Results', $approved . ' round(s) approved, ' . $waiting . ' waiting for approval' );
			$this->fact( 'Events', (string) $this->events->count_for_edition( (int) $current['id'] ) );
			$this->fact( 'Rounds', (string) $this->rounds->count_for_edition( (int) $current['id'] ) );
			$this->fact( 'Timetable entries', (string) $this->schedule->count_for_edition( (int) $current['id'] ) );
			if ( current_user_can( Capabilities::VIEW_PARTICIPANTS ) ) {
				$this->fact( 'Athletes', (string) $this->participants->count_for_edition( (int) $current['id'] ) );
			}
			echo '</table></div>';
		}

		echo '<div class="ssm-card"><h2>Quick actions</h2><p>';
		echo '<a class="button" href="' . esc_url( $this->url( 'ssm-events' ) ) . '">Manage events</a> ';
		echo '<a class="button" href="' . esc_url( $this->url( 'ssm-timetable' ) ) . '">Manage timetable</a> ';
		echo '<a class="button" href="' . esc_url( $this->url( 'ssm-results' ) ) . '">Enter or approve results</a> ';
		echo '<a class="button" href="' . esc_url( $this->url( 'ssm-standings' ) ) . '">View standings</a> ';
		echo '<a class="button" href="' . esc_url( $this->url( 'ssm-exports' ) ) . '">Reports & exports</a>';
		echo '</p></div>';

		echo '<div class="ssm-card"><h2>Your Sports Meet permissions</h2><ul class="ssm-caps">';
		foreach ( Capabilities::labels() as $capability => $label ) {
			if ( current_user_can( $capability ) ) {
				echo '<li>' . esc_html( $label ) . '</li>';
			}
		}
		echo '</ul></div></div>';
	}

	private function fact( string $label, string $value ): void {
		echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}
}
