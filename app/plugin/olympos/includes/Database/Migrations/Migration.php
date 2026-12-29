<?php
namespace SchoolSportsMeet\Database\Migrations;

defined( 'ABSPATH' ) || exit;

interface Migration {

	/** Apply this migration. Throw on failure. Must be safe to run twice. */
	public function up( \wpdb $wpdb ): void;
}
