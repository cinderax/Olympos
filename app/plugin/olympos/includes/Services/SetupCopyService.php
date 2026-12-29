<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Repository\ScoringRepository;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Copy last year's structure into an empty edition: event types, age groups, divisions, venues,
 * events and their rounds. Timetable entries are not copied (times change every year).
 * Cancelled events are not copied. All or nothing.
 */
final class SetupCopyService {

	/** @param array<string, LookupRepository> $lookups all four setup lists */
	public function __construct(
		private array $lookups,
		private EventRepository $events,
		private RoundRepository $rounds,
		private EditionRepository $editions,
		private AuditLogger $audit,
		private ?ScoringRepository $scoring = null
	) {}

	public function is_empty( int $edition_id ): bool {
		foreach ( $this->lookups as $repo ) {
			if ( $repo->count_for_edition( $edition_id ) > 0 ) {
				return false;
			}
		}
		return 0 === $this->events->count_for_edition( $edition_id );
	}

	public function has_content( int $edition_id ): bool {
		return ! $this->is_empty( $edition_id );
	}

	public function copy( int $source_id, int $target_id ): Result {
		global $wpdb;

		if ( $source_id === $target_id ) {
			return Result::failure( 'Choose a different edition to copy from.' );
		}
		if ( null === $this->editions->find( $source_id ) ) {
			return Result::failure( 'The source edition does not exist.' );
		}
		$blocked = EditionGuard::error( $this->editions, $target_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( ! $this->is_empty( $target_id ) ) {
			return Result::failure( 'Copying is only possible into an edition that has no setup yet.' );
		}
		if ( $this->is_empty( $source_id ) ) {
			return Result::failure( 'The source edition has nothing to copy.' );
		}

		$now    = Time::now_utc();
		$maps   = array();
		$counts = array( 'lists' => 0, 'events' => 0, 'rounds' => 0, 'rulesets' => 0 );

		$wpdb->query( 'START TRANSACTION' );
		try {
			foreach ( $this->lookups as $kind => $repo ) {
				$maps[ $kind ] = array();
				foreach ( $repo->for_edition( $source_id ) as $row ) {
					$copy = array(
						'edition_id'  => $target_id,
						'name'        => $row['name'],
						'sort_order'  => (int) $row['sort_order'],
						'is_active'   => (int) $row['is_active'],
						'row_version' => 1,
						'created_at'  => $now,
						'updated_at'  => $now,
					);
					if ( 'event_types' === $kind ) {
						$copy['measure']    = $row['measure'];
						$copy['rank_order'] = $row['rank_order'];
						$copy['is_relay']   = (int) $row['is_relay'];
					}
					$new_id = $repo->insert( $copy );
					if ( ! $new_id ) {
						throw new \RuntimeException( 'Could not copy ' . $row['name'] . '.' );
					}
					$maps[ $kind ][ (int) $row['id'] ] = $new_id;
					++$counts['lists'];
				}
			}

			foreach ( $this->events->for_edition( $source_id ) as $event ) {
				if ( 'cancelled' === $event['status'] ) {
					continue;
				}
				$event_id = $this->events->insert(
					array(
						'edition_id'    => $target_id,
						'code'          => $event['code'],
						'name'          => $event['name'],
						'event_type_id' => $maps['event_types'][ (int) $event['event_type_id'] ] ?? 0,
						'age_group_id'  => $event['age_group_id'] ? ( $maps['age_groups'][ (int) $event['age_group_id'] ] ?? null ) : null,
						'division_id'   => $event['division_id'] ? ( $maps['divisions'][ (int) $event['division_id'] ] ?? null ) : null,
						'status'        => 'active',
						'sort_order'    => (int) $event['sort_order'],
						'notes'         => $event['notes'],
						'row_version'   => 1,
						'created_at'    => $now,
						'updated_at'    => $now,
					)
				);
				if ( ! $event_id ) {
					throw new \RuntimeException( 'Could not copy event ' . $event['code'] . '.' );
				}
				++$counts['events'];

				foreach ( $this->rounds->for_event( (int) $event['id'] ) as $round ) {
					$round_id = $this->rounds->insert(
						array(
							'event_id'           => $event_id,
							'kind'               => $round['kind'],
							'name'               => $round['name'],
							'sequence'           => (int) $round['sequence'],
							'counts_for_scoring' => (int) $round['counts_for_scoring'],
							'row_version'        => 1,
							'created_at'         => $now,
							'updated_at'         => $now,
						)
					);
					if ( ! $round_id ) {
						throw new \RuntimeException( 'Could not copy a round of ' . $event['code'] . '.' );
					}
					++$counts['rounds'];
				}
			}
			$this->copy_ruleset( $source_id, $target_id, $maps['age_groups'] ?? array(), $now, $counts );
			$wpdb->query( 'COMMIT' );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return Result::failure( 'Nothing was copied. ' . $e->getMessage() );
		}

		$this->audit->record( 'setup.copied', 'edition', $target_id, $target_id, null, array( 'source_edition_id' => $source_id ) + $counts );
		return Result::success( $counts );
	}

	/**
	 * Carry the active scoring rules forward as version 1 of the new edition (unlocked, active).
	 * Age-group columns in the points table follow the copied age groups.
	 *
	 * @param array<int, int>    $age_map old age group id => new age group id
	 * @param array<string, int> $counts
	 */
	private function copy_ruleset( int $source_id, int $target_id, array $age_map, string $now, array &$counts ): void {
		if ( null === $this->scoring ) {
			return;
		}
		$source = $this->editions->find( $source_id );
		$active = ! empty( $source['scoring_ruleset_id'] ) ? $this->scoring->find( (int) $source['scoring_ruleset_id'] ) : null;
		if ( null === $active ) {
			return;
		}
		$new_id = $this->scoring->insert(
			array(
				'edition_id'  => $target_id,
				'name'        => $active['name'],
				'version'     => 1,
				'basis'       => $active['basis'],
				'tie_policy'  => $active['tie_policy'],
				'entrant_cap' => $active['entrant_cap'],
				'locked_at'   => null,
				'row_version' => 1,
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		if ( ! $new_id ) {
			throw new \RuntimeException( 'Could not copy the scoring rules.' );
		}
		$rows = array();
		foreach ( $this->scoring->points_for( (int) $active['id'] ) as $p ) {
			$age = (int) $p['age_group_id'];
			if ( $age > 0 && ! isset( $age_map[ $age ] ) ) {
				continue;
			}
			$rows[] = array( 'scope' => $p['scope'], 'age_group_id' => $age > 0 ? $age_map[ $age ] : 0, 'position' => (int) $p['position'], 'points' => $p['points'] );
		}
		if ( ! $this->scoring->replace_points( $new_id, $rows ) ) {
			throw new \RuntimeException( 'Could not copy the points table.' );
		}
		$this->editions->set_scoring_ruleset( $target_id, $new_id );
		++$counts['rulesets'];
	}
}
