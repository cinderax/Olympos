<?php
/**
 * Minimal PSR-4 style autoloader for the SchoolSportsMeet namespace.
 * SchoolSportsMeet\Admin\Pages\HousesPage  ->  includes/Admin/Pages/HousesPage.php
 *
 * @package SchoolSportsMeet
 */

defined( 'ABSPATH' ) || defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'SchoolSportsMeet\\';
		if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = SSM_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
