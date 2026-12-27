<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Data is KEPT unless "Delete all data on uninstall" was ticked in Sports Meet > Settings.
 *
 * @package SchoolSportsMeet
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

define( 'SSM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once SSM_PLUGIN_DIR . 'includes/autoload.php';

\SchoolSportsMeet\Uninstaller::run();
