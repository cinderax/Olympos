<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Foundation tables: editions, houses, audit log.
 * Later migrations add events, rounds, schedule, participants, results, scoring, announcements
 * (see docs/SCHEMA.md). dbDelta needs this exact formatting: one column per line,
 * two spaces after PRIMARY KEY, KEY (not INDEX), lowercase types.
 */
final class Migration0001 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$charset = $wpdb->get_charset_collate();
		$editions = Tables::editions();
		$houses   = Tables::houses();
		$audit    = Tables::audit_log();

		$statements = array();

		$statements[] = "CREATE TABLE {$editions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(190) NOT NULL,
  slug varchar(190) NOT NULL,
  edition_year smallint(5) unsigned NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'setup',
  timezone varchar(64) NOT NULL DEFAULT 'Asia/Colombo',
  starts_at datetime NULL DEFAULT NULL,
  ends_at datetime NULL DEFAULT NULL,
  countdown_at datetime NULL DEFAULT NULL,
  is_current tinyint(1) NULL DEFAULT NULL,
  public_visible tinyint(1) NOT NULL DEFAULT 0,
  name_display varchar(10) NOT NULL DEFAULT 'full',
  description text NULL,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug),
  UNIQUE KEY is_current (is_current),
  KEY status (status)
) {$charset};";

		$statements[] = "CREATE TABLE {$houses} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  name varchar(100) NOT NULL,
  short_code varchar(10) NOT NULL,
  colour varchar(7) NOT NULL DEFAULT '#444444',
  emblem_id bigint(20) unsigned NULL DEFAULT NULL,
  motto varchar(255) NULL DEFAULT NULL,
  description text NULL,
  captain_name varchar(120) NULL DEFAULT NULL,
  vice_captain_name varchar(120) NULL DEFAULT NULL,
  sort_order smallint(5) unsigned NOT NULL DEFAULT 0,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY edition_code (edition_id,short_code),
  UNIQUE KEY edition_name (edition_id,name),
  KEY edition_sort (edition_id,sort_order)
) {$charset};";

		$statements[] = "CREATE TABLE {$audit} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NULL DEFAULT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(60) NOT NULL,
  object_type varchar(40) NOT NULL,
  object_id bigint(20) unsigned NULL DEFAULT NULL,
  old_values longtext NULL,
  new_values longtext NULL,
  note text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY object_ref (object_type,object_id),
  KEY edition_id (edition_id),
  KEY user_id (user_id),
  KEY created_at (created_at)
) {$charset};";

		foreach ( $statements as $statement ) {
			dbDelta( $statement );
		}

		foreach ( array( $editions, $houses, $audit ) as $table ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				throw new \RuntimeException( "Table {$table} could not be created." );
			}
		}
	}
}
