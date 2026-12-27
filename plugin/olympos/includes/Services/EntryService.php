<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\{AuditRepository, EditionRepository, EntryRepository, EventRepository, HouseRepository, LookupRepository, ParticipantRepository, TeamRepository};
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Entry rules. add() returns an error message (never containing a name), or '' when saved. */
final class EntryService {

	private EntryRepository $entries;

	public function __construct() {
		$this->entries = new EntryRepository();
	}

	public static function rules( int $edition_id ): array {
		return (array) get_option( 'ssm_entry_rules_' . $edition_id, array() ) + array( 'open' => 0, 'cutoff' => '', 'max_age' => array(), 'per_athlete' => 0, 'per_house' => 2, 'type' => array() );
	}

	public static function is_open_division( string $name ): bool {
		return 1 === preg_match( '/open|mixed/i', $name );
	}

	/** The youngest group whose oldest allowed age (at the cut-off) still covers this athlete. 0 = none. */
	public static function age_group( array $rules, string $dob ): int {
		$born = date_create_immutable( $dob );
		$cut  = date_create_immutable( (string) $rules['cutoff'] );
		if ( ! $born || ! $cut || ! $rules['cutoff'] || $born > $cut ) {
			return 0;
		}
		$age = $born->diff( $cut )->y;
		$max = array_filter( $rules['max_age'] );
		asort( $max );
		foreach ( $max as $group => $oldest ) {
			if ( $age <= (int) $oldest ) {
				return (int) $group;
			}
		}
		return 0;
	}

	/** Checked again at approval, in case rules or athlete details changed. */
	public static function still_eligible( array $rules, array $entry ): bool {
		if ( $entry['event_age_group'] && self::age_group( $rules, (string) $entry['date_of_birth'] ) !== (int) $entry['event_age_group'] ) {
			return false;
		}
		$wanted = $entry['event_division'] ? ( new LookupRepository( 'divisions' ) )->find( (int) $entry['event_division'] ) : null;
		return ! $wanted || self::is_open_division( (string) $wanted['name'] ) || (int) $wanted['id'] === (int) $entry['athlete_division'];
	}

	/** $role decides what is allowed. The house comes from the account. Returns an error or ''. */
	public function transition( string $role, int $edition_id, int $house_id, string $do, int $id = 0, string $note = '' ): string {
		$done = 0;
		if ( 'ssm_captain' === $role && 'submit' === $do ) {
			if ( ! self::rules( $edition_id )['open'] ) {
				return 'Entries are closed.';
			}
			$done = $this->entries->move( $house_id, 'draft', 'submitted' ) + $this->entries->move( $house_id, 'returned', 'submitted' );
		} elseif ( 'ssm_house_teacher' === $role && 'approve' === $do ) {
			foreach ( $this->entries->for_house( $edition_id, $house_id ) as $e ) {
				if ( 'submitted' === $e['status'] && ( ! $id || (int) $e['id'] === $id ) && self::still_eligible( self::rules( $edition_id ), $e ) ) {
					$done += $this->entries->move( $house_id, 'submitted', 'approved', (int) $e['id'] );
				}
			}
		} elseif ( 'ssm_house_teacher' === $role && 'return' === $do && $id ) {
			if ( '' === trim( $note ) ) {
				return 'Write a reason before returning an entry.';
			}
			$done = $this->entries->move( $house_id, 'submitted', 'returned', $id, mb_substr( $note, 0, 190 ) );
		}
		if ( ! $done ) {
			return 'Nothing was changed. Check the entry is still waiting and eligible.';
		}
		( new AuditLogger( new AuditRepository() ) )->record( 'entry.' . $do, 'house', $house_id, $edition_id );
		return '';
	}

	public function add( int $edition_id, int $house_id, int $event_id, array $in ): string {
		$rules = self::rules( $edition_id );
		if ( ! $rules['open'] ) {
			return 'Entries are closed.';
		}
		$event = ( new EventRepository() )->find( $event_id );
		if ( ! $event || (int) $event['edition_id'] !== $edition_id || 'active' !== $event['status'] ) {
			return 'Choose an event.';
		}
		$type = ( new LookupRepository( 'event_types' ) )->find( (int) $event['event_type_id'] );
		if ( ! $type || (int) $type['is_relay'] ) {
			return 'Team events cannot be entered here yet.';
		}
		if ( ! $this->entries->lock( $house_id, true ) ) {
			return 'Busy. Please try again.';
		}
		try {
			return $this->add_locked( $edition_id, $house_id, $event, $rules, $in );
		} finally {
			$this->entries->lock( $house_id, false );
		}
	}

	private function add_locked( int $edition_id, int $house_id, array $event, array $rules, array $in ): string {
		$ref = trim( (string) ( $in['school_ref'] ?? '' ) );
		if ( '' === $ref ) {
			return 'The admission number is required.';
		}
		$athlete = $this->entries->athlete_by_ref( $edition_id, $ref );
		if ( $athlete && ( (int) $athlete['house_id'] !== $house_id || ! (int) $athlete['is_active'] ) ) {
			return 'That admission number cannot be used by your house. Ask your house teacher.';
		}
		$dob      = (string) ( $athlete['date_of_birth'] ?? '' ) ?: (string) ( $in['dob'] ?? '' );
		$group    = self::age_group( $rules, $dob );
		$division = (int) ( $athlete['division_id'] ?? 0 ) ?: (int) ( $in['division_id'] ?? 0 );
		if ( ! $group ) {
			return 'No age group fits that date of birth.';
		}
		if ( $event['age_group_id'] && (int) $event['age_group_id'] !== $group ) {
			return 'This athlete is not in the age group for that event.';
		}
		$divisions = new LookupRepository( 'divisions' );
		$wanted    = $event['division_id'] ? $divisions->find( (int) $event['division_id'] ) : null;
		if ( $wanted && ! self::is_open_division( (string) $wanted['name'] ) && (int) $wanted['id'] !== $division ) {
			return 'This athlete is not in the division for that event.';
		}
		$mine  = $this->entries->for_house( $edition_id, $house_id );
		$limit = (int) ( $rules['type'][ $event['event_type_id'] ] ?? 0 ) ?: (int) $rules['per_house'];
		if ( $limit && count( array_filter( $mine, fn( $e ) => (int) $e['event_id'] === (int) $event['id'] ) ) >= $limit ) {
			return 'Your house has already filled this event.';
		}
		if ( $athlete && $rules['per_athlete'] && count( array_filter( $mine, fn( $e ) => (int) $e['participant_id'] === (int) $athlete['id'] ) ) >= (int) $rules['per_athlete'] ) {
			return 'This athlete has reached the event limit.';
		}

		$id = (int) ( $athlete['id'] ?? 0 );
		if ( ! $id ) {
			$lookups = array( 'age_groups' => new LookupRepository( 'age_groups' ), 'divisions' => $divisions );
			$service = new ParticipantService( new ParticipantRepository(), new EditionRepository(), new HouseRepository(), $lookups, new TeamRepository(), new AuditLogger( new AuditRepository() ) );
			$result  = $service->create( $edition_id, array( 'display_name' => $in['name'] ?? '', 'house_id' => $house_id, 'age_group_id' => $group, 'division_id' => $division, 'school_ref' => $ref ) );
			$saved   = $this->entries->athlete_by_ref( $edition_id, $ref );
			if ( ! $saved ) {
				return 'Check the name and admission number.';
			}
			$id = (int) $saved['id'];
		}
		if ( empty( $athlete['date_of_birth'] ) ) {
			$this->entries->set_birth( $id, $dob );
		}
		$row = array( 'edition_id' => $edition_id, 'event_id' => (int) $event['id'], 'participant_id' => $id, 'house_id' => $house_id, 'status' => 'draft', 'created_by' => get_current_user_id(), 'created_at' => Time::now_utc() );
		if ( ! $this->entries->insert( $row ) ) {
			return 'This athlete is already entered in that event.';
		}
		( new AuditLogger( new AuditRepository() ) )->record( 'entry.created', 'event', (int) $event['id'], $edition_id );
		return '';
	}
}
