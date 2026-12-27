<?php
namespace SchoolSportsMeet;

defined( 'ABSPATH' ) || defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Plugin-wide settings (one option row). Edition-specific settings live on the edition.
 */
final class Settings {

	public const OPTION = 'ssm_settings';

	/** @return array<string, mixed> */
	public static function defaults(): array {
		return array(
			'delete_data_on_uninstall' => false,
			'school_name'              => 'School Sports Meet',
			'school_logo_id'           => 0,
			'hero_image_id'            => 0,
			'welcome_message'          => '',
			'public_about'             => '',
			'organizing_committee'     => '',
			'public_contact'           => '',
			'school_records'           => '',
			'social_facebook'          => '',
			'social_instagram'         => '',
			'social_website'           => '',
		);
	}

	/** @return array<string, mixed> */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	public static function get( string $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/** @param array<string, mixed> $values */
	public static function update( array $values ): void {
		$clean = array_intersect_key( array_merge( self::all(), $values ), self::defaults() );
		update_option( self::OPTION, $clean, true );
	}
}
