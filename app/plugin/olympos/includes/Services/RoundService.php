<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\ResultSetRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Diff;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Rounds (heats, semi-finals, final). Results belong to a round, and only rounds that
 * "count for scoring" will produce house points.
 *
 * Rules: an event with a single round has only that round; otherwise it may have any number
 * of heats and semi-finals and at most one final.
 */
final class RoundService {

	public const KINDS = array(
		'single' => 'Single round',
		'heat'   => 'Heat',
		'semi'   => 'Semi-final',
		'final'  => 'Final',
	);

	private const TRACKED = array( 'kind', 'name', 'sequence', 'counts_for_scoring' );

	public function __construct(
		private RoundRepository $rounds,
		private EventRepository $events,
		private ScheduleRepository $schedule,
		private EditionRepository $editions,
		private AuditLogger $audit,
		private ?ResultSetRepository $result_sets = null
	) {}

	/** @param array<string, mixed> $input */
	public function add( int $event_id, array $input ): Result {
		$event = $this->events->find( $event_id );
		if ( null === $event ) {
			return Result::failure( 'That event does not exist.' );
		}
		$edition_id = (int) $event['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		[ $data, $errors ] = $this->normalise( $event_id, $input, 0 );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		if ( null === $data['sequence'] ) {
			$data['sequence'] = $this->rounds->max_sequence( $event_id ) + 1;
		}
		$now                 = Time::now_utc();
		$data['event_id']    = $event_id;
		$data['row_version'] = 1;
		$data['created_at']  = $now;
		$data['updated_at']  = $now;

		$id = $this->rounds->insert( $data );
		if ( ! $id ) {
			return Result::failure( 'The round could not be saved.' );
		}
		DataVersion::bump( $edition_id );
		$this->audit->record( 'round.created', 'round', $id, $edition_id, null, $data );
		return Result::success( array( 'id' => $id ) );
	}

	/** @param array<string, mixed> $input */
	public function update( int $id, array $input, int $expected_version ): Result {
		$existing = $this->rounds->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That round does not exist.' );
		}
		$event      = $this->events->find( (int) $existing['event_id'] );
		$edition_id = (int) ( $event['edition_id'] ?? 0 );
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		[ $data, $errors ] = $this->normalise( (int) $existing['event_id'], $input, $id );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		if ( null === $data['sequence'] ) {
			$data['sequence'] = (int) $existing['sequence'];
		}
		$data['updated_at'] = Time::now_utc();

		if ( ! $this->rounds->update_versioned( $id, $data, $expected_version ) ) {
			return Result::failure( 'Someone else changed this round while you were editing. Reload the page and try again.' );
		}
		[ $old, $new ] = Diff::changed( $existing, $data, self::TRACKED );
		if ( $new ) {
			DataVersion::bump( $edition_id );
			$this->audit->record( 'round.updated', 'round', $id, $edition_id, $old, $new );
		}
		return Result::success( array( 'id' => $id ) );
	}

	public function delete( int $id ): Result {
		$existing = $this->rounds->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That round does not exist.' );
		}
		$event      = $this->events->find( (int) $existing['event_id'] );
		$edition_id = (int) ( $event['edition_id'] ?? 0 );
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( count( $this->rounds->for_event( (int) $existing['event_id'] ) ) <= 1 ) {
			return Result::failure( 'An event must keep at least one round.' );
		}
		if ( null !== $this->result_sets && $this->result_sets->count_for_round( $id ) > 0 ) {
			return Result::failure( 'Results have been entered for this round, so it cannot be deleted.' );
		}
		if ( $this->schedule->count_for_round( $id ) > 0 ) {
			return Result::failure( 'This round still has timetable entries. Delete those first.' );
		}
		if ( ! $this->rounds->delete( $id ) ) {
			return Result::failure( 'The round could not be deleted.' );
		}
		DataVersion::bump( $edition_id );
		$this->audit->record( 'round.deleted', 'round', $id, $edition_id, $existing, null );
		return Result::success();
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array{0: array<string, mixed>, 1: string[]}
	 */
	private function normalise( int $event_id, array $input, int $exclude_id ): array {
		$errors = array();

		$kind = (string) ( $input['kind'] ?? '' );
		if ( ! isset( self::KINDS[ $kind ] ) ) {
			$errors[] = 'Choose the round type.';
		}

		$others = array_values( array_filter( $this->rounds->for_event( $event_id ), fn( $r ) => (int) $r['id'] !== $exclude_id ) );
		if ( isset( self::KINDS[ $kind ] ) ) {
			$has_single = (bool) array_filter( $others, fn( $r ) => 'single' === $r['kind'] );
			if ( 'single' === $kind && $others ) {
				$errors[] = 'A single round cannot be combined with other rounds.';
			} elseif ( 'single' !== $kind && $has_single ) {
				$errors[] = 'This event has a single round. Change that round to Final (or delete it) before adding heats or other rounds.';
			}
			if ( 'final' === $kind && array_filter( $others, fn( $r ) => 'final' === $r['kind'] ) ) {
				$errors[] = 'An event can have only one final.';
			}
		}

		$name = trim( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name && isset( self::KINDS[ $kind ] ) ) {
			$name = $this->default_name( $kind, $others );
		}
		if ( '' === $name ) {
			$errors[] = 'A round name is required.';
		} elseif ( mb_strlen( $name ) > 100 ) {
			$errors[] = 'The round name must be 100 characters or fewer.';
		} elseif ( $this->rounds->name_exists( $event_id, $name, $exclude_id ) ) {
			$errors[] = 'This event already has a round with that name.';
		}

		if ( array_key_exists( 'counts_for_scoring', $input ) && null !== $input['counts_for_scoring'] ) {
			$counts = empty( $input['counts_for_scoring'] ) ? 0 : 1;
		} else {
			$counts = in_array( $kind, array( 'single', 'final' ), true ) ? 1 : 0;
		}

		$sequence = isset( $input['sequence'] ) && '' !== (string) $input['sequence'] ? max( 1, (int) $input['sequence'] ) : null;

		return array(
			array(
				'kind'               => $kind,
				'name'               => $name,
				'sequence'           => $sequence,
				'counts_for_scoring' => $counts,
			),
			$errors,
		);
	}

	/** @param array<int, array<string, mixed>> $others */
	private function default_name( string $kind, array $others ): string {
		if ( 'single' === $kind || 'final' === $kind ) {
			return 'Final';
		}
		$count = count( array_filter( $others, fn( $r ) => $r['kind'] === $kind ) ) + 1;
		return ( 'heat' === $kind ? 'Heat ' : 'Semi-final ' ) . $count;
	}
}
