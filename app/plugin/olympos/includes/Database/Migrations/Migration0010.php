<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** Event-by-event entry lock: a UTC time when locked, NULL while open. */
final class Migration0010 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$table = Tables::events();
		if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$table} LIKE 'entries_locked_at'" ) ) { // phpcs:ignore
			if ( false === $wpdb->query( "ALTER TABLE {$table} ADD entries_locked_at datetime DEFAULT NULL" ) ) { // phpcs:ignore
				throw new \RuntimeException( 'Could not add entries_locked_at.' );
			}
		}
	}
}
