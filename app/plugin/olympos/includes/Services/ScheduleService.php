<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Diff;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Timetable entries. Times are typed in the edition's timezone and stored in UTC. */
final class ScheduleService {

	public const STATUSES = array(
		'scheduled'   => 'Scheduled',
		'ready'       => 'Ready to start',
		'delayed'     => 'Delayed',
		'in_progress' => 'In progress',
		'completed'   => 'Completed',
		'postponed'   => 'Postponed',
		'cancelled'   => 'Cancelled',
	);

	private const TRACKED = array( 'venue_id', 'starts_at', 'ends_at', 'status', 'public_note', 'sequence' );

	public function __construct(
		private ScheduleRepository $schedule,
		private RoundRepository $rounds,
		private EventRepository $events,
		private LookupRepository $venues,
		private EditionRepository $editions,
		private AuditLogger $audit
	) {}

	/** @param array<string, mixed> $input */
	public function create( int $round_id, array $input ): Result {
		$ctx = $this->context( $round_id );
		if ( null === $ctx ) {
			return Result::failure( 'That round does not exist.' );
		}
		$blocked = EditionGuard::error( $this->editions, (int) $ctx['edition']['id'] );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( 'cancelled' === $ctx['event']['status'] ) {
			return Result::failure( 'This event is cancelled. Restore it before scheduling.' );
		}
		[ $data, $errors ] = $this->normalise( $ctx['edition'], $round_id, $input, 0, 0 );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		$now                 = Time::now_utc();
		$data['round_id']    = $round_id;
		$data['row_version'] = 1;
		$data['created_at']  = $now;
		$data['updated_at']  = $now;

		$id = $this->schedule->insert( $data );
		if ( ! $id ) {
			return Result::failure( 'The timetable entry could not be saved.' );
		}
		$this->audit->record( 'schedule.created', 'schedule_entry', $id, (int) $ctx['edition']['id'], null, $data );
		DataVersion::bump( (int) $ctx['edition']['id'] );
		return Result::success( array( 'id' => $id ) );
	}

	/** @param array<string, mixed> $input */
	public function update( int $id, array $input, int $expected_version ): Result {
		$existing = $this->schedule->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That timetable entry does not exist.' );
		}
		$ctx = $this->context( (int) $existing['round_id'] );
		if ( null === $ctx ) {
			return Result::failure( 'That round does not exist.' );
		}
		$blocked = EditionGuard::error( $this->editions, (int) $ctx['edition']['id'] );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		[ $data, $errors ] = $this->normalise( $ctx['edition'], (int) $existing['round_id'], $input, $id, (int) ( $existing['venue_id'] ?? 0 ) );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		$data['updated_at'] = Time::now_utc();

		if ( ! $this->schedule->update_versioned( $id, $data, $expected_version ) ) {
			return Result::failure( 'Someone else changed this entry while you were editing. Reload the page and try again.' );
		}
		[ $old, $new ] = Diff::changed( $existing, $data, self::TRACKED );
		if ( $new ) {
			DataVersion::bump( (int) $ctx['edition']['id'] );
			$this->audit->record( 'schedule.updated', 'schedule_entry', $id, (int) $ctx['edition']['id'], $old, $new );
		}
		return Result::success( array( 'id' => $id ) );
	}

	/**
	 * Validate input exactly as create() would, without saving (used by the CSV preview).
	 *
	 * @param array<string, mixed> $input
	 * @return string[]
	 */
	public function check( int $round_id, array $input ): array {
		$ctx = $this->context( $round_id );
		if ( null === $ctx ) {
			return array( 'That round does not exist.' );
		}
		if ( 'cancelled' === $ctx['event']['status'] ) {
			return array( 'This event is cancelled.' );
		}
		[ , $errors ] = $this->normalise( $ctx['edition'], $round_id, $input, 0, 0 );
		return $errors;
	}

	/** Quick status change, used on the day ("delayed", "in progress", "completed"...). */
	public function set_status( int $id, string $status ): Result {
		if ( ! isset( self::STATUSES[ $status ] ) ) {
			return Result::failure( 'Unknown status.' );
		}
		$existing = $this->schedule->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That timetable entry does not exist.' );
		}
		$ctx = $this->context( (int) $existing['round_id'] );
		if ( null === $ctx ) {
			return Result::failure( 'That round does not exist.' );
		}
		$blocked = EditionGuard::error( $this->editions, (int) $ctx['edition']['id'] );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( $existing['status'] === $status ) {
			return Result::success();
		}
		$ok = $this->schedule->update_versioned( $id, array( 'status' => $status, 'updated_at' => Time::now_utc() ), (int) $existing['row_version'] );
		if ( ! $ok ) {
			return Result::failure( 'The entry could not be updated. Reload and try again.' );
		}
		DataVersion::bump( (int) $ctx['edition']['id'] );
		$this->audit->record( 'schedule.status_changed', 'schedule_entry', $id, (int) $ctx['edition']['id'], array( 'status' => $existing['status'] ), array( 'status' => $status ) );
		return Result::success();
	}

	public function delete( int $id ): Result {
		$existing = $this->schedule->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That timetable entry does not exist.' );
		}
		$ctx = $this->context( (int) $existing['round_id'] );
		if ( null === $ctx ) {
			return Result::failure( 'That round does not exist.' );
		}
		$blocked = EditionGuard::error( $this->editions, (int) $ctx['edition']['id'] );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( ! $this->schedule->delete( $id ) ) {
			return Result::failure( 'The entry could not be deleted.' );
		}
		DataVersion::bump( (int) $ctx['edition']['id'] );
		$this->audit->record( 'schedule.deleted', 'schedule_entry', $id, (int) $ctx['edition']['id'], $existing, null );
		return Result::success();
	}

	/** @return array{round: array, event: array, edition: array}|null */
	private function context( int $round_id ): ?array {
		$round = $this->rounds->find( $round_id );
		$event = $round ? $this->events->find( (int) $round['event_id'] ) : null;
		$edition = $event ? $this->editions->find( (int) $event['edition_id'] ) : null;
		return ( $round && $event && $edition ) ? array( 'round' => $round, 'event' => $event, 'edition' => $edition ) : null;
	}

	/**
	 * @param array<string, mixed> $edition
	 * @param array<string, mixed> $input
	 * @return array{0: array<string, mixed>, 1: string[]}
	 */
	private function normalise( array $edition, int $round_id, array $input, int $exclude_id, int $current_venue_id ): array {
		$errors   = array();
		$timezone = (string) $edition['timezone'];

		$starts = Time::local_to_utc( (string) ( $input['starts_at'] ?? '' ), $timezone );
		if ( null === $starts ) {
			$errors[] = 'Start date and time is required and must be valid.';
		}

		$ends_raw = trim( (string) ( $input['ends_at'] ?? '' ) );
		$ends     = '' === $ends_raw ? null : Time::local_to_utc( $ends_raw, $timezone );
		if ( '' !== $ends_raw && null === $ends ) {
			$errors[] = 'End date and time is not valid.';
		}
		if ( null !== $starts && null !== $ends && $ends < $starts ) {
			$errors[] = 'The end must not be before the start.';
		}
		if ( null !== $starts && $this->schedule->exists_at( $round_id, $starts, $exclude_id ) ) {
			$errors[] = 'This round already has a timetable entry at that time.';
		}

		$venue_id = (int) ( $input['venue_id'] ?? 0 );
		if ( $venue_id > 0 ) {
			$venue = $this->venues->find( $venue_id );
			if ( null === $venue || (int) $venue['edition_id'] !== (int) $edition['id'] || ( ! (int) $venue['is_active'] && $venue_id !== $current_venue_id ) ) {
				$errors[] = 'Choose an active venue from this edition.';
			} elseif ( null !== $starts ) {
				$conflict_end = null !== $ends ? $ends : gmdate( 'Y-m-d H:i:s', strtotime( $starts ) + 1800 );
				if ( $this->schedule->has_conflict( (int) $edition['id'], $venue_id, $starts, $conflict_end, $exclude_id ) ) {
					$errors[] = 'This time overlaps another timetable entry at the same venue.';
				}
			}
		}

		$status = (string) ( $input['status'] ?? 'scheduled' );
		if ( ! isset( self::STATUSES[ $status ] ) ) {
			$errors[] = 'Choose a valid status.';
		}

		$note = trim( (string) ( $input['public_note'] ?? '' ) );
		if ( mb_strlen( $note ) > 255 ) {
			$errors[] = 'The public note must be 255 characters or fewer.';
		}

		return array(
			array(
				'venue_id'    => $venue_id > 0 ? $venue_id : null,
				'starts_at'   => $starts ?? '',
				'ends_at'     => $ends,
				'status'      => $status,
				'public_note' => '' === $note ? null : $note,
				'sequence'    => isset( $input['sequence'] ) && '' !== (string) $input['sequence'] ? max( 0, (int) $input['sequence'] ) : 0,
			),
			$errors,
		);
	}
}
