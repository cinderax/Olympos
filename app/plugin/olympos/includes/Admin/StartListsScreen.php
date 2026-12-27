<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\{EditionRepository, EventRepository, HouseRepository, RoundRepository, StartListRepository};
use SchoolSportsMeet\Services\DrawService;

defined( 'ABSPATH' ) || exit;

/** Sports Meet > Start lists: draw locked events and print the sheets. */
final class StartListsScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'Start lists', 'Start lists', Capabilities::MANAGE_EVENTS, 'ssm-start-lists', array( $this, 'render' ) ), 20 );
		add_action( 'admin_post_ssm_draw', array( $this, 'save' ) );
	}

	public function save(): void {
		if ( ! current_user_can( Capabilities::MANAGE_EVENTS ) ) {
			wp_die( 'Not allowed.', '', 403 );
		}
		check_admin_referer( 'ssm_draw' );
		$error = ( new DrawService() )->generate( absint( $_POST['round_id'] ?? 0 ), absint( $_POST['lanes'] ?? 8 ) );
		set_transient( 'ssm_draw_msg_' . get_current_user_id(), $error ?: 'Start list drawn.', MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-start-lists' ) );
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_EVENTS ) || ! current_user_can( Capabilities::VIEW_PARTICIPANTS ) ) {
			echo '<div class="wrap"><p>You cannot see athlete names.</p></div>';
			return;
		}
		echo '<div class="wrap ssm-wrap"><h1>Start lists</h1><p>Lock an event before drawing it. Use your browser’s Print command for paper sheets.</p>';
		$msg = get_transient( 'ssm_draw_msg_' . get_current_user_id() );
		if ( $msg ) {
			delete_transient( 'ssm_draw_msg_' . get_current_user_id() );
			echo '<div class="notice notice-info"><p>' . esc_html( $msg ) . '</p></div>';
		}
		$edition = ( new EditionRepository() )->current();
		$houses  = $edition ? array_column( ( new HouseRepository() )->for_edition( (int) $edition['id'], false ), 'name', 'id' ) : array();
		foreach ( $edition ? ( new EventRepository() )->for_edition( (int) $edition['id'], array( 'status' => 'active' ) ) : array() as $e ) {
			$rounds = ( new RoundRepository() )->for_event( (int) $e['id'] );
			if ( ! $e['entries_locked_at'] || ! $rounds ) {
				continue;
			}
			$round = (int) $rounds[0]['id'];
			$list  = ( new StartListRepository() )->for_round( $round );
			$names = DrawService::labels( $e, array_column( $list, 'competitor_id' ), 'full' );
			echo '<h2>' . esc_html( $e['code'] . ' ' . $e['name'] . ' · ' . $rounds[0]['name'] ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_draw"><input type="hidden" name="round_id" value="' . $round . '">';
			wp_nonce_field( 'ssm_draw' );
			echo '<label>Lanes <input type="number" name="lanes" value="8" min="1" max="100" style="width:5em"></label> <button class="button">' . ( $list ? 'Draw again' : 'Draw' ) . '</button></form>';
			if ( $list ) {
				echo '<table class="widefat striped"><thead><tr><th>Heat</th><th>Lane</th><th>Competitor</th><th>House</th><th>Result</th><th>Place</th></tr></thead><tbody>';
				foreach ( $list as $r ) {
					echo '<tr><td>' . (int) $r['heat'] . '</td><td>' . (int) $r['lane'] . '</td><td>' . esc_html( $names[ (int) $r['competitor_id'] ] ?? '?' ) . '</td><td>' . esc_html( $houses[ $r['house_id'] ] ?? '' ) . '</td><td></td><td></td></tr>';
				}
				echo '</tbody></table>';
			}
		}
		echo '</div>';
	}
}
