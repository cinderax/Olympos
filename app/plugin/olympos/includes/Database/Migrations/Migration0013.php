<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** Field attempts, house awards, and relay columns on change requests. */
final class Migration0013 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$charset  = $wpdb->get_charset_collate();
		$awards   = Tables::house_awards();
		$attempts = Tables::attempts();
		$changes  = Tables::change_requests();
		dbDelta( "CREATE TABLE {$awards} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  house_id bigint(20) unsigned NOT NULL,
  points int(10) unsigned NOT NULL,
  reason varchar(191) NOT NULL DEFAULT '',
  award_key varchar(64) DEFAULT NULL,
  created_by bigint(20) unsigned NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY edition_award (edition_id,award_key),
  KEY edition_house (edition_id,house_id)
) {$charset};" );
		dbDelta( "CREATE TABLE {$attempts} (
  set_id bigint(20) unsigned NOT NULL,
  competitor_id bigint(20) unsigned NOT NULL,
  marks varchar(191) NOT NULL DEFAULT '',
  PRIMARY KEY  (set_id,competitor_id)
) {$charset};" );
		foreach ( array( 'team_id' => 'bigint(20) unsigned', 'leg' => 'smallint(5) unsigned' ) as $column => $type ) {
			if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$changes} LIKE '{$column}'" ) ) { // phpcs:ignore
				$wpdb->query( "ALTER TABLE {$changes} ADD {$column} {$type} NOT NULL DEFAULT 0" ); // phpcs:ignore
			}
		}
		foreach ( array( $awards, $attempts ) as $table ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
				throw new \RuntimeException( 'Could not create the awards or attempts table.' );
			}
		}
	}
}
