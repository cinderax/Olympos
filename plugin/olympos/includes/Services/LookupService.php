<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Repository\ScoringRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Diff;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Rules for the four setup lists: event types, age groups, divisions and venues. */
final class LookupService {

	/** key => [singular, plural, audit object type] */
	public const KINDS = array(
		'event_types' => array( 'Event type', 'Event types', 'event_type' ),
		'age_groups'  => array( 'Age group', 'Age groups', 'age_group' ),
		'divisions'   => array( 'Division', 'Divisions', 'division' ),
		'venues'      => array( 'Venue', 'Venues', 'venue' ),
	);

	public const MEASURES = array(
		'time'     => 'Time (fastest wins)',
		'distance' => 'Distance (furthest wins)',
		'height'   => 'Height (highest wins)',
		'points'   => 'Points (most points wins)',
		'none'     => 'Finishing position only',
	);

	/** @param array<string, LookupRepository> $repos keyed by kind */
	public function __construct(
		private array $repos,
		private EventRepository $events,
		private ScheduleRepository $schedule,
		private EditionRepository $editions,
		private AuditLogger $audit,
		private ?ParticipantRepository $participants = null,
		private ?ScoringRepository $scoring = null,
		private ?ResultRepository $results = null
	) {}

	/** @param array<string, mixed> $input */
	public function create( string $kind, int $edition_id, array $input ): Result {
		if ( ! isset( self::KINDS[ $kind ] ) ) {
			return Result::failure( 'Unknown list.' );
		}
		$blocked = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		[ $data, $errors ] = $this->normalise( $kind, $edition_id, $input, 0 );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		$repo = $this->repos[ $kind ];
		if ( null === $data['sort_order'] ) {
			$data['sort_order'] = $repo->next_sort_order( $edition_id );
		}
		$now                 = Time::now_utc();
		$data['edition_id']  = $edition_id;
		$data['is_active']   = 1;
		$data['row_version'] = 1;
		$data['created_at']  = $now;
		$data['updated_at']  = $now;

		$id = $repo->insert( $data );
		if ( ! $id ) {
			return Result::failure( 'It could not be saved.' );
		}
		$this->audit->record( self::KINDS[ $kind ][2] . '.created', self::KINDS[ $kind ][2], $id, $edition_id, null, $data );
		return Result::success( array( 'id' => $id ) );
	}

	/** @param array<string, mixed> $input */
	public function update( string $kind, int $id, array $input, int $expected_version ): Result {
		if ( ! isset( self::KINDS[ $kind ] ) ) {
			return Result::failure( 'Unknown list.' );
		}
		$repo     = $this->repos[ $kind ];
		$existing = $repo->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That item does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		[ $data, $errors ] = $this->normalise( $kind, $edition_id, $input, $id );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		if ( null === $data['sort_order'] ) {
			$data['sort_order'] = (int) $existing['sort_order'];
		}
		if ( 'event_types' === $kind && (int) $existing['is_relay'] !== (int) $data['is_relay'] && $this->usage( $kind, $id ) > 0 ) {
			return Result::failure( 'Events already use this event type, so its relay setting can no longer be changed.' );
		}
		if ( 'event_types' === $kind && null !== $this->results && (string) $existing['measure'] !== (string) $data['measure'] && $this->results->count_for_event_type( $id ) > 0 ) {
			return Result::failure( 'Results have been recorded for events of this type, so how it is measured can no longer be changed.' );
		}
		$data['updated_at'] = Time::now_utc();

		if ( ! $repo->update_versioned( $id, $data, $expected_version ) ) {
			return Result::failure( 'Someone else changed this item while you were editing. Reload the page and try again.' );
		}
		$fields = array( 'name', 'sort_order', 'measure', 'is_relay' );
		[ $old, $new ] = Diff::changed( $existing, $data, $fields );
		if ( $new ) {
			DataVersion::bump( $edition_id );
			$this->audit->record( self::KINDS[ $kind ][2] . '.updated', self::KINDS[ $kind ][2], $id, $edition_id, $old, $new );
		}
		return Result::success( array( 'id' => $id ) );
	}

	public function set_active( string $kind, int $id, bool $active ): Result {
		if ( ! isset( self::KINDS[ $kind ] ) ) {
			return Result::failure( 'Unknown list.' );
		}
		$repo     = $this->repos[ $kind ];
		$existing = $repo->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That item does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		$ok = $repo->update_versioned( $id, array( 'is_active' => $active ? 1 : 0, 'updated_at' => Time::now_utc() ), (int) $existing['row_version'] );
		if ( ! $ok ) {
			return Result::failure( 'It could not be updated. Reload and try again.' );
		}
		$object = self::KINDS[ $kind ][2];
		DataVersion::bump( $edition_id );
		$this->audit->record( $object . ( $active ? '.activated' : '.deactivated' ), $object, $id, $edition_id );
		return Result::success();
	}

	/** Only unused items can be deleted; everything else is deactivated. */
	public function delete( string $kind, int $id ): Result {
		if ( ! isset( self::KINDS[ $kind ] ) ) {
			return Result::failure( 'Unknown list.' );
		}
		$repo     = $this->repos[ $kind ];
		$existing = $repo->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That item does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		$used = $this->usage( $kind, $id );
		if ( $used > 0 ) {
			return Result::failure( sprintf( 'It is used by %d record(s), so it cannot be deleted. Deactivate it instead.', $used ) );
		}
		if ( ! $repo->delete( $id ) ) {
			return Result::failure( 'It could not be deleted.' );
		}
		$this->audit->record( self::KINDS[ $kind ][2] . '.deleted', self::KINDS[ $kind ][2], $id, $edition_id, $existing, null );
		return Result::success();
	}

	/** How many records depend on this item. */
	public function usage( string $kind, int $id ): int {
		switch ( $kind ) {
			case 'event_types':
				return $this->events->count_using( 'event_type_id', $id );
			case 'age_groups':
				return $this->events->count_using( 'age_group_id', $id ) + ( $this->participants ? $this->participants->count_using( 'age_group_id', $id ) : 0 ) + ( $this->scoring ? $this->scoring->count_using_age_group( $id ) : 0 );
			case 'divisions':
				return $this->events->count_using( 'division_id', $id ) + ( $this->participants ? $this->participants->count_using( 'division_id', $id ) : 0 );
			case 'venues':
				return $this->schedule->count_using_venue( $id );
		}
		return 0;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array{0: array<string, mixed>, 1: string[]}
	 */
	private function normalise( string $kind, int $edition_id, array $input, int $exclude_id ): array {
		$errors = array();
		$repo   = $this->repos[ $kind ];

		$name = trim( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			$errors[] = 'A name is required.';
		} elseif ( mb_strlen( $name ) > 100 ) {
			$errors[] = 'The name must be 100 characters or fewer.';
		} elseif ( $repo->name_exists( $edition_id, $name, $exclude_id ) ) {
			$errors[] = 'Another item in this list already uses that name.';
		}

		$sort = isset( $input['sort_order'] ) && '' !== (string) $input['sort_order'] ? max( 0, (int) $input['sort_order'] ) : null;
		$data = array( 'name' => $name, 'sort_order' => $sort );

		if ( 'event_types' === $kind ) {
			$measure = (string) ( $input['measure'] ?? '' );
			if ( ! isset( self::MEASURES[ $measure ] ) ) {
				$errors[] = 'Choose how this event is measured.';
			}
			$data['measure']    = $measure;
			$data['rank_order'] = 'time' === $measure ? 'lowest_wins' : 'highest_wins';
			$data['is_relay']   = empty( $input['is_relay'] ) ? 0 : 1;
		}

		return array( $data, $errors );
	}
}
