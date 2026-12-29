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
		$draw  = new DrawService();
		$event = absint( $_POST['event_id'] ?? 0 );
		$lanes = absint( $_POST['lanes'] ?? 8 );
		$from  = sanitize_key( $_POST['from'] ?? '' );
		$error = isset( $_POST['move'] ) ? $draw->edit( $event, (array) wp_unslash( $_POST['move'] ) ) : ( $from ? $draw->advance( $event, $from, absint( $_POST['per_heat'] ?? 0 ), absint( $_POST['fastest'] ?? 0 ), $lanes ) : $draw->generate( $event, $lanes ) );
		set_transient( 'ssm_draw_msg_' . get_current_user_id(), $error ?: 'Start list drawn.', MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-start-lists' ) );
		exit;
	}

	private function form( int $event_id ): void {
		echo '<form method="post" style="margin:.5em 0" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_draw"><input type="hidden" name="event_id" value="' . $event_id . '">';
		wp_nonce_field( 'ssm_draw' );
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
			echo '<h2>' . esc_html( $e['code'] . ' ' . $e['name'] ) . '</h2>';
			$this->form( (int) $e['id'] );
			echo '<label>Lanes <input type="number" name="lanes" value="8" min="1" max="100" style="width:5em"></label> <button class="button">Draw first round from entries</button></form>';
			foreach ( array( 'heat' => 'heats', 'semi' => 'semi-finals' ) as $kind => $label ) {
				if ( ! DrawService::stage( (int) $e['id'], $kind ) ) {
					continue;
				}
				$this->form( (int) $e['id'] );
				echo '<input type="hidden" name="from" value="' . $kind . '">From the ' . esc_html( $label ) . ': top <input type="number" name="per_heat" value="2" min="0" style="width:4em"> in each, plus the next best <input type="number" name="fastest" value="0" min="0" style="width:4em">, lanes <input type="number" name="lanes" value="8" min="1" style="width:4em"> <button class="button">Move qualifiers on</button></form>';
			}
			$this->form( (int) $e['id'] );
			$any = false;
			foreach ( $rounds as $round ) {
				$list = ( new StartListRepository() )->for_round( (int) $round['id'] );
				if ( ! $list ) {
					continue;
				}
				$any   = true;
				$names = DrawService::labels( $e, array_column( $list, 'competitor_id' ), 'full' );
				$peers = array_filter( $rounds, fn( $r ) => $r['kind'] === $round['kind'] );
				echo '<h3>' . esc_html( $round['name'] ) . '</h3><table class="widefat striped"><thead><tr><th>Round</th><th>Heat</th><th>Lane</th><th>Competitor</th><th>House</th><th>Result</th><th>Place</th></tr></thead><tbody>';
				foreach ( $list as $r ) {
					$n = 'move[' . (int) $r['id'] . ']';
					echo '<tr><td><select name="' . $n . '[round_id]">';
					foreach ( $peers as $p ) {
						echo '<option value="' . (int) $p['id'] . '"' . selected( (int) $p['id'], (int) $round['id'], false ) . '>' . esc_html( $p['name'] ) . '</option>';
					}
					echo '</select></td><td><input type="number" min="1" style="width:4em" name="' . $n . '[heat]" value="' . (int) $r['heat'] . '"></td><td><input type="number" min="1" style="width:4em" name="' . $n . '[lane]" value="' . (int) $r['lane'] . '"></td><td>' . esc_html( $names[ (int) $r['competitor_id'] ] ?? '?' ) . '</td><td>' . esc_html( $houses[ $r['house_id'] ] ?? '' ) . '</td><td></td><td></td></tr>';
				}
				echo '</tbody></table>';
			}
			echo ( $any ? '<p><button class="button">Save heat and lane changes</button></p>' : '' ) . '</form>';
		}
		echo '</div>';
	}
}
