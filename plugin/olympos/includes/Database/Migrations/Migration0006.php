<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Announcements: official notices per edition with priority and publish/expiry windows.
 */
final class Migration0006 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$charset       = $wpdb->get_charset_collate();
		$announcements = Tables::announcements();

		$sql = "CREATE TABLE {$announcements} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  title varchar(190) NOT NULL,
  body text NOT NULL,
  priority varchar(12) NOT NULL DEFAULT 'normal',
  status varchar(12) NOT NULL DEFAULT 'draft',
  publish_at datetime NULL DEFAULT NULL,
  expires_at datetime NULL DEFAULT NULL,
  link_url varchar(500) NULL DEFAULT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY edition_status (edition_id,status,publish_at)
) {$charset};";

		dbDelta( $sql );

		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $announcements ) ) );
		if ( $found !== $announcements ) {
			throw new \RuntimeException( "Table {$announcements} could not be created." );
		}
	}
}
