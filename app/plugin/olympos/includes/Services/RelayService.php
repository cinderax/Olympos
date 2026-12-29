<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\{AuditRepository, EditionRepository, EntryRepository, EventRepository, HouseRepository, LookupRepository, ParticipantRepository, ResultRepository, TeamRepository};

defined( 'ABSPATH' ) || exit;

/** Relay entries by house staff: the captain enters a team, the house teacher approves or rejects it. */
final class RelayService {

	private static function teams(): TeamService {
		return new TeamService( new TeamRepository(), new ParticipantRepository(), new EventRepository(), new HouseRepository(), array( 'event_types' => new LookupRepository( 'event_types' ) ), new EditionRepository(), new AuditLogger( new AuditRepository() ), new ResultRepository() );
	}

	public static function size( array $rules, int $type_id = 0 ): int {
		return max( 1, min( TeamService::MAX_MEMBERS, (int) ( $rules['team_size'][ $type_id ] ?? 0 ) ?: (int) ( $rules['relay_size'] ?? 4 ) ) );
	}

	public static function reserves( array $rules, int $type_id = 0 ): int {
		return max( 0, min( 10, (int) ( $rules['team_reserves'][ $type_id ] ?? $rules['relay_reserves'] ?? 0 ) ) );
	}

	/** $legs: rows of school_ref, name, dob, division_id in running order. */
	public function add( int $edition_id, int $house_id, int $event_id, array $legs ): string {
		$rules = EntryService::rules( $edition_id );
		if ( ! $rules['open'] ) {
			return 'Entries are closed.';
		}
		$event = ( new EventRepository() )->find( $event_id );
		if ( ! $event || (int) $event['edition_id'] !== $edition_id || 'active' !== $event['status'] || $event['entries_locked_at'] ) {
			return 'Choose an open relay event.';
		}
		$entries = new EntryRepository();
		if ( ! $entries->lock( $house_id, true ) ) {
			return 'Busy. Please try again.';
		}
		try {
			foreach ( ( new TeamRepository() )->for_house( $house_id ) as $team ) {
				if ( (int) $team['event_id'] === $event_id ) {
					return 'Your house already has a team in this event.';
				}
			}
			$size = self::size( $rules, (int) $event['event_type_id'] );
			$legs = array_values( array_filter( $legs, fn( $l ) => '' !== trim( (string) ( $l['school_ref'] ?? '' ) ) ) );
			if ( count( $legs ) < $size || count( $legs ) > $size + self::reserves( $rules, (int) $event['event_type_id'] ) ) {
				return 'Fill in every player.';
			}
			$ids = array();
			foreach ( array_values( $legs ) as $i => $leg ) {
				list( $error, $id ) = ( new EntryService() )->athlete_for( $edition_id, $house_id, $event, $rules, $leg, false );
				if ( $error ) {
					return 'Player ' . ( $i + 1 ) . ': ' . $error;
				}
				$ids[] = $id;
			}
			$result = self::teams()->create( $event_id, $house_id, '', $ids, 'submitted' );
			return $result->ok ? '' : implode( ' ', (array) $result->errors );
		} finally {
			$entries->lock( $house_id, false );
		}
	}

	/** $do is approve or remove. */
	public function act( string $role, int $edition_id, int $house_id, int $team_id, string $do ): string {
		$team = null;
		foreach ( ( new TeamRepository() )->for_house( $house_id ) as $t ) {
			$team = (int) $t['id'] === $team_id && (int) $t['edition_id'] === $edition_id ? $t : $team;
		}
		if ( ! $team || $team['entries_locked_at'] || 'submitted' !== $team['status'] ) {
			return 'That team can no longer be changed.';
		}
		if ( 'approve' === $do && 'ssm_house_teacher' === $role ) {
			if ( ! ( new TeamRepository() )->approve( $team_id ) ) {
				return 'Nothing was changed.';
			}
			( new AuditLogger( new AuditRepository() ) )->record( 'team.approved', 'team', $team_id, $edition_id );
			return '';
		}
		if ( 'remove' === $do && ( 'ssm_house_teacher' === $role || EntryService::rules( $edition_id )['open'] ) ) {
			$result = self::teams()->delete( $team_id );
			return $result->ok ? '' : implode( ' ', (array) $result->errors );
		}
		return 'You cannot do that.';
	}
}
