<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Support\Csv;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * CSV import for events and timetable, in two steps so nothing is written until the whole file checks out:
 *
 *   stage()  reads and validates every row (a dry run) and keeps the checked rows temporarily;
 *   commit() writes them in time-boxed batches, so a big file never hits the host's 30 second PHP limit.
 *            If it runs out of time it stops cleanly and can be continued.
 *
 * Rows that already exist (same event code, or same round and start time) are skipped, so a file can be
 * uploaded again safely after an interruption.
 */
final class CsvImportService {

	public const TYPES = array(
		'events'       => 'Events',
		'timetable'    => 'Timetable',
		'participants' => 'Athletes',
	);

	public const MAX_ROWS        = 1000;
	public const BUDGET_SECONDS  = 15;
	private const MAX_ERRORS     = 200;
	private const TTL            = HOUR_IN_SECONDS;

	/** @param array<string, LookupRepository> $lookups all four setup lists */
	public function __construct(
		private EditionRepository $editions,
		private array $lookups,
		private EventRepository $events,
		private RoundRepository $rounds,
		private ScheduleRepository $schedule,
		private EventService $event_service,
		private ScheduleService $schedule_service,
		private HouseRepository $houses,
		private ParticipantRepository $participants,
		private ParticipantService $participant_service
	) {}

	/** Who may import this kind of file. Athletes are student data, so they need their own permission. */
	public static function capability( string $type ): string {
		return 'participants' === $type ? Capabilities::MANAGE_PARTICIPANTS : Capabilities::MANAGE_EVENTS;
	}

	/** Columns a file must have, and the ones that are optional. */
	public static function columns( string $type ): array {
		switch ( $type ) {
			case 'events':
				return array( 'required' => array( 'code', 'event_type' ), 'optional' => array( 'name', 'age_group', 'division', 'sort_order', 'notes' ) );
			case 'participants':
				return array( 'required' => array( 'name', 'house' ), 'optional' => array( 'age_group', 'division', 'admission_no' ) );
			default:
				return array( 'required' => array( 'event_code', 'starts_at' ), 'optional' => array( 'round', 'venue', 'ends_at', 'status', 'note' ) );
		}
	}

	public static function template( string $type ): string {
		if ( 'participants' === $type ) {
			return Csv::build(
				array(
					array( 'name', 'house', 'age_group', 'division', 'admission_no' ),
					array( 'Sample Student One', 'Red House', 'Under 13', 'Boys', 'A1001' ),
					array( 'Sample Student Two', 'RED', 'Under 13', 'Girls', 'A1002' ),
				)
			);
		}
		if ( 'events' === $type ) {
			return Csv::build(
				array(
					array( 'code', 'event_type', 'age_group', 'division', 'name', 'sort_order', 'notes' ),
					array( '100M-U13B', '100 m', 'Under 13', 'Boys', '', '1', '' ),
					array( '100M-U13G', '100 m', 'Under 13', 'Girls', '', '2', '' ),
				)
			);
		}
		return Csv::build(
			array(
				array( 'event_code', 'round', 'venue', 'starts_at', 'ends_at', 'status', 'note' ),
				array( '100M-U13B', 'Final', 'Main track', '2027-02-10 09:00', '2027-02-10 09:20', 'scheduled', '' ),
				array( '100M-U13G', 'Final', 'Main track', '2027-02-10 09:30', '', 'scheduled', '' ),
			)
		);
	}

	/** Step 1: read and check the whole file. Returns a token even when rows have errors, so they can be shown. */
	public function stage( int $edition_id, string $type, string $content ): Result {
		if ( ! isset( self::TYPES[ $type ] ) ) {
			return Result::failure( 'Unknown import type.' );
		}
		$blocked = EditionGuard::error( $this->editions, $edition_id );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}

		$parsed = Csv::parse( $content, self::MAX_ROWS );
		if ( $parsed['errors'] && ! $parsed['rows'] ) {
			return Result::failure( $parsed['errors'] );
		}
		$columns = self::columns( $type );
		$missing = array_diff( $columns['required'], $parsed['headers'] );
		if ( $missing ) {
			return Result::failure( 'The file is missing the column(s): ' . implode( ', ', $missing ) . '. Download the template to see the expected headings.' );
		}
		if ( ! $parsed['rows'] ) {
			return Result::failure( 'The file has a heading row but no data rows.' );
		}

		$unknown = array_values( array_diff( array_filter( $parsed['headers'] ), array_merge( $columns['required'], $columns['optional'] ) ) );
		$errors  = array();
		foreach ( $parsed['errors'] as $message ) {
			$errors[] = array( 'row' => 0, 'messages' => array( $message ) );
		}

		if ( 'events' === $type ) {
			[ $rows, $skipped, $row_errors ] = $this->check_events( $edition_id, $parsed['rows'] );
		} elseif ( 'participants' === $type ) {
			[ $rows, $skipped, $row_errors ] = $this->check_participants( $edition_id, $parsed['rows'] );
		} else {
			[ $rows, $skipped, $row_errors ] = $this->check_timetable( $edition_id, $parsed['rows'] );
		}
		$errors = array_merge( $errors, $row_errors );

		$token  = wp_generate_password( 20, false );
		$staged = array(
			'user'          => get_current_user_id(),
			'edition_id'    => $edition_id,
			'type'          => $type,
			'rows'          => $rows,
			'skipped'       => $skipped,
			'error_total'   => count( $errors ),
			'errors'        => array_slice( $errors, 0, self::MAX_ERRORS ),
			'unknown_cols'  => $unknown,
			'offset'        => 0,
			'created'       => 0,
			'failed'        => array(),
		);
		set_transient( $this->key( $token ), $staged, self::TTL );

		return Result::success( array( 'token' => $token ) + $this->summary( $staged ) );
	}

	/** Step 2: write rows until done or out of time. Safe to call repeatedly. */
	public function commit( string $token, int $budget_seconds = self::BUDGET_SECONDS ): Result {
		$staged = $this->peek( $token );
		if ( null === $staged ) {
			return Result::failure( 'This import has expired. Upload the file again.' );
		}
		if ( $staged['error_total'] > 0 ) {
			return Result::failure( 'The file still has errors. Fix them and upload it again.' );
		}
		$blocked = EditionGuard::error( $this->editions, (int) $staged['edition_id'] );
		if ( null !== $blocked ) {
			return Result::failure( $blocked );
		}

		$start = microtime( true );
		$total = count( $staged['rows'] );
		while ( $staged['offset'] < $total ) {
			if ( ( microtime( true ) - $start ) >= $budget_seconds ) {
				break;
			}
			$row = $staged['rows'][ $staged['offset'] ];
			if ( 'events' === $staged['type'] ) {
				$result = $this->event_service->create( (int) $staged['edition_id'], $row['input'], 'Imported from CSV' );
			} elseif ( 'participants' === $staged['type'] ) {
				$result = $this->participant_service->create( (int) $staged['edition_id'], $row['input'], 'Imported from CSV' );
			} else {
				$result = $this->schedule_service->create( (int) $row['round_id'], $row['input'] );
			}
			if ( $result->ok ) {
				++$staged['created'];
			} else {
				$staged['failed'][] = array( 'row' => $row['line'], 'messages' => $result->errors );
			}
			++$staged['offset'];
		}

		$done = $staged['offset'] >= $total;
		if ( $done ) {
			delete_transient( $this->key( $token ) );
		} else {
			set_transient( $this->key( $token ), $staged, self::TTL );
		}
		return Result::success( $this->summary( $staged ) + array( 'done' => $done, 'remaining' => $total - $staged['offset'] ) );
	}

	/** @return array<string, mixed>|null the staged import, only for the user who created it */
	public function peek( string $token ): ?array {
		$staged = get_transient( $this->key( $token ) );
		if ( ! is_array( $staged ) || (int) ( $staged['user'] ?? 0 ) !== get_current_user_id() ) {
			return null;
		}
		return $staged;
	}

	public function discard( string $token ): void {
		if ( null !== $this->peek( $token ) ) {
			delete_transient( $this->key( $token ) );
		}
	}

	/** @param array<string, mixed> $staged */
	public function summary( array $staged ): array {
		return array(
			'type'         => $staged['type'],
			'edition_id'   => (int) $staged['edition_id'],
			'to_create'    => count( $staged['rows'] ),
			'skipped'      => (int) $staged['skipped'],
			'error_total'  => (int) $staged['error_total'],
			'errors'       => $staged['errors'],
			'unknown_cols' => $staged['unknown_cols'],
			'created'      => (int) $staged['created'],
			'failed'       => $staged['failed'],
			'offset'       => (int) $staged['offset'],
		);
	}

	private function key( string $token ): string {
		return 'ssm_import_' . preg_replace( '/[^A-Za-z0-9]/', '', $token );
	}

	/**
	 * @param array<int, array{line: int, values: array<string, string>}> $parsed
	 * @return array{0: array, 1: int, 2: array}
	 */
	private function check_events( int $edition_id, array $parsed ): array {
		$types     = $this->lookups['event_types']->by_name( $edition_id );
		$ages      = $this->lookups['age_groups']->by_name( $edition_id );
		$divisions = $this->lookups['divisions']->by_name( $edition_id );
		$existing  = $this->events->codes_for_edition( $edition_id );
		$seen      = array();
		$rows      = array();
		$skipped   = 0;
		$errors    = array();

		foreach ( $parsed as $item ) {
			$v      = $item['values'];
			$line   = $item['line'];
			$code   = strtoupper( $v['code'] ?? '' );
			$issues = array();

			if ( '' === $code ) {
				$errors[] = array( 'row' => $line, 'messages' => array( 'The code is empty.' ) );
				continue;
			}
			if ( isset( $seen[ $code ] ) ) {
				$errors[] = array( 'row' => $line, 'messages' => array( "The code {$code} is repeated (first used in row {$seen[ $code ]})." ) );
				continue;
			}
			$seen[ $code ] = $line;
			if ( isset( $existing[ $code ] ) ) {
				++$skipped; // Already in this edition.
				continue;
			}

			$type = $this->match( $types, $v['event_type'] ?? '', 'event type', $issues );
			$age  = '' === ( $v['age_group'] ?? '' ) ? null : $this->match( $ages, $v['age_group'], 'age group', $issues );
			$div  = '' === ( $v['division'] ?? '' ) ? null : $this->match( $divisions, $v['division'], 'division', $issues );

			$input = array(
				'code'          => $code,
				'name'          => $v['name'] ?? '',
				'event_type_id' => $type ? (int) $type['id'] : 0,
				'age_group_id'  => $age ? (int) $age['id'] : 0,
				'division_id'   => $div ? (int) $div['id'] : 0,
				'sort_order'    => $v['sort_order'] ?? '',
				'notes'         => $v['notes'] ?? '',
			);
			if ( ! $issues ) {
				$issues = $this->event_service->check( $edition_id, $input );
			}
			if ( $issues ) {
				$errors[] = array( 'row' => $line, 'messages' => $issues );
				continue;
			}
			$rows[] = array( 'line' => $line, 'input' => $input );
		}
		return array( $rows, $skipped, $errors );
	}


	/**
	 * Athlete rows. Student names never appear in the problem list: problems refer to row numbers only.
	 *
	 * @param array<int, array{line: int, values: array<string, string>}> $parsed
	 * @return array{0: array, 1: int, 2: array}
	 */
	private function check_participants( int $edition_id, array $parsed ): array {
		$houses = array();
		$names  = array();
		foreach ( $this->houses->for_edition( $edition_id ) as $house ) {
			$houses[ mb_strtolower( trim( (string) $house['name'] ) ) ]       = $house;
			$houses[ mb_strtolower( trim( (string) $house['short_code'] ) ) ] = $house;
			$names[]                                                           = $house['name'] . ' (' . $house['short_code'] . ')';
		}
		$ages      = $this->lookups['age_groups']->by_name( $edition_id );
		$divisions = $this->lookups['divisions']->by_name( $edition_id );
		$seen_refs = array();
		$seen_keys = array();
		$rows      = array();
		$skipped   = 0;
		$errors    = array();

		foreach ( $parsed as $item ) {
			$v      = $item['values'];
			$line   = $item['line'];
			$issues = array();
			$name   = trim( (string) preg_replace( '/\s+/u', ' ', $v['name'] ?? '' ) );

			$house = $houses[ mb_strtolower( trim( $v['house'] ?? '' ) ) ] ?? null;
			if ( null === $house ) {
				$issues[] = 'Unknown house. Known: ' . implode( ', ', $names ) . '.';
			} elseif ( ! (int) $house['is_active'] ) {
				$issues[] = 'That house is inactive.';
			}
			$age = '' === ( $v['age_group'] ?? '' ) ? null : $this->match( $ages, $v['age_group'], 'age group', $issues );
			$div = '' === ( $v['division'] ?? '' ) ? null : $this->match( $divisions, $v['division'], 'division', $issues );
			$ref = trim( $v['admission_no'] ?? '' );

			$house_id = $house ? (int) $house['id'] : 0;
			$age_id   = $age ? (int) $age['id'] : 0;
			$div_id   = $div ? (int) $div['id'] : 0;

			if ( '' !== $ref ) {
				if ( isset( $seen_refs[ strtolower( $ref ) ] ) ) {
					$issues[] = 'The admission number is repeated (first used in row ' . $seen_refs[ strtolower( $ref ) ] . ').';
				}
				$seen_refs[ strtolower( $ref ) ] = $seen_refs[ strtolower( $ref ) ] ?? $line;
				if ( ! $issues && $this->participants->ref_exists( $edition_id, $ref ) ) {
					++$skipped; // Already imported.
					continue;
				}
			} elseif ( '' !== $name && $house_id ) {
				$key = mb_strtolower( $name ) . '|' . $house_id . '|' . $age_id . '|' . $div_id;
				if ( isset( $seen_keys[ $key ] ) ) {
					$issues[] = 'This looks like a repeat of row ' . $seen_keys[ $key ] . '. If two students really share a name, give each an admission number.';
				}
				$seen_keys[ $key ] = $seen_keys[ $key ] ?? $line;
				if ( ! $issues && $this->participants->same_exists( $edition_id, $name, $house_id, $age_id ?: null, $div_id ?: null ) ) {
					++$skipped;
					continue;
				}
			}

			$input = array(
				'display_name' => $name,
				'house_id'     => $house_id,
				'age_group_id' => $age_id,
				'division_id'  => $div_id,
				'school_ref'   => $ref,
			);
			if ( ! $issues ) {
				$issues = $this->participant_service->check( $edition_id, $input );
			}
			if ( $issues ) {
				$errors[] = array( 'row' => $line, 'messages' => $issues );
				continue;
			}
			$rows[] = array( 'line' => $line, 'input' => $input );
		}
		return array( $rows, $skipped, $errors );
	}

	/**
	 * @param array<int, array{line: int, values: array<string, string>}> $parsed
	 * @return array{0: array, 1: int, 2: array}
	 */
	private function check_timetable( int $edition_id, array $parsed ): array {
		$edition = $this->editions->find( $edition_id );
		$tz      = (string) ( $edition['timezone'] ?? 'Asia/Colombo' );
		$venues  = $this->lookups['venues']->by_name( $edition_id );
		$codes   = $this->events->codes_for_edition( $edition_id );
		$rounds  = array();
		foreach ( $this->rounds->for_edition( $edition_id ) as $round ) {
			$rounds[ (int) $round['event_id'] ][] = $round;
		}
		$seen    = array();
		$rows    = array();
		$skipped = 0;
		$errors  = array();

		foreach ( $parsed as $item ) {
			$v      = $item['values'];
			$line   = $item['line'];
			$issues = array();
			$code   = strtoupper( $v['event_code'] ?? '' );

			$event_id = $codes[ $code ] ?? 0;
			if ( ! $event_id ) {
				$errors[] = array( 'row' => $line, 'messages' => array( "Unknown event code '{$code}'. Import the events first." ) );
				continue;
			}

			$event_rounds = $rounds[ $event_id ] ?? array();
			$round        = null;
			$round_name   = $v['round'] ?? '';
			if ( '' === $round_name ) {
				if ( 1 === count( $event_rounds ) ) {
					$round = $event_rounds[0];
				} else {
					$issues[] = "Event {$code} has several rounds, so the round column must say which one (" . implode( ', ', array_column( $event_rounds, 'name' ) ) . ').';
				}
			} else {
				foreach ( $event_rounds as $candidate ) {
					if ( 0 === strcasecmp( (string) $candidate['name'], $round_name ) ) {
						$round = $candidate;
					}
				}
				if ( null === $round ) {
					$issues[] = "Event {$code} has no round called '{$round_name}' (it has: " . implode( ', ', array_column( $event_rounds, 'name' ) ) . ').';
				}
			}

			$starts = Time::local_to_utc( $v['starts_at'] ?? '', $tz );
			if ( null === $starts ) {
				$issues[] = 'The start time is missing or not a valid date and time (use 2027-02-10 09:00 or 10/02/2027 09:00).';
			}

			$venue = '' === ( $v['venue'] ?? '' ) ? null : $this->match( $venues, $v['venue'], 'venue', $issues );

			$status = strtolower( str_replace( ' ', '_', trim( $v['status'] ?? '' ) ) );
			if ( '' === $status ) {
				$status = 'scheduled';
			}

			if ( $round && null !== $starts ) {
				if ( isset( $seen[ $round['id'] . '|' . $starts ] ) ) {
					$issues[] = 'The same round is scheduled twice at this time (also row ' . $seen[ $round['id'] . '|' . $starts ] . ').';
				}
				$seen[ $round['id'] . '|' . $starts ] = $line;
				if ( ! $issues && $this->schedule->exists_at( (int) $round['id'], $starts ) ) {
					++$skipped; // Already on the timetable.
					continue;
				}
			}

			$input = array(
				'venue_id'    => $venue ? (int) $venue['id'] : 0,
				'starts_at'   => $v['starts_at'] ?? '',
				'ends_at'     => $v['ends_at'] ?? '',
				'status'      => $status,
				'public_note' => $v['note'] ?? '',
			);
			if ( ! $issues && $round ) {
				$issues = $this->schedule_service->check( (int) $round['id'], $input );
			}
			if ( $issues ) {
				$errors[] = array( 'row' => $line, 'messages' => $issues );
				continue;
			}
			$rows[] = array( 'line' => $line, 'round_id' => (int) $round['id'], 'input' => $input );
		}
		return array( $rows, $skipped, $errors );
	}

	/**
	 * Find a setup-list row by name (case-insensitive). Adds a helpful message if it is missing or inactive.
	 *
	 * @param array<string, array<string, mixed>> $map
	 * @param string[]                            $issues
	 * @return array<string, mixed>|null
	 */
	private function match( array $map, string $value, string $label, array &$issues ): ?array {
		$row = $map[ mb_strtolower( trim( $value ) ) ] ?? null;
		if ( null === $row ) {
			$names    = array_slice( array_column( $map, 'name' ), 0, 12 );
			$issues[] = "Unknown {$label} '{$value}'." . ( $names ? ' Known: ' . implode( ', ', $names ) . '.' : ' Add it in Event Setup first.' );
			return null;
		}
		if ( ! (int) $row['is_active'] ) {
			$issues[] = "The {$label} '{$value}' is inactive.";
			return null;
		}
		return $row;
	}
}
