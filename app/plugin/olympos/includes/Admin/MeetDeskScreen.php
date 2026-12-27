<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\{AttemptRepository, ChangeRequestRepository, EditionRepository, EntryRepository, EventRepository, HouseRepository, ParticipantRepository, ResultRepository, ResultSetRepository};
use SchoolSportsMeet\Services\{ClashService, DrawService, JudgeService};
use SchoolSportsMeet\Support\Performance;

defined( 'ABSPATH' ) || exit;

/** Sports Meet > Meet desk: everything waiting for the meet teacher, in one place. */
final class MeetDeskScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'Meet desk', 'Meet desk', Capabilities::APPROVE_RESULTS, 'ssm-desk', array( $this, 'render' ) ), 19 );
		add_action( 'admin_post_ssm_desk', array( $this, 'save' ) );
	}

	public function save(): void {
		if ( ! current_user_can( Capabilities::APPROVE_RESULTS ) ) {
			wp_die( 'Not allowed.', '', 403 );
		}
		check_admin_referer( 'ssm_desk' );
		$set    = absint( $_POST['set_id'] ?? 0 );
		$note   = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		$result = 'approve' === ( $_POST['do'] ?? '' ) ? JudgeService::results()->approve( $set ) : JudgeService::results()->return_for_correction( $set, $note );
		set_transient( 'ssm_desk_msg_' . get_current_user_id(), $result->ok ? 'Done.' : implode( ' ', (array) $result->errors ), MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-desk' ) );
		exit;
	}

	public function render(): void {
		echo '<div class="wrap ssm-wrap"><h1>Meet desk</h1>';
		$msg = get_transient( 'ssm_desk_msg_' . get_current_user_id() );
		if ( $msg ) {
			delete_transient( 'ssm_desk_msg_' . get_current_user_id() );
			echo '<div class="notice notice-info"><p>' . esc_html( $msg ) . '</p></div>';
		}
		$edition = ( new EditionRepository() )->current();
		if ( ! $edition ) {
			echo '<p>Make a meet current first.</p></div>';
			return;
		}
		$id     = (int) $edition['id'];
		$names  = current_user_can( Capabilities::VIEW_PARTICIPANTS );
		$houses = array_column( ( new HouseRepository() )->for_edition( $id, false ), 'name', 'id' );
		$events = ( new EventRepository() )->for_edition( $id, array( 'status' => 'active' ) );

		$waiting = ( new ResultSetRepository() )->waiting( $id );
		echo '<h2>Results to approve (' . count( $waiting ) . ')</h2>';
		foreach ( $waiting as $set ) {
			$rows   = ( new ResultRepository() )->for_set( (int) $set['id'] );
			$labels = $names ? DrawService::labels( $set, array_map( fn( $r ) => (int) ( $r['team_id'] ?: $r['participant_id'] ), $rows ), 'full' ) : array();
			$tries  = ( new AttemptRepository() )->for_set( (int) $set['id'] );
			echo '<h3>' . esc_html( $set['event_name'] . ' · ' . $set['round_name'] ) . '</h3><table class="widefat striped"><thead><tr><th>Place</th><th>Competitor</th><th>House</th><th>Result</th><th>Attempts</th></tr></thead><tbody>';
			$type = ( new \SchoolSportsMeet\Repository\LookupRepository( 'event_types' ) )->find( (int) $set['event_type_id'] );
			foreach ( $rows as $r ) {
				$key   = (int) ( $r['team_id'] ?: $r['participant_id'] );
				$marks = implode( '  ', array_map( fn( $m ) => preg_match( '/^(\d+)=(.*)$/', $m, $p ) ? Performance::format( (int) $p[1], 'height' ) . ' ' . $p[2] : $m, $tries[ $key ] ?? array() ) );
				echo '<tr><td>' . esc_html( $r['position'] ?: strtoupper( $r['outcome'] ) ) . '</td><td>' . esc_html( $labels[ $key ] ?? '' ) . '</td><td>' . esc_html( $houses[ $r['house_id'] ] ?? '' ) . '</td><td>' . esc_html( null === $r['performance_value'] ? '' : Performance::format( (int) $r['performance_value'], $type['measure'] ) ) . '</td><td>' . esc_html( $marks ) . '</td></tr>';
			}
			echo '</tbody></table><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_desk"><input type="hidden" name="set_id" value="' . (int) $set['id'] . '">';
			wp_nonce_field( 'ssm_desk' );
			echo '<p><button class="button button-primary" name="do" value="approve">Approve</button> <input name="note" placeholder="Why it is going back"> <button class="button" name="do" value="return">Return to judge</button></p></form>';
		}

		$counts = ( new EntryRepository() )->counts_by_event( $id );
		$open   = array_filter( $events, fn( $e ) => ! $e['entries_locked_at'] );
		$unsure = 0;
		foreach ( $counts as $c ) {
			$unsure += $c['submitted'] ?? 0;
		}
		$judged = array();
		foreach ( get_users( array( 'role' => 'ssm_judge' ) ) as $judge ) {
			$judged = array_merge( $judged, JudgeService::events( $judge->ID ) );
		}
		$nobody = array_filter( $events, fn( $e ) => ! in_array( (int) $e['id'], $judged, true ) );
		$link   = fn( $page, $text ) => '<li><a href="' . esc_url( admin_url( 'admin.php?page=' . $page ) ) . '">' . esc_html( $text ) . '</a></li>';
		echo '<h2>Also waiting</h2><ul>'
			. $link( 'ssm-entry-locks', $unsure . ' entries waiting for house teachers; ' . count( $open ) . ' events not locked' )
			. ( current_user_can( Capabilities::MANAGE_SETTINGS ) ? $link( 'ssm-changes', count( ( new ChangeRequestRepository() )->pending( $id ) ) . ' change requests' ) : '' )
			. $link( 'ssm-judges', count( $nobody ) . ' events with no judge' )
			. $link( 'ssm-awards', 'Bonus points and hiding standings' ) . '</ul>';

		$clashes = $names ? ClashService::for_edition( $id ) : array();
		if ( $clashes ) {
			$people = ( new ParticipantRepository() )->find_many( array_column( $clashes, 'athlete' ) );
			echo '<h2>Timetable clashes (' . count( $clashes ) . ')</h2><ul>';
			foreach ( $clashes as $c ) {
				echo '<li>' . esc_html( ( $people[ $c['athlete'] ]['display_name'] ?? '?' ) . ': ' . $c['a'] . ' and ' . $c['b'] ) . '</li>';
			}
			echo '</ul>';
		}
		if ( current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			echo '<h2>Countdown for the main school site</h2><p>Paste this into a Custom HTML block there:</p><textarea readonly rows="2" class="large-text code">' . esc_textarea( '<iframe src="' . home_url( '/?ssm_countdown=1' ) . '" title="Sports meet countdown" style="width:100%;height:260px;border:0" loading="lazy"></iframe>' ) . '</textarea>';
		}
		echo '</div>';
	}
}
