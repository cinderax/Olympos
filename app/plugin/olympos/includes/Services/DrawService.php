<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Domain\Draw;
use SchoolSportsMeet\Repository\{AuditRepository, EntryRepository, EventRepository, LookupRepository, ParticipantRepository, ResultSetRepository, RoundRepository, StartListRepository, TeamRepository};

defined( 'ABSPATH' ) || exit;

/** Draws the first round of a locked event from its approved entries. */
final class DrawService {

	public static function is_relay( array $event ): bool {
		$type = ( new LookupRepository( 'event_types' ) )->find( (int) $event['event_type_id'] );
		return $type && (int) $type['is_relay'];
	}

	/** @return array<int, int> competitor id => house id */
	private function competitors( array $event ): array {
		if ( self::is_relay( $event ) ) {
			$teams = array_filter( ( new TeamRepository() )->for_event( (int) $event['id'] ), fn( $t ) => 'approved' === $t['status'] );
			return array_map( 'intval', array_column( $teams, 'house_id', 'id' ) );
		}
		return ( new EntryRepository() )->approved_for_event( (int) $event['id'] );
	}

	public function generate( int $round_id, int $lanes ): string {
		if ( ! current_user_can( Capabilities::MANAGE_EVENTS ) ) {
			return 'You cannot make start lists.';
		}
		$round = ( new RoundRepository() )->find( $round_id );
		$event = $round ? ( new EventRepository() )->find( (int) $round['event_id'] ) : null;
		if ( ! $event || 'active' !== $event['status'] || ! $event['entries_locked_at'] ) {
			return 'Lock the event entries first.';
		}
		if ( (int) ( new RoundRepository() )->for_event( (int) $event['id'] )[0]['id'] !== $round_id ) {
			return 'Only the first round can be drawn automatically.';
		}
		if ( ( new ResultSetRepository() )->count_for_round( $round_id ) > 0 ) {
			return 'Results have been started, so the draw cannot change.';
		}
		$rows = Draw::heats( $this->competitors( $event ), max( 1, min( 100, $lanes ) ), static function ( array $list ): array {
			for ( $i = count( $list ) - 1; $i > 0; $i-- ) {
				$j = random_int( 0, $i );
				list( $list[ $i ], $list[ $j ] ) = array( $list[ $j ], $list[ $i ] );
			}
			return $list;
		} );
		if ( ! $rows ) {
			return 'There are no approved entries to draw.';
		}
		if ( ! ( new StartListRepository() )->replace( $round_id, $rows ) ) {
			return 'The start list could not be saved.';
		}
		( new AuditLogger( new AuditRepository() ) )->record( 'startlist.drawn', 'round', $round_id, (int) $event['edition_id'] );
		return '';
	}

	/** @return array<int, string> competitor id => display text, names formatted by $mode */
	public static function labels( array $event, array $ids, string $mode ): array {
		$people = new ParticipantRepository();
		$out    = array();
		if ( self::is_relay( $event ) ) {
			foreach ( ( new TeamRepository() )->for_event( (int) $event['id'] ) as $t ) {
				$out[ (int) $t['id'] ] = $t['name'];
			}
			return $out;
		}
		foreach ( $people->find_many( $ids ) as $id => $p ) {
			$out[ (int) $id ] = \SchoolSportsMeet\Support\NameFormatter::display( $p['display_name'], $mode );
		}
		return $out;
	}
}
