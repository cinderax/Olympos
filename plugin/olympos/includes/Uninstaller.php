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
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ssm_dv_%' OR option_name LIKE '_transient_ssm_pub_%' OR option_name LIKE '_transient_timeout_ssm_pub_%'" ); // phpcs:ignore WordPress.DB
	}
}
