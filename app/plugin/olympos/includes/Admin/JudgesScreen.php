<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\{EditionRepository, EventRepository};
use SchoolSportsMeet\Services\JudgeService;

defined( 'ABSPATH' ) || exit;

/** Sports Meet > Judges: which events each judge sees. */
final class JudgesScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'Judges', 'Judges', Capabilities::APPROVE_RESULTS, 'ssm-judges', array( $this, 'render' ) ), 20 );
		add_action( 'admin_post_ssm_judges', array( $this, 'save' ) );
	}

	public function save(): void {
		if ( ! current_user_can( Capabilities::APPROVE_RESULTS ) ) {
			wp_die( 'Not allowed.', '', 403 );
		}
		check_admin_referer( 'ssm_judges' );
		( new JudgeService() )->assign( absint( $_POST['user_id'] ?? 0 ), (array) ( $_POST['events'] ?? array() ) );
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-judges' ) );
		exit;
	}

	public function render(): void {
		$edition = ( new EditionRepository() )->current();
		$events  = $edition ? ( new EventRepository() )->for_edition( (int) $edition['id'], array( 'status' => 'active' ) ) : array();
		$judges  = get_users( array( 'role' => 'ssm_judge' ) );
		echo '<div class="wrap ssm-wrap"><h1>Judges</h1>' . ( $judges ? '' : '<p>Create judge accounts first.</p>' );
		foreach ( $judges as $judge ) {
			$mine = JudgeService::events( $judge->ID );
			echo '<h2>' . esc_html( $judge->display_name ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_judges"><input type="hidden" name="user_id" value="' . (int) $judge->ID . '">';
			wp_nonce_field( 'ssm_judges' );
			foreach ( $events as $e ) {
				echo '<label style="display:inline-block;min-width:18em"><input type="checkbox" name="events[]" value="' . (int) $e['id'] . '"' . checked( in_array( (int) $e['id'], $mine, true ), true, false ) . '> ' . esc_html( $e['code'] . ' ' . $e['name'] ) . '</label>';
			}
			echo '<p><button class="button button-primary">Save</button></p></form>';
		}
		echo '</div>';
	}
}
