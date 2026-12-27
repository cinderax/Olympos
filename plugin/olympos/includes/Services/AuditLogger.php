<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\AuditRepository;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Records who did what. Call it from services, after the change succeeded. */
final class AuditLogger {

	public function __construct( private AuditRepository $repository ) {}

	/**
	 * @param array<string, mixed>|null $old
	 * @param array<string, mixed>|null $new
	 */
	public function record( string $action, string $object_type, ?int $object_id, ?int $edition_id = null, ?array $old = null, ?array $new = null, ?string $note = null ): void {
		$this->repository->insert(
			array(
				'edition_id'  => $edition_id,
				'user_id'     => get_current_user_id(),
				'action'      => $action,
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'old_values'  => null === $old ? null : wp_json_encode( $old ),
				'new_values'  => null === $new ? null : wp_json_encode( $new ),
				'note'        => $note,
				'created_at'  => Time::now_utc(),
			)
		);
	}
}
