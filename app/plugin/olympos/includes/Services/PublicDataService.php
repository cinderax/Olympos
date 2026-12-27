<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\AnnouncementRepository;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\ResultSetRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\NameFormatter;
use SchoolSportsMeet\Support\Performance;
use SchoolSportsMeet\Support\Time;
use SchoolSportsMeet\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy-safe, transient-cached public data queries keyed by each edition's DataVersion.
 * Never exposes non-public editions, unapproved results, admission numbers, or unformatted athlete names.
 */
final class PublicDataService {

	private const TRANSIENT_TTL = 300;
	private const NOTICE_TTL    = 60;

	public function __construct(
		private EditionRepository $editions,
		private HouseRepository $houses,
		private StandingsService $standings,
		private ResultRepository $results,
		private ResultSetRepository $result_sets,
		private ScheduleRepository $schedule,
		private LookupRepository $event_types,
		private LookupRepository $age_groups,
		private LookupRepository $divisions,
		private AnnouncementRepository $announcements
	) {}

	/**
	 * Resolve a publicly visible edition by slug, year, or ID, or fall back to the current edition.
	 *
	 * @return array<string, mixed>|null
	 */
	public function resolve_edition( string $ref = '' ): ?array {
		$ref     = trim( $ref );
		$edition = null;
		if ( '' !== $ref ) {
			if ( ctype_digit( $ref ) ) {
				$num     = (int) $ref;
				$edition = $num >= 1900 && $num <= 2200 ? $this->editions->find_by_year( $num ) : $this->editions->find( $num );
				if ( null === $edition && $num >= 1900 && $num <= 2200 ) {
					$edition = $this->editions->find( $num );
				}
			} else {
				$edition = $this->editions->find_by_slug( sanitize_title( $ref ) );
			}
		} else {
			$edition = $this->editions->current();
		}

		if ( null === $edition || 1 !== (int) ( $edition['public_visible'] ?? 0 ) ) {
			return null;
		}
		return $edition;
	}

	/** @return array<string, mixed>|null */
	public function resolve_public_by_id( int $edition_id ): ?array {
		if ( $edition_id <= 0 ) {
			return null;
		}
		$edition = $this->editions->find( $edition_id );
		if ( null === $edition || 1 !== (int) ( $edition['public_visible'] ?? 0 ) ) {
			return null;
		}
		return $edition;
	}

	/**
	 * @param array<string, mixed> $edition
	 * @return array<string, mixed>
	 */
	public function standings_data( array $edition ): array {
		$edition_id = (int) $edition['id'];
		$data       = $this->cached(
			$edition_id,
			'standings',
			function () use ( $edition_id ): array {
				$data     = $this->standings->for_edition( $edition_id );
				$approved = $this->result_sets->published_by_round( $edition_id );
				$latest   = '';
				foreach ( $approved as $set ) {
					$at = (string) ( $set['reviewed_at'] ?? '' );
					if ( $at > $latest ) {
						$latest = $at;
					}
				}
				$data['approved_count'] = count( $approved );
				$data['last_updated']   = '' !== $latest ? $latest : (string) ( $this->editions->find( $edition_id )['updated_at'] ?? '' );
				return $data;
			}
		);
		if ( AwardService::hidden( $edition_id ) ) {
			$data = array( 'standings' => array(), 'medals' => array(), 'hidden' => true ) + $data;
		}
		return $data;
	}

	/**
	 * @param array<string, mixed> $edition
	 * @return array{rows: array<int, array<string, mixed>>, filters: array<string, array<string, string>>, last_updated: string}
	 */
	public function timetable_data( array $edition ): array {
		$edition_id = (int) $edition['id'];
		$timezone   = (string) $edition['timezone'];
		return $this->cached(
			$edition_id,
			'timetable',
			function () use ( $edition_id, $timezone, $edition ): array {
				$raw     = $this->schedule->for_edition_detailed( $edition_id );
				$rows    = array();
				$days    = array();
				$types   = array();
				$ages    = array();
				$divs    = array();
				$stats   = array();
				$latest  = (string) ( $edition['updated_at'] ?? '' );

				foreach ( $raw as $item ) {
					if ( 'cancelled' === (string) $item['event_status'] && 'cancelled' !== (string) $item['status'] ) {
						continue;
					}
					$starts_utc = (string) $item['starts_at'];
					$day_key    = Time::format_utc( $starts_utc, $timezone, 'Y-m-d', '' );
					$day_label  = Time::format_utc( $starts_utc, $timezone, 'D, j M Y', '' );
					$time_label = Time::format_utc( $starts_utc, $timezone, 'g:i A', '—' );
					$end_label  = ! empty( $item['ends_at'] ) ? Time::format_utc( (string) $item['ends_at'], $timezone, 'g:i A', '' ) : '';

					if ( '' !== $day_key ) {
						$days[ $day_key ] = $day_label;
					}
					if ( ! empty( $item['event_type_id'] ) && ! empty( $item['event_type_name'] ) ) {
						$types[ (string) $item['event_type_id'] ] = (string) $item['event_type_name'];
					}
					if ( ! empty( $item['age_group_id'] ) && ! empty( $item['age_group_name'] ) ) {
						$ages[ (string) $item['age_group_id'] ] = (string) $item['age_group_name'];
					}
					if ( ! empty( $item['division_id'] ) && ! empty( $item['division_name'] ) ) {
						$divs[ (string) $item['division_id'] ] = (string) $item['division_name'];
					}
					$status           = (string) $item['status'];
					$stats[ $status ] = ScheduleService::STATUSES[ $status ] ?? $status;

					if ( (string) ( $item['updated_at'] ?? '' ) > $latest ) {
						$latest = (string) $item['updated_at'];
					}

					$rows[] = array(
						'id'              => (int) $item['id'],
						'event_code'      => (string) $item['event_code'],
						'event_name'      => (string) $item['event_name'],
						'round_name'      => (string) $item['round_name'],
						'event_type_id'   => (int) ( $item['event_type_id'] ?? 0 ),
						'event_type_name' => (string) ( $item['event_type_name'] ?? '' ),
						'age_group_id'    => (int) ( $item['age_group_id'] ?? 0 ),
						'age_group_name'  => (string) ( $item['age_group_name'] ?? '' ),
						'division_id'     => (int) ( $item['division_id'] ?? 0 ),
						'division_name'   => (string) ( $item['division_name'] ?? '' ),
						'venue_name'      => (string) ( $item['venue_name'] ?? '' ),
						'day_key'         => $day_key,
						'day_label'       => $day_label,
						'time_label'      => '' !== $end_label ? $time_label . ' – ' . $end_label : $time_label,
						'status'          => $status,
						'status_label'    => ScheduleService::STATUSES[ $status ] ?? $status,
						'public_note'     => (string) ( $item['public_note'] ?? '' ),
					);
				}

				return array(
					'rows'         => $rows,
					'filters'      => array(
						'days'        => $days,
						'event_types' => $types,
						'age_groups'  => $ages,
						'divisions'   => $divs,
						'statuses'    => $stats,
					),
					'last_updated' => $latest,
				);
			}
		);
	}

	/**
	 * @param array<string, mixed> $edition
	 * @return array{rounds: array<int, array<string, mixed>>, filters: array<string, array<string, string>>, last_updated: string}
	 */
	public function results_data( array $edition ): array {
		$edition_id = (int) $edition['id'];
		$name_mode  = (string) ( $edition['name_display'] ?? 'full' );
		return $this->cached(
			$edition_id,
			'results_' . $name_mode,
			function () use ( $edition_id, $name_mode, $edition ): array {
				$raw    = $this->results->published_detailed( $edition_id );
				$rounds = array();
				$types  = array();
				$ages   = array();
				$latest = '';

				foreach ( $raw as $row ) {
					$round_id = (int) $row['round_id'];
					if ( ! empty( $row['event_type_id'] ) && ! empty( $row['event_type_name'] ) ) {
						$types[ (string) $row['event_type_id'] ] = (string) $row['event_type_name'];
					}
					if ( ! empty( $row['age_group_id'] ) && ! empty( $row['age_group_name'] ) ) {
						$ages[ (string) $row['age_group_id'] ] = (string) $row['age_group_name'];
					}
					if ( (string) ( $row['approved_at'] ?? '' ) > $latest ) {
						$latest = (string) $row['approved_at'];
					}

					if ( ! isset( $rounds[ $round_id ] ) ) {
						$rounds[ $round_id ] = array(
							'round_id'           => $round_id,
							'event_code'         => (string) $row['event_code'],
							'event_name'         => (string) $row['event_name'],
							'round_name'         => (string) $row['round_name'],
							'event_type_id'      => (int) ( $row['event_type_id'] ?? 0 ),
							'event_type_name'    => (string) ( $row['event_type_name'] ?? '' ),
							'age_group_id'       => (int) ( $row['age_group_id'] ?? 0 ),
							'age_group_name'     => (string) ( $row['age_group_name'] ?? '' ),
							'division_name'      => (string) ( $row['division_name'] ?? '' ),
							'counts_for_scoring' => (bool) (int) $row['counts_for_scoring'],
							'approved_at'        => (string) ( $row['approved_at'] ?? '' ),
							'entries'            => array(),
						);
					}

					$is_team    = ! empty( $row['team_name'] );
					$competitor = $is_team
						? (string) $row['team_name']
						: NameFormatter::display( (string) ( $row['athlete_name'] ?? '' ), $name_mode );

					$measure = (string) ( $row['event_measure'] ?? 'none' );
					$perf    = null === $row['performance_value'] ? '—' : Performance::format( (int) $row['performance_value'], $measure );
					$outcome = (string) $row['outcome'];
					$pts     = null === $row['awarded_points'] ? '—' : number_format( (float) $row['awarded_points'], 2 );
					$pts     = str_ends_with( $pts, '.00' ) ? substr( $pts, 0, -3 ) : rtrim( $pts, '0' );

					$rounds[ $round_id ]['entries'][] = array(
						'position'     => null === $row['position'] ? null : (int) $row['position'],
						'outcome'      => $outcome,
						'outcome_text' => 'finished' === $outcome ? '' : ( ResultService::OUTCOMES[ $outcome ] ?? $outcome ),
						'competitor'   => $competitor,
						'house_name'   => (string) ( $row['house_name'] ?? '' ),
						'house_code'   => (string) ( $row['house_code'] ?? '' ),
						'house_colour' => (string) ( $row['house_colour'] ?? '#888888' ),
						'performance'  => $perf,
						'points'       => $pts,
						'medal'        => (string) ( $row['medal'] ?? '' ),
					);
				}

				// Detect tied positions within each round so public views label them clearly.
				foreach ( $rounds as &$round ) {
					$pos_counts = array();
					foreach ( $round['entries'] as $entry ) {
						if ( null !== $entry['position'] ) {
							$pos_counts[ $entry['position'] ] = ( $pos_counts[ $entry['position'] ] ?? 0 ) + 1;
						}
					}
					foreach ( $round['entries'] as &$entry ) {
						$entry['tied'] = null !== $entry['position'] && ( $pos_counts[ $entry['position'] ] ?? 0 ) > 1;
					}
					unset( $entry );
				}
				unset( $round );

				return array(
					'rounds'       => array_values( $rounds ),
					'filters'      => array(
						'event_types' => $types,
						'age_groups'  => $ages,
					),
					'last_updated' => '' !== $latest ? $latest : (string) ( $edition['updated_at'] ?? '' ),
				);
			}
		);
	}

	/**
	 * @param array<string, mixed> $edition
	 * @return array<int, array<string, mixed>>
	 */
	public function announcements_data( array $edition ): array {
		$edition_id = (int) $edition['id'];
		$now        = Time::now_utc();
		// Minute-bucketed cache so scheduled publish/expiry boundaries activate within 60 seconds.
		$bucket = gmdate( 'YmdHi' );
		return $this->cached(
			$edition_id,
			'notices_' . $bucket,
			fn() => $this->announcements->published_for_edition( $edition_id, $now ),
			self::NOTICE_TTL
		);
	}

	/** @return array<string, mixed>|null */
	public function house_data( array $edition, string $ref ): ?array {
		$edition_id = (int) $edition['id'];
		$house = null;
		if ( ctype_digit( trim( $ref ) ) ) {
			$house = $this->houses->find( (int) $ref );
		} else {
			foreach ( $this->houses->for_edition( $edition_id, false ) as $candidate ) {
				if ( sanitize_title( (string) $candidate['name'] ) === sanitize_title( $ref ) ||
					strtolower( (string) $candidate['short_code'] ) === strtolower( $ref ) ) {
					$house = $candidate;
					break;
				}
			}
		}
		if ( null === $house || (int) $house['edition_id'] !== $edition_id ) {
			return null;
		}

		$standings = $this->standings_data( $edition );
		$points = null;
		$medals = null;
		foreach ( $standings['standings'] as $row ) {
			if ( (int) $row['house_id'] === (int) $house['id'] ) {
				$points = $row;
				break;
			}
		}
		foreach ( $standings['medals'] as $row ) {
			if ( (int) $row['house_id'] === (int) $house['id'] ) {
				$medals = $row;
				break;
			}
		}

		$victories = array();
		foreach ( $this->results_data( $edition )['rounds'] as $round ) {
			// Winning a heat is not an event victory.
			if ( ! $round['counts_for_scoring'] ) {
				continue;
			}
			foreach ( $round['entries'] as $entry ) {
				if ( 1 === (int) ( $entry['position'] ?? 0 ) && (string) $entry['house_name'] === (string) $house['name'] ) {
					$victories[] = array(
						'event' => (string) $round['event_name'],
						'round' => (string) $round['round_name'],
						'performance' => (string) $entry['performance'],
					);
				}
			}
		}

		return array(
			'house' => $house,
			'points' => $points,
			'medals' => $medals,
			'victories' => $victories,
		);
	}

	/** @return array<int, array<string, mixed>> public editions newest first */
	public function archive_data(): array {
		$public = array();
		foreach ( $this->editions->all() as $edition ) {
			if ( 1 === (int) ( $edition['public_visible'] ?? 0 ) ) {
				$public[] = $edition;
			}
		}
		return $public;
	}

	/** @return array<int, array<string, string>> */
	public function school_records_data(): array {
		$records = array();
		foreach ( preg_split( '/\R/u', (string) Settings::get( 'school_records', '' ) ) as $line ) {
			$parts = array_map( 'trim', explode( '|', (string) $line ) );
			if ( '' === implode( '', $parts ) ) {
				continue;
			}
			$records[] = array(
				'event' => (string) ( $parts[0] ?? '' ),
				'record' => (string) ( $parts[1] ?? '' ),
				'holder' => (string) ( $parts[2] ?? '' ),
				'year' => (string) ( $parts[3] ?? '' ),
			);
		}
		return $records;
	}

	/**
	 * @param callable(): mixed $builder
	 * @return mixed
	 */
	public function cached( int $edition_id, string $key, callable $builder, int $ttl = self::TRANSIENT_TTL ) {
		$dv            = DataVersion::get( $edition_id );
		$transient_key = 'ssm_pub_' . $edition_id . '_' . $dv . '_' . md5( $key );
		$hit           = get_transient( $transient_key );
		if ( false !== $hit ) {
			return $hit;
		}
		$value = $builder();
		set_transient( $transient_key, $value, $ttl );
		return $value;
	}

	/** @return array<int, array<string, mixed>> */
	public function lookup_items( int $edition_id, string $kind ): array {
		return match ( $kind ) {
			'event_types' => $this->event_types->for_edition( $edition_id ),
			'age_groups'  => $this->age_groups->for_edition( $edition_id ),
			'divisions'   => $this->divisions->for_edition( $edition_id ),
			default       => array(),
		};
	}
}
