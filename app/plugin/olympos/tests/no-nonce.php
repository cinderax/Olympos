<?php
// TEST ONLY. Makes every anti-forgery token pass, so permission-test.php can check permissions alone.
defined( 'WP_CLI' ) || exit; // Never runs from a web address.
define( 'WP_ADMIN', true );
function check_admin_referer() {
	return 1;
}
