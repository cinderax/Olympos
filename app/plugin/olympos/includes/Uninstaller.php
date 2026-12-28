<?php
namespace SchoolSportsMeet;

use SchoolSportsMeet\Database\Tables;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

final class Uninstaller {

	public static function run(): void {
		if ( ! Settings::get( 'delete_data_on_uninstall', false ) ) {
			return; // Default: keep every edition and result as the school's archive.
		}

		global $wpdb;
		foreach ( Tables::all() as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB
		}

		Capabilities::uninstall();

		delete_option( 'ssm_db_version' );
		delete_option( 'ssm_caps_version' );
		delete_option( Settings::OPTION );
		// Everything else the plugin stored under its own prefix: rules, caches and staged imports.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ssm\\_%' OR option_name LIKE '\\_transient\\_ssm\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ssm\\_%'" ); // phpcs:ignore WordPress.DB
		foreach ( array( 'ssm_house', 'ssm_disabled', 'ssm_events' ) as $key ) {
			delete_metadata( 'user', 0, $key, '', true );
		}
	}
}
