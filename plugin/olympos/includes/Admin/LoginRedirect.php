<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Teachers who only hold Sports Meet roles land straight on the Sports Meet dashboard after login,
 * instead of the general WordPress dashboard. Anyone who asked for a specific page, and anyone who
 * can edit posts (editors, administrators), is left alone.
 */
final class LoginRedirect {

	public function register(): void {
		add_filter( 'login_redirect', array( $this, 'filter' ), 20, 3 );
	}

	/**
	 * @param string                     $redirect_to           Destination chosen so far.
	 * @param string                     $requested_redirect_to Destination asked for in the login URL.
	 * @param \WP_User|\WP_Error|mixed   $user                  The user who logged in.
	 */
	public function filter( $redirect_to, $requested_redirect_to, $user ) {
		if ( ! $user instanceof \WP_User ) {
			return $redirect_to;
		}
		if ( '' !== (string) $requested_redirect_to && admin_url() !== $requested_redirect_to ) {
			return $redirect_to;
		}
		if ( $user->has_cap( Capabilities::ACCESS ) && ! $user->has_cap( 'edit_posts' ) ) {
			return admin_url( 'admin.php?page=ssm' );
		}
		return $redirect_to;
	}
}
