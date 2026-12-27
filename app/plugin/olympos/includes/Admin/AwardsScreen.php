<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\{AwardRepository, EditionRepository, HouseRepository};
use SchoolSportsMeet\Services\AwardService;

defined( 'ABSPATH' ) || exit;

/** Sports Meet > House awards: bonus points and hiding the public standings. */
final class AwardsScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'House awards', 'House awards', Capabilities::APPROVE_RESULTS, 'ssm-awards', array( $this, 'render' ) ), 20 );
		add_action( 'admin_post_ssm_award', array( $this, 'save' ) );
	}

	public function save(): void {
		if ( ! current_user_can( Capabilities::APPROVE_RESULTS ) ) {
			wp_die( 'Not allowed.', '', 403 );
		}
		check_admin_referer( 'ssm_award' );
		$id      = (int) ( ( new EditionRepository() )->current()['id'] ?? 0 );
		$service = new AwardService();
		$post    = array_map( 'sanitize_text_field', wp_unslash( $_POST ) );
		if ( isset( $post['hide'] ) ) {
			$error = $service->set_hidden( $id, '1' === $post['hide'] );
		} elseif ( isset( $post['remove'] ) ) {
			$error = $service->remove( $id, absint( $post['remove'] ) );
		} else {
			$error = $service->give( $id, absint( $post['house_id'] ?? 0 ), (string) ( $post['points'] ?? '' ), (string) ( $post['reason'] ?? '' ) );
		}
		set_transient( 'ssm_award_msg_' . get_current_user_id(), $error ?: 'Saved.', MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-awards' ) );
		exit;
	}

	private function form(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_award">';
		wp_nonce_field( 'ssm_award' );
	}

	public function render(): void {
		echo '<div class="wrap ssm-wrap"><h1>House awards</h1>';
		$msg = get_transient( 'ssm_award_msg_' . get_current_user_id() );
		if ( $msg ) {
			delete_transient( 'ssm_award_msg_' . get_current_user_id() );
			echo '<div class="notice notice-info"><p>' . esc_html( $msg ) . '</p></div>';
		}
		$id = (int) ( ( new EditionRepository() )->current()['id'] ?? 0 );
		if ( ! $id ) {
			echo '<p>Make a meet current first.</p></div>';
			return;
		}
		$hidden = AwardService::hidden( $id );
		$this->form();
		echo '<p>Public house standings are <strong>' . ( $hidden ? 'hidden' : 'showing' ) . '</strong>. Approved event results stay visible either way. <button class="button" name="hide" value="' . ( $hidden ? '0' : '1' ) . '">' . ( $hidden ? 'Show standings' : 'Hide standings' ) . '</button></p></form>';
		$houses = array_column( ( new HouseRepository() )->for_edition( $id, false ), 'name', 'id' );
		echo '<h2>Give points</h2>';
		$this->form();
		echo '<select name="house_id">';
		foreach ( $houses as $hid => $name ) {
			echo '<option value="' . (int) $hid . '">' . esc_html( $name ) . '</option>';
		}
		echo '</select> <input name="points" placeholder="Points" size="6" required> <input name="reason" placeholder="Reason, e.g. March past" maxlength="190" required> <button class="button button-primary">Give</button></form>';
		echo '<h2>Given</h2><table class="widefat striped"><thead><tr><th>House</th><th>Points</th><th>Reason</th><th></th></tr></thead><tbody>';
		foreach ( ( new AwardRepository() )->for_edition( $id ) as $a ) {
			echo '<tr><td>' . esc_html( $houses[ $a['house_id'] ] ?? '?' ) . '</td><td>' . esc_html( rtrim( rtrim( sprintf( '%d.%02d', intdiv( (int) $a['points'], 100 ), (int) $a['points'] % 100 ), '0' ), '.' ) ) . '</td><td>' . esc_html( $a['reason'] ) . '</td><td>';
			$this->form();
			echo '<button class="button" name="remove" value="' . (int) $a['id'] . '">Remove</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
