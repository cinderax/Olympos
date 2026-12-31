<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\ResetRepository;
use SchoolSportsMeet\Staff;

defined( 'ABSPATH' ) || exit;

/** Returns the plugin to a fresh install: every meet, record, setting and history entry goes. */
final class DataResetService {

	/** Needed by WordPress to keep the tables and staff roles in step. */
	private const KEEP = array( 'ssm_db_version', 'ssm_caps_version' );

	/** @return string '' on success, otherwise what went wrong. */
	public function run( bool $delete_accounts ): string {
		$repo = new ResetRepository();
		if ( ! $repo->empty_tables() ) {
			return 'Some data could not be deleted. Try again.';
		}
		foreach ( $repo->option_names() as $name ) {
			if ( ! in_array( $name, self::KEEP, true ) ) {
				delete_option( $name );
			}
		}
		if ( $delete_accounts ) {
			$this->delete_staff();
		}
		foreach ( array( 'ssm_house', 'ssm_disabled', 'ssm_events' ) as $key ) {
			delete_metadata( 'user', 0, $key, '', true );
		}
		wp_cache_flush();
		return '';
	}

	/** Only accounts whose roles are all Sports Meet staff roles. Never yourself or anyone with another role. */
	private function delete_staff(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$roles = array_keys( Staff::ROLES );
		foreach ( get_users( array( 'role__in' => $roles ) ) as $user ) {
			if ( $user->ID !== get_current_user_id() && ! array_diff( $user->roles, $roles ) ) {
				wp_delete_user( $user->ID, get_current_user_id() );
			}
		}
	}
}
