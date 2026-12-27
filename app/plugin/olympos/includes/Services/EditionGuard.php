<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\EditionRepository;

defined( 'ABSPATH' ) || exit;

/** Shared check: may this edition's setup still be changed? */
final class EditionGuard {

	/** Null when changes are allowed, otherwise the reason they are not. */
	public static function error( EditionRepository $editions, int $edition_id ): ?string {
		$edition = $editions->find( $edition_id );
		if ( null === $edition ) {
			return 'That edition does not exist.';
		}
		if ( 'archived' === $edition['status'] ) {
			return 'Archived editions are read-only.';
		}
		return null;
	}
}
