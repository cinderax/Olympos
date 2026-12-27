<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Domain\Scoring\Entry as ScoreEntry;
use SchoolSportsMeet\Domain\Scoring\PlaceAssigner;
use SchoolSportsMeet\Domain\Scoring\ScoreEngine;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\ResultSetRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Repository\TeamRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Performance;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Result entry and approval.
 *
 *   draft --submit--> submitted --approve--> approved (published, scored)
 *     ^                  |  |
 *     |--- withdraw -----+  +--return--> returned --(edit, submit)--> submitted
 *                           +--reject--> rejected (final: start a new version)
 *
 * Nothing is public or counted until a set is APPROVED. A correction is a new version of an approved set: when it
 * is approved it replaces the old one (which becomes "superseded" and is kept). Points and medals are worked out
 * at approval time, by the pure scoring engine, and stored on every row together with the ruleset that was used.
 * Messages refer to row numbers, never to students' names, and the audit log never holds names or notes.
 */
final class ResultService {

	public const OUTCOMES = array(
		'finished' => 'Finished',
		'dns'      => 'Did not start',
		'dnf'      => 'Did not finish',
		'dq'       => 'Disqualified',
		'nr'       => 'No result',
	);

	public const STATUSES = array(
		'draft'      => 'Draft',
		'submitted'  => 'Waiting for approval',
		'returned'   => 'Returned for correction',
		'approved'   => 'Approved',
		'rejected'   => 'Rejected',
		'superseded' => 'Replaced by a newer version',
	);

	public const MAX_ROWS = 100;

	public function __construct(
		private ResultSetRepository $sets,
		private ResultRepository $results,
		private RoundRepository $rounds,
		private EventRepository $events,
		private EditionRepository $editions,
		private ParticipantRepository $participants,
		private TeamRepository $teams,
		private LookupRepository $event_types,
		private RulesetService $rulesets,
		private AuditLogger $audit
	) {}

	/**
	 * Everything about a round that the rules depend on, or the reason results cannot be entered for it.
	 *
	 * @return array{round: array, event: array, edition: array, type: array}|string
	 */
	public function context( int $round_id ) {
		$round   = $this->rounds->find( $round_id );
		$event   = $round ? $this->events->find( (int) $round['event_id'] ) : null;
		$edition = $event ? $this->editions->find( (int) $event['edition_id'] ) : null;
		$type    = $event ? $this->event_types->find( (int) $event['event_type_id'] ) : null;
		if ( null === $round || null === $event || null === $edition || null === $type ) {
			return 'That round does not exist.';
		}
		$blocked = EditionGuard::error( $this->editions, (int) $edition['id'] );
		if ( null !== $blocked ) {
			return $blocked;
		}
		if ( ! in_array( $edition['status'], array( 'active', 'completed' ), true ) ) {
			return 'Results can only be entered while the edition is Active (or Completed, for corrections). Mark the edition Active first.';
		}
		if ( 'active' !== $event['status'] ) {
			return 'This event is cancelled.';
		}
		return array( 'round' => $round, 'event' => $event, 'edition' => $edition, 'type' => $type );
	}

	/** Begin a new draft for a round, optionally copying the rows of an earlier version (for corrections). */
	public function start( int $round_id, ?int $copy_from = null ): Result {
		$ctx = $this->context( $round_id );
		if ( is_string( $ctx ) ) {
			return Result::failure( $ctx );
		}
		if ( null !== $this->sets->open_for_round( $round_id ) ) {
			return Result::failure( 'This round already has a result set in progress. Finish or discard it first.' );
		}
		if ( null !== $copy_from ) {
			$source = $this->sets->find( $copy_from );
			if ( null === $source || (int) $source['round_id'] !== $round_id ) {
				return Result::failure( 'The version to copy does not belong to this round.' );
			}
		}
		$now = Time::now_utc();
		$id  = $this->sets->insert(
			array(
				'round_id'    => $round_id,
				'version'     => $this->sets->max_version( $round_id ) + 1,
				'status'      => 'draft',
				'created_by'  => get_current_user_id(),
				'row_version' => 1,
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		if ( ! $id ) {
			return Result::failure( 'The result set could not be started.' );
		}
		if ( null !== $copy_from && ! $this->results->copy_rows( $copy_from, $id ) ) {
			$this->sets->delete_with_rows( $id );
			return Result::failure( 'The earlier results could not be copied.' );
		}
		$this->audit->record( 'results.started', 'result_set', $id, (int) $ctx['edition']['id'], null, array( 'round_id' => $round_id, 'copied_from' => $copy_from ) );
		return Result::success( array( 'id' => $id ) );
	}

	/**
	 * Replace the rows of a draft (or returned) set. Rows: competitor (athlete id, or team id for relays),
	 * position, outcome, performance.
	 *
	 * @param array<int, array<string, mixed>> $rows
	 */
	public function save( int $set_id, array $rows, int $expected_version ): Result {
		$set = $this->sets->find( $set_id );
		if ( null === $set ) {
			return Result::failure( 'That result set does not exist.' );
		}
		if ( ! in_array( $set['status'], array( 'draft', 'returned' ), true ) ) {
			return Result::failure( 'This result set can no longer be edited (it is ' . strtolower( self::STATUSES[ $set['status'] ] ?? $set['status'] ) . ').' );
		}
		$ctx = $this->context( (int) $set['round_id'] );
		if ( is_string( $ctx ) ) {
			return Result::failure( $ctx );
		}
		[ $clean, $errors ] = $this->normalise( $ctx, $set_id, $rows );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		if ( ! $this->sets->update_versioned( $set_id, array( 'updated_at' => Time::now_utc() ), $expected_version ) ) {
			return Result::failure( 'Someone else changed these results while you were editing. Reload the page and check before saving again.' );
		}
		if ( ! $this->results->replace_rows( $set_id, $clean ) ) {
			return Result::failure( 'The results could not be saved.' );
		}
		$this->audit->record( 'results.saved', 'result_set', $set_id, (int) $ctx['edition']['id'], null, array( 'round_id' => (int) $set['round_id'], 'rows' => count( $clean ) ) );
		return Result::success( array( 'rows' => count( $clean ) ) );
	}

	public function submit( int $set_id ): Result {
		$set = $this->sets->find( $set_id );
		if ( null === $set ) {
			return Result::failure( 'That result set does not exist.' );
		}
		if ( ! in_array( $set['status'], array( 'draft', 'returned' ), true ) ) {
			return Result::failure( 'Only a draft can be submitted.' );
		}
		$ctx = $this->context( (int) $set['round_id'] );
		if ( is_string( $ctx ) ) {
			return Result::failure( $ctx );
		}
		if ( ! $this->results->for_set( $set_id ) ) {
			return Result::failure( 'Enter at least one result before submitting.' );
		}
		$ok = $this->sets->transition(
			$set_id,
			array( 'draft', 'returned' ),
			array( 'status' => 'submitted', 'submitted_by' => get_current_user_id(), 'submitted_at' => Time::now_utc(), 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null )
		);
		if ( ! $ok ) {
			return Result::failure( 'The result set could not be submitted. Reload and check its status.' );
		}
		$this->audit->record( 'results.submitted', 'result_set', $set_id, (int) $ctx['edition']['id'], null, array( 'round_id' => (int) $set['round_id'], 'version' => (int) $set['version'] ) );
		return Result::success();
	}

	/** Take a submitted set back to draft (for example the entry person spotted a mistake). */
	public function withdraw( int $set_id ): Result {
		$set = $this->sets->find( $set_id );
		if ( null === $set ) {
			return Result::failure( 'That result set does not exist.' );
		}
		$ctx = $this->context( (int) $set['round_id'] );
		if ( is_string( $ctx ) ) {
			return Result::failure( $ctx );
		}
		if ( ! $this->sets->transition( $set_id, array( 'submitted' ), array( 'status' => 'draft', 'submitted_by' => null, 'submitted_at' => null ) ) ) {
			return Result::failure( 'Only a result set that is waiting for approval can be withdrawn.' );
		}
		$this->audit->record( 'results.withdrawn', 'result_set', $set_id, (int) $ctx['edition']['id'] );
		return Result::success();
	}

	/**
	 * What the points and medals WOULD be if this set were approved now (for the approver to check). Nothing is saved.
	 *
	 * @return array{scored: array<int, \SchoolSportsMeet\Domain\Scoring\ScoredEntry>, counts: bool}|null null when no scoring rules are active
	 */
	public function preview( int $set_id ): ?array {
		$set = $this->sets->find( $set_id );
		$ctx = $set ? $this->round_context( (int) $set['round_id'] ) : null;
		if ( null === $ctx ) {
			return null;
		}
		$ruleset = $this->rulesets->active_domain( (int) $ctx['edition']['id'] );
		if ( null === $ruleset ) {
			return null;
		}
		$scored = array();
		foreach ( $this->engine_run( $ctx, $this->results->for_set( $set_id ), $ruleset ) as $entry ) {
			$scored[ (int) $entry->key ] = $entry;
		}
		return array( 'scored' => $scored, 'counts' => (bool) (int) $ctx['round']['counts_for_scoring'] );
	}

	/**
	 * Approve and publish a submitted set: points and medals are worked out and stored, the previous published set of
	 * the round (if any) is replaced, and the scoring rules used are locked. Someone other than the submitter must do
	 * this, except an administrator (recorded in the audit log).
	 */
	public function approve( int $set_id ): Result {
		$set = $this->sets->find( $set_id );
		if ( null === $set ) {
			return Result::failure( 'That result set does not exist.' );
		}
		if ( 'submitted' !== $set['status'] ) {
			return Result::failure( 'Only a result set that is waiting for approval can be approved.' );
		}
		$ctx = $this->context( (int) $set['round_id'] );
		if ( is_string( $ctx ) ) {
			return Result::failure( $ctx );
		}
		$user_id = get_current_user_id();
		$own     = (int) $set['submitted_by'] === $user_id;
		if ( $own && ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return Result::failure( 'You submitted this result set, so someone else must approve it.' );
		}
		$edition_id = (int) $ctx['edition']['id'];
		$ruleset    = $this->rulesets->active_domain( $edition_id );
		if ( null === $ruleset ) {
			return Result::failure( 'Set up and activate the scoring rules before approving results.' );
		}
		$rows = $this->results->for_set( $set_id );
		if ( ! $rows ) {
			return Result::failure( 'This result set has no rows.' );
		}

		$ruleset_id = (int) ( $ctx['edition']['scoring_ruleset_id'] ?? 0 );
		$counts     = (bool) (int) $ctx['round']['counts_for_scoring'];
		$score_rows = array();
		foreach ( $this->engine_run( $ctx, $rows, $ruleset ) as $entry ) {
			$score_rows[ (int) $entry->key ] = $counts
				? array( 'rank_value' => $entry->rank, 'awarded_points' => number_format( $entry->points / 100, 2, '.', '' ), 'medal' => $entry->medal, 'score_note' => $entry->reason )
				: array( 'rank_value' => null, 'awarded_points' => '0.00', 'medal' => null, 'score_note' => 'no_score' );
		}

		$ok = $this->sets->approve_atomic( $set_id, (int) $set['round_id'], $score_rows, array( 'reviewed_by' => $user_id, 'reviewed_at' => Time::now_utc(), 'ruleset_id' => $ruleset_id ) );
		if ( ! $ok ) {
			return Result::failure( 'The result set could not be approved. Someone may have changed it: reload and check.' );
		}
		$this->rulesets->lock( $ruleset_id );
		DataVersion::bump( $edition_id );
		$this->audit->record( 'results.approved', 'result_set', $set_id, $edition_id, null, array( 'round_id' => (int) $set['round_id'], 'version' => (int) $set['version'], 'ruleset_id' => $ruleset_id, 'rows' => count( $rows ), 'scoring_round' => $counts ), $own ? 'Approved by the person who submitted it (administrator)' : null );
		return Result::success();
	}

	/** Send a submitted set back to the entry person to correct. A reason is required. */
	public function return_for_correction( int $set_id, string $note ): Result {
		return $this->review( $set_id, $note, 'returned', 'results.returned' );
	}

	/** Reject a submitted set for good. A reason is required; a fresh version can be started afterwards. */
	public function reject( int $set_id, string $note ): Result {
		return $this->review( $set_id, $note, 'rejected', 'results.rejected' );
	}

	/** Delete a working copy that was never submitted (or was returned). Approved and submitted sets are never deleted. */
	public function discard( int $set_id ): Result {
		$set = $this->sets->find( $set_id );
		if ( null === $set ) {
			return Result::failure( 'That result set does not exist.' );
		}
		$ctx = $this->context( (int) $set['round_id'] );
		if ( is_string( $ctx ) ) {
			return Result::failure( $ctx );
		}
		if ( ! in_array( $set['status'], array( 'draft', 'returned' ), true ) ) {
			return Result::failure( 'Only a draft that has not been submitted can be discarded.' );
		}
		if ( ! $this->sets->delete_with_rows( $set_id ) ) {
			return Result::failure( 'The draft could not be discarded.' );
		}
		$this->audit->record( 'results.discarded', 'result_set', $set_id, (int) $ctx['edition']['id'], null, array( 'round_id' => (int) $set['round_id'], 'version' => (int) $set['version'] ) );
		return Result::success();
	}

	private function review( int $set_id, string $note, string $status, string $action ): Result {
		$note = trim( $note );
		if ( mb_strlen( $note ) < 3 ) {
			return Result::failure( 'Please say why (at least a few words), so the entry person knows what to fix.' );
		}
		if ( mb_strlen( $note ) > 500 ) {
			return Result::failure( 'The reason must be 500 characters or fewer.' );
		}
		$set = $this->sets->find( $set_id );
		if ( null === $set ) {
			return Result::failure( 'That result set does not exist.' );
		}
		$ctx = $this->context( (int) $set['round_id'] );
		if ( is_string( $ctx ) ) {
			return Result::failure( $ctx );
		}
		$ok = $this->sets->transition( $set_id, array( 'submitted' ), array( 'status' => $status, 'reviewed_by' => get_current_user_id(), 'reviewed_at' => Time::now_utc(), 'review_note' => $note ) );
		if ( ! $ok ) {
			return Result::failure( 'Only a result set that is waiting for approval can be reviewed.' );
		}
		// The reason itself is stored on the set, not in the audit log: it may mention a student.
		$this->audit->record( $action, 'result_set', $set_id, (int) $ctx['edition']['id'], null, array( 'round_id' => (int) $set['round_id'], 'version' => (int) $set['version'] ), 'A reason was given' );
		return Result::success();
	}

	/** @return array{round: array, event: array, edition: array, type: array}|null context without the "can results be entered" rules */
	private function round_context( int $round_id ): ?array {
		$round   = $this->rounds->find( $round_id );
		$event   = $round ? $this->events->find( (int) $round['event_id'] ) : null;
		$edition = $event ? $this->editions->find( (int) $event['edition_id'] ) : null;
		$type    = $event ? $this->event_types->find( (int) $event['event_type_id'] ) : null;
		return ( $round && $event && $edition && $type ) ? array( 'round' => $round, 'event' => $event, 'edition' => $edition, 'type' => $type ) : null;
	}

	/**
	 * @param array<string, mixed>             $ctx
	 * @param array<int, array<string, mixed>> $rows
	 * @return array<int, \SchoolSportsMeet\Domain\Scoring\ScoredEntry>
	 */
	private function engine_run( array $ctx, array $rows, \SchoolSportsMeet\Domain\Scoring\Ruleset $ruleset ): array {
		$scope   = (int) $ctx['type']['is_relay'] ? 'relay' : 'individual';
		$age     = (int) ( $ctx['event']['age_group_id'] ?: 0 );
		$entries = array();
		foreach ( $rows as $row ) {
			$entries[] = new ScoreEntry( (int) $row['id'], (int) $row['house_id'], null === $row['position'] ? null : (int) $row['position'], (string) $row['outcome'] );
		}
		return ScoreEngine::score_round( $ruleset, $scope, $age, $entries );
	}

	/**
	 * Check and tidy the rows a person typed. Problems are reported by row number only.
	 *
	 * @param array<string, mixed>             $ctx
	 * @param array<int|string, array<string, mixed>> $rows
	 * @return array{0: array<int, array<string, mixed>>, 1: string[]}
	 */
	private function normalise( array $ctx, int $set_id, array $rows ): array {
		$relay   = (bool) (int) $ctx['type']['is_relay'];
		$measure = (string) $ctx['type']['measure'];
		$event   = $ctx['event'];
		$errors  = array();
		$clean   = array();
		$seen    = array();

		if ( count( $rows ) > self::MAX_ROWS ) {
			return array( array(), array( 'A result set can have at most ' . self::MAX_ROWS . ' rows.' ) );
		}

		$existing_athletes = array();
		foreach ( $this->results->for_set( $set_id ) as $old ) {
			if ( $old['participant_id'] ) {
				$existing_athletes[ (int) $old['participant_id'] ] = true;
			}
		}

		foreach ( $rows as $index => $row ) {
			$n          = (int) $index + 1;
			$competitor = (int) ( $row['competitor'] ?? 0 );
			$place_raw  = trim( (string) ( $row['position'] ?? '' ) );
			$perf_raw   = trim( (string) ( $row['performance'] ?? '' ) );
			$outcome    = (string) ( $row['outcome'] ?? 'finished' );
			if ( '' === $outcome ) {
				$outcome = 'finished';
			}
			if ( $competitor <= 0 && '' === $place_raw && '' === $perf_raw ) {
				continue; // A blank row.
			}
			$what = $relay ? 'team' : 'athlete';
			if ( $competitor <= 0 ) {
				$errors[] = "Row {$n}: choose " . ( $relay ? 'a team' : 'an athlete' ) . '.';
				continue;
			}
			if ( isset( $seen[ $competitor ] ) ) {
				$errors[] = "Row {$n}: that {$what} is listed more than once.";
				continue;
			}
			$seen[ $competitor ] = true;
			if ( ! isset( self::OUTCOMES[ $outcome ] ) ) {
				$errors[] = "Row {$n}: choose what happened (finished, did not start...).";
				continue;
			}

			$participant_id = null;
			$team_id        = null;
			if ( $relay ) {
				$team = $this->teams->find( $competitor );
				if ( null === $team || (int) $team['event_id'] !== (int) $event['id'] ) {
					$errors[] = "Row {$n}: that team is not entered in this event.";
					continue;
				}
				$team_id  = $competitor;
				$house_id = (int) $team['house_id'];
			} else {
				$athlete = $this->participants->find( $competitor );
				if ( null === $athlete || (int) $athlete['edition_id'] !== (int) $event['edition_id'] ) {
					$errors[] = "Row {$n}: that athlete is not in this edition.";
					continue;
				}
				if ( ! (int) $athlete['is_active'] && ! isset( $existing_athletes[ $competitor ] ) ) {
					$errors[] = "Row {$n}: that athlete is inactive.";
					continue;
				}
				if ( ! empty( $event['age_group_id'] ) && ! empty( $athlete['age_group_id'] ) && (int) $event['age_group_id'] !== (int) $athlete['age_group_id'] ) {
					$errors[] = "Row {$n}: that athlete is in a different age group from this event.";
					continue;
				}
				if ( ! empty( $event['division_id'] ) && ! empty( $athlete['division_id'] ) && (int) $event['division_id'] !== (int) $athlete['division_id'] ) {
					$errors[] = "Row {$n}: that athlete is in a different division from this event.";
					continue;
				}
				$participant_id = $competitor;
				$house_id       = (int) $athlete['house_id'];
			}

			[ $value, $perf_error ] = Performance::parse( $perf_raw, $measure );
			if ( null !== $perf_error ) {
				$errors[] = "Row {$n}: {$perf_error}";
				continue;
			}
			if ( null !== $value && 'finished' !== $outcome ) {
				$errors[] = "Row {$n}: leave the result empty when they did not finish.";
				continue;
			}

			$position = null;
			if ( '' !== $place_raw ) {
				if ( 'finished' !== $outcome ) {
					$errors[] = "Row {$n}: a place can only be given to someone who finished.";
					continue;
				}
				if ( 1 !== preg_match( '/^\d{1,3}$/', $place_raw ) || (int) $place_raw < 1 ) {
					$errors[] = "Row {$n}: the place must be a whole number from 1.";
					continue;
				}
				$position = (int) $place_raw;
			}

			$clean[] = array(
				'participant_id'    => $participant_id,
				'team_id'           => $team_id,
				'house_id'          => $house_id,
				'position'          => $position,
				'outcome'           => $outcome,
				'performance_value' => $value,
				'_n'                => $n,
			);
		}

		if ( ! $clean && ! $errors ) {
			$errors[] = 'Enter at least one result.';
		}

		if ( ! $errors ) {
			$missing  = array_filter( $clean, fn( $r ) => 'finished' === $r['outcome'] && null === $r['position'] );
			$finished = array_filter( $clean, fn( $r ) => 'finished' === $r['outcome'] );
			if ( $missing ) {
				$all_missing = count( $missing ) === count( $finished );
				$all_timed   = ! array_filter( $finished, fn( $r ) => null === $r['performance_value'] );
				if ( $all_missing && $all_timed && in_array( $measure, array( 'time', 'distance', 'height', 'points' ), true ) ) {
					$values = array();
					foreach ( $finished as $i => $r ) {
						$values[ $i ] = (int) $r['performance_value'];
					}
					foreach ( PlaceAssigner::from_performances( $values, 'lowest_wins' === $ctx['type']['rank_order'] ) as $i => $place ) {
						$clean[ $i ]['position'] = $place;
					}
				} else {
					foreach ( $missing as $r ) {
						$errors[] = "Row {$r['_n']}: give a place (or enter every result so the places can be worked out automatically).";
					}
				}
			}
		}

		foreach ( $clean as &$r ) {
			unset( $r['_n'] );
		}
		unset( $r );
		return array( $clean, array_values( array_unique( $errors ) ) );
	}
}
