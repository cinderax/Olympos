<?php
namespace SchoolSportsMeet\Database\Migrations;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** Optional pinned announcements and attachment links. */
final class Migration0007 implements Migration {

	public function up( \wpdb $wpdb ): void {
		$charset = $wpdb->get_charset_collate();
		$table = Tables::announcements();
		$sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  edition_id bigint(20) unsigned NOT NULL,
  title varchar(190) NOT NULL,
  body text NOT NULL,
  priority varchar(12) NOT NULL DEFAULT 'normal',
  status varchar(12) NOT NULL DEFAULT 'draft',
  publish_at datetime NULL DEFAULT NULL,
  expires_at datetime NULL DEFAULT NULL,
  link_url varchar(500) NULL DEFAULT NULL,
  attachment_id bigint(20) unsigned NULL DEFAULT NULL,
  is_pinned tinyint(1) NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  row_version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY edition_status (edition_id,status,publish_at)
) {$charset};";
		dbDelta( $sql );
	}
}
