<?php
// Loads the plugin's WP Admin form handlers under WP-CLI, for security-test.php.
defined( 'WP_CLI' ) || exit; // Never runs from a web address.
define( 'WP_ADMIN', true );
