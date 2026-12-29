<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\AnnouncementRepository;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Diff;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Business rules for edition announcements. */
final class AnnouncementService {

	public const PRIORITIES = array(
		'normal'    => 'Normal',
		'important' => 'Important',
		'urgent'    => 'Urgent',
	);

	public const STATUSES = array(
		'draft'     => 'Draft',
		'published' => 'Published',
		'archived'  => 'Archived',
	);

	private const TRACKED = array( 'title', 'body', 'priority', 'status', 'publish_at', 'expires_at', 'link_url', 'attachment_id', 'is_pinned' );

	public function __construct(
		private AnnouncementRepository $announcements,
		private EditionRepository $editions,
		private AuditLogger $audit
	) {}

	/** @param array<string, mixed> $input */
	public function create( int $edition_id, array $input ): Result {
		$edition = $this->editions->find( $edition_id );
		if ( null === $edition ) {
			return Result::failure( 'That edition does not exist.' );
		}
		$blocked = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}

		[ $data, $errors ] = $this->normalise( $edition, $input );
		if ( $errors ) {
			return Result::failure( $errors );
		}

		$now                 = Time::now_utc();
		$data['edition_id']  = $edition_id;
		$data['created_by']  = get_current_user_id();
		$data['row_version'] = 1;
		$data['created_at']  = $now;
		$data['updated_at']  = $now;
		if ( 'published' === $data['status'] && null === $data['publish_at'] ) {
			$data['publish_at'] = $now;
		}

		$id = $this->announcements->insert( $data );
		if ( ! $id ) {
			return Result::failure( 'The announcement could not be saved.' );
		}
		if ( 'published' === $data['status'] ) {
			DataVersion::bump( $edition_id );
		}
		$this->audit->record( 'announcement.created', 'announcement', $id, $edition_id, null, $data );
		return Result::success( array( 'id' => $id ) );
	}

	/** @param array<string, mixed> $input */
	public function update( int $id, array $input, int $expected_version ): Result {
		$existing = $this->announcements->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That announcement does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$edition    = $this->editions->find( $edition_id );
		if ( null === $edition ) {
			return Result::failure( 'That edition does not exist.' );
		}
		$blocked = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}

		[ $data, $errors ] = $this->normalise( $edition, $input );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		$now                = Time::now_utc();
		$data['updated_at'] = $now;
		if ( 'published' === $data['status'] && null === $data['publish_at'] ) {
			$data['publish_at'] = $existing['publish_at'] ?: $now;
		}

		if ( ! $this->announcements->update_versioned( $id, $data, $expected_version ) ) {
			return Result::failure( 'Someone else changed this announcement while you were editing. Reload the page and try again.' );
		}

		[ $old, $new ] = Diff::changed( $existing, $data, self::TRACKED );
		if ( $new ) {
			if ( 'published' === $existing['status'] || 'published' === $data['status'] ) {
				DataVersion::bump( $edition_id );
			}
			$this->audit->record( 'announcement.updated', 'announcement', $id, $edition_id, $old, $new );
		}
		return Result::success( array( 'id' => $id ) );
	}

	public function set_status( int $id, string $status ): Result {
		if ( ! isset( self::STATUSES[ $status ] ) ) {
			return Result::failure( 'Unknown status.' );
		}
		$existing = $this->announcements->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That announcement does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( $existing['status'] === $status ) {
			return Result::success();
		}
		$now    = Time::now_utc();
		$update = array( 'status' => $status, 'updated_at' => $now );
		if ( 'published' === $status && empty( $existing['publish_at'] ) ) {
			$update['publish_at'] = $now;
		}
		if ( ! $this->announcements->update_versioned( $id, $update, (int) $existing['row_version'] ) ) {
			return Result::failure( 'The announcement could not be updated. Reload and try again.' );
		}
		if ( 'published' === $existing['status'] || 'published' === $status ) {
			DataVersion::bump( $edition_id );
		}
		$this->audit->record(
			'announcement.status_changed',
			'announcement',
			$id,
			$edition_id,
			array( 'status' => $existing['status'] ),
			array( 'status' => $status )
		);
		return Result::success();
	}

	public function delete( int $id ): Result {
		$existing = $this->announcements->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'That announcement does not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( ! $this->announcements->delete( $id ) ) {
			return Result::failure( 'The announcement could not be deleted.' );
		}
		if ( 'published' === $existing['status'] ) {
			DataVersion::bump( $edition_id );
		}
		$this->audit->record( 'announcement.deleted', 'announcement', $id, $edition_id, $existing, null );
		return Result::success();
	}

	/**
	 * @param array<string, mixed> $edition
	 * @param array<string, mixed> $input
	 * @return array{0: array<string, mixed>, 1: string[]}
	 */
	private function normalise( array $edition, array $input ): array {
		$errors   = array();
		$timezone = (string) $edition['timezone'];

		$title = trim( (string) ( $input['title'] ?? '' ) );
		if ( '' === $title ) {
			$errors[] = 'Title is required.';
		} elseif ( mb_strlen( $title ) > 190 ) {
			$errors[] = 'Title must be 190 characters or fewer.';
		}

		$body = trim( (string) ( $input['body'] ?? '' ) );
		if ( '' === $body ) {
			$errors[] = 'Message is required.';
		} elseif ( mb_strlen( $body ) > 5000 ) {
			$errors[] = 'Message must be 5000 characters or fewer.';
		}

		$priority = (string) ( $input['priority'] ?? 'normal' );
		if ( ! isset( self::PRIORITIES[ $priority ] ) ) {
			$errors[] = 'Choose a valid priority.';
		}

		$status = (string) ( $input['status'] ?? 'draft' );
		if ( ! isset( self::STATUSES[ $status ] ) ) {
			$errors[] = 'Choose a valid status.';
		}

		$publish_raw = trim( (string) ( $input['publish_at'] ?? '' ) );
		$publish_at  = '' === $publish_raw ? null : Time::local_to_utc( $publish_raw, $timezone );
		if ( '' !== $publish_raw && null === $publish_at ) {
			$errors[] = 'Publish date and time is not valid.';
		}

		$expires_raw = trim( (string) ( $input['expires_at'] ?? '' ) );
		$expires_at  = '' === $expires_raw ? null : Time::local_to_utc( $expires_raw, $timezone );
		if ( '' !== $expires_raw && null === $expires_at ) {
			$errors[] = 'Expiry date and time is not valid.';
		}
		if ( null !== $publish_at && null !== $expires_at && $expires_at <= $publish_at ) {
			$errors[] = 'Expiry date and time must be after the publish date and time.';
		}

		$link_raw = trim( (string) ( $input['link_url'] ?? '' ) );
		$link_url = null;
		if ( '' !== $link_raw ) {
			if ( mb_strlen( $link_raw ) > 500 ) {
				$errors[] = 'Link URL must be 500 characters or fewer.';
			} else {
				$clean  = esc_url_raw( $link_raw, array( 'http', 'https' ) );
				$parsed = wp_parse_url( $clean );
				if ( '' === $clean || empty( $parsed['scheme'] ) || ! in_array( strtolower( (string) $parsed['scheme'] ), array( 'http', 'https' ), true ) ) {
					$errors[] = 'Link URL must be a valid http:// or https:// address.';
				} else {
					$link_url = $clean;
				}
			}
		}

		$attachment_id = (int) ( $input['attachment_id'] ?? 0 );
		if ( $attachment_id > 0 ) {
			$mime = get_post_mime_type( $attachment_id );
			if ( ! wp_attachment_is_image( $attachment_id ) && ( ! is_string( $mime ) || false === strpos( $mime, 'pdf' ) ) ) {
				$attachment_id = 0;
				$errors[] = 'Choose an image or PDF attachment.';
			}
		}
		$is_pinned = empty( $input['is_pinned'] ) ? 0 : 1;

		return array(
			array(
				'title'      => $title,
				'body'       => $body,
				'priority'   => $priority,
				'status'     => $status,
				'publish_at' => $publish_at,
				'expires_at' => $expires_at,
				'link_url'   => $link_url,
				'attachment_id' => $attachment_id > 0 ? $attachment_id : null,
				'is_pinned'     => $is_pinned,
			),
			$errors,
		);
	}
}
