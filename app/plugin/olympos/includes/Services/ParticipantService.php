<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\TeamRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Diff;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

use SchoolSportsMeet\Repository\EntryRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Athletes. Students are minors, so this service stores the minimum (name, house, age group,
 * division, optional private school reference) and keeps names and references OUT of the
 * audit log: the log records which house/age group/division changed and that a name or
 * reference was edited, never the values themselves.
 */
final class ParticipantService {

	/** Fields whose values may appear in the audit log (none identify a student). */
	private const AUDIT_SAFE = array( 'house_id', 'age_group_id', 'division_id' );

	/** @param array<string, LookupRepository> $lookups needs age_groups and divisions */
	public function __construct(
		private ParticipantRepository $participants,
		private EditionRepository $editions,
		private HouseRepository $houses,
		private array $lookups,
		private TeamRepository $teams,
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
		$now                 = Time::now_utc();
		$data['edition_id']  = $edition_id;
		$data['is_active']   = 1;
		$data['row_version'] = 1;
		$data['created_at']  = $now;
		$data['updated_at']  = $now;

		$id = $this->participants->insert( $data );
		if ( ! $id ) {
			return Result::failure( 'The athlete could not be saved.' );
		}
		$this->audit->record( 'participant.created', 'participant', $id, $edition_id, null, array_intersect_key( $data, array_flip( self::AUDIT_SAFE ) ), $note );
		return Result::success( array( 'id' => $id ) );
	}

	/** @param array<string, mixed> $input */
	public function update( int $id, array $input, int $expected_version ): Result {
		$existing = $this->participants->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That athlete does not exist.' );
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
		if ( null !== $this->results && (int) $existing['house_id'] !== (int) $data['house_id'] && $this->results->count_for_participant( $id ) > 0 ) {
			return Result::failure( 'Results have been recorded for this athlete, so their house can no longer be changed.' );
		}
		$data['updated_at'] = Time::now_utc();

		if ( ! $this->participants->update_versioned( $id, $data, $expected_version ) ) {
			return Result::failure( 'Someone else changed this athlete while you were editing. Reload the page and try again.' );
		}
		[ $old, $new ] = Diff::changed( $existing, $data, self::AUDIT_SAFE );
		$edited        = array();
		if ( (string) $existing['display_name'] !== (string) $data['display_name'] ) {
			$edited[] = 'name';
		}
		if ( (string) ( $existing['school_ref'] ?? '' ) !== (string) ( $data['school_ref'] ?? '' ) ) {
			$edited[] = 'admission number';
		}
		if ( $new || $edited ) {
			DataVersion::bump( $edition_id );
			$this->audit->record( 'participant.updated', 'participant', $id, $edition_id, $old ?: null, $new ?: null, $edited ? 'Edited: ' . implode( ', ', $edited ) : null );
		}
		return Result::success( array( 'id' => $id ) );
	}

	public function set_active( int $id, bool $active ): Result {
		$existing = $this->participants->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That athlete does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		$ok = $this->participants->update_versioned( $id, array( 'is_active' => $active ? 1 : 0, 'updated_at' => Time::now_utc() ), (int) $existing['row_version'] );
		if ( ! $ok ) {
			return Result::failure( 'The athlete could not be updated. Reload and try again.' );
		}
		$this->audit->record( $active ? 'participant.activated' : 'participant.deactivated', 'participant', $id, $edition_id );
		return Result::success();
	}

	/**
	 * Permanently remove an athlete (for example a mistaken entry, or a request to erase a student's data).
	 * Not possible while the athlete is in a relay team: remove them from the team first.
	 */
	public function delete( int $id ): Result {
		$existing = $this->participants->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That athlete does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( null !== $this->results && $this->results->count_for_participant( $id ) > 0 ) {
			return Result::failure( 'Results have been recorded for this athlete, so they cannot be deleted. Deactivate them instead.' );
		}
		if ( $this->teams->count_with_participant( $id ) > 0 ) {
			return Result::failure( 'This athlete is in a relay team. Remove them from the team first, or deactivate them instead.' );
		}
		if ( ( new EntryRepository() )->count_for( 'participant_id', $id ) > 0 ) {
			return Result::failure( 'This athlete has event entries, so they cannot be deleted. Remove the entries first, or deactivate them instead.' );
		}
		if ( ! $this->participants->delete( $id ) ) {
			return Result::failure( 'The athlete could not be deleted.' );
		}
		$this->audit->record( 'participant.deleted', 'participant', $id, $edition_id );
		return Result::success();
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

	/**
	 * @param array<string, mixed>      $input
	 * @param array<string, mixed>|null $existing
	 * @return array{0: array<string, mixed>, 1: string[]}
	 */
	private function normalise( int $edition_id, array $input, int $exclude_id, ?array $existing ): array {
		$errors = array();

		$name = trim( (string) preg_replace( '/\s+/u', ' ', (string) ( $input['display_name'] ?? '' ) ) );
		if ( '' === $name ) {
			$errors[] = 'The name is required.';
		} elseif ( mb_strlen( $name ) > 120 ) {
			$errors[] = 'The name must be 120 characters or fewer.';
		} elseif ( 1 !== preg_match( '/\p{L}/u', $name ) ) {
			$errors[] = 'The name must contain letters.';
		}

		$house_id = (int) ( $input['house_id'] ?? 0 );
		$house    = $house_id > 0 ? $this->houses->find( $house_id ) : null;
		if ( null === $house || (int) $house['edition_id'] !== $edition_id || ( ! (int) $house['is_active'] && $house_id !== (int) ( $existing['house_id'] ?? 0 ) ) ) {
			$errors[] = 'Choose an active house from this edition.';
		}

		$age_id = (int) ( $input['age_group_id'] ?? 0 );
		if ( $age_id > 0 && ! $this->usable( 'age_groups', $age_id, $edition_id, (int) ( $existing['age_group_id'] ?? 0 ) ) ) {
			$errors[] = 'Choose an active age group from this edition.';
		}
		$division_id = (int) ( $input['division_id'] ?? 0 );
		if ( $division_id > 0 && ! $this->usable( 'divisions', $division_id, $edition_id, (int) ( $existing['division_id'] ?? 0 ) ) ) {
			$errors[] = 'Choose an active division from this edition.';
		}

		$ref = trim( (string) ( $input['school_ref'] ?? '' ) );
		if ( '' !== $ref ) {
			if ( 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9\-\/\._ ]{0,39}$/', $ref ) ) {
				$errors[] = 'The admission number may contain letters, numbers and - / . _ (up to 40 characters).';
			} elseif ( $this->participants->ref_exists( $edition_id, $ref, $exclude_id ) ) {
				$errors[] = 'Another athlete in this edition already has that admission number.';
			}
		}

		return array(
			array(
				'display_name' => $name,
				'house_id'     => $house_id,
				'age_group_id' => $age_id > 0 ? $age_id : null,
				'division_id'  => $division_id > 0 ? $division_id : null,
				'school_ref'   => '' === $ref ? null : $ref,
			),
			$errors,
		);
	}

	private function usable( string $kind, int $id, int $edition_id, int $current_id ): bool {
		$row = $this->lookups[ $kind ]->find( $id );
		return null !== $row && (int) $row['edition_id'] === $edition_id && ( (int) $row['is_active'] || $id === $current_id );
	}
}
