<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** Entry workflow: draft, submitted, approved, returned (with a reason). */
final class Migration0009 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$table = Tables::entries();
		if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$table} LIKE 'return_note'" ) ) { // phpcs:ignore
			$wpdb->query( "ALTER TABLE {$table} ADD return_note varchar(191) NOT NULL DEFAULT ''" ); // phpcs:ignore
		}
		$wpdb->query( "UPDATE {$table} SET status = 'draft' WHERE status = 'pending'" ); // phpcs:ignore
	}
}
