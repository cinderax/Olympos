<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Results: a versioned result set per round, and its rows.
 *
 * A round can have many result sets over time (corrections), but at most ONE is published at a time:
 * published_flag is 1 for that set and NULL for all others, and the unique key on
 * (round_id, published_flag) makes "one published set per round" a database guarantee.
 */
final class Migration0005 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$charset = $wpdb->get_charset_collate();
		$sets    = Tables::result_sets();
		$results = Tables::results();

		$statements = array();

		$statements[] = "CREATE TABLE {$sets} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  round_id bigint(20) unsigned NOT NULL,
  version smallint(5) unsigned NOT NULL DEFAULT 1,
  status varchar(12) NOT NULL DEFAULT 'draft',
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  submitted_by bigint(20) unsigned NULL DEFAULT NULL,
  submitted_at datetime NULL DEFAULT NULL,
  reviewed_by bigint(20) unsigned NULL DEFAULT NULL,
  reviewed_at datetime NULL DEFAULT NULL,
  review_note varchar(500) NULL DEFAULT NULL,
  published_flag tinyint(1) NULL DEFAULT NULL,
  ruleset_id bigint(20) unsigned NULL DEFAULT NULL,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY round_version (round_id,version),
  UNIQUE KEY round_published (round_id,published_flag),
  KEY status (status)
) {$charset};";

		$statements[] = "CREATE TABLE {$results} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  result_set_id bigint(20) unsigned NOT NULL,
  participant_id bigint(20) unsigned NULL DEFAULT NULL,
  team_id bigint(20) unsigned NULL DEFAULT NULL,
  house_id bigint(20) unsigned NOT NULL,
  position smallint(5) unsigned NULL DEFAULT NULL,
  outcome varchar(10) NOT NULL DEFAULT 'finished',
  performance_value bigint(20) unsigned NULL DEFAULT NULL,
  rank_value smallint(5) unsigned NULL DEFAULT NULL,
  awarded_points decimal(6,2) NULL DEFAULT NULL,
  medal varchar(6) NULL DEFAULT NULL,
  score_note varchar(10) NULL DEFAULT NULL,
  sort_order smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY result_set_id (result_set_id),
  KEY house_id (house_id),
  KEY participant_id (participant_id),
  KEY team_id (team_id)
) {$charset};";

		foreach ( $statements as $statement ) {
			dbDelta( $statement );
		}

		foreach ( array( $sets, $results ) as $table ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				throw new \RuntimeException( "Table {$table} could not be created." );
			}
		}
	}
}
