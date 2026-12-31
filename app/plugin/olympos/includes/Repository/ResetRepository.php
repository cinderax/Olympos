<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** Empties every plugin table. The tables stay, so the plugin keeps working. */
final class ResetRepository {

	public function empty_tables(): bool {
		global $wpdb;
		foreach ( Tables::all() as $table ) {
			if ( false === $wpdb->query( "DELETE FROM {$table}" ) ) { // phpcs:ignore WordPress.DB
				return false;
			}
		}
		return true;
	}

	/** @return string[] Names of every option and transient the plugin stored. */
	public function option_names(): array {
		global $wpdb;
		$like = array();
		foreach ( array( 'ssm_', '_transient_ssm_', '_transient_timeout_ssm_' ) as $prefix ) {
			$like[] = $wpdb->prepare( 'option_name LIKE %s', $wpdb->esc_like( $prefix ) . '%' );
		}
		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE " . implode( ' OR ', $like ) ); // phpcs:ignore WordPress.DB
	}
}
