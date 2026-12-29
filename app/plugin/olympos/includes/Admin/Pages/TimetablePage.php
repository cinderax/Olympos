<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Services\ScheduleService;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** The whole timetable in time order, with one-tap status changes for event day. */
final class TimetablePage extends AbstractPage {

	private const PAGE = 'ssm-timetable';

	public function __construct(
		private EditionRepository $editions,
		private ScheduleRepository $schedule,
		private LookupRepository $venues,
		private ScheduleService $service
	) {}

	public function register(): void {
		add_action( 'admin_post_ssm_entry_status', array( $this, 'handle_status' ) );
	}

	public function render(): void {
		$this->require_cap( Capabilities::ACCESS );

		echo '<div class="wrap ssm-wrap"><h1>Timetable</h1>';
		Flash::render();

		[ $edition, $all ] = $this->resolve_edition( $this->editions );
		if ( null === $edition ) {
			echo '<p>Create an edition first.</p></div>';
			return;
		}
		$edition_id = (int) $edition['id'];
		$tz         = (string) $edition['timezone'];
		$can        = current_user_can( Capabilities::MANAGE_EVENTS ) && 'archived' !== $edition['status'];
		$venue_id   = $this->get_int( 'venue_id' );

		$this->render_edition_picker( self::PAGE, $all, $edition_id );
		$venue_names = array();
		foreach ( $this->venues->for_edition( $edition_id ) as $venue ) {
			$venue_names[ (int) $venue['id'] ] = (string) $venue['name'];
		}
		echo '<form method="get" class="ssm-filters"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '">';
		echo '<select name="venue_id"><option value="0">All venues</option>' . $this->options_html( $venue_names, $venue_id ) . '</select> <button class="button">Filter</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput

		$entries = $this->schedule->for_edition_detailed( $edition_id );
		if ( $venue_id ) {
			$entries = array_values( array_filter( $entries, fn( $e ) => (int) $e['venue_id'] === $venue_id ) );
		}
		if ( ! $entries ) {
			echo '<p>Nothing is scheduled yet. Add entries from an event\'s page, or import a timetable CSV.</p></div>';
			return;
		}

		echo '<p class="description">Times are in ' . esc_html( $tz ) . '.</p>';
		$days = array();
		foreach ( $entries as $entry ) {
			$days[ Time::format_utc( $entry['starts_at'], $tz, 'Y-m-d' ) ][] = $entry;
		}
		foreach ( $days as $day => $rows ) {
			echo '<h2>' . esc_html( Time::format_utc( $rows[0]['starts_at'], $tz, 'l j F Y' ) ) . '</h2>';
			echo '<table class="wp-list-table widefat striped"><thead><tr><th>Time</th><th>Event</th><th>Round</th><th>Venue</th><th>Status</th><th>Note</th>' . ( $can ? '<th>Change status</th>' : '' ) . '</tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$end = $row['ends_at'] ? ' – ' . Time::format_utc( $row['ends_at'], $tz, 'g:i A' ) : '';
				echo '<tr><td>' . esc_html( Time::format_utc( $row['starts_at'], $tz, 'g:i A' ) . $end ) . '</td>';
				echo '<td><a href="' . esc_url( $this->url( 'ssm-events', array( 'view' => 'detail', 'id' => (int) $row['event_id'] ) ) ) . '"><strong>' . esc_html( (string) $row['event_name'] ) . '</strong></a> <code>' . esc_html( (string) $row['event_code'] ) . '</code></td>';
				echo '<td>' . esc_html( (string) $row['round_name'] ) . '</td><td>' . esc_html( (string) ( $row['venue_name'] ?: '—' ) ) . '</td>';
				echo '<td><span class="ssm-status ssm-status-' . esc_attr( (string) $row['status'] ) . '">' . esc_html( ScheduleService::STATUSES[ $row['status'] ] ?? (string) $row['status'] ) . '</span></td>';
				echo '<td>' . esc_html( (string) $row['public_note'] ) . '</td>';
				if ( $can ) {
					echo '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-inline-form"><input type="hidden" name="action" value="ssm_entry_status">';
					echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'ssm_entry_status' ) ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $row['id'] ) . '"><input type="hidden" name="_return" value="' . esc_attr( $this->current_url() ) . '">';
					echo '<select name="status">' . $this->options_html( ScheduleService::STATUSES, (string) $row['status'] ) . '</select> <button class="button button-small">Update</button></form></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	public function handle_status(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_entry_status' );

		$result = $this->service->set_status( $this->post_int( 'id' ), $this->post( 'status' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Status updated.' : $result->errors );
		$this->return_to( $this->url( self::PAGE ) );
	}
}
