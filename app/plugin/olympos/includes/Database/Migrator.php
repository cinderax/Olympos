<?php
namespace SchoolSportsMeet\Database;

use SchoolSportsMeet\Database\Migrations\Migration0001;
use SchoolSportsMeet\Database\Migrations\Migration0002;
use SchoolSportsMeet\Database\Migrations\Migration0003;
use SchoolSportsMeet\Database\Migrations\Migration0004;
use SchoolSportsMeet\Database\Migrations\Migration0005;
use SchoolSportsMeet\Database\Migrations\Migration0006;
use SchoolSportsMeet\Database\Migrations\Migration0007;

defined( 'ABSPATH' ) || exit;

/**
 * Versioned schema migrations. The installed version lives in the ssm_db_version option.
 * Add a new MigrationNNNN class and register it below; never edit a released migration.
 */
final class Migrator {

	public const OPTION = 'ssm_db_version';

	/** @var array<int, class-string<Migrations\Migration>> */
	private const MIGRATIONS = array(
		1 => Migration0001::class,
		2 => Migration0002::class,
		3 => Migration0003::class,
		4 => Migration0004::class,
		5 => Migration0005::class,
		6 => Migration0006::class,
		7 => Migration0007::class,
		8 => Migrations\Migration0008::class,
		9 => Migrations\Migration0009::class,
		10 => Migrations\Migration0010::class,
		11 => Migrations\Migration0011::class,
		12 => Migrations\Migration0012::class,
		13 => Migrations\Migration0013::class,
	);

	public static function target_version(): int {
		return max( array_keys( self::MIGRATIONS ) );
	}

	/** Cheap check on every load. A failure must never take the public website down. */
	public function maybe_upgrade(): void {
		if ( (int) get_option( self::OPTION, 0 ) >= self::target_version() ) {
			return;
		}
		if ( get_transient( 'ssm_migration_cooldown' ) ) {
			return;
		}
		try {
			$this->run();
		} catch ( \Throwable $e ) {
			error_log( '[Olympos] Migration failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			set_transient( 'ssm_migration_error', $e->getMessage(), HOUR_IN_SECONDS );
			set_transient( 'ssm_migration_cooldown', 1, 5 * MINUTE_IN_SECONDS );
		}
	}

	/** Run pending migrations under a database lock so two requests cannot migrate at once. */
	public function run(): void {
		global $wpdb;

		$lock = $wpdb->prefix . 'ssm_migrate';
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return;
		}

		try {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			$current    = (int) get_option( self::OPTION, 0 ); // Read after locking.
			$migrations = self::MIGRATIONS;
			ksort( $migrations );
			foreach ( $migrations as $version => $class ) {
				if ( $version <= $current ) {
					continue;
				}
				( new $class() )->up( $wpdb );
				update_option( self::OPTION, $version, true );
			}
			delete_transient( 'ssm_migration_error' );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}
}
