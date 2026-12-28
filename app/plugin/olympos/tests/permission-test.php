<?php
// Throwaway site only: wp --require=tests/no-nonce.php eval-file tests/permission-test.php
// Even with a valid token, staff and visitors must be refused by every admin form.
defined( 'WP_CLI' ) || exit; // Never runs from a web address.
$ok = $bad = 0;
add_filter( 'wp_die_handler', fn() => function () { throw new RuntimeException( 'refused' ); }, 99 );
add_filter( 'wp_redirect', function () { throw new RuntimeException( 'ran' ); } );
$users = array( 'visitor' => 0 );
foreach ( array( 'ssm_captain', 'ssm_house_teacher', 'ssm_judge' ) as $role ) {
	$users[ $role ] = wp_insert_user( array( 'user_login' => "perm_$role", 'user_pass' => wp_generate_password(), 'role' => $role ) );
}
$own = array( 'admin_post_ssm_login', 'admin_post_nopriv_ssm_login', 'admin_post_ssm_entry', 'admin_post_ssm_judge' );
foreach ( array_keys( $GLOBALS['wp_filter'] ) as $hook ) {
	if ( ! str_starts_with( $hook, 'admin_post_ssm_' ) || in_array( $hook, $own, true ) ) {
		continue;
	}
	foreach ( $users as $label => $id ) {
		wp_set_current_user( $id );
		$_POST    = array( 'id' => 1, 'do' => 'create' );
		$_REQUEST = $_POST;
		$got      = 'did nothing';
		ob_start();
		try {
			do_action( $hook );
		} catch ( RuntimeException $e ) {
			$got = $e->getMessage();
		}
		ob_end_clean();
		if ( 'refused' === $got ) {
			++$ok;
		} else {
			++$bad;
			echo "FAIL $label $hook: $got\n";
		}
	}
}
echo "PERMISSION RESULT: $ok passed, $bad failed\n";
