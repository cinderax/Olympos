<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** Relay team approval state and start lists. Teams made in WP Admin count as approved. */
final class Migration0012 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$teams = Tables::teams();
		if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$teams} LIKE 'status'" ) ) { // phpcs:ignore
			$wpdb->query( "ALTER TABLE {$teams} ADD status varchar(10) NOT NULL DEFAULT 'approved'" ); // phpcs:ignore
		}
		$table   = Tables::start_list();
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  round_id bigint(20) unsigned NOT NULL,
  competitor_id bigint(20) unsigned NOT NULL,
  house_id bigint(20) unsigned NOT NULL,
  heat smallint(5) unsigned NOT NULL,
  lane smallint(5) unsigned NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY round_competitor (round_id,competitor_id)
) {$charset};" );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table || ! $wpdb->get_var( "SHOW COLUMNS FROM {$teams} LIKE 'status'" ) ) { // phpcs:ignore
			throw new \RuntimeException( 'Could not set up relay approval and start lists.' );
		}
	}
}
