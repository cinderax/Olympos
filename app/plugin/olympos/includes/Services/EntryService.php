<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\{AuditRepository, ChangeRequestRepository, EditionRepository, EntryRepository, EventRepository, HouseRepository, LookupRepository, ParticipantRepository, TeamRepository};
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

	/** The meet teacher freezes (or reopens) one event's entries. Returns an error or ''. */
	public function set_lock( int $edition_id, int $event_id, bool $lock ): string {
		if ( ! current_user_can( Capabilities::APPROVE_RESULTS ) ) {
			return 'Only the meet teacher can lock or unlock entries.';
		}
		if ( ! $this->entries->set_event_lock( $edition_id, $event_id, $lock ? Time::now_utc() : null ) ) {
			return 'Nothing was changed. Reload the page and check the event.';
		}
		( new AuditLogger( new AuditRepository() ) )->record( $lock ? 'entry.locked' : 'entry.unlocked', 'event', $event_id, $edition_id );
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
		if ( $event['entries_locked_at'] ) {
			return 'Entries for this event are locked.';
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
		list( $error, $id ) = $this->athlete_for( $edition_id, $house_id, $event, $rules, $in, true );
		if ( $error ) {
			return $error;
		}
		$row = array( 'edition_id' => $edition_id, 'event_id' => (int) $event['id'], 'participant_id' => $id, 'house_id' => $house_id, 'status' => 'draft', 'created_by' => get_current_user_id(), 'created_at' => Time::now_utc() );
		if ( ! $this->entries->insert( $row ) ) {
			return 'This athlete is already entered in that event.';
		}
		( new AuditLogger( new AuditRepository() ) )->record( 'entry.created', 'event', (int) $event['id'], $edition_id );
		return '';
	}

	/**
	 * Applies the eligibility rules, creating the athlete if they are new.
	 * $takes_place is false for a replacement, which reuses the old athlete's place.
	 *
	 * @return array{0: string, 1: int} error or '', and the athlete id
	 */
	public function athlete_for( int $edition_id, int $house_id, array $event, array $rules, array $in, bool $takes_place ): array {
		$ref = trim( (string) ( $in['school_ref'] ?? '' ) );
		if ( '' === $ref ) {
			return array( 'The admission number is required.', 0 );
		}
		$athlete = $this->entries->athlete_by_ref( $edition_id, $ref );
		if ( $athlete && ( (int) $athlete['house_id'] !== $house_id || ! (int) $athlete['is_active'] ) ) {
			return array( 'That admission number cannot be used by your house. Ask your house teacher.', 0 );
		}
		$dob      = (string) ( $athlete['date_of_birth'] ?? '' ) ?: (string) ( $in['dob'] ?? '' );
		$group    = self::age_group( $rules, $dob );
		$division = (int) ( $athlete['division_id'] ?? 0 ) ?: (int) ( $in['division_id'] ?? 0 );
		if ( ! $group ) {
			return array( 'No age group fits that date of birth.', 0 );
		}
		if ( $event['age_group_id'] && (int) $event['age_group_id'] !== $group ) {
			return array( 'This athlete is not in the age group for that event.', 0 );
		}
		$divisions = new LookupRepository( 'divisions' );
		$wanted    = $event['division_id'] ? $divisions->find( (int) $event['division_id'] ) : null;
		if ( $wanted && ! self::is_open_division( (string) $wanted['name'] ) && (int) $wanted['id'] !== $division ) {
			return array( 'This athlete is not in the division for that event.', 0 );
		}
		$mine  = $this->entries->for_house( $edition_id, $house_id );
		$limit = (int) ( $rules['type'][ $event['event_type_id'] ] ?? 0 ) ?: (int) $rules['per_house'];
		if ( $takes_place && $limit && count( array_filter( $mine, fn( $e ) => (int) $e['event_id'] === (int) $event['id'] ) ) >= $limit ) {
			return array( 'Your house has already filled this event.', 0 );
		}
		if ( $athlete && $rules['per_athlete'] && count( array_filter( $mine, fn( $e ) => (int) $e['participant_id'] === (int) $athlete['id'] ) ) >= (int) $rules['per_athlete'] ) {
			return array( 'This athlete has reached the event limit.', 0 );
		}

		$id = (int) ( $athlete['id'] ?? 0 );
		if ( ! $id ) {
			$lookups = array( 'age_groups' => new LookupRepository( 'age_groups' ), 'divisions' => $divisions );
			$service = new ParticipantService( new ParticipantRepository(), new EditionRepository(), new HouseRepository(), $lookups, new TeamRepository(), new AuditLogger( new AuditRepository() ) );
			$result  = $service->create( $edition_id, array( 'display_name' => $in['name'] ?? '', 'house_id' => $house_id, 'age_group_id' => $group, 'division_id' => $division, 'school_ref' => $ref ) );
			$saved   = $this->entries->athlete_by_ref( $edition_id, $ref );
			if ( ! $saved ) {
				return array( 'Check the name and admission number.', 0 );
			}
			$id = (int) $saved['id'];
		}
		if ( empty( $athlete['date_of_birth'] ) ) {
			$this->entries->set_birth( $id, $dob );
		}
		return array( '', $id );
	}

	/** A house teacher asks to change one approved entry in a locked event. $in may name a replacement. */
	public function request_change( int $edition_id, int $house_id, int $entry_id, string $kind, array $in ): string {
		$entry = $this->entries->find( $entry_id );
		$event = $entry ? ( new EventRepository() )->find( (int) $entry['event_id'] ) : null;
		if ( ! $event || (int) $entry['house_id'] !== $house_id || (int) $entry['edition_id'] !== $edition_id || 'approved' !== $entry['status'] || ! $event['entries_locked_at'] ) {
			return 'Only an approved entry in a locked event can have a change request.';
		}
		$reason = trim( (string) ( $in['reason'] ?? '' ) );
		if ( '' === $reason || ! in_array( $kind, array( 'withdraw', 'replace' ), true ) ) {
			return 'Write a reason for the change.';
		}
		if ( ! $this->entries->lock( $house_id, true ) ) {
			return 'Busy. Please try again.';
		}
		try {
			$requests = new ChangeRequestRepository();
			if ( $requests->has_pending( $entry_id ) ) {
				return 'A change for this entry is already waiting.';
			}
			$new = 0;
			if ( 'replace' === $kind ) {
				list( $error, $new ) = $this->athlete_for( $edition_id, $house_id, $event, self::rules( $edition_id ), $in, false );
				if ( $error ) {
					return $error;
				}
				foreach ( $this->entries->for_house( $edition_id, $house_id ) as $e ) {
					if ( (int) $e['event_id'] === (int) $event['id'] && (int) $e['participant_id'] === $new ) {
						return 'This athlete is already entered in that event.';
					}
				}
			}
			$id = $requests->insert( array( 'edition_id' => $edition_id, 'house_id' => $house_id, 'event_id' => (int) $event['id'], 'entry_id' => $entry_id, 'participant_id' => (int) $entry['participant_id'], 'new_participant_id' => $new, 'reason' => mb_substr( $reason, 0, 190 ), 'requested_by' => get_current_user_id(), 'created_at' => Time::now_utc() ) );
			if ( ! $id ) {
				return 'The request could not be saved.';
			}
			( new AuditLogger( new AuditRepository() ) )->record( 'change.requested', 'change_request', $id, $edition_id );
			return '';
		} finally {
			$this->entries->lock( $house_id, false );
		}
	}

	/** The same for one approved relay team: swap one runner, or withdraw the team. */
	public function request_team_change( int $edition_id, int $house_id, int $team_id, string $kind, array $in ): string {
		$teams = new TeamRepository();
		$team  = $teams->find( $team_id );
		$event = $team ? ( new EventRepository() )->find( (int) $team['event_id'] ) : null;
		if ( ! $event || (int) $team['house_id'] !== $house_id || (int) $team['edition_id'] !== $edition_id || 'approved' !== $team['status'] || ! $event['entries_locked_at'] ) {
			return 'Only an approved team in a locked event can have a change request.';
		}
		$reason = trim( (string) ( $in['reason'] ?? '' ) );
		if ( '' === $reason || ! in_array( $kind, array( 'withdraw', 'replace' ), true ) ) {
			return 'Write a reason for the change.';
		}
		if ( ! $this->entries->lock( $house_id, true ) ) {
			return 'Busy. Please try again.';
		}
		try {
			$requests = new ChangeRequestRepository();
			if ( $requests->has_pending_team( $team_id ) ) {
				return 'A change for this team is already waiting.';
			}
			$members = $teams->member_ids( $team_id );
			$leg     = 0;
			$new     = 0;
			if ( 'replace' === $kind ) {
				$leg = (int) ( $in['leg_no'] ?? 0 );
				if ( $leg < 1 || $leg > min( count( $members ), RelayService::size( self::rules( $edition_id ), (int) $event['event_type_id'] ) ) ) {
					return 'Choose the runner to replace.';
				}
				list( $error, $new ) = $this->athlete_for( $edition_id, $house_id, $event, self::rules( $edition_id ), $in, false );
				if ( $error ) {
					return $error;
				}
				// A reserve may move up; a runner already running may not.
				if ( in_array( $new, array_slice( $members, 0, RelayService::size( self::rules( $edition_id ), (int) $event['event_type_id'] ) ), true ) ) {
					return 'That athlete is already running in this team.';
				}
			}
			$id = $requests->insert( array( 'edition_id' => $edition_id, 'house_id' => $house_id, 'event_id' => (int) $event['id'], 'entry_id' => 0, 'team_id' => $team_id, 'leg' => $leg, 'participant_id' => $leg ? $members[ $leg - 1 ] : 0, 'new_participant_id' => $new, 'reason' => mb_substr( $reason, 0, 190 ), 'requested_by' => get_current_user_id(), 'created_at' => Time::now_utc() ) );
			if ( ! $id ) {
				return 'The request could not be saved.';
			}
			( new AuditLogger( new AuditRepository() ) )->record( 'change.requested', 'change_request', $id, $edition_id );
			return '';
		} finally {
			$this->entries->lock( $house_id, false );
		}
	}

	/** An administrator approves or rejects. A replacement is checked again against today's rules. */
	public function decide_change( int $request_id, bool $approve ): string {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return 'Only an administrator can decide a change request.';
		}
		$requests = new ChangeRequestRepository();
		$request  = $requests->find( $request_id );
		if ( ! $request || 'pending' !== $request['status'] ) {
			return 'That request is no longer waiting.';
		}
		$house_id = (int) $request['house_id'];
		if ( ! $this->entries->lock( $house_id, true ) ) {
			return 'Busy. Please try again.';
		}
		try {
			$new  = (int) $request['new_participant_id'];
			$team = (int) $request['team_id'];
			if ( $approve && $requests->has_results( (int) $request['event_id'], (int) $request['participant_id'], $team ) ) {
				return 'Results have already been recorded, so this cannot change. Reject this request.';
			}
			if ( $approve && $new ) {
				$edition_id = (int) $request['edition_id'];
				$athlete    = ( new ParticipantRepository() )->find( $new );
				$event      = ( new EventRepository() )->find( (int) $request['event_id'] );
				if ( ! $athlete || ! $event || 'active' !== $event['status'] ) {
					return 'The replacement or the event is no longer available. Reject this request.';
				}
				list( $error ) = $this->athlete_for( $edition_id, $house_id, $event, self::rules( $edition_id ), array( 'school_ref' => $athlete['school_ref'] ), false );
				if ( $error ) {
					return $error;
				}
			}
			$members = array();
			if ( $approve && $team && $new ) {
				$members = ( new TeamRepository() )->member_ids( $team );
				$leg     = (int) $request['leg'] - 1;
				if ( ( $members[ $leg ] ?? 0 ) !== (int) $request['participant_id'] ) {
					return 'The team has changed since this was requested. Reject this request.';
				}
				$other = ( new TeamRepository() )->team_of_participant( (int) $request['event_id'], $new, $team );
				if ( $other ) {
					return 'The replacement is in another team for this event.';
				}
				$members[ $leg ] = $new;
				$members         = array_values( array_unique( $members ) ); // A reserve who moves up leaves the reserve list.
			}
			if ( ! $requests->decide( $request, $approve ? 'approved' : 'rejected', get_current_user_id(), Time::now_utc(), $members ) ) {
				return 'The entry has changed since this was requested. Reject this request.';
			}
			( new AuditLogger( new AuditRepository() ) )->record( $approve ? 'change.approved' : 'change.rejected', 'change_request', $request_id, (int) $request['edition_id'] );
			return '';
		} finally {
			$this->entries->lock( $house_id, false );
		}
	}
}
