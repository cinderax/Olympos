<?php
// Attacks the plugin. Throwaway site only, after tests/seed.php and tests/meet-test.php:
// wp --require=tests/as-admin.php eval-file tests/security-test.php --user=<admin>
defined( 'WP_CLI' ) || exit; // Never runs from a web address.
use SchoolSportsMeet\{Capabilities, Staff, Uninstaller};
use SchoolSportsMeet\Database\Tables;
use SchoolSportsMeet\Services\{AwardService, AuditLogger};

global $wpdb;
$ok = $bad = 0;
$t  = function ( $name, $pass, $got = '' ) use ( &$ok, &$bad ) { $pass ? $ok++ : $bad++; if ( ! $pass ) echo "FAIL $name $got\n"; };
$admin = get_current_user_id();
$ed    = (int) $wpdb->get_var( 'SELECT id FROM ' . Tables::editions() );
$make  = function ( $login, $role ) { $u = get_user_by( 'login', $login ); return $u ? $u->ID : wp_insert_user( array( 'user_login' => $login, 'user_pass' => 'mango-river-tiger-44', 'role' => $role ) ); };
$who   = array( 'visitor' => 0, 'captain' => $make( 'sec_captain', 'ssm_captain' ), 'house teacher' => $make( 'sec_teacher', 'ssm_house_teacher' ), 'judge' => $make( 'sec_judge', 'ssm_judge' ) );

// 1. House staff and judges hold no plugin permissions.
foreach ( array_slice( $who, 1, null, true ) as $label => $id ) {
	$held = array_filter( Capabilities::all(), fn( $c ) => user_can( $id, $c ) );
	$t( "$label has no permissions", ! $held, implode( ',', $held ) );
}

// 2. Every form handler refuses a forged request, whoever sends it.
add_filter( 'wp_die_handler', fn() => function () { throw new RuntimeException( 'died' ); }, 99 );
$fingerprint = function () use ( $wpdb ) {
	$out = array();
	foreach ( Tables::all() as $table ) {
		$out[] = $wpdb->get_var( "CHECKSUM TABLE {$table}", 1 );
	}
	return implode( ',', $out );
};
$before = $fingerprint();
$hooks  = array_filter( array_keys( $GLOBALS['wp_filter'] ), fn( $h ) => str_starts_with( $h, 'admin_post_' ) && str_contains( $h, 'ssm_' ) );
$t( 'admin forms are loaded', count( $hooks ) > 40, (string) count( $hooks ) );
$t( 'only login is open to visitors', array( 'admin_post_nopriv_ssm_login' ) === array_values( array_filter( $hooks, fn( $h ) => str_contains( $h, 'nopriv' ) ) ) );
foreach ( $who as $label => $id ) {
	wp_set_current_user( $id );
	foreach ( $hooks as $hook ) {
		$_POST    = array( 'action' => substr( $hook, 11 ), 'id' => 1, 'do' => 'submit' );
		$_REQUEST = $_POST;
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$died = false;
		ob_start();
		try {
			do_action( $hook );
		} catch ( RuntimeException $e ) {
			$died = true;
		}
		ob_end_clean();
		$t( "$label refused by $hook", $died );
	}
}
$_POST = $_REQUEST = array();
$t( 'forged requests changed nothing', $fingerprint() === $before );

// 3. The login lockout holds when the email address is used instead of the username.
wp_set_current_user( 0 );
wp_update_user( array( 'ID' => $who['captain'], 'user_email' => 'cap@example.test' ) );
for ( $i = 0; $i < 6; $i++ ) {
	wp_authenticate( 'cap@example.test', 'wrong' );
}
$r = wp_authenticate( 'cap@example.test', 'mango-river-tiger-44' );
$t( 'locked by email', is_wp_error( $r ) );
$r = wp_authenticate( 'sec_captain', 'mango-river-tiger-44' );
$t( 'same lock by username', is_wp_error( $r ) );

// 4. Staff cannot have application passwords, which would outlive disabling the account.
foreach ( array_slice( $who, 1, null, true ) as $label => $id ) {
	$t( "no application passwords for $label", ! apply_filters( 'wp_is_application_passwords_available_for_user', true, get_userdata( $id ) ) );
}

// 5. Typed text is never run as HTML.
wp_set_current_user( $admin );
$evil  = '"><script>alert(1)</script>';
$house = (int) $wpdb->get_var( 'SELECT id FROM ' . Tables::houses() );
( new AwardService() )->give( $ed, $house, '1', $evil );
update_option( 'ssm_champions_' . $ed, array( 1 => array( 'name' => $evil, 'who' => 'athlete', 'types' => array( 1 ), 'split' => 0, 'method' => 'firsts', 'min_first' => 0 ) ) );
$wpdb->query( $wpdb->prepare( 'UPDATE ' . Tables::events() . ' SET name = %s LIMIT 1', $evil ) );
$wpdb->query( $wpdb->prepare( 'UPDATE ' . Tables::attempts() . ' SET marks = %s', $evil ) );
foreach ( array( 'Awards', 'Champions', 'MeetDesk', 'StartLists', 'Judges', 'EntryLocks', 'ChangeRequests' ) as $screen ) {
	$class = "SchoolSportsMeet\\Admin\\{$screen}Screen";
	ob_start();
	( new $class() )->render();
	$t( "$screen escapes text", ! str_contains( ob_get_clean(), '<script>alert' ) );
}

// 6. The audit log holds no athlete names, admission numbers or typed reasons.
$log   = implode( ' ', array_map( fn( $r ) => implode( ' ', $r ), $wpdb->get_results( 'SELECT * FROM ' . Tables::audit_log(), ARRAY_A ) ) );
$names = $wpdb->get_col( 'SELECT display_name FROM ' . Tables::participants() );
$t( 'athletes exist for the check', count( $names ) > 5 );
$t( 'no names in audit', ! array_filter( $names, fn( $n ) => str_contains( $log, $n ) ) );
$t( 'no reasons in audit', ! str_contains( $log, 'Injured' ) && ! str_contains( $log, 'alert(1)' ) );

// 7. A hidden meet gives the public nothing.
wp_set_current_user( 0 );
$wpdb->update( Tables::editions(), array( 'public_visible' => 0 ), array( 'id' => $ed ) );
wp_cache_flush();
$t( 'hidden meet countdown is empty', ! str_contains( do_shortcode( '[ssm_countdown]' ), 'data-' ) || str_contains( do_shortcode( '[ssm_countdown]' ), 'ssm-empty' ) );
$t( 'hidden meet has no standings', ! str_contains( do_shortcode( '[ssm_standings]' ), '<table' ) );
$wpdb->update( Tables::editions(), array( 'public_visible' => 1 ), array( 'id' => $ed ) );
$public = do_shortcode( '[ssm_results]' ) . do_shortcode( '[ssm_standings]' ) . do_shortcode( '[ssm_home]' );
$refs   = $wpdb->get_col( 'SELECT school_ref FROM ' . Tables::participants() . " WHERE school_ref <> ''" );
$t( 'no admission numbers or birth dates in public pages', ! array_filter( $refs, fn( $r ) => preg_match( '/>\s*' . preg_quote( $r, '/' ) . '\s*</', $public ) ) && ! str_contains( $public, '2015-05-05' ) );

// Search boxes on public pages cannot break out of the page.
foreach ( array( 'ssm_q', 'ssm_day', 'ssm_rq' ) as $key ) {
	$_GET[ $key ] = '" onmouseover="alert(2)';
}
$t( 'public filters escape input', ! str_contains( do_shortcode( '[ssm_timetable]' ) . do_shortcode( '[ssm_results]' ), '" onmouseover="alert(2)' ) );
$_GET = array();

// 8. "Delete all data" really deletes it. Destroys the site's data, so it runs last.
wp_set_current_user( $admin );
update_option( SchoolSportsMeet\Settings::OPTION, array( 'delete_data_on_uninstall' => true ) + (array) get_option( SchoolSportsMeet\Settings::OPTION, array() ) );
update_user_meta( $who['captain'], 'ssm_house', 'A' );
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', true );
}
require_once SSM_PLUGIN_DIR . 'includes/Uninstaller.php';
Uninstaller::run();
$left = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'ssm\\_%' OR option_name LIKE '\\_transient%\\_ssm\\_%'" );
$t( 'no options left', ! $left, implode( ',', array_slice( $left, 0, 6 ) ) );
$meta = $wpdb->get_col( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE 'ssm\\_%'" );
$t( 'no account data left', ! $meta, implode( ',', $meta ) );
$t( 'no tables left', ! $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'ssm\_%' ) ) );
echo "SECURITY RESULT: $ok passed, $bad failed\n";
