<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\TeamRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Relay teams: one house's runners for one relay event, in running order (leg 1, leg 2...).
 *
 * Rules: the event must be an active relay event; every runner must be an active athlete of the
 * team's house; a runner cannot be in two teams of the same event; and where both the event and the
 * athlete have an age group (or division) set, they must match. Messages refer to "leg 2", never to
 * a student's name.
 */
final class TeamService {

	public const MAX_MEMBERS = 30;

	/** @param array<string, LookupRepository> $lookups needs event_types */
	public function __construct(
		private TeamRepository $teams,
		private ParticipantRepository $participants,
		private EventRepository $events,
		private HouseRepository $houses,
		private array $lookups,
		private EditionRepository $editions,
		private AuditLogger $audit,
		private ?ResultRepository $results = null
	) {}

	/** @param int[] $member_ids runners in running order */
	public function create( int $event_id, int $house_id, string $name, array $member_ids, string $status = 'approved' ): Result {
		$event = $this->relay_event( $event_id );
		if ( is_string( $event ) ) {
			return Result::failure( $event );
		}
		$edition_id = (int) $event['edition_id'];
		$house      = $this->houses->find( $house_id );
		if ( null === $house || (int) $house['edition_id'] !== $edition_id || ! (int) $house['is_active'] ) {
			return Result::failure( 'Choose an active house from this edition.' );
		}

		[ $ids, $errors ]         = $this->check_members( $event, $house_id, $member_ids, 0, array() );
		[ $team_name, $name_error ] = $this->resolve_name( $event_id, $name, (string) $house['name'], 0 );
		if ( null !== $name_error ) {
			$errors[] = $name_error;
		}
		if ( $errors ) {
			return Result::failure( $errors );
		}

		$now = Time::now_utc();
		$id  = $this->teams->insert(
			array(
				'edition_id'  => $edition_id,
				'event_id'    => $event_id,
				'house_id'    => $house_id,
				'name'        => $team_name,
				'status'      => $status,
				'row_version' => 1,
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		if ( ! $id ) {
			return Result::failure( 'The team could not be saved.' );
		}
		if ( ! $this->teams->replace_members( $id, $ids ) ) {
			$this->teams->delete_with_members( $id );
			return Result::failure( 'The team members could not be saved.' );
		}
		$this->audit->record( 'team.created', 'team', $id, $edition_id, null, array( 'event_id' => $event_id, 'house_id' => $house_id, 'name' => $team_name, 'member_ids' => $ids ) );
		return Result::success( array( 'id' => $id ) );
	}

	/** @param int[] $member_ids */
	public function update( int $id, string $name, array $member_ids, int $expected_version ): Result {
		$existing = $this->teams->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That team does not exist.' );
		}
		$event = $this->relay_event( (int) $existing['event_id'] );
		if ( is_string( $event ) ) {
			return Result::failure( $event );
		}
		if ( null !== $this->results && $this->results->count_for_team( $id ) > 0 ) {
			return Result::failure( 'Results have been recorded for this team, so its runners can no longer be changed.' );
		}
		$house = $this->houses->find( (int) $existing['house_id'] );
		$old_members = $this->teams->member_ids( $id );

		[ $ids, $errors ]           = $this->check_members( $event, (int) $existing['house_id'], $member_ids, $id, $old_members );
		[ $team_name, $name_error ] = $this->resolve_name( (int) $existing['event_id'], $name, (string) ( $house['name'] ?? 'Team' ), $id );
		if ( null !== $name_error ) {
			$errors[] = $name_error;
		}
		if ( $errors ) {
			return Result::failure( $errors );
		}

		if ( ! $this->teams->update_versioned( $id, array( 'name' => $team_name, 'updated_at' => Time::now_utc() ), $expected_version ) ) {
			return Result::failure( 'Someone else changed this team while you were editing. Reload the page and try again.' );
		}
		if ( ! $this->teams->replace_members( $id, $ids ) ) {
			return Result::failure( 'The team members could not be saved.' );
		}
		DataVersion::bump( (int) $event['edition_id'] );
		$this->audit->record( 'team.updated', 'team', $id, (int) $event['edition_id'], array( 'name' => $existing['name'], 'member_ids' => $old_members ), array( 'name' => $team_name, 'member_ids' => $ids ) );
		return Result::success( array( 'id' => $id ) );
	}

	public function delete( int $id ): Result {
		$existing = $this->teams->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That team does not exist.' );
		}
		$blocked = EditionGuard::error( $this->editions, (int) $existing['edition_id'] );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( null !== $this->results && $this->results->count_for_team( $id ) > 0 ) {
			return Result::failure( 'Results have been recorded for this team, so it cannot be deleted.' );
		}
		$members = $this->teams->member_ids( $id );
		if ( ! $this->teams->delete_with_members( $id ) ) {
			return Result::failure( 'The team could not be deleted.' );
		}
		$this->audit->record( 'team.deleted', 'team', $id, (int) $existing['edition_id'], array( 'name' => $existing['name'], 'event_id' => $existing['event_id'], 'member_ids' => $members ), null );
		return Result::success();
	}

	/** @return array<string, mixed>|string the event, or the reason teams cannot be changed for it */
	private function relay_event( int $event_id ) {
		$event = $this->events->find( $event_id );
		if ( null === $event ) {
			return 'That event does not exist.';
		}
		$blocked = EditionGuard::error( $this->editions, (int) $event['edition_id'] );
		if ( null !== $blocked ) {
			return $blocked;
		}
		if ( 'active' !== $event['status'] ) {
			return 'This event is cancelled.';
		}
		$type = $this->lookups['event_types']->find( (int) $event['event_type_id'] );
		if ( null === $type || ! (int) $type['is_relay'] ) {
			return 'Teams can only be added to relay events. Mark the event type as a relay in Event Setup.';
		}
		return $event;
	}

	/**
	 * @param array<string, mixed> $event
	 * @param int[]                $member_ids
	 * @param int[]                $current_members runners already in this team (may stay even if now inactive)
	 * @return array{0: int[], 1: string[]}
	 */
	private function check_members( array $event, int $house_id, array $member_ids, int $team_id, array $current_members ): array {
		$errors = array();
		$ids    = array_values( array_filter( array_map( 'intval', $member_ids ) ) );

		if ( ! $ids ) {
			return array( array(), array( 'Choose at least one runner.' ) );
		}
		if ( count( $ids ) > self::MAX_MEMBERS ) {
			$errors[] = 'A team can have at most ' . self::MAX_MEMBERS . ' players.';
		}
		if ( count( $ids ) !== count( array_unique( $ids ) ) ) {
			$errors[] = 'The same athlete is listed more than once.';
		}

		$rows = $this->participants->find_many( $ids );
		foreach ( $ids as $position => $participant_id ) {
			$leg = $position + 1;
			$row = $rows[ $participant_id ] ?? null;
			if ( null === $row || (int) $row['edition_id'] !== (int) $event['edition_id'] ) {
				$errors[] = "Leg {$leg}: that athlete is not in this edition.";
				continue;
			}
			if ( (int) $row['house_id'] !== $house_id ) {
				$errors[] = "Leg {$leg}: that athlete belongs to a different house.";
			}
			if ( ! (int) $row['is_active'] && ! in_array( $participant_id, $current_members, true ) ) {
				$errors[] = "Leg {$leg}: that athlete is inactive.";
			}
			if ( ! empty( $event['age_group_id'] ) && ! empty( $row['age_group_id'] ) && (int) $event['age_group_id'] !== (int) $row['age_group_id'] ) {
				$errors[] = "Leg {$leg}: that athlete is in a different age group from this event.";
			}
			if ( ! empty( $event['division_id'] ) && ! empty( $row['division_id'] ) && (int) $event['division_id'] !== (int) $row['division_id'] ) {
				$errors[] = "Leg {$leg}: that athlete is in a different division from this event.";
			}
			if ( null !== $this->teams->team_of_participant( (int) $event['id'], $participant_id, $team_id ) ) {
				$errors[] = "Leg {$leg}: that athlete is already in another team in this event.";
			}
		}
		return array( $ids, $errors );
	}

	/**
	 * Work out the team's name.
	 *
	 * @return array{0: string, 1: string|null} the name and, when it cannot be used, the reason
	 */
	private function resolve_name( int $event_id, string $name, string $default, int $exclude_id ): array {
		$name = trim( $name );
		if ( '' !== $name ) {
			if ( mb_strlen( $name ) > 100 ) {
				return array( $name, 'The team name must be 100 characters or fewer.' );
			}
			if ( $this->teams->name_exists( $event_id, $name, $exclude_id ) ) {
				return array( $name, 'This event already has a team with that name.' );
			}
			return array( $name, null );
		}
		$candidate = $default;
		$i         = 2;
		while ( $this->teams->name_exists( $event_id, $candidate, $exclude_id ) ) {
			$candidate = $default . ' ' . $i++;
		}
		return array( $candidate, null );
	}
}
