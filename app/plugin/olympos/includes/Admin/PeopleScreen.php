<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Staff;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\HouseRepository;

defined( 'ABSPATH' ) || exit;

/** Sports Meet > Accounts. WordPress administrators only. */
final class PeopleScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'Accounts', 'Accounts', 'manage_options', 'ssm-accounts', array( $this, 'render' ) ), 20 );
		add_action( 'admin_post_ssm_account', array( $this, 'handle' ) );
	}

	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You cannot manage accounts.', '', 403 );
		}
		check_admin_referer( 'ssm_account' );
		$do    = sanitize_key( $_POST['do'] ?? '' );
		$id    = absint( $_POST['id'] ?? 0 );
		$role  = sanitize_key( $_POST['role'] ?? '' );
		$house = sanitize_text_field( wp_unslash( $_POST['house'] ?? '' ) );
		$note  = array();
		$user  = $id ? get_userdata( $id ) : null;

		if ( 'create' !== $do && ( ! $user || ! Staff::is_staff( $user ) ) ) {
			$note['error'] = 'Only Sports Meet accounts can be changed here.';
		} elseif ( in_array( $do, array( 'create', 'update' ), true ) && ( ! isset( Staff::ROLES[ $role ] ) || ( in_array( $role, Staff::HOUSE_ROLES, true ) && '' === $house ) ) ) {
			$note['error'] = 'Choose a role, and a house for captains and house teachers.';
		} elseif ( 'create' === $do ) {
			$login    = sanitize_user( wp_unslash( $_POST['login'] ?? '' ), true );
			$password = Staff::password();
			$id       = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_pass'    => $password,
					'display_name' => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ) ?: $login,
					'role'         => $role,
				)
			);
			if ( is_wp_error( $id ) ) {
				$note['error'] = $id->get_error_message();
			} else {
				$note['slip'] = array( $login, $password );
			}
		} elseif ( 'update' === $do ) {
			$user->set_role( $role );
		} elseif ( 'reset' === $do ) {
			$password = Staff::password();
			wp_set_password( $password, $id );
			delete_transient( Staff::fail_key( $user->user_login ) );
			$note['slip'] = array( $user->user_login, $password );
		} elseif ( 'disable' === $do ) {
			update_user_meta( $id, 'ssm_disabled', 1 );
			\WP_Session_Tokens::get_instance( $id )->destroy_all();
		} elseif ( 'enable' === $do ) {
			delete_user_meta( $id, 'ssm_disabled' );
		}

		if ( empty( $note['error'] ) ) {
			if ( in_array( $do, array( 'create', 'update' ), true ) ) {
				update_user_meta( $id, 'ssm_house', in_array( $role, Staff::HOUSE_ROLES, true ) ? $house : '' );
			}
			Staff::audit( 'account.' . $do, (int) $id );
		}
		set_transient( 'ssm_note_' . get_current_user_id(), $note, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-accounts' ) );
		exit;
	}

	private function form( string $do, int $id, string $inner, string $label ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:2px">' . wp_nonce_field( 'ssm_account', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="ssm_account"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="id" value="' . $id . '">'
			. $inner . '<button class="button">' . esc_html( $label ) . '</button></form>';
	}

	private function selects( string $role, string $house, array $houses ): string {
		$out = '<select name="role">';
		foreach ( Staff::ROLES as $slug => $label ) {
			$out .= '<option value="' . $slug . '"' . selected( $role, $slug, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$out .= '</select> <select name="house"><option value="">No house</option>';
		foreach ( $houses as $h ) {
			$out .= '<option value="' . esc_attr( $h['short_code'] ) . '"' . selected( $house, $h['short_code'], false ) . '>' . esc_html( $h['name'] ) . '</option>';
		}
		return $out . '</select> ';
	}

	public function render(): void {
		$edition = ( new EditionRepository() )->current();
		$houses  = $edition ? ( new HouseRepository() )->for_edition( (int) $edition['id'], false ) : array();
		$key     = 'ssm_note_' . get_current_user_id();
		$note    = get_transient( $key );
		delete_transient( $key );
		echo '<div class="wrap ssm-wrap"><h1>Accounts</h1>';
		if ( ! empty( $note['error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $note['error'] ) . '</p></div>';
		}
		if ( ! empty( $note['slip'] ) ) {
			echo '<style>@media print{#adminmenumain,#wpadminbar,#wpfooter,.ssm-wrap>:not(.ssm-slip){display:none!important}#wpcontent{margin:0!important}.ssm-slip button{display:none}}</style><div class="ssm-card ssm-slip" style="font-size:16px"><h2>Login slip (shown once)</h2><p>Page: ' . esc_html( home_url( '/sports-meet-login/' ) ) . '<br>Username: <code>' . esc_html( $note['slip'][0] ) . '</code><br>Password: <code>' . esc_html( $note['slip'][1] ) . '</code></p><button class="button" onclick="window.print()">Print</button></div>';
		}
		if ( ! $houses ) {
			echo '<p>Make a meet current and add its houses before creating house accounts.</p>';
		}
		echo '<h2>Add a person</h2>' . $this->form( 'create', 0, '<input name="name" placeholder="Full name" required> <input name="login" placeholder="Username" required> ' . $this->selects( 'ssm_captain', '', $houses ), 'Create account' ); // phpcs:ignore -- escaped in the helpers.
		echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Username</th><th>Role and house</th><th>Actions</th></tr></thead><tbody>';
		foreach ( get_users( array( 'role__in' => array_keys( Staff::ROLES ) ) ) as $u ) {
			$off = (bool) get_user_meta( $u->ID, 'ssm_disabled', true );
			echo '<tr><td>' . esc_html( $u->display_name ) . ( $off ? ' <strong>(disabled)</strong>' : '' ) . '</td><td>' . esc_html( $u->user_login ) . '</td><td>'
				. $this->form( 'update', $u->ID, $this->selects( (string) ( $u->roles[0] ?? '' ), (string) get_user_meta( $u->ID, 'ssm_house', true ), $houses ), 'Save' ) . '</td><td>' // phpcs:ignore
				. $this->form( 'reset', $u->ID, '', 'New password' ) . $this->form( $off ? 'enable' : 'disable', $u->ID, '', $off ? 'Enable' : 'Disable' ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table></div>';
	}
}
