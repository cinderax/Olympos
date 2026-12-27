<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Diff;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

use SchoolSportsMeet\Repository\EntryRepository;

defined( 'ABSPATH' ) || exit;

/** Rules for events. Creating an event also creates its default single round. */
final class EventService {

	public const STATUSES = array(
		'active'    => 'Active',
		'cancelled' => 'Cancelled',
	);

	private const TRACKED = array( 'code', 'name', 'event_type_id', 'age_group_id', 'division_id', 'sort_order', 'notes' );

	/** @param array<string, LookupRepository> $lookups keyed event_types / age_groups / divisions */
	public function __construct(
		private EventRepository $events,
		private RoundRepository $rounds,
		private array $lookups,
		private EditionRepository $editions,
		private AuditLogger $audit,
		private ?ResultRepository $results = null
	) {}

	/** @param array<string, mixed> $input */
	public function create( int $edition_id, array $input, ?string $note = null ): Result {
		$blocked = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		[ $data, $errors ] = $this->normalise( $edition_id, $input, 0, null );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		if ( null === $data['sort_order'] ) {
			$data['sort_order'] = $this->events->next_sort_order( $edition_id );
		}

		$now                 = Time::now_utc();
		$data['edition_id']  = $edition_id;
		$data['status']      = 'active';
		$data['row_version'] = 1;
		$data['created_at']  = $now;
		$data['updated_at']  = $now;

		$id = $this->events->insert( $data );
		if ( ! $id ) {
			return Result::failure( 'The event could not be saved.' );
		}
		$this->rounds->insert(
			array(
				'event_id'           => $id,
				'kind'               => 'single',
				'name'               => 'Final',
				'sequence'           => 1,
				'counts_for_scoring' => 1,
				'row_version'        => 1,
				'created_at'         => $now,
				'updated_at'         => $now,
			)
		);
		$this->audit->record( 'event.created', 'event', $id, $edition_id, null, $data, $note );
		DataVersion::bump( $edition_id );
		return Result::success( array( 'id' => $id ) );
	}

	/** Duplicate an event and its round structure while it is in Setup. */
	public function duplicate( int $id ): Result {
		$existing = $this->events->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That event does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$edition = $this->editions->find( $edition_id );
		if ( null === $edition || 'setup' !== $edition['status'] ) {
			return Result::failure( 'Events can only be duplicated while the edition is in Setup.' );
		}
		$base_code = substr( (string) $existing['code'], 0, 15 ) . '-COPY';
		$code = $base_code;
		$number = 2;
		while ( $this->events->code_exists( $edition_id, $code, 0 ) ) {
			$code = substr( (string) $existing['code'], 0, 16 ) . '-' . $number++;
		}
		$input = array(
			'code' => $code,
			'name' => (string) $existing['name'] . ' (Copy)',
			'event_type_id' => (int) $existing['event_type_id'],
			'age_group_id' => (int) ( $existing['age_group_id'] ?? 0 ),
			'division_id' => (int) ( $existing['division_id'] ?? 0 ),
			'sort_order' => $this->events->next_sort_order( $edition_id ),
			'notes' => (string) ( $existing['notes'] ?? '' ),
		);
		$created = $this->create( $edition_id, $input );
		if ( ! $created->ok ) {
			return $created;
		}
		$new_id = (int) $created->data['id'];
		$old_rounds = $this->rounds->for_event( $id );
		$new_rounds = $this->rounds->for_event( $new_id );
		if ( count( $old_rounds ) > 1 && $new_rounds ) {
			$this->rounds->delete_cascade_for_event( $new_id );
			$now = Time::now_utc();
			foreach ( $old_rounds as $round ) {
				$this->rounds->insert( array(
					'event_id' => $new_id,
					'kind' => (string) $round['kind'],
					'name' => (string) $round['name'],
					'sequence' => (int) $round['sequence'],
					'counts_for_scoring' => (int) $round['counts_for_scoring'],
					'row_version' => 1,
					'created_at' => $now,
					'updated_at' => $now,
				) );
			}
		}
		return Result::success( array( 'id' => $new_id ) );
	}

	/** @param array<string, mixed> $input */
	public function update( int $id, array $input, int $expected_version ): Result {
		$existing = $this->events->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That event does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		[ $data, $errors ] = $this->normalise( $edition_id, $input, $id, $existing );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		if ( null === $data['sort_order'] ) {
			$data['sort_order'] = (int) $existing['sort_order'];
		}
		$data['updated_at'] = Time::now_utc();

		if ( ! $this->events->update_versioned( $id, $data, $expected_version ) ) {
			return Result::failure( 'Someone else changed this event while you were editing. Reload the page and try again.' );
		}
		[ $old, $new ] = Diff::changed( $existing, $data, self::TRACKED );
		if ( $new ) {
			DataVersion::bump( $edition_id );
			$this->audit->record( 'event.updated', 'event', $id, $edition_id, $old, $new );
		}
		return Result::success( array( 'id' => $id ) );
	}

	/**
	 * Validate input exactly as create() would, without saving (used by the CSV preview).
	 *
	 * @param array<string, mixed> $input
	 * @return string[]
	 */
	public function check( int $edition_id, array $input ): array {
		[ , $errors ] = $this->normalise( $edition_id, $input, 0, null );
		return $errors;
	}

	public function set_status( int $id, string $status ): Result {
		if ( ! isset( self::STATUSES[ $status ] ) ) {
			return Result::failure( 'Unknown status.' );
		}
		$existing = $this->events->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That event does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( $existing['status'] === $status ) {
			return Result::success();
		}
		$ok = $this->events->update_versioned( $id, array( 'status' => $status, 'updated_at' => Time::now_utc() ), (int) $existing['row_version'] );
		if ( ! $ok ) {
			return Result::failure( 'The event could not be updated. Reload and try again.' );
		}
		DataVersion::bump( $edition_id );
		$this->audit->record( 'event.status_changed', 'event', $id, $edition_id, array( 'status' => $existing['status'] ), array( 'status' => $status ) );
		return Result::success();
	}

	/** Deleting is only possible while the edition is in Setup; afterwards cancel the event instead. */
	public function delete( int $id ): Result {
		$existing = $this->events->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That event does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$edition    = $this->editions->find( $edition_id );
		if ( null === $edition || 'setup' !== $edition['status'] ) {
			return Result::failure( 'Events can only be deleted while the edition is in Setup. Cancel the event instead.' );
		}
		if ( null !== $this->results && $this->results->count_for_event( $id ) > 0 ) {
			return Result::failure( 'Results have been entered for this event, so it cannot be deleted. Cancel it instead.' );
		}
		if ( ( new EntryRepository() )->count_for( 'event_id', $id ) > 0 ) {
			return Result::failure( 'Athletes are entered in this event, so it cannot be deleted. Cancel it instead.' );
		}
		if ( ! $this->events->delete_cascade( $id ) ) {
			return Result::failure( 'The event could not be deleted.' );
		}
		DataVersion::bump( $edition_id );
		$this->audit->record( 'event.deleted', 'event', $id, $edition_id, $existing, null );
		return Result::success();
	}

	/**
	 * @param array<string, mixed>      $input
	 * @param array<string, mixed>|null $existing
	 * @return array{0: array<string, mixed>, 1: string[]}
	 */
	private function normalise( int $edition_id, array $input, int $exclude_id, ?array $existing ): array {
		$errors = array();

		$code = strtoupper( trim( (string) ( $input['code'] ?? '' ) ) );
		if ( 1 !== preg_match( '/^[A-Z0-9][A-Z0-9\-]{0,19}$/', $code ) ) {
			$errors[] = 'Event code must be 1 to 20 letters, numbers or hyphens (for example 100M-U13B).';
		} elseif ( $this->events->code_exists( $edition_id, $code, $exclude_id ) ) {
			$errors[] = 'Another event in this edition already uses the code ' . $code . '.';
		}

		$type = $this->resolve( 'event_types', (int) ( $input['event_type_id'] ?? 0 ), $edition_id, (int) ( $existing['event_type_id'] ?? 0 ) );
		if ( null === $type ) {
			$errors[] = 'Choose an active event type from this edition.';
		}

		$age_id = (int) ( $input['age_group_id'] ?? 0 );
		$age    = null;
		if ( $age_id > 0 ) {
			$age = $this->resolve( 'age_groups', $age_id, $edition_id, (int) ( $existing['age_group_id'] ?? 0 ) );
			if ( null === $age ) {
				$errors[] = 'Choose an active age group from this edition.';
			}
		}

		$division_id = (int) ( $input['division_id'] ?? 0 );
		$division    = null;
		if ( $division_id > 0 ) {
			$division = $this->resolve( 'divisions', $division_id, $edition_id, (int) ( $existing['division_id'] ?? 0 ) );
			if ( null === $division ) {
				$errors[] = 'Choose an active division from this edition.';
			}
		}

		$name = trim( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			$name = trim( implode( ' ', array_filter( array( $age['name'] ?? '', $division['name'] ?? '', $type['name'] ?? '' ) ) ) );
		}
		if ( '' === $name ) {
			$name = $code;
		}
		if ( mb_strlen( $name ) > 190 ) {
			$errors[] = 'The event name must be 190 characters or fewer.';
		}

		$sort = isset( $input['sort_order'] ) && '' !== (string) $input['sort_order'] ? max( 0, (int) $input['sort_order'] ) : null;

		return array(
			array(
				'code'          => $code,
				'name'          => $name,
				'event_type_id' => (int) ( $type['id'] ?? 0 ),
				'age_group_id'  => $age ? (int) $age['id'] : null,
				'division_id'   => $division ? (int) $division['id'] : null,
				'sort_order'    => $sort,
				'notes'         => trim( (string) ( $input['notes'] ?? '' ) ),
			),
			$errors,
		);
	}

	/**
	 * A setup-list row that belongs to this edition and is active (an inactive one is accepted only if the event already uses it).
	 *
	 * @return array<string, mixed>|null
	 */
	private function resolve( string $kind, int $id, int $edition_id, int $current_id ): ?array {
		if ( $id <= 0 ) {
			return null;
		}
		$row = $this->lookups[ $kind ]->find( $id );
		if ( null === $row || (int) $row['edition_id'] !== $edition_id ) {
			return null;
		}
		if ( ! (int) $row['is_active'] && $id !== $current_id ) {
			return null;
		}
		return $row;
	}
}
