<?php
/**
 * Plugin Name:       Olympos
 * Description:       Manages an annual inter-house athletics Sports Meet: editions, houses, events, timetable, result approval and house standings.
 * Version:           1.4.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            School ICT Society
 * License:           GPL-2.0-or-later
 * Text Domain:       olympos
 *
 * @package SchoolSportsMeet
 */

defined( 'ABSPATH' ) || exit;

define( 'SSM_VERSION', '1.4.0' );
define( 'SSM_PLUGIN_FILE', __FILE__ );
define( 'SSM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SSM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once SSM_PLUGIN_DIR . 'includes/autoload.php';

register_activation_hook( __FILE__, array( \SchoolSportsMeet\Activator::class, 'activate' ) );
add_action( 'plugins_loaded', array( \SchoolSportsMeet\Plugin::class, 'boot' ) );
