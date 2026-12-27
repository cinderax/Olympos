<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Domain\Scoring\Standings;
use SchoolSportsMeet\Repository\{AuditRepository, AwardRepository, HouseRepository};
use SchoolSportsMeet\Support\{DataVersion, Time};

defined( 'ABSPATH' ) || exit;

/** Bonus house points and the public standings switch, both for the meet teacher. */
final class AwardService {

	public static function hidden( int $edition_id ): bool {
		return (bool) get_option( 'ssm_hide_standings_' . $edition_id, 0 );
	}

	public function set_hidden( int $edition_id, bool $hide ): string {
		if ( ! current_user_can( Capabilities::APPROVE_RESULTS ) ) {
			return 'You cannot change that.';
		}
		update_option( 'ssm_hide_standings_' . $edition_id, $hide ? 1 : 0, false );
		$this->changed( $edition_id, $hide ? 'standings.hidden' : 'standings.shown', 'edition', $edition_id );
		return '';
	}

	/** $key stops the same champion bonus being given twice. */
	public function give( int $edition_id, int $house_id, string $points, string $reason, ?string $key = null ): string {
		if ( ! current_user_can( Capabilities::APPROVE_RESULTS ) ) {
			return 'You cannot give house points.';
		}
		$value = Standings::points_from_text( $points );
		$house = ( new HouseRepository() )->find( $house_id );
		if ( ! $value || ! $house || (int) $house['edition_id'] !== $edition_id || '' === trim( $reason ) ) {
			return 'Choose a house, points above zero and a reason.';
		}
		$row = array( 'edition_id' => $edition_id, 'house_id' => $house_id, 'points' => $value, 'reason' => mb_substr( trim( $reason ), 0, 190 ), 'award_key' => $key, 'created_by' => get_current_user_id(), 'created_at' => Time::now_utc() );
		if ( ! ( new AwardRepository() )->add( $row ) ) {
			return 'That award has already been given.';
		}
		$this->changed( $edition_id, 'award.given', 'house', $house_id );
		return '';
	}

	public function remove( int $edition_id, int $id ): string {
		$awards = new AwardRepository();
		$award  = $awards->find( $id );
		if ( ! current_user_can( Capabilities::APPROVE_RESULTS ) || ! $award || (int) $award['edition_id'] !== $edition_id || ! $awards->delete( $id ) ) {
			return 'That award could not be removed.';
		}
		$this->changed( $edition_id, 'award.removed', 'house', (int) $award['house_id'] );
		return '';
	}

	private function changed( int $edition_id, string $action, string $type, int $id ): void {
		DataVersion::bump( $edition_id );
		( new AuditLogger( new AuditRepository() ) )->record( $action, $type, $id, $edition_id );
	}
}
