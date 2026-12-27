<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Athletes and relay teams.
 *
 * Privacy by design: a participant is only a display name, a house, an optional age group and
 * division, and an optional private school reference (admission number). No date of birth,
 * address, phone, email or photo is stored anywhere.
 */
final class Migration0003 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$charset      = $wpdb->get_charset_collate();
		$participants = Tables::participants();
		$teams        = Tables::teams();
		$members      = Tables::team_members();

		$statements = array();

		$statements[] = "CREATE TABLE {$participants} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  house_id bigint(20) unsigned NOT NULL,
  display_name varchar(120) NOT NULL,
  school_ref varchar(40) NULL DEFAULT NULL,
  age_group_id bigint(20) unsigned NULL DEFAULT NULL,
  division_id bigint(20) unsigned NULL DEFAULT NULL,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY edition_ref (edition_id,school_ref),
  KEY edition_house (edition_id,house_id),
  KEY edition_name (edition_id,display_name),
  KEY age_group_id (age_group_id),
  KEY division_id (division_id)
) {$charset};";

		$statements[] = "CREATE TABLE {$teams} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  house_id bigint(20) unsigned NOT NULL,
  name varchar(100) NOT NULL,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY event_name (event_id,name),
  KEY edition_id (edition_id),
  KEY house_id (house_id)
) {$charset};";

		$statements[] = "CREATE TABLE {$members} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  team_id bigint(20) unsigned NOT NULL,
  participant_id bigint(20) unsigned NOT NULL,
  leg_order tinyint(3) unsigned NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY team_leg (team_id,leg_order),
  UNIQUE KEY team_participant (team_id,participant_id),
  KEY participant_id (participant_id)
) {$charset};";

		foreach ( $statements as $statement ) {
			dbDelta( $statement );
		}

		foreach ( array( $participants, $teams, $members ) as $table ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				throw new \RuntimeException( "Table {$table} could not be created." );
			}
		}
	}
}
