<?php
namespace SchoolSportsMeet\Database;

defined( 'ABSPATH' ) || defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Single place that knows table names. */
final class Tables {

	private static function name( string $suffix ): string {
		global $wpdb;
		return $wpdb->prefix . 'ssm_' . $suffix;
	}

	public static function editions(): string {
		return self::name( 'editions' );
	}

	public static function houses(): string {
		return self::name( 'houses' );
	}

	public static function audit_log(): string {
		return self::name( 'audit_log' );
	}

	public static function events(): string {
		return self::name( 'events' );
	}

	public static function rounds(): string {
		return self::name( 'rounds' );
	}

	public static function schedule_entries(): string {
		return self::name( 'schedule_entries' );
	}

	public static function result_sets(): string {
		return self::name( 'result_sets' );
	}

	public static function results(): string {
		return self::name( 'results' );
	}

	public static function announcements(): string {
		return self::name( 'announcements' );
	}

	public static function scoring_rulesets(): string {
		return self::name( 'scoring_rulesets' );
	}

	public static function scoring_points(): string {
		return self::name( 'scoring_points' );
	}

	public static function entries(): string {
		return self::name( 'entries' );
	}

	public static function change_requests(): string {
		return self::name( 'change_requests' );
	}

	public static function start_list(): string {
		return self::name( 'start_list' );
	}

	public static function house_awards(): string {
		return self::name( 'house_awards' );
	}

	public static function attempts(): string {
		return self::name( 'attempts' );
	}

	public static function participants(): string {
		return self::name( 'participants' );
	}

	public static function teams(): string {
		return self::name( 'teams' );
	}

	public static function team_members(): string {
		return self::name( 'team_members' );
	}

	/** Setup lists share one shape: event_types, age_groups, divisions, venues. */
	public static function lookup( string $key ): string {
		if ( ! in_array( $key, array( 'event_types', 'age_groups', 'divisions', 'venues' ), true ) ) {
			throw new \InvalidArgumentException( 'Unknown setup list: ' . $key );
		}
		return self::name( $key );
	}

	/** @return string[] */
	public static function all(): array {
		return array(
			self::announcements(),
			self::results(),
			self::result_sets(),
			self::scoring_points(),
			self::scoring_rulesets(),
			self::team_members(),
			self::teams(),
			self::participants(),
			self::entries(),
			self::change_requests(),
			self::start_list(),
			self::house_awards(),
			self::attempts(),
			self::schedule_entries(),
			self::rounds(),
			self::events(),
			self::lookup( 'event_types' ),
			self::lookup( 'age_groups' ),
			self::lookup( 'divisions' ),
			self::lookup( 'venues' ),
			self::houses(),
			self::editions(),
			self::audit_log(),
		);
	}
}
