<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** Change requests against locked entries. Holds athlete IDs, never names. */
final class Migration0011 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$table   = Tables::change_requests();
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  house_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  entry_id bigint(20) unsigned NOT NULL,
  participant_id bigint(20) unsigned NOT NULL,
  new_participant_id bigint(20) unsigned NOT NULL DEFAULT 0,
  reason varchar(191) NOT NULL DEFAULT '',
  status varchar(10) NOT NULL DEFAULT 'pending',
  requested_by bigint(20) unsigned NOT NULL,
  decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  decided_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY house_status (house_id,status),
  KEY edition_status (edition_id,status)
) {$charset};" );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			throw new \RuntimeException( 'Could not create the change requests table.' );
		}
	}
}
