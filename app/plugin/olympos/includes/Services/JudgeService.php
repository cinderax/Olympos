<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\{AuditRepository, EditionRepository, EventRepository, LookupRepository, ParticipantRepository, ResultRepository, ResultSetRepository, RoundRepository, ScoringRepository, StartListRepository, TeamRepository};

defined( 'ABSPATH' ) || exit;

/** Judge assignment, and result entry limited to assigned events. Approval stays with the meet teacher. */
final class JudgeService {

	/** @return int[] */
	public static function events( int $user_id ): array {
		return array_map( 'intval', (array) get_user_meta( $user_id, 'ssm_events', true ) );
	}

	public function assign( int $user_id, array $event_ids ): string {
		$user = get_userdata( $user_id );
		if ( ! current_user_can( Capabilities::APPROVE_RESULTS ) || ! $user || ! in_array( 'ssm_judge', $user->roles, true ) ) {
			return 'You cannot assign that account.';
		}
		update_user_meta( $user_id, 'ssm_events', array_values( array_filter( array_map( 'absint', $event_ids ) ) ) );
		( new AuditLogger( new AuditRepository() ) )->record( 'judge.assigned', 'user', $user_id );
		return '';
	}

	public static function results(): ResultService {
		$editions = new EditionRepository();
		$audit    = new AuditLogger( new AuditRepository() );
		$rulesets = new RulesetService( new ScoringRepository(), $editions, new LookupRepository( 'age_groups' ), $audit );
		return new ResultService( new ResultSetRepository(), new ResultRepository(), new RoundRepository(), new EventRepository(), $editions, new ParticipantRepository(), new TeamRepository(), new LookupRepository( 'event_types' ), $rulesets, $audit );
	}

	public static function may_enter( int $round_id ): bool {
		$user  = wp_get_current_user();
		$round = ( new RoundRepository() )->find( $round_id );
		return $round && in_array( 'ssm_judge', $user->roles, true ) && ! get_user_meta( $user->ID, 'ssm_disabled', true ) && in_array( (int) $round['event_id'], self::events( $user->ID ), true );
	}

	/**
	 * @param array<int, array<string, string>> $rows
	 * @param int                               $version row_version the judge loaded, 0 if nothing was saved yet
	 */
	public function record( int $round_id, array $rows, int $version, bool $submit ): string {
		if ( ! self::may_enter( $round_id ) ) {
			return 'This event is not assigned to you.';
		}
		$sets = new ResultSetRepository();
		if ( $sets->published_for_round( $round_id ) ) {
			return 'These results are already approved. Ask the meet teacher about corrections.';
		}
		$allowed = array_column( ( new StartListRepository() )->for_round( $round_id ), 'competitor_id' );
		$set     = $sets->open_for_round( $round_id );
		foreach ( $set ? ( new ResultRepository() )->for_set( (int) $set['id'] ) : array() as $old ) {
			$allowed[] = $old['team_id'] ?: $old['participant_id'];
		}
		foreach ( $rows as $row ) {
			if ( ! in_array( (int) ( $row['competitor'] ?? 0 ), array_map( 'intval', $allowed ), true ) ) {
				return 'That competitor is not on the start list.';
			}
		}
		if ( ( $set ? (int) $set['row_version'] : 0 ) !== $version ) {
			return 'These results changed while you were working. Check them and save again.';
		}
		$service = self::results();
		if ( ! $set ) {
			$started = $service->start( $round_id );
			if ( ! $started->ok ) {
				return implode( ' ', (array) $started->errors );
			}
			$set = $sets->find( (int) $started->data['id'] );
		}
		$saved = $service->save( (int) $set['id'], $rows, (int) $set['row_version'] );
		if ( ! $saved->ok ) {
			return implode( ' ', (array) $saved->errors );
		}
		if ( $submit ) {
			$sent = $service->submit( (int) $set['id'] );
			return $sent->ok ? '' : implode( ' ', (array) $sent->errors );
		}
		return '';
	}
}
