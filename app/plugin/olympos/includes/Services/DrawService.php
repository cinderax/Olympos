<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Domain\Draw;
use SchoolSportsMeet\Repository\{AuditRepository, EntryRepository, EventRepository, LookupRepository, ParticipantRepository, ResultRepository, ResultSetRepository, RoundRepository, StartListRepository, TeamRepository};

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

	/** @return array<int, array> the event's rounds of one stage; 'first' is heats, else semis, else the only round */
	public static function stage( int $event_id, string $which = 'first' ): array {
		$by = array();
		foreach ( ( new RoundRepository() )->for_event( $event_id ) as $r ) {
			$by[ 'single' === $r['kind'] ? 'final' : $r['kind'] ][] = $r;
		}
		if ( 'first' === $which ) {
			return $by['heat'] ?? $by['semi'] ?? $by['final'] ?? array();
		}
		return $by[ $which ] ?? array();
	}

	/** Draws every round of the first stage from the approved entries. */
	public function generate( int $event_id, int $lanes ): string {
		$event = $this->ready( $event_id );
		if ( is_string( $event ) ) {
			return $event;
		}
		return $this->fill( $event, self::stage( $event_id ), $this->competitors( $event ), $lanes );
	}

	/** Moves qualifiers from all heats (or semi-finals) into the next stage, once every one is approved. */
	public function advance( int $event_id, string $from, int $per_heat, int $fastest, int $lanes ): string {
		$event = $this->ready( $event_id );
		if ( is_string( $event ) ) {
			return $event;
		}
		$source = in_array( $from, array( 'heat', 'semi' ), true ) ? self::stage( $event_id, $from ) : array();
		$target = 'heat' === $from && self::stage( $event_id, 'semi' ) ? self::stage( $event_id, 'semi' ) : self::stage( $event_id, 'final' );
		if ( ! $source || ! $target ) {
			return 'This event needs a later round first.';
		}
		$heats = array();
		foreach ( $source as $round ) {
			$set = ( new ResultSetRepository() )->published_for_round( (int) $round['id'] );
			if ( ! $set ) {
				return 'Approve the results of every ' . ( 'heat' === $from ? 'heat' : 'semi-final' ) . ' first.';
			}
			$rows = array_filter( ( new ResultRepository() )->for_set( (int) $set['id'] ), fn( $r ) => 'finished' === $r['outcome'] );
			$heats[] = array_map( fn( $r ) => array( 'id' => (int) ( $r['team_id'] ?: $r['participant_id'] ), 'house' => (int) $r['house_id'], 'place' => null === $r['position'] ? null : (int) $r['position'], 'value' => null === $r['performance_value'] ? null : (int) $r['performance_value'] ), $rows );
		}
		$type    = ( new LookupRepository( 'event_types' ) )->find( (int) $event['event_type_id'] );
		$through = Draw::qualifiers( $heats, max( 0, $per_heat ), max( 0, $fastest ), 'lowest_wins' === $type['rank_order'] );
		return $this->fill( $event, $target, $through, $lanes );
	}

	/** Changes heat and lane by hand. $moves: start list id => round_id, heat, lane. */
	public function edit( int $event_id, array $moves ): string {
		$event = $this->ready( $event_id );
		if ( is_string( $event ) ) {
			return $event;
		}
		$lists = new StartListRepository();
		$where = array();
		$kinds = array();
		$all   = array();
		foreach ( ( new RoundRepository() )->for_event( $event_id ) as $round ) {
			$kinds[ (int) $round['id'] ] = $round['kind'];
			foreach ( $lists->for_round( (int) $round['id'] ) as $row ) {
				$all[ (int) $row['id'] ] = array( 'round' => (int) $row['round_id'], 'heat' => (int) $row['heat'], 'lane' => (int) $row['lane'] );
			}
		}
		$changed = array();
		foreach ( $moves as $id => $m ) {
			$new = array( 'round' => (int) ( $m['round_id'] ?? 0 ), 'heat' => (int) ( $m['heat'] ?? 0 ), 'lane' => (int) ( $m['lane'] ?? 0 ) );
			if ( ! isset( $all[ $id ] ) || $new === $all[ $id ] ) {
				continue;
			}
			// Moves stay inside one stage: a heat cannot be moved into the final.
			if ( $new['heat'] < 1 || $new['lane'] < 1 || ( $kinds[ $new['round'] ] ?? '' ) !== $kinds[ $all[ $id ]['round'] ] ) {
				return 'Heat and lane start at 1, and athletes stay in the same stage.';
			}
			foreach ( array( $new['round'], $all[ $id ]['round'] ) as $round_id ) {
				if ( ( new ResultSetRepository() )->count_for_round( $round_id ) > 0 ) {
					return 'Results have been started, so this draw cannot change.';
				}
			}
			$changed[ $id ] = $new;
		}
		foreach ( array_replace( $all, $changed ) as $p ) {
			$key = implode( ':', $p );
			if ( isset( $where[ $key ] ) ) {
				return 'Two competitors have the same heat and lane.';
			}
			$where[ $key ] = true;
		}
		if ( $changed ) {
			if ( ! $lists->move( $changed ) ) {
				return 'The changes could not be saved.';
			}
			( new AuditLogger( new AuditRepository() ) )->record( 'startlist.edited', 'event', $event_id, (int) $event['edition_id'] );
		}
		return '';
	}

	/** @return array|string the event, or why it cannot be drawn */
	private function ready( int $event_id ) {
		if ( ! current_user_can( Capabilities::MANAGE_EVENTS ) ) {
			return 'You cannot make start lists.';
		}
		$event = ( new EventRepository() )->find( $event_id );
		return $event && 'active' === $event['status'] && $event['entries_locked_at'] ? $event : 'Lock the event entries first.';
	}

	/** Several rounds in a stage share the competitors; a single round is split into numbered heats. */
	private function fill( array $event, array $rounds, array $competitors, int $lanes ): string {
		$lanes = max( 1, min( 100, $lanes ) );
		if ( ! $rounds || ! $competitors ) {
			return 'There is nobody to draw.';
		}
		foreach ( $rounds as $round ) {
			if ( ( new ResultSetRepository() )->count_for_round( (int) $round['id'] ) > 0 ) {
				return 'Results have been started, so this draw cannot change.';
			}
		}
		$k = count( $rounds );
		if ( $k > 1 && (int) ceil( count( $competitors ) / $k ) > $lanes ) {
			return 'There are not enough lanes. Add another round or increase the lanes.';
		}
		$rows = Draw::heats( $competitors, $k > 1 ? (int) ceil( count( $competitors ) / $k ) : $lanes, static function ( array $list ): array {
			for ( $i = count( $list ) - 1; $i > 0; $i-- ) {
				$j = random_int( 0, $i );
				list( $list[ $i ], $list[ $j ] ) = array( $list[ $j ], $list[ $i ] );
			}
			return $list;
		} );
		foreach ( $rounds as $i => $round ) {
			$mine = $k > 1 ? array_values( array_filter( $rows, fn( $r ) => $r['heat'] === $i + 1 ) ) : $rows;
			if ( ! ( new StartListRepository() )->replace( (int) $round['id'], $mine ) ) {
				return 'The start list could not be saved.';
			}
			( new AuditLogger( new AuditRepository() ) )->record( 'startlist.drawn', 'round', (int) $round['id'], (int) $event['edition_id'] );
		}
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
