<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** Dates of birth (staff only) and event entries. */
final class Migration0008 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$athletes = Tables::participants();
		if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$athletes} LIKE 'date_of_birth'" ) ) { // phpcs:ignore
			$wpdb->query( "ALTER TABLE {$athletes} ADD date_of_birth date NULL DEFAULT NULL" ); // phpcs:ignore
		}
		$table = Tables::entries();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  participant_id bigint(20) unsigned NOT NULL,
  house_id bigint(20) unsigned NOT NULL,
  status varchar(12) NOT NULL DEFAULT 'pending',
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY event_athlete (event_id,participant_id),
  KEY house (edition_id,house_id)
) {$wpdb->get_charset_collate()};"
		);
	}
}
