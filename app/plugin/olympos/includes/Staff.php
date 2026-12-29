<?php
namespace SchoolSportsMeet;

use SchoolSportsMeet\Repository\AuditRepository;
use SchoolSportsMeet\Services\AuditLogger;

defined( 'ABSPATH' ) || exit;

/** Meet-day staff accounts: roles, simple login, lockout and disabling. Uses normal WordPress users. */
final class Staff {

	public const ROLES = array(
		'ssm_captain'       => 'House Captain',
		'ssm_house_teacher' => 'House Teacher in Charge',
		'ssm_judge'         => 'Judge',
		'ssm_meet_teacher'  => 'Meet Teacher in Charge',
	);
	public const HOUSE_ROLES = array( 'ssm_captain', 'ssm_house_teacher' );
	private const NO_ADMIN   = array( 'ssm_captain', 'ssm_house_teacher', 'ssm_judge' );
	private const MAX_FAILS  = 5;

	public function register(): void {
		add_action( 'init', array( self::class, 'install_roles' ) );
		add_shortcode( 'ssm_login', array( $this, 'shortcode' ) );
		add_shortcode( 'ssm_dashboard', array( $this, 'dashboard' ) );
		add_action( 'admin_post_nopriv_ssm_login', array( $this, 'login' ) );
		add_action( 'admin_post_ssm_login', array( $this, 'login' ) );
		add_filter( 'authenticate', array( $this, 'guard' ), 99, 2 );
		add_action( 'wp_login_failed', array( $this, 'count_failure' ) );
		add_action( 'admin_init', array( $this, 'keep_out_of_admin' ) );
		add_filter( 'show_admin_bar', fn( $show ) => $this->is_front_only() ? false : $show );
	}

	public static function install_roles(): void {
		if ( get_role( 'ssm_meet_teacher' ) ) {
			return;
		}
		foreach ( self::ROLES as $slug => $label ) {
			add_role( $slug, $label, array( 'read' => true ) );
		}
		// No settings permission, so a meet teacher can never approve their own results.
		foreach ( array( Capabilities::ACCESS, Capabilities::MANAGE_EVENTS, Capabilities::APPROVE_RESULTS, Capabilities::VIEW_PARTICIPANTS, Capabilities::MANAGE_ANNOUNCEMENTS, Capabilities::VIEW_AUDIT_LOG, Capabilities::EXPORT_DATA ) as $cap ) {
			get_role( 'ssm_meet_teacher' )->add_cap( $cap );
		}
	}

	/** Easy to read off a slip, hard to guess within the lockout limit. */
	public static function password(): string {
		$words = explode( ' ', 'mango river tiger lotus lamp green gold cloud stone eagle paddy coral drum kite leaf moon ocean palm rain seed star sun tree wave hill lion bell boat fern pearl reef sand' );
		$pick  = fn() => $words[ random_int( 0, count( $words ) - 1 ) ];
		return $pick() . '-' . $pick() . '-' . $pick() . '-' . random_int( 10, 99 );
	}

	public static function is_staff( \WP_User $user ): bool {
		return $user->roles && ! array_diff( $user->roles, array_keys( self::ROLES ) );
	}

	public static function fail_key( string $login ): string {
		return 'ssm_fail_' . md5( strtolower( trim( $login ) ) );
	}

	public function guard( $user, $login ) {
		if ( $user instanceof \WP_User && get_user_meta( $user->ID, 'ssm_disabled', true ) ) {
			return new \WP_Error( 'ssm_disabled', 'This account cannot be used.' );
		}
		if ( $login && (int) get_transient( self::fail_key( $login ) ) >= self::MAX_FAILS ) {
			return new \WP_Error( 'ssm_locked', 'Too many attempts. Wait 15 minutes or ask an admin for a new password.' );
		}
		return $user;
	}

	/** Only staff accounts are locked, so nobody can lock an administrator out. */
	public function count_failure( $login ): void {
		$user = get_user_by( 'login', (string) $login );
		if ( $user && self::is_staff( $user ) ) {
			$key = self::fail_key( (string) $login );
			set_transient( $key, (int) get_transient( $key ) + 1, 15 * MINUTE_IN_SECONDS );
		}
	}

	private function is_front_only(): bool {
		return (bool) array_intersect( self::NO_ADMIN, (array) wp_get_current_user()->roles );
	}

	private static function dashboard_url(): string {
		$page = get_page_by_path( 'sports-meet-login' );
		return $page ? (string) get_permalink( $page ) : home_url( '/' );
	}

	/** The published work page (slug "dashboard"), or '' when the site has none. */
	public static function work_url(): string {
		$page = get_page_by_path( 'dashboard' );
		return $page && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
	}

	public function keep_out_of_admin(): void {
		global $pagenow;
		if ( $this->is_front_only() && ! wp_doing_ajax() && 'admin-post.php' !== $pagenow ) {
			wp_safe_redirect( self::work_url() ?: self::dashboard_url() );
			exit;
		}
	}

	public function login(): void {
		$back = remove_query_arg( 'ssm_login', wp_get_referer() ?: self::dashboard_url() );
		check_admin_referer( 'ssm_login' );
		$user = wp_signon(
			array(
				'user_login'    => sanitize_user( wp_unslash( $_POST['log'] ?? '' ) ),
				'user_password' => (string) ( $_POST['pwd'] ?? '' ), // phpcs:ignore -- passwords are not altered.
			)
		);
		wp_safe_redirect( is_wp_error( $user ) ? add_query_arg( 'ssm_login', 'failed', $back ) : ( self::work_url() ?: $back ) );
		exit;
	}

	/** Login page. With a Dashboard page, it only signs people in and links there. */
	public function shortcode(): string {
		$work = self::work_url();
		return $this->panel( '' === $work || get_permalink() === $work ? '' : $work );
	}

	/** Dashboard page: entries, teams and judging. Shows the login form to visitors. */
	public function dashboard(): string {
		return $this->panel( '' );
	}

	private function panel( string $work ): string {
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
		wp_enqueue_style( 'ssm-fonts', SSM_PLUGIN_URL . 'assets/fonts/fonts.css', array(), SSM_VERSION );
		wp_enqueue_style( 'ssm-public', SSM_PLUGIN_URL . 'assets/public.css', array( 'ssm-fonts' ), SSM_VERSION );
		$out  = '<div class="ssm-public"><section class="ssm-card" style="max-width:26rem;margin-inline:auto">';
		$user = wp_get_current_user();
		if ( $user->exists() ) {
			$role  = self::ROLES[ $user->roles[0] ?? '' ] ?? 'Administrator';
			$house = (string) get_user_meta( $user->ID, 'ssm_house', true );
			$out .= '<h2 class="ssm-heading">' . esc_html( $user->display_name ) . '</h2><p>' . esc_html( $role . ( $house ? ' · ' . $house : '' ) ) . '</p>'
				. ( $work ? '<a class="ssm-btn" href="' . esc_url( $work ) . '">Open dashboard</a> ' : '' )
				. '<a class="ssm-btn' . ( $work ? ' ssm-btn-secondary' : '' ) . '" href="' . esc_url( wp_logout_url( self::dashboard_url() ) ) . '">Log out</a></section>';
			return $out . ( $work ? '' : PublicPages\EntryForm::render() . PublicPages\JudgeScreen::render() ) . '</div>';
		}
		$out .= '<h2 class="ssm-heading">Sports Meet login</h2>';
		if ( isset( $_GET['ssm_login'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$out .= '<p class="ssm-note" role="alert">Could not log in. Check your slip, or ask an admin for a new password.</p>';
		}
		$out .= '<form class="ssm-filter-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_login">' . wp_nonce_field( 'ssm_login', '_wpnonce', true, false );
		foreach ( array( 'log' => array( 'Username', 'text' ), 'pwd' => array( 'Password', 'password' ) ) as $name => $f ) {
			$out .= '<div class="ssm-filter-field" style="flex-basis:100%"><label for="ssm-' . $name . '">' . $f[0] . '</label><input id="ssm-' . $name . '" name="' . $name . '" type="' . $f[1] . '" autocapitalize="none" required></div>';
		}
		return $out . '<button class="ssm-btn" type="submit" style="width:100%">Log in</button></form></section></div>';
	}

	/** Audit entries never contain a person's name. */
	public static function audit( string $action, int $user_id ): void {
		( new AuditLogger( new AuditRepository() ) )->record( $action, 'user', $user_id );
	}
}
