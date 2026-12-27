<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Domain\Scoring\Ruleset;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ScoringRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Diff;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Scoring rulesets: how many points each place earns, how ties and house limits work, and how the
 * championship is decided. The maths lives in Domain\Scoring; this service stores and protects the rules.
 *
 * A ruleset is LOCKED as soon as results are scored with it (milestone 5 calls lock()). A locked ruleset
 * cannot be edited: create a new version instead, so past results never change silently.
 */
final class RulesetService {

	public const BASES = array(
		'points'             => 'Most points',
		'points_then_medals' => 'Most points (level points decided by medals)',
		'medals'             => 'Most medals (gold, then silver, then bronze)',
		'medals_then_points' => 'Most medals (level medals decided by points)',
	);

	public const TIES = array(
		'share_full'    => 'Tied athletes each get the full points for that place',
		'split_average' => 'Tied athletes share the points of the places they occupy',
	);

	public const SCOPES = array(
		'individual' => 'Individual events',
		'relay'      => 'Relay events',
	);

	public const MAX_POSITIONS = 8;
	public const MAX_CAP       = 20;

	private const TRACKED = array( 'name', 'basis', 'tie_policy', 'entrant_cap' );

	public function __construct(
		private ScoringRepository $rulesets,
		private EditionRepository $editions,
		private LookupRepository $age_groups,
		private AuditLogger $audit
	) {}

	/**
	 * The placeholder rules: 5, 3, 2, 1 for places 1 to 4 in every event type, ties share the full points,
	 * no limit per house, most points wins. The school must confirm or change these.
	 *
	 * @return array<string, array<int, array<int, string>>>
	 */
	public static function standard_points(): array {
		$column = array( 1 => '5', 2 => '3', 3 => '2', 4 => '1' );
		return array( 'individual' => array( 0 => $column ), 'relay' => array( 0 => $column ) );
	}

	public function create_standard( int $edition_id ): Result {
		return $this->create(
			$edition_id,
			array(
				'name'        => 'Standard 5-3-2-1',
				'basis'       => 'points',
				'tie_policy'  => 'share_full',
				'entrant_cap' => '',
				'points'      => self::standard_points(),
			)
		);
	}

	/** @param array<string, mixed> $input name, basis, tie_policy, entrant_cap, points[scope][age_group_id][position] */
	public function create( int $edition_id, array $input ): Result {
		$blocked = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		[ $data, $rows, $errors ] = $this->normalise( $edition_id, $input );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		$now                 = Time::now_utc();
		$data['edition_id']  = $edition_id;
		$data['version']     = $this->rulesets->max_version( $edition_id ) + 1;
		$data['row_version'] = 1;
		$data['created_at']  = $now;
		$data['updated_at']  = $now;

		$id = $this->rulesets->insert( $data );
		if ( ! $id ) {
			return Result::failure( 'The scoring rules could not be saved.' );
		}
		if ( ! $this->rulesets->replace_points( $id, $rows ) ) {
			$this->rulesets->delete_with_points( $id );
			return Result::failure( 'The points table could not be saved.' );
		}
		$this->audit->record( 'ruleset.created', 'ruleset', $id, $edition_id, null, $data + array( 'points_rows' => count( $rows ) ) );

		$edition = $this->editions->find( $edition_id );
		if ( empty( $edition['scoring_ruleset_id'] ) ) {
			$this->editions->set_scoring_ruleset( $edition_id, $id );
			$this->audit->record( 'ruleset.activated', 'ruleset', $id, $edition_id, null, array( 'ruleset_id' => $id ) );
		}
		return Result::success( array( 'id' => $id ) );
	}

	/** @param array<string, mixed> $input */
	public function update( int $id, array $input, int $expected_version ): Result {
		$existing = $this->rulesets->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'Those scoring rules do not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( ! empty( $existing['locked_at'] ) ) {
			return Result::failure( 'These rules have already been used to score results, so they are locked. Create a new version instead.' );
		}
		[ $data, $rows, $errors ] = $this->normalise( $edition_id, $input );
		if ( $errors ) {
			return Result::failure( $errors );
		}
		$data['updated_at'] = Time::now_utc();

		if ( ! $this->rulesets->update_versioned( $id, $data, $expected_version ) ) {
			return Result::failure( 'Someone else changed these rules while you were editing. Reload the page and try again.' );
		}
		$old_points = $this->canonical( $this->rulesets->points_for( $id ) );
		if ( ! $this->rulesets->replace_points( $id, $rows ) ) {
			return Result::failure( 'The points table could not be saved.' );
		}
		[ $old, $new ] = Diff::changed( $existing, $data, self::TRACKED );
		if ( $old_points !== $this->canonical( $rows ) ) {
			$old['points'] = $old_points;
			$new['points'] = $this->canonical( $rows );
		}
		if ( $new ) {
			DataVersion::bump( $edition_id );
			$this->audit->record( 'ruleset.updated', 'ruleset', $id, $edition_id, $old, $new );
		}
		return Result::success( array( 'id' => $id ) );
	}

	public function set_active( int $id ): Result {
		$ruleset = $this->rulesets->find( $id );
		if ( null === $ruleset ) {
			return Result::failure( 'Those scoring rules do not exist.' );
		}
		$edition_id = (int) $ruleset['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		$edition = $this->editions->find( $edition_id );
		$before  = (int) ( $edition['scoring_ruleset_id'] ?? 0 );
		if ( $before === $id ) {
			return Result::success();
		}
		if ( ! $this->editions->set_scoring_ruleset( $edition_id, $id ) ) {
			return Result::failure( 'The scoring rules could not be activated.' );
		}
		DataVersion::bump( $edition_id );
		$this->audit->record( 'ruleset.activated', 'ruleset', $id, $edition_id, array( 'ruleset_id' => $before ?: null ), array( 'ruleset_id' => $id ) );
		return Result::success();
	}

	/** Copy a ruleset (usually a locked one) into a new, editable version. It is not activated automatically. */
	public function new_version( int $id ): Result {
		$source = $this->rulesets->find( $id );
		if ( null === $source ) {
			return Result::failure( 'Those scoring rules do not exist.' );
		}
		$edition_id = (int) $source['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		$now = Time::now_utc();
		$new = $this->rulesets->insert(
			array(
				'edition_id'  => $edition_id,
				'name'        => $source['name'],
				'version'     => $this->rulesets->max_version( $edition_id ) + 1,
				'basis'       => $source['basis'],
				'tie_policy'  => $source['tie_policy'],
				'entrant_cap' => $source['entrant_cap'],
				'locked_at'   => null,
				'row_version' => 1,
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		if ( ! $new ) {
			return Result::failure( 'The new version could not be created.' );
		}
		$rows = array_map(
			fn( $r ) => array( 'scope' => $r['scope'], 'age_group_id' => (int) $r['age_group_id'], 'position' => (int) $r['position'], 'points' => $r['points'] ),
			$this->rulesets->points_for( $id )
		);
		if ( ! $this->rulesets->replace_points( $new, $rows ) ) {
			$this->rulesets->delete_with_points( $new );
			return Result::failure( 'The points table could not be copied.' );
		}
		$this->audit->record( 'ruleset.version_created', 'ruleset', $new, $edition_id, null, array( 'copied_from' => $id, 'version' => $this->rulesets->find( $new )['version'] ) );
		return Result::success( array( 'id' => $new ) );
	}

	public function delete( int $id ): Result {
		$existing = $this->rulesets->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'Those scoring rules do not exist.' );
		}
		$edition_id = (int) $existing['edition_id'];
		$blocked    = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}
		if ( ! empty( $existing['locked_at'] ) ) {
			return Result::failure( 'These rules were used to score results, so they cannot be deleted.' );
		}
		$edition = $this->editions->find( $edition_id );
		if ( (int) ( $edition['scoring_ruleset_id'] ?? 0 ) === $id ) {
			return Result::failure( 'These are the active rules. Activate another version first.' );
		}
		if ( ! $this->rulesets->delete_with_points( $id ) ) {
			return Result::failure( 'The scoring rules could not be deleted.' );
		}
		$this->audit->record( 'ruleset.deleted', 'ruleset', $id, $edition_id, array( 'name' => $existing['name'], 'version' => $existing['version'] ), null );
		return Result::success();
	}

	/** Called when the first result is scored with these rules (milestone 5). */
	public function lock( int $id ): Result {
		$existing = $this->rulesets->find( $id );
		if ( null === $existing ) {
			return Result::failure( 'Those scoring rules do not exist.' );
		}
		if ( ! empty( $existing['locked_at'] ) ) {
			return Result::success();
		}
		$this->rulesets->lock( $id );
		$this->audit->record( 'ruleset.locked', 'ruleset', $id, (int) $existing['edition_id'] );
		return Result::success();
	}

	/** The rules the engine uses for an edition, or null when none are active. */
	public function active_domain( int $edition_id ): ?Ruleset {
		$edition = $this->editions->find( $edition_id );
		return ! empty( $edition['scoring_ruleset_id'] ) ? $this->domain( (int) $edition['scoring_ruleset_id'] ) : null;
	}

	public function domain( int $ruleset_id ): ?Ruleset {
		$row = $this->rulesets->find( $ruleset_id );
		if ( null === $row ) {
			return null;
		}
		$points = array();
		foreach ( $this->rulesets->points_for( $ruleset_id ) as $p ) {
			$points[ $p['scope'] ][ (int) $p['age_group_id'] ][ (int) $p['position'] ] = Ruleset::to_hundredths( $p['points'] );
		}
		return new Ruleset( (string) $row['tie_policy'], null === $row['entrant_cap'] ? null : (int) $row['entrant_cap'], (string) $row['basis'], $points );
	}

	/**
	 * The points table in form shape: scope => age_group_id => position => "5" or "2.5".
	 *
	 * @return array<string, array<int, array<int, string>>>
	 */
	public function grid( int $ruleset_id ): array {
		$grid = array();
		foreach ( $this->rulesets->points_for( $ruleset_id ) as $p ) {
			$value = rtrim( rtrim( (string) $p['points'], '0' ), '.' );
			$grid[ $p['scope'] ][ (int) $p['age_group_id'] ][ (int) $p['position'] ] = '' === $value ? '0' : $value;
		}
		return $grid;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array{0: array<string, mixed>, 1: array<int, array{scope: string, age_group_id: int, position: int, points: string}>, 2: string[]}
	 */
	private function normalise( int $edition_id, array $input ): array {
		$errors = array();

		$name = trim( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			$errors[] = 'A name is required.';
		} elseif ( mb_strlen( $name ) > 100 ) {
			$errors[] = 'The name must be 100 characters or fewer.';
		}

		$basis = (string) ( $input['basis'] ?? '' );
		if ( ! isset( self::BASES[ $basis ] ) ) {
			$errors[] = 'Choose how the championship is decided.';
		}
		$tie = (string) ( $input['tie_policy'] ?? '' );
		if ( ! isset( self::TIES[ $tie ] ) ) {
			$errors[] = 'Choose how ties are scored.';
		}

		$cap_raw = trim( (string) ( $input['entrant_cap'] ?? '' ) );
		$cap     = null;
		if ( '' !== $cap_raw ) {
			if ( 1 !== preg_match( '/^\d{1,2}$/', $cap_raw ) || (int) $cap_raw < 1 || (int) $cap_raw > self::MAX_CAP ) {
				$errors[] = 'The limit per house must be a whole number from 1 to ' . self::MAX_CAP . ', or empty for no limit.';
			} else {
				$cap = (int) $cap_raw;
			}
		}

		$rows   = array();
		$filled = array();
		$grid   = is_array( $input['points'] ?? null ) ? $input['points'] : array();
		foreach ( $grid as $scope => $by_age ) {
			if ( ! isset( self::SCOPES[ $scope ] ) || ! is_array( $by_age ) ) {
				$errors[] = 'The points table contains an unknown section.';
				continue;
			}
			foreach ( $by_age as $age_id => $by_position ) {
				$age_id = (int) $age_id;
				if ( $age_id > 0 ) {
					$age = $this->age_groups->find( $age_id );
					if ( null === $age || (int) $age['edition_id'] !== $edition_id ) {
						$errors[] = 'The points table refers to an age group from another edition.';
						continue;
					}
				}
				foreach ( (array) $by_position as $position => $value ) {
					$position = (int) $position;
					$value    = trim( (string) $value );
					if ( '' === $value ) {
						continue;
					}
					if ( $position < 1 || $position > self::MAX_POSITIONS ) {
						$errors[] = 'Places must be between 1 and ' . self::MAX_POSITIONS . '.';
						continue;
					}
					if ( 1 !== preg_match( '/^\d{1,4}(\.\d{1,2})?$/', $value ) ) {
						$errors[] = 'Points must be numbers like 5 or 2.5 (up to two decimals).';
						continue;
					}
					$rows[]                             = array( 'scope' => $scope, 'age_group_id' => $age_id, 'position' => $position, 'points' => number_format( (float) $value, 2, '.', '' ) );
					$filled[ $scope ][ $age_id ]        = true;
				}
			}
		}
		foreach ( self::SCOPES as $scope => $label ) {
			if ( empty( $filled[ $scope ][0] ) ) {
				$errors[] = 'Enter points for ' . strtolower( $label ) . ' (the "All age groups" column).';
			}
		}

		return array(
			array( 'name' => $name, 'basis' => $basis, 'tie_policy' => $tie, 'entrant_cap' => $cap ),
			$rows,
			array_values( array_unique( $errors ) ),
		);
	}

	/** @param array<int, array<string, mixed>> $rows */
	private function canonical( array $rows ): string {
		$parts = array();
		foreach ( $rows as $r ) {
			$parts[] = $r['scope'] . ':' . (int) $r['age_group_id'] . ':' . (int) $r['position'] . '=' . number_format( (float) $r['points'], 2, '.', '' );
		}
		sort( $parts );
		return implode( ' ', $parts );
	}
}
