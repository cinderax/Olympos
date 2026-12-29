<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Scoring rules: rulesets, the points table, and the edition's active ruleset.
 */
final class Migration0004 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$charset  = $wpdb->get_charset_collate();
		$rulesets = Tables::scoring_rulesets();
		$points   = Tables::scoring_points();
		$editions = Tables::editions();

		$statements = array();

		$statements[] = "CREATE TABLE {$rulesets} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  name varchar(100) NOT NULL,
  version smallint(5) unsigned NOT NULL DEFAULT 1,
  basis varchar(20) NOT NULL DEFAULT 'points',
  tie_policy varchar(14) NOT NULL DEFAULT 'share_full',
  entrant_cap tinyint(3) unsigned NULL DEFAULT NULL,
  locked_at datetime NULL DEFAULT NULL,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY edition_id (edition_id)
) {$charset};";

		$statements[] = "CREATE TABLE {$points} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  ruleset_id bigint(20) unsigned NOT NULL,
  scope varchar(10) NOT NULL,
  age_group_id bigint(20) unsigned NOT NULL DEFAULT 0,
  position tinyint(3) unsigned NOT NULL,
  points decimal(6,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY  (id),
  UNIQUE KEY slot (ruleset_id,scope,age_group_id,position)
) {$charset};";

		foreach ( $statements as $statement ) {
			dbDelta( $statement );
		}

		// The edition remembers which ruleset applies. Added explicitly so existing data is never touched.
		$has_column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$editions} LIKE %s", 'scoring_ruleset_id' ) ); // phpcs:ignore WordPress.DB
		if ( null === $has_column ) {
			$wpdb->query( "ALTER TABLE {$editions} ADD COLUMN scoring_ruleset_id bigint(20) unsigned NULL DEFAULT NULL" ); // phpcs:ignore WordPress.DB
		}

		foreach ( array( $rulesets, $points ) as $table ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				throw new \RuntimeException( "Table {$table} could not be created." );
			}
		}
		if ( null === $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$editions} LIKE %s", 'scoring_ruleset_id' ) ) ) { // phpcs:ignore WordPress.DB
			throw new \RuntimeException( 'The editions table could not be updated.' );
		}
	}
}
