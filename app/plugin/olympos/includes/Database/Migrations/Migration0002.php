<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Event structure and timetable: event types, age groups, divisions, venues, events,
 * rounds (heats/finals) and schedule entries.
 */
final class Migration0002 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$charset = $wpdb->get_charset_collate();

		$event_types = Tables::lookup( 'event_types' );
		$age_groups  = Tables::lookup( 'age_groups' );
		$divisions   = Tables::lookup( 'divisions' );
		$venues      = Tables::lookup( 'venues' );
		$events      = Tables::events();
		$rounds      = Tables::rounds();
		$schedule    = Tables::schedule_entries();

		$statements = array();

		$statements[] = "CREATE TABLE {$event_types} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  name varchar(100) NOT NULL,
  measure varchar(10) NOT NULL DEFAULT 'time',
  rank_order varchar(12) NOT NULL DEFAULT 'lowest_wins',
  is_relay tinyint(1) NOT NULL DEFAULT 0,
  sort_order smallint(5) unsigned NOT NULL DEFAULT 0,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY edition_name (edition_id,name),
  KEY edition_sort (edition_id,sort_order)
) {$charset};";

		foreach ( array( $age_groups, $divisions, $venues ) as $table ) {
			$statements[] = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  name varchar(100) NOT NULL,
  sort_order smallint(5) unsigned NOT NULL DEFAULT 0,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY edition_name (edition_id,name),
  KEY edition_sort (edition_id,sort_order)
) {$charset};";
		}

		$statements[] = "CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  code varchar(20) NOT NULL,
  name varchar(190) NOT NULL,
  event_type_id bigint(20) unsigned NOT NULL,
  age_group_id bigint(20) unsigned NULL DEFAULT NULL,
  division_id bigint(20) unsigned NULL DEFAULT NULL,
  status varchar(12) NOT NULL DEFAULT 'active',
  sort_order smallint(5) unsigned NOT NULL DEFAULT 0,
  notes text NULL,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY edition_code (edition_id,code),
  KEY edition_sort (edition_id,sort_order),
  KEY event_type_id (event_type_id),
  KEY age_group_id (age_group_id),
  KEY division_id (division_id)
) {$charset};";

		$statements[] = "CREATE TABLE {$rounds} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  kind varchar(10) NOT NULL DEFAULT 'single',
  name varchar(100) NOT NULL,
  sequence smallint(5) unsigned NOT NULL DEFAULT 1,
  counts_for_scoring tinyint(1) NOT NULL DEFAULT 1,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY event_seq (event_id,sequence)
) {$charset};";

		$statements[] = "CREATE TABLE {$schedule} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  round_id bigint(20) unsigned NOT NULL,
  venue_id bigint(20) unsigned NULL DEFAULT NULL,
  starts_at datetime NOT NULL,
  ends_at datetime NULL DEFAULT NULL,
  status varchar(12) NOT NULL DEFAULT 'scheduled',
  public_note varchar(255) NULL DEFAULT NULL,
  sequence smallint(5) unsigned NOT NULL DEFAULT 0,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY round_id (round_id),
  KEY starts_at (starts_at),
  KEY venue_id (venue_id)
) {$charset};";

		foreach ( $statements as $statement ) {
			dbDelta( $statement );
		}

		foreach ( array( $event_types, $age_groups, $divisions, $venues, $events, $rounds, $schedule ) as $table ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				throw new \RuntimeException( "Table {$table} could not be created." );
			}
		}
	}
}
