<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Business rules for Sports Meet editions. Admin screens and (later) the REST API both call this. */
final class EditionService {

	public const STATUSES = array(
		'setup'     => 'Setup',
		'active'    => 'Active',
		'completed' => 'Completed',
		'archived'  => 'Archived',
	);

	public const NAME_DISPLAY = array(
		'full'     => 'Full names',
		'initials' => 'Initials only',
		'hidden'   => 'Hide student names',
	);

	/** Allowed status changes. Reopening an archived edition is possible but always audited. */
	private const TRANSITIONS = array(
		'setup'     => array( 'active' ),
		'active'    => array( 'setup', 'completed' ),
		'completed' => array( 'active', 'archived' ),
		'archived'  => array( 'completed' ),
	);

	private const TRACKED = array( 'title', 'edition_year', 'timezone', 'starts_at', 'ends_at', 'countdown_at', 'public_visible', 'name_display', 'description' );

	public function __construct( private EditionRepository $editions, private AuditLogger $audit ) {}

	/** @return string[] statuses this edition may move to */
	public static function allowed_transitions( string $status ): array {
		return self::TRANSITIONS[ $status ] ?? array();
	}

	/** @param array<string, mixed> $input */
	public function create( array $input ): Result {
		[ $data, $errors ] = $this->normalise( $input );
		if ( $errors ) {
			return Result::failure( $errors );
		}

		$now                = Time::now_utc();
		$data['slug']       = $this->unique_slug( (string) $data['title'], (int) $data['edition_year'] );
		$data['status']     = 'setup';
		$data['row_version'] = 1;
		$data['created_by'] = get_current_user_id();
		$data['created_at'] = $now;
		$data['updated_at'] = $now;

		$id = $this->editions->insert( $data );
		if ( ! $id ) {
			return Result::failure( 'The edition could not be saved.' );
		}

		// The very first edition becomes the current one automatically.
		if ( null === $this->editions->current() ) {
			$this->editions->set_current( $id );
		}

		$this->audit->record( 'edition.created', 'edition', $id, $id, null, $data );
		return Result::success( array( 'id' => $id ) );
	}

	/** @param array<string, mixed> $input */
	public function update( int $id, array $input, int $expected_version ): Result {
		$existing = $this->editions->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That edition does not exist.' );
		}
		if ( 'archived' === $existing['status'] ) {
			return Result::failure( 'Archived editions are read-only. Reopen the edition first if a correction is really needed.' );
		}

		[ $data, $errors ] = $this->normalise( $input );
		if ( $errors ) {
			return Result::failure( $errors );
		}

		$data['updated_at'] = Time::now_utc();
		if ( ! $this->editions->update_versioned( $id, $data, $expected_version ) ) {
			return Result::failure( 'Someone else changed this edition while you were editing. Reload the page and try again.' );
		}

		$old = array();
		$new = array();
		foreach ( self::TRACKED as $field ) {
			if ( (string) ( $existing[ $field ] ?? '' ) !== (string) ( $data[ $field ] ?? '' ) ) {
				$old[ $field ] = $existing[ $field ] ?? null;
				$new[ $field ] = $data[ $field ] ?? null;
			}
		}
		if ( $new ) {
			DataVersion::bump( $id );
			$this->audit->record( 'edition.updated', 'edition', $id, $id, $old, $new );
		}
		return Result::success( array( 'id' => $id ) );
	}

	public function change_status( int $id, string $status ): Result {
		$edition = $this->editions->find( $id );
		if ( null === $edition ) {
			return Result::failure( 'That edition does not exist.' );
		}
		if ( ! in_array( $status, self::allowed_transitions( (string) $edition['status'] ), true ) ) {
			return Result::failure( 'That status change is not allowed.' );
		}
		if ( ! $this->editions->update_status( $id, $status ) ) {
			return Result::failure( 'The status could not be changed.' );
		}
		if ( 'archived' === $status && 1 === (int) $edition['is_current'] ) {
			$this->editions->clear_current_for( $id );
		}
		DataVersion::bump( $id );
		$this->audit->record( 'edition.status_changed', 'edition', $id, $id, array( 'status' => $edition['status'] ), array( 'status' => $status ) );
		return Result::success();
	}

	public function set_current( int $id ): Result {
		$edition = $this->editions->find( $id );
		if ( null === $edition ) {
			return Result::failure( 'That edition does not exist.' );
		}
		if ( 'archived' === $edition['status'] ) {
			return Result::failure( 'An archived edition cannot be the current edition.' );
		}
		$previous = $this->editions->current();
		if ( ! $this->editions->set_current( $id ) ) {
			return Result::failure( 'The current edition could not be changed.' );
		}
		if ( ! empty( $previous['id'] ) ) {
			DataVersion::bump( (int) $previous['id'] );
		}
		DataVersion::bump( $id );
		$this->audit->record( 'edition.set_current', 'edition', $id, $id, array( 'current_edition_id' => $previous['id'] ?? null ), array( 'current_edition_id' => $id ) );
		return Result::success();
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array{0: array<string, mixed>, 1: string[]}
	 */
	private function normalise( array $input ): array {
		$errors = array();

		$title = trim( (string) ( $input['title'] ?? '' ) );
		if ( '' === $title ) {
			$errors[] = 'Title is required.';
		} elseif ( mb_strlen( $title ) > 190 ) {
			$errors[] = 'Title must be 190 characters or fewer.';
		}

		$year = (int) ( $input['edition_year'] ?? 0 );
		if ( $year < 2000 || $year > 2100 ) {
			$errors[] = 'Year must be between 2000 and 2100.';
		}

		$timezone = (string) ( $input['timezone'] ?? '' );
		$tz_valid = Time::is_valid_timezone( $timezone );
		if ( ! $tz_valid ) {
			$errors[] = 'Choose a valid timezone.';
		}

		$dates = array();
		foreach ( array(
			'starts_at'    => 'Start date and time',
			'ends_at'      => 'End date and time',
			'countdown_at' => 'Countdown target',
		) as $field => $label ) {
			$raw            = trim( (string) ( $input[ $field ] ?? '' ) );
			$dates[ $field ] = $tz_valid ? Time::local_to_utc( $raw, $timezone ) : null;
			if ( $tz_valid && '' !== $raw && null === $dates[ $field ] ) {
				$errors[] = $label . ' is not a valid date and time.';
			}
		}
		if ( null !== $dates['starts_at'] && null !== $dates['ends_at'] && $dates['ends_at'] < $dates['starts_at'] ) {
			$errors[] = 'The end must not be before the start.';
		}

		$name_display = (string) ( $input['name_display'] ?? 'full' );
		if ( ! isset( self::NAME_DISPLAY[ $name_display ] ) ) {
			$errors[] = 'Choose how student names are shown.';
		}

		$data = array(
			'title'          => $title,
			'edition_year'   => $year,
			'timezone'       => $timezone,
			'starts_at'      => $dates['starts_at'],
			'ends_at'        => $dates['ends_at'],
			'countdown_at'   => $dates['countdown_at'],
			'public_visible' => empty( $input['public_visible'] ) ? 0 : 1,
			'name_display'   => $name_display,
			'description'    => trim( (string) ( $input['description'] ?? '' ) ),
		);

		return array( $data, $errors );
	}

	private function unique_slug( string $title, int $year ): string {
		$base = substr( sanitize_title( $title ), 0, 170 );
		if ( '' === $base ) {
			$base = 'edition-' . $year;
		}
		$slug = $base;
		$i    = 2;
		while ( $this->editions->slug_exists( $slug ) ) {
			$slug = $base . '-' . $i++;
		}
		return $slug;
	}
}
