<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Business rules for houses. Houses belong to one edition, so names and colours can change year to year. */
final class HouseService {

	private const TRACKED = array( 'name', 'short_code', 'colour', 'emblem_id', 'motto', 'description', 'captain_name', 'vice_captain_name', 'sort_order' );

	public function __construct(
		private HouseRepository $houses,
		private EditionRepository $editions,
		private AuditLogger $audit,
		private ?ParticipantRepository $participants = null,
		private ?ResultRepository $results = null
	) {}

	/** @param array<string, mixed> $input */
	public function create( int $edition_id, array $input ): Result {
		$blocked = $this->edition_error( $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}

		[ $data, $errors ] = $this->normalise( $edition_id, $input, 0 );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		if ( null === $data['sort_order'] ) {
			$data['sort_order'] = $this->houses->next_sort_order( $edition_id );
		}

		$now                 = Time::now_utc();
		$data['edition_id']  = $edition_id;
		$data['is_active']   = 1;
		$data['row_version'] = 1;
		$data['created_at']  = $now;
		$data['updated_at']  = $now;

		$id = $this->houses->insert( $data );
		if ( ! $id ) {
			return Result::failure( 'The house could not be saved.' );
		}
		$this->audit->record( 'house.created', 'house', $id, $edition_id, null, $data );
		DataVersion::bump( $edition_id );
		return Result::success( array( 'id' => $id ) );
	}

	/** @param array<string, mixed> $input */
	public function update( int $id, array $input, int $expected_version ): Result {
		$existing = $this->houses->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That house does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = $this->edition_error( $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}

		[ $data, $errors ] = $this->normalise( $edition_id, $input, $id );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		if ( null === $data['sort_order'] ) {
			$data['sort_order'] = (int) $existing['sort_order'];
		}
		$data['updated_at'] = Time::now_utc();

		if ( ! $this->houses->update_versioned( $id, $data, $expected_version ) ) {
			return Result::failure( 'Someone else changed this house while you were editing. Reload the page and try again.' );
		}
		$this->audit_changes( 'house.updated', $id, $edition_id, $existing, $data );
		DataVersion::bump( $edition_id );
		return Result::success( array( 'id' => $id ) );
	}

	public function set_active( int $id, bool $active ): Result {
		$existing = $this->houses->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That house does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = $this->edition_error( $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		$ok = $this->houses->update_versioned( $id, array( 'is_active' => $active ? 1 : 0, 'updated_at' => Time::now_utc() ), (int) $existing['row_version'] );
		if ( ! $ok ) {
			return Result::failure( 'The house could not be updated. Reload and try again.' );
		}
		$this->audit->record( $active ? 'house.activated' : 'house.deactivated', 'house', $id, $edition_id );
		DataVersion::bump( $edition_id );
		return Result::success();
	}

	/** Deleting is only allowed while the edition is in Setup; afterwards deactivate instead. */
	public function delete( int $id ): Result {
		$existing = $this->houses->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That house does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$edition    = $this->editions->find( $edition_id );
		if ( null === $edition || 'setup' !== $edition['status'] ) {
			return Result::failure( 'Houses can only be deleted while the edition is in Setup. Deactivate the house instead.' );
		}
		if ( null !== $this->participants && $this->participants->count_using( 'house_id', $id ) > 0 ) {
			return Result::failure( 'Athletes belong to this house, so it cannot be deleted. Deactivate it instead.' );
		}
		if ( null !== $this->results && $this->results->count_for_house( $id ) > 0 ) {
			return Result::failure( 'Results have been recorded for this house, so it cannot be deleted.' );
		}
		if ( ! $this->houses->delete( $id ) ) {
			return Result::failure( 'The house could not be deleted.' );
		}
		$this->audit->record( 'house.deleted', 'house', $id, $edition_id, $existing, null );
		DataVersion::bump( $edition_id );
		return Result::success();
	}

	/** Copy last year's houses into an empty edition (captains are not copied; they change every year). */
	public function copy_from_edition( int $source_id, int $target_id ): Result {
		if ( $source_id === $target_id ) {
			return Result::failure( 'Choose a different edition to copy from.' );
		}
		if ( null === $this->editions->find( $source_id ) ) {
			return Result::failure( 'The source edition does not exist.' );
		}
		$blocked = $this->edition_error( $target_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( $this->houses->for_edition( $target_id ) ) {
			return Result::failure( 'This edition already has houses. Copying is only possible into an empty edition.' );
		}

		$source = $this->houses->for_edition( $source_id );
		if ( ! $source ) {
			return Result::failure( 'The source edition has no houses to copy.' );
		}

		$now    = Time::now_utc();
		$copied = 0;
		foreach ( $source as $house ) {
			$id = $this->houses->insert(
				array(
					'edition_id'        => $target_id,
					'name'              => $house['name'],
					'short_code'        => $house['short_code'],
					'colour'            => $house['colour'],
					'emblem_id'         => $house['emblem_id'],
					'motto'             => $house['motto'],
					'description'       => $house['description'],
					'captain_name'      => null,
					'vice_captain_name' => null,
					'sort_order'        => (int) $house['sort_order'],
					'is_active'         => (int) $house['is_active'],
					'row_version'       => 1,
					'created_at'        => $now,
					'updated_at'        => $now,
				)
			);
			if ( $id ) {
				++$copied;
			}
		}
		$this->audit->record( 'house.copied', 'edition', $target_id, $target_id, null, array( 'source_edition_id' => $source_id, 'houses_copied' => $copied ) );
		DataVersion::bump( $target_id );
		return Result::success( array( 'copied' => $copied ) );
	}

	/** Null when the edition can be changed, otherwise the reason it cannot. */
	private function edition_error( int $edition_id ): ?string {
		$edition = $this->editions->find( $edition_id );
		if ( null === $edition ) {
			return 'That edition does not exist.';
		}
		if ( 'archived' === $edition['status'] ) {
			return 'Archived editions are read-only.';
		}
		return null;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array{0: array<string, mixed>, 1: string[]}
	 */
	private function normalise( int $edition_id, array $input, int $exclude_id ): array {
		$errors = array();

		$name = trim( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			$errors[] = 'House name is required.';
		} elseif ( mb_strlen( $name ) > 100 ) {
			$errors[] = 'House name must be 100 characters or fewer.';
		} elseif ( $this->houses->name_exists( $edition_id, $name, $exclude_id ) ) {
			$errors[] = 'Another house in this edition already uses that name.';
		}

		$code = strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $input['short_code'] ?? '' ) ) );
		if ( '' === $code ) {
			$errors[] = 'A short code (letters and numbers, up to 10) is required.';
		} elseif ( strlen( $code ) > 10 ) {
			$errors[] = 'Short code must be 10 characters or fewer.';
		} elseif ( $this->houses->code_exists( $edition_id, $code, $exclude_id ) ) {
			$errors[] = 'Another house in this edition already uses that short code.';
		}

		$colour = sanitize_hex_color( (string) ( $input['colour'] ?? '' ) );
		if ( ! $colour ) {
			$errors[] = 'Choose a valid house colour.';
		} elseif ( 4 === strlen( $colour ) ) {
			$colour = '#' . $colour[1] . $colour[1] . $colour[2] . $colour[2] . $colour[3] . $colour[3];
		}

		$emblem = (int) ( $input['emblem_id'] ?? 0 );
		if ( $emblem > 0 && ! wp_attachment_is_image( $emblem ) ) {
			$errors[] = 'The emblem must be an image from the media library.';
		}

		$motto = trim( (string) ( $input['motto'] ?? '' ) );
		if ( mb_strlen( $motto ) > 255 ) {
			$errors[] = 'Motto must be 255 characters or fewer.';
		}

		$captain = trim( (string) ( $input['captain_name'] ?? '' ) );
		$vice    = trim( (string) ( $input['vice_captain_name'] ?? '' ) );
		if ( mb_strlen( $captain ) > 120 || mb_strlen( $vice ) > 120 ) {
			$errors[] = 'Captain names must be 120 characters or fewer.';
		}

		$sort = isset( $input['sort_order'] ) && '' !== (string) $input['sort_order'] ? max( 0, (int) $input['sort_order'] ) : null;

		$data = array(
			'name'              => $name,
			'short_code'        => $code,
			'colour'            => (string) $colour,
			'emblem_id'         => $emblem > 0 ? $emblem : null,
			'motto'             => '' === $motto ? null : $motto,
			'description'       => trim( (string) ( $input['description'] ?? '' ) ),
			'captain_name'      => '' === $captain ? null : $captain,
			'vice_captain_name' => '' === $vice ? null : $vice,
			'sort_order'        => $sort,
		);

		return array( $data, $errors );
	}

	/**
	 * @param array<string, mixed> $existing
	 * @param array<string, mixed> $data
	 */
	private function audit_changes( string $action, int $id, int $edition_id, array $existing, array $data ): void {
		$old = array();
		$new = array();
		foreach ( self::TRACKED as $field ) {
			if ( (string) ( $existing[ $field ] ?? '' ) !== (string) ( $data[ $field ] ?? '' ) ) {
				$old[ $field ] = $existing[ $field ] ?? null;
				$new[ $field ] = $data[ $field ] ?? null;
			}
		}
		if ( $new ) {
			$this->audit->record( $action, 'house', $id, $edition_id, $old, $new );
		}
	}
}
