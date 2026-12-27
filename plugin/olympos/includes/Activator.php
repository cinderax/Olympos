<?php
namespace SchoolSportsMeet;

use SchoolSportsMeet\Database\Migrator;

defined( 'ABSPATH' ) || exit;

final class Activator {

	public static function activate(): void {
		( new Migrator() )->run();
		Capabilities::install();
	}
}
