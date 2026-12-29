<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\ResultSetRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Support\Csv;
use SchoolSportsMeet\Support\NameFormatter;
use SchoolSportsMeet\Support\Performance;
use SchoolSportsMeet\Support\Result;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Generates UTF-8 CSV exports for official reports and backups. */
final class ExportService {

	public const TYPES = array(
		'timetable' => 'Full timetable',
		'results'   => 'Approved event results',
		'standings' => 'House standings and medal table',
		'pending'   => 'Results awaiting approval',
		'summary'   => 'Edition summary',
	);

	public function __construct(
		private EditionRepository $editions,
		private HouseRepository $houses,
		private EventRepository $events,
		private RoundRepository $rounds,
		private ScheduleRepository $schedule,
		private ResultSetRepository $result_sets,
		private ResultRepository $results,
		private StandingsService $standings,
		private AuditLogger $audit
	) {}

	/**
	 * @return Result data: ['filename' => string, 'content' => string]
	 */
	public function generate( int $edition_id, string $type, bool $full_names = false ): Result {
		if ( ! isset( self::TYPES[ $type ] ) ) {
			return Result::failure( 'Unknown export type.' );
		}
		$edition = $this->editions->find( $edition_id );
		if ( null === $edition ) {
			return Result::failure( 'That edition does not exist.' );
		}

		$rows = match ( $type ) {
			'timetable' => $this->build_timetable( $edition ),
			'results'   => $this->build_results( $edition, $full_names ),
			'standings' => $this->build_standings( $edition_id ),
			'pending'   => $this->build_pending( $edition ),
			'summary'   => $this->build_summary( $edition ),
		};

		$slug     = sanitize_file_name( (string) $edition['slug'] . '-' . $type . '.csv' );
		$filename = '' !== $slug ? $slug : 'sports-meet-' . $type . '.csv';
		$content  = Csv::build( $rows );

		$this->audit->record( 'export.downloaded', 'edition', $edition_id, $edition_id, null, array( 'type' => $type, 'rows' => max( 0, count( $rows ) - 1 ) ) );

		return Result::success( array( 'filename' => $filename, 'content' => $content ) );
	}

	/** Generate a browser-printable HTML report that can be saved as PDF. */
	public function generate_print( int $edition_id, string $type, bool $full_names = false ): Result {
		if ( ! in_array( $type, array( 'timetable', 'results', 'standings', 'pending', 'summary' ), true ) ) {
			return Result::failure( 'Unknown printable report type.' );
		}
		$edition = $this->editions->find( $edition_id );
		if ( null === $edition ) {
			return Result::failure( 'That edition does not exist.' );
		}
		$rows = match ( $type ) {
			'timetable' => $this->build_timetable( $edition ),
			'results'   => $this->build_results( $edition, $full_names ),
			'standings' => $this->build_standings( $edition_id ),
			'pending'   => $this->build_pending( $edition ),
			'summary'   => $this->build_summary( $edition ),
		};
		$html = '<!doctype html><html><head><meta charset="utf-8"><title>' . esc_html( (string) $edition['title'] ) . '</title>';
		$html .= '<style>@page{margin:12mm}body{font-family:Arial,sans-serif;color:#222;font-size:12px}h1{font-size:22px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #aaa;padding:6px;text-align:left}thead th{background:#eee}@media print{button{display:none}}</style></head><body>';
		$html .= '<h1>' . esc_html( (string) $edition['title'] ) . '</h1><p>' . esc_html( ucfirst( $type ) . ' report · ' . $edition['edition_year'] ) . '</p>';
		$html .= '<button onclick="window.print()">Print / Save as PDF</button><table><thead><tr>';
		foreach ( $rows[0] as $heading ) {
			$html .= '<th>' . esc_html( (string) $heading ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( array_slice( $rows, 1 ) as $row ) {
			$html .= '<tr>';
			foreach ( $row as $cell ) {
				$html .= '<td>' . esc_html( (string) $cell ) . '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '</tbody></table><script>window.addEventListener("load",function(){window.setTimeout(function(){window.print()},300)})</script></body></html>';
		$this->audit->record( 'export.printed', 'edition', $edition_id, $edition_id, null, array( 'type' => $type ) );
		return Result::success( array( 'filename' => sanitize_file_name( (string) $edition['slug'] . '-' . $type . '-print.html' ), 'content' => $html ) );
	}

	/**
	 * @param array<string, mixed> $edition
	 * @return array<int, array<int, string>>
	 */
	private function build_timetable( array $edition ): array {
		$tz   = (string) $edition['timezone'];
		$rows = array(
			array( 'Event Code', 'Event', 'Round', 'Event Type', 'Age Group', 'Division', 'Date', 'Start Time', 'End Time', 'Venue', 'Status', 'Public Note' ),
		);
		foreach ( $this->schedule->for_edition_detailed( (int) $edition['id'] ) as $item ) {
			$rows[] = array(
				Csv::safe_cell( (string) $item['event_code'] ),
				Csv::safe_cell( (string) $item['event_name'] ),
				Csv::safe_cell( (string) $item['round_name'] ),
				Csv::safe_cell( (string) ( $item['event_type_name'] ?? '' ) ),
				Csv::safe_cell( (string) ( $item['age_group_name'] ?? '' ) ),
				Csv::safe_cell( (string) ( $item['division_name'] ?? '' ) ),
				Time::format_utc( (string) $item['starts_at'], $tz, 'Y-m-d', '' ),
				Time::format_utc( (string) $item['starts_at'], $tz, 'H:i', '' ),
				! empty( $item['ends_at'] ) ? Time::format_utc( (string) $item['ends_at'], $tz, 'H:i', '' ) : '',
				Csv::safe_cell( (string) ( $item['venue_name'] ?? '' ) ),
				ScheduleService::STATUSES[ $item['status'] ] ?? (string) $item['status'],
				Csv::safe_cell( (string) ( $item['public_note'] ?? '' ) ),
			);
		}
		return $rows;
	}

	/**
	 * @param array<string, mixed> $edition
	 * @return array<int, array<int, string>>
	 */
	private function build_results( array $edition, bool $full_names ): array {
		$tz   = (string) $edition['timezone'];
		$mode = $full_names ? 'full' : (string) ( $edition['name_display'] ?? 'full' );
		$rows = array(
			array( 'Event Code', 'Event', 'Round', 'Counts For Scoring', 'Place', 'Competitor', 'Outcome', 'House', 'Performance', 'Points', 'Medal', 'Approved At' ),
		);
		foreach ( $this->results->published_detailed( (int) $edition['id'] ) as $row ) {
			$is_team    = ! empty( $row['team_name'] );
			$competitor = $is_team
				? (string) $row['team_name']
				: NameFormatter::display( (string) ( $row['athlete_name'] ?? '' ), $mode );
			$measure    = (string) ( $row['event_measure'] ?? 'none' );
			$perf       = null === $row['performance_value'] ? '' : Performance::format( (int) $row['performance_value'], $measure );
			$rows[]     = array(
				Csv::safe_cell( (string) $row['event_code'] ),
				Csv::safe_cell( (string) $row['event_name'] ),
				Csv::safe_cell( (string) $row['round_name'] ),
				(int) $row['counts_for_scoring'] ? 'Yes' : 'No',
				null === $row['position'] ? '' : (string) $row['position'],
				Csv::safe_cell( $competitor ),
				ResultService::OUTCOMES[ $row['outcome'] ] ?? (string) $row['outcome'],
				Csv::safe_cell( (string) ( $row['house_name'] ?? '' ) ),
				Csv::safe_cell( $perf ),
				null === $row['awarded_points'] ? '' : (string) $row['awarded_points'],
				$row['medal'] ? ucfirst( (string) $row['medal'] ) : '',
				! empty( $row['approved_at'] ) ? Time::format_utc( (string) $row['approved_at'], $tz, 'Y-m-d H:i', '' ) : '',
			);
		}
		return $rows;
	}

	/** @return array<int, array<int, string>> */
	private function build_standings( int $edition_id ): array {
		$data = $this->standings->for_edition( $edition_id );
		$rows = array(
			array( 'Ranking', 'Rank', 'Tied', 'House', 'Short Code', 'Points', 'Gold', 'Silver', 'Bronze' ),
		);
		foreach ( $data['standings'] as $row ) {
			$rows[] = array(
				'Championship (' . ( RulesetService::BASES[ $data['basis'] ] ?? $data['basis'] ) . ')',
				(string) $row['rank'],
				$row['tied'] ? 'Yes' : 'No',
				Csv::safe_cell( (string) $row['name'] ),
				Csv::safe_cell( (string) ( $row['short_code'] ?? '' ) ),
				number_format( (int) $row['points'] / 100, 2, '.', '' ),
				(string) $row['gold'],
				(string) $row['silver'],
				(string) $row['bronze'],
			);
		}
		foreach ( $data['medals'] as $row ) {
			$rows[] = array(
				'Medal Table',
				(string) $row['rank'],
				$row['tied'] ? 'Yes' : 'No',
				Csv::safe_cell( (string) $row['name'] ),
				Csv::safe_cell( (string) ( $row['short_code'] ?? '' ) ),
				number_format( (int) $row['points'] / 100, 2, '.', '' ),
				(string) $row['gold'],
				(string) $row['silver'],
				(string) $row['bronze'],
			);
		}
		return $rows;
	}

	/**
	 * @param array<string, mixed> $edition
	 * @return array<int, array<int, string>>
	 */
	private function build_pending( array $edition ): array {
		$edition_id = (int) $edition['id'];
		$tz         = (string) $edition['timezone'];
		$events     = array();
		foreach ( $this->events->for_edition( $edition_id ) as $ev ) {
			$events[ (int) $ev['id'] ] = $ev;
		}
		$latest = $this->result_sets->latest_by_round( $edition_id );
		$rows   = array(
			array( 'Event Code', 'Event', 'Round', 'Version', 'Status', 'Submitted At', 'Review Note' ),
		);
		foreach ( $this->rounds->for_edition( $edition_id ) as $round ) {
			$rid = (int) $round['id'];
			$set = $latest[ $rid ] ?? null;
			if ( null === $set || ! in_array( $set['status'], array( 'submitted', 'returned', 'draft' ), true ) ) {
				continue;
			}
			$ev     = $events[ (int) $round['event_id'] ] ?? array();
			$rows[] = array(
				Csv::safe_cell( (string) ( $ev['code'] ?? '' ) ),
				Csv::safe_cell( (string) ( $ev['name'] ?? '' ) ),
				Csv::safe_cell( (string) $round['name'] ),
				(string) $set['version'],
				ResultService::STATUSES[ $set['status'] ] ?? (string) $set['status'],
				! empty( $set['submitted_at'] ) ? Time::format_utc( (string) $set['submitted_at'], $tz, 'Y-m-d H:i', '' ) : '',
				Csv::safe_cell( (string) ( $set['review_note'] ?? '' ) ),
			);
		}
		return $rows;
	}

	/**
	 * @param array<string, mixed> $edition
	 * @return array<int, array<int, string>>
	 */
	private function build_summary( array $edition ): array {
		$edition_id = (int) $edition['id'];
		$tz         = (string) $edition['timezone'];
		$latest     = $this->result_sets->latest_by_round( $edition_id );
		$waiting    = count( array_filter( $latest, fn( $s ) => 'submitted' === $s['status'] ) );
		$approved   = count( $this->result_sets->published_by_round( $edition_id ) );

		$rows = array(
			array( 'Metric', 'Value' ),
			array( 'Edition', Csv::safe_cell( (string) $edition['title'] ) ),
			array( 'Year', (string) $edition['edition_year'] ),
			array( 'Status', EditionService::STATUSES[ $edition['status'] ] ?? (string) $edition['status'] ),
			array( 'Timezone', $tz ),
			array( 'Starts', Time::format_utc( (string) ( $edition['starts_at'] ?? '' ), $tz, 'Y-m-d H:i', '' ) ),
			array( 'Ends', Time::format_utc( (string) ( $edition['ends_at'] ?? '' ), $tz, 'Y-m-d H:i', '' ) ),
			array( 'Active Houses', (string) count( $this->houses->for_edition( $edition_id, false ) ) ),
			array( 'Events', (string) $this->events->count_for_edition( $edition_id ) ),
			array( 'Rounds', (string) $this->rounds->count_for_edition( $edition_id ) ),
			array( 'Timetable Entries', (string) $this->schedule->count_for_edition( $edition_id ) ),
			array( 'Rounds Approved', (string) $approved ),
			array( 'Results Waiting For Approval', (string) $waiting ),
		);
		return $rows;
	}
}
