<?php
namespace SchoolSportsMeet\Repository;

use SchoolSportsMeet\Database\Tables;

defined( 'ABSPATH' ) || exit;

/** Deletes everything belonging to the demo meet. The audit log is kept. */
final class DemoRepository {

	public function purge( int $edition_id ): bool {
		global $wpdb;
		$events = $wpdb->prepare( 'SELECT id FROM ' . Tables::events() . ' WHERE edition_id = %d', $edition_id );
		$rounds = 'SELECT id FROM ' . Tables::rounds() . " WHERE event_id IN ($events)";
		$sets   = 'SELECT id FROM ' . Tables::result_sets() . " WHERE round_id IN ($rounds)";
		$teams  = $wpdb->prepare( 'SELECT id FROM ' . Tables::teams() . ' WHERE edition_id = %d', $edition_id );
		$rules  = $wpdb->prepare( 'SELECT id FROM ' . Tables::scoring_rulesets() . ' WHERE edition_id = %d', $edition_id );

		// Children first, so each sub-query can still find its parents.
		$children = array(
			array( Tables::results(), "result_set_id IN ($sets)" ),
			array( Tables::attempts(), "set_id IN ($sets)" ),
			array( Tables::result_sets(), "round_id IN ($rounds)" ),
			array( Tables::start_list(), "round_id IN ($rounds)" ),
			array( Tables::schedule_entries(), "round_id IN ($rounds)" ),
			array( Tables::rounds(), "event_id IN ($events)" ),
			array( Tables::team_members(), "team_id IN ($teams)" ),
			array( Tables::scoring_points(), "ruleset_id IN ($rules)" ),
		);
		foreach ( $children as list( $table, $where ) ) {
			if ( false === $wpdb->query( "DELETE FROM {$table} WHERE {$where}" ) ) { // phpcs:ignore WordPress.DB
				return false;
			}
		}

		$owned = array(
			Tables::events(), Tables::teams(), Tables::scoring_rulesets(), Tables::entries(), Tables::change_requests(),
			Tables::house_awards(), Tables::announcements(), Tables::participants(), Tables::houses(),
			Tables::lookup( 'event_types' ), Tables::lookup( 'age_groups' ), Tables::lookup( 'divisions' ), Tables::lookup( 'venues' ),
		);
		foreach ( $owned as $table ) {
			if ( false === $wpdb->delete( $table, array( 'edition_id' => $edition_id ) ) ) {
				return false;
			}
		}
		return false !== $wpdb->delete( Tables::editions(), array( 'id' => $edition_id ) );
	}
}
