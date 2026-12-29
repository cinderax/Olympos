<?php
// Run with: wp eval-file tests/staff-test.php  (throwaway site only)
use SchoolSportsMeet\Staff;
$ok = $bad = 0;
$t  = function ( $name, $pass ) use ( &$ok, &$bad ) { $pass ? $ok++ : $bad++; if ( ! $pass ) echo "FAIL $name\n"; };
Staff::install_roles();
$make = fn( $login, $role ) => wp_insert_user( array( 'user_login' => $login, 'user_pass' => 'mango-river-tiger-47', 'role' => $role ) );
$cap  = $make( 'cap1', 'ssm_captain' );
$mt   = $make( 'meet1', 'ssm_meet_teacher' );
$t( 'captain has no plugin access', ! user_can( $cap, 'ssm_access' ) );
$t( 'meet teacher can approve', user_can( $mt, 'ssm_approve_results' ) );
$t( 'meet teacher has no settings permission', ! user_can( $mt, 'ssm_manage_settings' ) );
$t( 'login works', wp_authenticate( 'cap1', 'mango-river-tiger-47' ) instanceof WP_User );
update_user_meta( $cap, 'ssm_disabled', 1 );
$t( 'disabled is refused', is_wp_error( wp_authenticate( 'cap1', 'mango-river-tiger-47' ) ) );
delete_user_meta( $cap, 'ssm_disabled' );
for ( $i = 0; $i < 5; $i++ ) { wp_authenticate( 'cap1', 'wrong' ); }
$t( 'locked after five failures', is_wp_error( wp_authenticate( 'cap1', 'mango-river-tiger-47' ) ) );
$t( 'others are not locked', wp_authenticate( 'meet1', 'mango-river-tiger-47' ) instanceof WP_User );
delete_transient( Staff::fail_key( 'cap1' ) );
$t( 'admin is not staff', ! Staff::is_staff( get_userdata( 1 ) ) );
$t( 'password shape', (bool) preg_match( '/^[a-z]+-[a-z]+-[a-z]+-\d\d$/', Staff::password() ) );
wp_set_current_user( $cap );
$t( 'login page holds the work when there is no dashboard page', ! str_contains( do_shortcode( '[ssm_login]' ), 'Open dashboard' ) );
$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'dashboard', 'post_title' => 'Dashboard', 'post_content' => '[ssm_dashboard]' ) );
if ( 'dashboard' === get_post_field( 'post_name', $page ) ) {
	$t( 'login page links to the dashboard', str_contains( do_shortcode( '[ssm_login]' ), 'Open dashboard' ) );
	$t( 'dashboard does not link to itself', ! str_contains( do_shortcode( '[ssm_dashboard]' ), 'Open dashboard' ) );
}
wp_delete_post( $page, true );
wp_set_current_user( 0 );
$t( 'dashboard asks visitors to log in', str_contains( do_shortcode( '[ssm_dashboard]' ), 'name="pwd"' ) );
echo "STAFF RESULT: $ok passed, $bad failed\n";
