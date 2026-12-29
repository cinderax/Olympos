<?php
namespace SchoolSportsMeet\PublicPages;

use SchoolSportsMeet\Services\AnnouncementService;
use SchoolSportsMeet\Services\EditionService;
use SchoolSportsMeet\Services\PublicDataService;
use SchoolSportsMeet\Services\RulesetService;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Support\Time;
use SchoolSportsMeet\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Server-rendered public shortcodes + lightweight admin-ajax polling for live updates.
 * Works even when the REST API is restricted for logged-out visitors.
 */
final class Shortcodes {

	private const WIDGETS = array( 'countdown', 'standings', 'timetable', 'results', 'announcements', 'home', 'house', 'archive', 'records', 'share' );

	private bool $assets_enqueued = false;

	public function __construct( private PublicDataService $public_data ) {}

	public function register(): void {
		add_shortcode( 'ssm_countdown', array( $this, 'shortcode_countdown' ) );
		add_shortcode( 'ssm_standings', array( $this, 'shortcode_standings' ) );
		add_shortcode( 'ssm_timetable', array( $this, 'shortcode_timetable' ) );
		add_shortcode( 'ssm_results', array( $this, 'shortcode_results' ) );
		add_shortcode( 'ssm_announcements', array( $this, 'shortcode_announcements' ) );
		add_shortcode( 'ssm_home', array( $this, 'shortcode_home' ) );
		add_shortcode( 'ssm_house', array( $this, 'shortcode_house' ) );
		add_shortcode( 'ssm_archive', array( $this, 'shortcode_archive' ) );
		add_shortcode( 'ssm_records', array( $this, 'shortcode_records' ) );
		add_shortcode( 'ssm_share', array( $this, 'shortcode_share' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_early' ) );
		add_action( 'wp_ajax_ssm_poll', array( $this, 'ajax_poll' ) );
		add_action( 'wp_ajax_nopriv_ssm_poll', array( $this, 'ajax_poll' ) );
		add_action( 'wp_ajax_ssm_render', array( $this, 'ajax_render' ) );
		add_action( 'wp_ajax_nopriv_ssm_render', array( $this, 'ajax_render' ) );
	}

	public function maybe_enqueue_early(): void {
		global $post;
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		foreach ( self::WIDGETS as $widget ) {
			if ( has_shortcode( $post->post_content, 'ssm_' . $widget ) ) {
				$this->enqueue_assets();
				return;
			}
		}
	}

	private function enqueue_assets(): void {
		if ( $this->assets_enqueued ) {
			return;
		}
		$this->assets_enqueued = true;

		wp_enqueue_style( 'ssm-fonts', SSM_PLUGIN_URL . 'assets/fonts/fonts.css', array(), SSM_VERSION );
		wp_enqueue_style( 'ssm-public', SSM_PLUGIN_URL . 'assets/public.css', array( 'ssm-fonts' ), SSM_VERSION );
		wp_enqueue_script( 'ssm-qr', SSM_PLUGIN_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
		wp_enqueue_script( 'ssm-public', SSM_PLUGIN_URL . 'assets/public.js', array( 'ssm-qr' ), SSM_VERSION, true );
		$config = array(
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			'pollIntervalMs' => 30000,
		);
		wp_add_inline_script( 'ssm-public', 'window.SSM_PUBLIC = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/** @param array<string, mixed>|string $atts */
	public function shortcode_countdown( $atts = array() ): string {
		return $this->render_shortcode( 'countdown', is_array( $atts ) ? $atts : array() );
	}

	/** @param array<string, mixed>|string $atts */
	public function shortcode_standings( $atts = array() ): string {
		return $this->render_shortcode( 'standings', is_array( $atts ) ? $atts : array() );
	}

	/** @param array<string, mixed>|string $atts */
	public function shortcode_timetable( $atts = array() ): string {
		return $this->render_shortcode( 'timetable', is_array( $atts ) ? $atts : array() );
	}

	/** @param array<string, mixed>|string $atts */
	public function shortcode_results( $atts = array() ): string {
		return $this->render_shortcode( 'results', is_array( $atts ) ? $atts : array() );
	}

	/** @param array<string, mixed>|string $atts */
	public function shortcode_announcements( $atts = array() ): string {
		return $this->render_shortcode( 'announcements', is_array( $atts ) ? $atts : array() );
	}

	public function shortcode_home( $atts = array() ): string {
		return $this->render_shortcode( 'home', is_array( $atts ) ? $atts : array() );
	}

	public function shortcode_house( $atts = array() ): string {
		return $this->render_shortcode( 'house', is_array( $atts ) ? $atts : array() );
	}

	public function shortcode_archive( $atts = array() ): string {
		return $this->render_shortcode( 'archive', is_array( $atts ) ? $atts : array() );
	}

	public function shortcode_records( $atts = array() ): string {
		return $this->render_shortcode( 'records', is_array( $atts ) ? $atts : array() );
	}

	public function shortcode_share( $atts = array() ): string {
		return $this->render_shortcode( 'share', is_array( $atts ) ? $atts : array() );
	}

	/** @param array<string, mixed> $atts */
	private function render_shortcode( string $widget, array $atts ): string {
		$this->enqueue_assets();
		try {
			$atts = $this->normalise_atts( $widget, $atts );
			$edition = $this->public_data->resolve_edition( (string) $atts['edition'] );
			if ( null === $edition ) {
				return '<div class="ssm-public ssm-empty"><p>Sports Meet information is not published yet.</p></div>';
			}

			$edition_id = (int) $edition['id'];
			$dv         = DataVersion::get( $edition_id );
			$live       = '1' === (string) $atts['live'] && 'active' === (string) $edition['status'] && 'countdown' !== $widget;
			$inner      = $this->render_widget_inner( $widget, $edition, $atts );

			return sprintf(
				'<div class="ssm-public ssm-widget ssm-widget-%1$s" data-ssm-widget="%1$s" data-ssm-edition="%2$d" data-ssm-dv="%3$d" data-ssm-live="%4$s" data-ssm-atts="%5$s">%6$s</div>',
				esc_attr( $widget ),
				$edition_id,
				$dv,
				$live ? '1' : '0',
				esc_attr( (string) wp_json_encode( $atts ) ),
				$inner
			);
		} catch ( \Throwable $e ) {
			return '<div class="ssm-public ssm-empty"><p>Sports Meet information is temporarily unavailable.</p></div>';
		}
	}

	public function ajax_poll(): void {
		nocache_headers();
		// phpcs:ignore WordPress.Security.NonceVerification
		$edition_id = isset( $_GET['edition_id'] ) ? absint( wp_unslash( (string) $_GET['edition_id'] ) ) : 0;
		$edition    = $this->public_data->resolve_public_by_id( $edition_id );
		if ( null === $edition ) {
			wp_send_json_error( array( 'message' => 'Unavailable' ), 404 );
		}
		wp_send_json_success(
			array(
				'edition_id'   => $edition_id,
				'data_version' => DataVersion::get( $edition_id ),
				'status'       => (string) $edition['status'],
				'server_time'  => Time::now_utc(),
			)
		);
	}

	public function ajax_render(): void {
		nocache_headers();
		// phpcs:ignore WordPress.Security.NonceVerification
		$edition_id = isset( $_GET['edition_id'] ) ? absint( wp_unslash( (string) $_GET['edition_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification
		$widget = isset( $_GET['widget'] ) ? sanitize_key( wp_unslash( (string) $_GET['widget'] ) ) : '';
		if ( ! in_array( $widget, self::WIDGETS, true ) ) {
			wp_send_json_error( array( 'message' => 'Unknown widget' ), 400 );
		}
		$edition = $this->public_data->resolve_public_by_id( $edition_id );
		if ( null === $edition ) {
			wp_send_json_error( array( 'message' => 'Unavailable' ), 404 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification
		$raw_atts = isset( $_GET['atts'] ) ? json_decode( (string) wp_unslash( (string) $_GET['atts'] ), true ) : array();
		$atts     = $this->normalise_atts( $widget, is_array( $raw_atts ) ? $raw_atts : array() );

		try {
			$html = $this->render_widget_inner( $widget, $edition, $atts );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => 'Unable to render' ), 500 );
		}

		wp_send_json_success(
			array(
				'edition_id'   => $edition_id,
				'data_version' => DataVersion::get( $edition_id ),
				'html'         => $html,
			)
		);
	}

	/**
	 * @param array<string, mixed> $atts
	 * @return array<string, string>
	 */
	private function normalise_atts( string $widget, array $atts ): array {
		$defaults = match ( $widget ) {
			'countdown'     => array( 'edition' => '', 'title' => '', 'live' => '0' ),
			'standings'     => array( 'edition' => '', 'show_medals' => '1', 'live' => '1' ),
			'timetable'     => array( 'edition' => '', 'day' => '', 'today' => '0', 'live' => '1' ),
			'results'       => array( 'edition' => '', 'limit' => '0', 'live' => '1' ),
			'announcements' => array( 'edition' => '', 'limit' => '5', 'live' => '1' ),
			'home'          => array( 'edition' => '', 'live' => '1' ),
			'house'         => array( 'edition' => '', 'house' => '', 'live' => '1' ),
			'archive'       => array( 'edition' => '', 'live' => '0' ),
			'records'       => array( 'edition' => '', 'live' => '0' ),
			'share'         => array( 'edition' => '', 'url' => '', 'live' => '0' ),
			default         => array( 'edition' => '', 'live' => '1' ),
		};
		$merged = shortcode_atts( $defaults, $atts );
		$clean  = array();
		foreach ( $merged as $key => $val ) {
			$clean[ $key ] = sanitize_text_field( (string) $val );
		}
		return $clean;
	}

	/**
	 * @param array<string, mixed>  $edition
	 * @param array<string, string> $atts
	 */
	public function render_widget_inner( string $widget, array $edition, array $atts ): string {
		return match ( $widget ) {
			'countdown'     => $this->render_countdown( $edition, $atts ),
			'standings'     => $this->render_standings( $edition, $atts ),
			'timetable'     => $this->render_timetable( $edition, $atts ),
			'results'       => $this->render_results( $edition, $atts ),
			'announcements' => $this->render_announcements( $edition, $atts ),
			'home'          => $this->render_home( $edition, $atts ),
			'house'         => $this->render_house( $edition, $atts ),
			'archive'       => $this->render_archive( $edition, $atts ),
			'records'       => $this->render_records( $edition, $atts ),
			'share'         => $this->render_share( $edition, $atts ),
			default         => '',
		};
	}

	/**
	 * @param array<string, mixed>  $edition
	 * @param array<string, string> $atts
	 */
	private function render_countdown( array $edition, array $atts ): string {
		$target_utc = (string) ( $edition['countdown_at'] ?: $edition['starts_at'] ?: '' );
		$ends_utc   = (string) ( $edition['ends_at'] ?? '' );
		$timezone   = (string) $edition['timezone'];
		$status     = (string) $edition['status'];
		$heading    = '' !== $atts['title'] ? $atts['title'] : (string) $edition['title'];

		$target_iso = $target_utc ? Time::format_utc( $target_utc, 'UTC', 'Y-m-d\TH:i:s\Z', '' ) : '';
		$ends_iso   = $ends_utc ? Time::format_utc( $ends_utc, 'UTC', 'Y-m-d\TH:i:s\Z', '' ) : '';
		$start_txt  = $target_utc ? Time::format_utc( $target_utc, $timezone, 'l, j F Y, g:i A', '' ) : '';

		$out  = '<section class="ssm-card ssm-countdown-card" aria-label="' . esc_attr( $heading ) . '">';
		$out .= '<h2 class="ssm-heading">' . esc_html( $heading ) . '</h2>';

		if ( 'completed' === $status || 'archived' === $status ) {
			$out .= '<p class="ssm-countdown-state">This Sports Meet edition has concluded.</p>';
		} elseif ( '' === $target_iso ) {
			$out .= '<p class="ssm-countdown-state">Event start date and time will be announced soon.</p>';
		} else {
			$now_ts    = time();
			$target_ts = strtotime( $target_iso );
			$ends_ts   = '' !== $ends_iso ? strtotime( $ends_iso ) : false;

			if ( false !== $ends_ts && $now_ts >= $ends_ts ) {
				$out .= '<p class="ssm-countdown-state">This Sports Meet edition has concluded.</p>';
			} elseif ( false !== $target_ts && $now_ts >= $target_ts ) {
				$out .= '<p class="ssm-countdown-state ssm-live-pill">Sports Meet is underway!</p>';
			} else {
				$diff  = max( 0, (int) $target_ts - $now_ts );
				$days  = intdiv( $diff, 86400 );
				$hours = intdiv( $diff % 86400, 3600 );
				$mins  = intdiv( $diff % 3600, 60 );
				$secs  = $diff % 60;
				$out  .= '<div class="ssm-countdown" data-target="' . esc_attr( $target_iso ) . '" data-ends="' . esc_attr( $ends_iso ) . '" data-status="' . esc_attr( $status ) . '">';
				$out  .= '<div class="ssm-cd-unit"><span class="ssm-cd-num" data-cd="days">' . esc_html( (string) $days ) . '</span><span class="ssm-cd-label">Days</span></div>';
				$out  .= '<div class="ssm-cd-unit"><span class="ssm-cd-num" data-cd="hours">' . esc_html( sprintf( '%02d', $hours ) ) . '</span><span class="ssm-cd-label">Hours</span></div>';
				$out  .= '<div class="ssm-cd-unit"><span class="ssm-cd-num" data-cd="mins">' . esc_html( sprintf( '%02d', $mins ) ) . '</span><span class="ssm-cd-label">Minutes</span></div>';
				$out  .= '<div class="ssm-cd-unit"><span class="ssm-cd-num" data-cd="secs">' . esc_html( sprintf( '%02d', $secs ) ) . '</span><span class="ssm-cd-label">Seconds</span></div>';
				$out  .= '</div>';
			}
			if ( '' !== $start_txt ) {
				$out .= '<p class="ssm-meta">Starts: ' . esc_html( $start_txt . ' (' . $timezone . ')' ) . '</p>';
			}
		}

		$out .= '</section>';
		return $out;
	}

	/**
	 * @param array<string, mixed>  $edition
	 * @param array<string, string> $atts
	 */
	private function render_standings( array $edition, array $atts ): string {
		$data       = $this->public_data->standings_data( $edition );
		$timezone   = (string) $edition['timezone'];
		$updated    = ! empty( $data['last_updated'] ) ? Time::format_utc( (string) $data['last_updated'], $timezone, 'j M Y, g:i A', '—' ) : '—';
		$basis_text = RulesetService::BASES[ $data['basis'] ] ?? (string) $data['basis'];
		$uid        = wp_unique_id( 'ssm-standings-' );

		$out  = '<section class="ssm-card" aria-labelledby="' . esc_attr( $uid . '-title' ) . '">';
		$out .= '<div class="ssm-head-row"><h2 id="' . esc_attr( $uid . '-title' ) . '" class="ssm-heading">House Standings</h2>' . $this->toolbar_buttons( '1' === $atts['live'] ) . '</div>';
		$out .= '<p class="ssm-meta">Official approved results only (' . esc_html( (string) $data['approved_count'] ) . ' round(s) scored). Ranking rule: ' . esc_html( $basis_text ) . '. Updated: ' . esc_html( $updated ) . '.</p>';
		$out .= '<div class="ssm-live-status visually-hidden" role="status" aria-live="polite"></div>';

		if ( ! empty( $data['hidden'] ) ) {
			return $out . '<p class="ssm-empty-text">Standings are hidden for now.</p></section>';
		}

		if ( empty( $data['standings'] ) ) {
			$out .= '<p class="ssm-empty-text">Houses will appear here once configured.</p></section>';
			return $out;
		}

		$out .= $this->render_standings_table( $data['standings'], true, $uid . '-points', 'Overall house points standings' );

		if ( '1' === $atts['show_medals'] && ! empty( $data['medals'] ) ) {
			$out .= '<h3 class="ssm-subheading">Medal Table</h3>';
			$out .= $this->render_standings_table( $data['medals'], false, $uid . '-medals', 'House medal table' );
		}

		$out .= '</section>';
		return $out;
	}

	/** @param array<int, array<string, mixed>> $rows */
	private function render_standings_table( array $rows, bool $points_first, string $caption_id, string $caption ): string {
		$cols = $points_first
			? array( 'Rank', 'House', 'Points', 'Gold', 'Silver', 'Bronze' )
			: array( 'Rank', 'House', 'Gold', 'Silver', 'Bronze', 'Points' );

		$style_vars = '';
		foreach ( $cols as $idx => $label ) {
			$style_vars .= '--ssm-col-' . ( $idx + 1 ) . ':' . wp_json_encode( $label ) . ';';
		}

		$out  = '<div tabindex="0" role="region" aria-labelledby="' . esc_attr( $caption_id ) . '" class="ssm-table-wrap">';
		$out .= '<table class="ssm-table ssm-table-6" style="' . esc_attr( $style_vars ) . '">';
		$out .= '<caption id="' . esc_attr( $caption_id ) . '" class="visually-hidden">' . esc_html( $caption ) . '</caption>';
		$out .= '<thead><tr>';
		foreach ( $cols as $col ) {
			$out .= '<th scope="col">' . esc_html( $col ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$rank   = (string) $row['rank'] . ( ! empty( $row['tied'] ) ? ' (tied)' : '' );
			$points = self::format_points( (int) $row['points'] );
			$emblem = ! empty( $row['emblem_id'] ) ? wp_get_attachment_image( (int) $row['emblem_id'], array( 24, 24 ), false, array( 'class' => 'ssm-emblem-mini', 'alt' => '' ) ) : '';
			$house  = '<span class="ssm-house-cell">' . $emblem . '<span class="ssm-swatch" style="background:' . esc_attr( (string) $row['colour'] ) . '" aria-hidden="true"></span><strong>' . esc_html( (string) $row['name'] ) . '</strong></span>';

			$out .= '<tr>';
			$out .= '<th scope="row">' . esc_html( $rank ) . '</th>';
			$out .= '<td>' . $house . '</td>';
			if ( $points_first ) {
				$out .= '<td><strong>' . esc_html( $points ) . '</strong></td>';
				$out .= '<td>' . esc_html( (string) $row['gold'] ) . '</td>';
				$out .= '<td>' . esc_html( (string) $row['silver'] ) . '</td>';
				$out .= '<td>' . esc_html( (string) $row['bronze'] ) . '</td>';
			} else {
				$out .= '<td>' . esc_html( (string) $row['gold'] ) . '</td>';
				$out .= '<td>' . esc_html( (string) $row['silver'] ) . '</td>';
				$out .= '<td>' . esc_html( (string) $row['bronze'] ) . '</td>';
				$out .= '<td>' . esc_html( $points ) . '</td>';
			}
			$out .= '</tr>';
		}

		$out .= '</tbody></table></div>';
		return $out;
	}

	/**
	 * @param array<string, mixed>  $edition
	 * @param array<string, string> $atts
	 */
	private function render_timetable( array $edition, array $atts ): string {
		$data     = $this->public_data->timetable_data( $edition );
		$timezone = (string) $edition['timezone'];
		$updated  = ! empty( $data['last_updated'] ) ? Time::format_utc( (string) $data['last_updated'], $timezone, 'j M Y, g:i A', '—' ) : '—';
		$uid      = wp_unique_id( 'ssm-tt-' );

		// phpcs:ignore WordPress.Security.NonceVerification
		$q_search = isset( $_GET['ssm_q'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['ssm_q'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification
		$q_day = isset( $_GET['ssm_day'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['ssm_day'] ) ) : $atts['day'];
		// phpcs:ignore WordPress.Security.NonceVerification
		$q_today = isset( $_GET['ssm_today'] ) ? '1' === (string) wp_unslash( (string) $_GET['ssm_today'] ) : ( '1' === $atts['today'] );
		// phpcs:ignore WordPress.Security.NonceVerification
		$q_type = isset( $_GET['ssm_type'] ) ? absint( wp_unslash( (string) $_GET['ssm_type'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification
		$q_age = isset( $_GET['ssm_age'] ) ? absint( wp_unslash( (string) $_GET['ssm_age'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification
		$q_div = isset( $_GET['ssm_div'] ) ? absint( wp_unslash( (string) $_GET['ssm_div'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification
		$q_status = isset( $_GET['ssm_status'] ) ? sanitize_key( wp_unslash( (string) $_GET['ssm_status'] ) ) : '';

		$today_key = Time::format_utc( Time::now_utc(), $timezone, 'Y-m-d', '' );
		if ( $q_today ) {
			$q_day = $today_key;
		}

		$out  = '<section class="ssm-card" aria-labelledby="' . esc_attr( $uid . '-title' ) . '">';
		$out .= '<div class="ssm-head-row"><h2 id="' . esc_attr( $uid . '-title' ) . '" class="ssm-heading">Event Timetable</h2>' . $this->toolbar_buttons( '1' === $atts['live'], true ) . '</div>';
		$out .= '<p class="ssm-meta">Times shown in ' . esc_html( $timezone ) . '. Updated: ' . esc_html( $updated ) . '.</p>';
		$out .= '<div class="ssm-live-status visually-hidden" role="status" aria-live="polite"></div>';

		if ( empty( $data['rows'] ) ) {
			$out .= '<p class="ssm-empty-text">The timetable will appear here once published.</p></section>';
			return $out;
		}

		$filters = $data['filters'];
		$out    .= '<search><form method="get" class="ssm-filter-form" data-ssm-filter-form="timetable">';
		$out    .= '<div class="ssm-filter-field"><label for="' . esc_attr( $uid ) . '-q">Search</label><input type="search" id="' . esc_attr( $uid ) . '-q" name="ssm_q" value="' . esc_attr( $q_search ) . '" placeholder="Event or code" autocorrect="off" autocapitalize="none" spellcheck="false"></div>';
		if ( $filters['days'] ) {
			$out .= $this->filter_select( $uid . '-day', 'ssm_day', 'Day', $filters['days'], $q_day );
		}
		if ( $filters['event_types'] ) {
			$out .= $this->filter_select( $uid . '-type', 'ssm_type', 'Event type', $filters['event_types'], (string) ( $q_type ?: '' ) );
		}
		if ( $filters['age_groups'] ) {
			$out .= $this->filter_select( $uid . '-age', 'ssm_age', 'Age group', $filters['age_groups'], (string) ( $q_age ?: '' ) );
		}
		if ( $filters['divisions'] ) {
			$out .= $this->filter_select( $uid . '-div', 'ssm_div', 'Division', $filters['divisions'], (string) ( $q_div ?: '' ) );
		}
		if ( $filters['statuses'] ) {
			$out .= $this->filter_select( $uid . '-status', 'ssm_status', 'Status', $filters['statuses'], $q_status );
		}
		$out .= '<div class="ssm-filter-actions">';
		$out .= '<button type="submit" class="ssm-btn">Filter</button>';
		if ( '' !== $today_key && isset( $filters['days'][ $today_key ] ) ) {
			$out .= ' <button type="button" class="ssm-btn ssm-btn-secondary" data-ssm-today="' . esc_attr( $today_key ) . '">Today</button>';
		}
		$out .= ' <button type="button" class="ssm-btn ssm-btn-secondary" data-ssm-clear>Clear</button>';
		$out .= '</div></form></search>';

		$filtered = array();
		$needle   = mb_strtolower( $q_search );
		foreach ( $data['rows'] as $row ) {
			if ( '' !== $needle && false === mb_stripos( $row['event_name'] . ' ' . $row['event_code'] . ' ' . $row['round_name'], $needle ) ) {
				continue;
			}
			if ( '' !== $q_day && $row['day_key'] !== $q_day ) {
				continue;
			}
			if ( $q_type > 0 && $row['event_type_id'] !== $q_type ) {
				continue;
			}
			if ( $q_age > 0 && $row['age_group_id'] !== $q_age ) {
				continue;
			}
			if ( $q_div > 0 && $row['division_id'] !== $q_div ) {
				continue;
			}
			if ( '' !== $q_status && $row['status'] !== $q_status ) {
				continue;
			}
			$filtered[] = $row;
		}

		$cols       = array( 'Time', 'Event', 'Category', 'Venue', 'Status' );
		$style_vars = '';
		foreach ( $cols as $idx => $label ) {
			$style_vars .= '--ssm-col-' . ( $idx + 1 ) . ':' . wp_json_encode( $label ) . ';';
		}

		$out .= '<p class="ssm-empty-text ssm-no-matches"' . ( $filtered ? ' hidden' : '' ) . '>No timetable entries match your filters.</p>';
		$out .= '<div tabindex="0" role="region" aria-labelledby="' . esc_attr( $uid . '-cap' ) . '" class="ssm-table-wrap"' . ( $filtered ? '' : ' hidden' ) . '>';
		$out .= '<table class="ssm-table ssm-table-5" style="' . esc_attr( $style_vars ) . '">';
		$out .= '<caption id="' . esc_attr( $uid . '-cap' ) . '" class="visually-hidden">Sports Meet event schedule</caption>';
		$out .= '<thead><tr><th scope="col">Time</th><th scope="col">Event</th><th scope="col">Category</th><th scope="col">Venue</th><th scope="col">Status</th></tr></thead><tbody>';

		foreach ( $data['rows'] as $row ) {
			$visible = in_array( $row, $filtered, true );
			$cat     = implode( ' · ', array_filter( array( $row['event_type_name'], $row['age_group_name'], $row['division_name'] ) ) );
			$search  = mb_strtolower( $row['event_name'] . ' ' . $row['event_code'] . ' ' . $row['round_name'] );
			$out    .= sprintf(
				'<tr data-ssm-row data-search="%s" data-day="%s" data-type="%d" data-age="%d" data-div="%d" data-status="%s"%s>',
				esc_attr( $search ),
				esc_attr( $row['day_key'] ),
				$row['event_type_id'],
				$row['age_group_id'],
				$row['division_id'],
				esc_attr( $row['status'] ),
				$visible ? '' : ' hidden'
			);
			$out .= '<th scope="row">' . esc_html( $row['day_label'] ) . '<br><span class="ssm-sub">' . esc_html( $row['time_label'] ) . '</span></th>';
			$out .= '<td><strong>' . esc_html( $row['event_name'] ) . '</strong> <span class="ssm-code">' . esc_html( $row['event_code'] ) . '</span><br><span class="ssm-sub">' . esc_html( $row['round_name'] ) . '</span>';
			if ( '' !== $row['public_note'] ) {
				$out .= '<br><span class="ssm-note">' . esc_html( $row['public_note'] ) . '</span>';
			}
			$out .= '</td>';
			$out .= '<td>' . esc_html( '' !== $cat ? $cat : '—' ) . '</td>';
			$out .= '<td>' . esc_html( '' !== $row['venue_name'] ? $row['venue_name'] : '—' ) . '</td>';
			$out .= '<td><span class="ssm-badge ssm-badge-' . esc_attr( $row['status'] ) . '">' . esc_html( $row['status_label'] ) . '</span></td>';
			$out .= '</tr>';
		}

		$out .= '</tbody></table></div></section>';
		return $out;
	}

	/**
	 * @param array<string, mixed>  $edition
	 * @param array<string, string> $atts
	 */
	private function render_results( array $edition, array $atts ): string {
		$data     = $this->public_data->results_data( $edition );
		$timezone = (string) $edition['timezone'];
		$updated  = ! empty( $data['last_updated'] ) ? Time::format_utc( (string) $data['last_updated'], $timezone, 'j M Y, g:i A', '—' ) : '—';
		$uid      = wp_unique_id( 'ssm-res-' );
		$limit    = max( 0, (int) $atts['limit'] );

		// phpcs:ignore WordPress.Security.NonceVerification
		$q_search = isset( $_GET['ssm_rq'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['ssm_rq'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification
		$q_type = isset( $_GET['ssm_rtype'] ) ? absint( wp_unslash( (string) $_GET['ssm_rtype'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification
		$q_age = isset( $_GET['ssm_rage'] ) ? absint( wp_unslash( (string) $_GET['ssm_rage'] ) ) : 0;

		$out  = '<section class="ssm-card" aria-labelledby="' . esc_attr( $uid . '-title' ) . '">';
		$out .= '<div class="ssm-head-row"><h2 id="' . esc_attr( $uid . '-title' ) . '" class="ssm-heading">Official Results</h2>' . $this->toolbar_buttons( '1' === $atts['live'], true ) . '</div>';
		$out .= '<p class="ssm-meta">Approved results only. Updated: ' . esc_html( $updated ) . '.</p>';
		$out .= '<div class="ssm-live-status visually-hidden" role="status" aria-live="polite"></div>';

		if ( empty( $data['rounds'] ) ) {
			$out .= '<p class="ssm-empty-text">Results will appear here once published.</p></section>';
			return $out;
		}

		$rounds = $limit > 0 ? array_slice( $data['rounds'], 0, $limit ) : $data['rounds'];
		if ( 0 === $limit ) {
			$filters = $data['filters'];
			$out    .= '<search><form method="get" class="ssm-filter-form" data-ssm-filter-form="results">';
			$out    .= '<div class="ssm-filter-field"><label for="' . esc_attr( $uid ) . '-q">Search</label><input type="search" id="' . esc_attr( $uid ) . '-q" name="ssm_rq" value="' . esc_attr( $q_search ) . '" placeholder="Event or code" autocorrect="off" autocapitalize="none" spellcheck="false"></div>';
			if ( $filters['event_types'] ) {
				$out .= $this->filter_select( $uid . '-type', 'ssm_rtype', 'Event type', $filters['event_types'], (string) ( $q_type ?: '' ) );
			}
			if ( $filters['age_groups'] ) {
				$out .= $this->filter_select( $uid . '-age', 'ssm_rage', 'Age group', $filters['age_groups'], (string) ( $q_age ?: '' ) );
			}
			$out .= '<div class="ssm-filter-actions"><button type="submit" class="ssm-btn">Filter</button> <button type="button" class="ssm-btn ssm-btn-secondary" data-ssm-clear>Clear</button></div>';
			$out .= '</form></search>';
		}

		$needle        = mb_strtolower( $q_search );
		$visible_count = 0;
		$cards         = '';

		$cols       = array( 'Place', 'Competitor', 'House', 'Result', 'Points', 'Medal' );
		$style_vars = '';
		foreach ( $cols as $idx => $label ) {
			$style_vars .= '--ssm-col-' . ( $idx + 1 ) . ':' . wp_json_encode( $label ) . ';';
		}

		foreach ( $rounds as $round ) {
			$match = ( '' === $needle || false !== mb_stripos( $round['event_name'] . ' ' . $round['event_code'] . ' ' . $round['round_name'], $needle ) )
				&& ( 0 === $q_type || $round['event_type_id'] === $q_type )
				&& ( 0 === $q_age || $round['age_group_id'] === $q_age );
			if ( $match ) {
				++$visible_count;
			}

			$round_uid = $uid . '-r-' . $round['round_id'];
			$meta      = implode( ' · ', array_filter( array( $round['event_type_name'], $round['age_group_name'], $round['division_name'] ) ) );
			$search    = mb_strtolower( $round['event_name'] . ' ' . $round['event_code'] . ' ' . $round['round_name'] );

			$cards .= sprintf(
				'<article class="ssm-result-block" data-ssm-row data-search="%s" data-type="%d" data-age="%d"%s>',
				esc_attr( $search ),
				$round['event_type_id'],
				$round['age_group_id'],
				$match ? '' : ' hidden'
			);
			$cards .= '<h3 id="' . esc_attr( $round_uid ) . '" class="ssm-subheading">' . esc_html( $round['event_name'] . ' — ' . $round['round_name'] ) . ( $round['counts_for_scoring'] ? '' : ' <span class="ssm-sub">(No house points)</span>' ) . '</h3>';
			if ( '' !== $meta ) {
				$cards .= '<p class="ssm-meta">' . esc_html( $meta ) . '</p>';
			}
			$cards .= '<div tabindex="0" role="region" aria-labelledby="' . esc_attr( $round_uid ) . '" class="ssm-table-wrap">';
			$cards .= '<table class="ssm-table ssm-table-6" style="' . esc_attr( $style_vars ) . '">';
			$cards .= '<caption class="visually-hidden">' . esc_html( $round['event_name'] . ' ' . $round['round_name'] ) . '</caption>';
			$cards .= '<thead><tr><th scope="col">Place</th><th scope="col">Competitor</th><th scope="col">House</th><th scope="col">Result</th><th scope="col">Points</th><th scope="col">Medal</th></tr></thead><tbody>';

			foreach ( $round['entries'] as $entry ) {
				$place = null === $entry['position'] ? '—' : (string) $entry['position'] . ( $entry['tied'] ? ' (tied)' : '' );
				$comp  = (string) $entry['competitor'];
				if ( '' !== $entry['outcome_text'] ) {
					$comp .= ' (' . $entry['outcome_text'] . ')';
				}
				$house = '' !== $entry['house_name']
					? '<span class="ssm-house-cell"><span class="ssm-swatch" style="background:' . esc_attr( $entry['house_colour'] ) . '" aria-hidden="true"></span>' . esc_html( $entry['house_name'] ) . '</span>'
					: '—';
				$medal = '' !== $entry['medal'] ? '<span class="ssm-medal ssm-medal-' . esc_attr( $entry['medal'] ) . '">' . esc_html( ucfirst( $entry['medal'] ) ) . '</span>' : '—';

				$cards .= '<tr>';
				$cards .= '<th scope="row">' . esc_html( $place ) . '</th>';
				$cards .= '<td>' . esc_html( $comp ) . '</td>';
				$cards .= '<td>' . $house . '</td>';
				$cards .= '<td>' . esc_html( $entry['performance'] ) . '</td>';
				$cards .= '<td>' . esc_html( $entry['points'] ) . '</td>';
				$cards .= '<td>' . $medal . '</td>';
				$cards .= '</tr>';
			}

			$cards .= '</tbody></table></div></article>';
		}

		$out .= '<p class="ssm-empty-text ssm-no-matches"' . ( $visible_count > 0 ? ' hidden' : '' ) . '>No results match your filters.</p>';
		$out .= $cards . '</section>';
		return $out;
	}

	/**
	 * @param array<string, mixed>  $edition
	 * @param array<string, string> $atts
	 */
	private function render_announcements( array $edition, array $atts ): string {
		$items    = $this->public_data->announcements_data( $edition );
		$limit    = max( 0, (int) $atts['limit'] );
		$timezone = (string) $edition['timezone'];
		$uid      = wp_unique_id( 'ssm-ann-' );

		if ( $limit > 0 ) {
			$items = array_slice( $items, 0, $limit );
		}

		$out  = '<section class="ssm-card" aria-labelledby="' . esc_attr( $uid . '-title' ) . '">';
		$out .= '<div class="ssm-head-row"><h2 id="' . esc_attr( $uid . '-title' ) . '" class="ssm-heading">Announcements</h2>' . $this->toolbar_buttons( '1' === $atts['live'] ) . '</div>';
		$out .= '<div class="ssm-live-status visually-hidden" role="status" aria-live="polite"></div>';

		if ( empty( $items ) ) {
			$out .= '<p class="ssm-empty-text">No announcements at the moment.</p></section>';
			return $out;
		}

		$out .= '<ul class="ssm-notices">';
		foreach ( $items as $item ) {
			$prio = (string) $item['priority'];
			$when = Time::format_utc( (string) ( $item['publish_at'] ?: $item['created_at'] ), $timezone, 'j M Y, g:i A', '' );
			$out .= '<li class="ssm-notice ssm-notice-' . esc_attr( $prio ) . '">';
			$out .= '<div class="ssm-notice-head">';
			if ( 1 === (int) ( $item['is_pinned'] ?? 0 ) ) {
				$out .= '<span class="ssm-badge ssm-badge-prio-important">Pinned</span> ';
			}
			if ( 'normal' !== $prio ) {
				$out .= '<span class="ssm-badge ssm-badge-prio-' . esc_attr( $prio ) . '">' . esc_html( AnnouncementService::PRIORITIES[ $prio ] ?? ucfirst( $prio ) ) . '</span> ';
			}
			$out .= '<strong>' . esc_html( (string) $item['title'] ) . '</strong>';
			if ( '' !== $when ) {
				$out .= ' <span class="ssm-sub">' . esc_html( $when ) . '</span>';
			}
			$out .= '</div>';
			$out .= '<div class="ssm-notice-body">' . wp_kses_post( wpautop( esc_html( (string) $item['body'] ) ) ) . '</div>';
			if ( ! empty( $item['link_url'] ) ) {
				$out .= '<p class="ssm-notice-link"><a href="' . esc_url( (string) $item['link_url'] ) . '" target="_blank" rel="noopener noreferrer">More details</a></p>';
			}
			if ( ! empty( $item['attachment_id'] ) ) {
				$attachment_url = wp_get_attachment_url( (int) $item['attachment_id'] );
				if ( $attachment_url ) {
					$out .= '<p class="ssm-notice-link"><a href="' . esc_url( $attachment_url ) . '" target="_blank" rel="noopener noreferrer">Download attachment</a></p>';
				}
			}
			$out .= '</li>';
		}
		$out .= '</ul></section>';
		return $out;
	}

	private function render_home( array $edition, array $atts ): string {
		$school_name = (string) Settings::get( 'school_name', 'School Sports Meet' );
		$welcome = (string) Settings::get( 'welcome_message', '' );
		$logo_id = (int) Settings::get( 'school_logo_id', 0 );
		$hero_id = (int) Settings::get( 'hero_image_id', 0 );
		$hero_url = $hero_id > 0 ? wp_get_attachment_image_url( $hero_id, 'large' ) : '';

		$out = '<section class="ssm-card ssm-home">';
		if ( '' !== $hero_url ) {
			$out .= '<div class="ssm-home-hero" style="background-image:url(' . esc_url( $hero_url ) . ')"></div>';
		}
		$out .= '<header class="ssm-home-header">';
		if ( $logo_id > 0 ) {
			$out .= wp_get_attachment_image( $logo_id, 'medium', false, array( 'class' => 'ssm-home-logo', 'alt' => '' ) );
		}
		$out .= '<div><p class="ssm-meta">' . esc_html( $school_name ) . '</p><h2 class="ssm-heading">' . esc_html( (string) $edition['title'] ) . '</h2>';
		$out .= '<p class="ssm-motto">Wisdom is All Wealth</p>';
		if ( '' !== $welcome ) {
			$out .= '<p>' . esc_html( $welcome ) . '</p>';
		}
		$out .= '</div></header>';
		$out .= '<nav class="ssm-home-nav" aria-label="Sports Meet quick navigation">';
		$out .= '<a class="ssm-btn ssm-btn-secondary" href="#ssm-standings">Standings</a>';
		$out .= '<a class="ssm-btn ssm-btn-secondary" href="#ssm-timetable">Timetable</a>';
		$out .= '<a class="ssm-btn ssm-btn-secondary" href="#ssm-results">Results</a>';
		$out .= '<a class="ssm-btn ssm-btn-secondary" href="#ssm-announcements">Announcements</a>';
		$out .= '</nav>';
		$out .= '<div class="ssm-home-meta"><strong>Status:</strong> ' . esc_html( ( EditionService::STATUSES[ (string) $edition['status'] ] ?? (string) $edition['status'] ) );
		$start = (string) ( $edition['starts_at'] ?? '' );
		if ( '' !== $start ) {
			$out .= ' · <strong>Starts:</strong> ' . esc_html( Time::format_utc( $start, (string) $edition['timezone'], 'l, j F Y, g:i A', '' ) );
		}
		$out .= '</div>';
		$out .= '</section>';
		$out .= $this->render_countdown( $edition, array( 'title' => 'Countdown to the meet' ) );
		$out .= '<div id="ssm-standings">' . $this->render_standings( $edition, array( 'show_medals' => '1', 'live' => '1' ) ) . '</div>';
		$out .= '<div id="ssm-timetable">' . $this->render_timetable( $edition, array(
			'day' => '', 'today' => '0', 'live' => '1',
			'edition' => '',
		) ) . '</div>';
		$out .= '<div id="ssm-results">' . $this->render_results( $edition, array( 'limit' => '5', 'live' => '1', 'edition' => '' ) ) . '</div>';
		$out .= '<div id="ssm-announcements">' . $this->render_announcements( $edition, array( 'limit' => '5', 'live' => '1', 'edition' => '' ) ) . '</div>';
		return $out;
	}

	private function render_house( array $edition, array $atts ): string {
		$ref = trim( (string) $atts['house'] );
		$data = '' === $ref ? null : $this->public_data->house_data( $edition, $ref );
		if ( null === $data ) {
			return '<div class="ssm-card ssm-empty"><p>Select a valid house by name or short code.</p></div>';
		}
		$house = $data['house'];
		$out = '<section class="ssm-card ssm-house-profile">';
		$out .= '<header class="ssm-house-profile-header">';
		if ( ! empty( $house['emblem_id'] ) ) {
			$out .= wp_get_attachment_image( (int) $house['emblem_id'], 'medium', false, array( 'class' => 'ssm-house-emblem', 'alt' => '' ) );
		}
		$out .= '<div><h2 class="ssm-heading" style="border-left:8px solid ' . esc_attr( (string) $house['colour'] ) . ';padding-left:.75rem">' . esc_html( (string) $house['name'] ) . '</h2>';
		if ( '' !== (string) ( $house['motto'] ?? '' ) ) {
			$out .= '<p class="ssm-meta"><em>' . esc_html( (string) $house['motto'] ) . '</em></p>';
		}
		if ( '' !== (string) ( $house['description'] ?? '' ) ) {
			$out .= '<p>' . esc_html( (string) $house['description'] ) . '</p>';
		}
		$out .= '</div></header>';
		$captain = trim( (string) ( $house['captain_name'] ?? '' ) );
		$vice = trim( (string) ( $house['vice_captain_name'] ?? '' ) );
		if ( '' !== $captain || '' !== $vice ) {
			$out .= '<p><strong>Captain:</strong> ' . esc_html( '' !== $captain ? $captain : '—' ) .
				' · <strong>Vice-captain:</strong> ' . esc_html( '' !== $vice ? $vice : '—' ) . '</p>';
		}
		if ( null !== $data['points'] ) {
			$out .= '<div class="ssm-house-stats">';
			$out .= '<div><strong>' . esc_html( self::format_points( (int) $data['points']['points'] ) ) . '</strong><span>Points</span></div>';
			$out .= '<div><strong>' . esc_html( (string) $data['points']['rank'] ) . '</strong><span>Position</span></div>';
			$out .= '<div><strong>' . esc_html( (string) $data['points']['gold'] ) . '</strong><span>Gold</span></div>';
			$out .= '<div><strong>' . esc_html( (string) $data['points']['silver'] ) . '</strong><span>Silver</span></div>';
			$out .= '<div><strong>' . esc_html( (string) $data['points']['bronze'] ) . '</strong><span>Bronze</span></div>';
			$out .= '</div>';
		}
		$out .= '<h3 class="ssm-subheading">Event victories</h3>';
		if ( empty( $data['victories'] ) ) {
			$out .= '<p class="ssm-empty-text">No official victories published yet.</p>';
		} else {
			$out .= '<ul>';
			foreach ( $data['victories'] as $victory ) {
				$out .= '<li><strong>' . esc_html( $victory['event'] ) . '</strong> — ' . esc_html( $victory['round'] );
				if ( '' !== $victory['performance'] ) {
					$out .= ' (' . esc_html( $victory['performance'] ) . ')';
				}
				$out .= '</li>';
			}
			$out .= '</ul>';
		}
		$out .= '</section>';
		return $out;
	}

	private function render_archive( array $edition, array $atts ): string {
		$out = '<section class="ssm-card"><h2 class="ssm-heading">Sports Meet Archive</h2>';
		$items = $this->public_data->archive_data();
		if ( empty( $items ) ) {
			$out .= '<p class="ssm-empty-text">No public editions are available.</p></section>';
			return $out;
		}
		$out .= '<ul>';
		foreach ( $items as $item ) {
			$status = EditionService::STATUSES[ (string) $item['status'] ] ?? (string) $item['status'];
			$out .= '<li><strong>' . esc_html( (string) $item['title'] ) . '</strong> (' . esc_html( (string) $item['edition_year'] ) . ') — ' . esc_html( $status ) . '</li>';
		}
		$out .= '</ul>';
		$out .= '<h3 class="ssm-subheading">About the Sports Meet</h3><p>' . esc_html( (string) Settings::get( 'public_about', '' ) ) . '</p>';
		$out .= '<h3 class="ssm-subheading">Organizing Committee</h3><p>' . esc_html( (string) Settings::get( 'organizing_committee', '' ) ) . '</p>';
		$out .= '<h3 class="ssm-subheading">Contact</h3><p>' . esc_html( (string) Settings::get( 'public_contact', '' ) ) . '</p>';
		$out .= '</section>';
		return $out;
	}

	private function render_records( array $edition, array $atts ): string {
		$out = '<section class="ssm-card"><h2 class="ssm-heading">School Records</h2>';
		$records = $this->public_data->school_records_data();
		if ( empty( $records ) ) {
			$out .= '<p class="ssm-empty-text">No school records have been published.</p></section>';
			return $out;
		}
		$out .= '<div class="ssm-table-wrap"><table class="ssm-table" style="' . esc_attr( '--ssm-col-2:"Record";--ssm-col-3:"Holder";--ssm-col-4:"Year";' ) . '"><thead><tr><th>Event</th><th>Record</th><th>Holder</th><th>Year</th></tr></thead><tbody>';
		foreach ( $records as $record ) {
			$out .= '<tr><th scope="row">' . esc_html( $record['event'] ) . '</th><td>' . esc_html( $record['record'] ) . '</td><td>' . esc_html( $record['holder'] ) . '</td><td>' . esc_html( $record['year'] ) . '</td></tr>';
		}
		$out .= '</tbody></table></div></section>';
		return $out;
	}

	private function render_share( array $edition, array $atts ): string {
		$url = '' !== trim( (string) $atts['url'] ) ? (string) $atts['url'] : ( is_singular() ? get_permalink() : home_url( '/' ) );
		$url = esc_url( $url );
		$encoded = rawurlencode( html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ) );
		$title = rawurlencode( (string) $edition['title'] );
		$out = '<section class="ssm-card ssm-share">';
		$out .= '<h2 class="ssm-heading">Share this Sports Meet</h2>';
		$out .= '<div class="ssm-share-links">';
		$out .= '<a class="ssm-btn ssm-btn-secondary" href="https://www.facebook.com/sharer/sharer.php?u=' . $encoded . '" target="_blank" rel="noopener noreferrer">Facebook</a>';
		$out .= '<a class="ssm-btn ssm-btn-secondary" href="mailto:?subject=' . $title . '&body=' . $encoded . '">Email</a>';
		$out .= '<button type="button" class="ssm-btn ssm-btn-secondary" data-ssm-copy="' . esc_attr( html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ) ) . '">Copy link</button>';
		$out .= '</div>';
		$out .= '<div class="ssm-qr" data-ssm-qr="' . esc_attr( html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ) ) . '" role="img" aria-label="QR code for this Sports Meet page"></div>';
		$out .= '</section>';
		return $out;
	}

	private function toolbar_buttons( bool $live, bool $printable = false ): string {
		$out = '<div class="ssm-toolbar">';
		if ( $printable ) {
			$out .= '<button type="button" class="ssm-btn ssm-btn-secondary" data-ssm-print>Print</button>';
		}
		if ( $live ) {
			$out .= '<button type="button" class="ssm-btn ssm-btn-secondary" data-ssm-refresh>Refresh</button>';
		}
		$out .= '</div>';
		return $out;
	}

	/** @param array<string, string> $options */
	private function filter_select( string $id, string $name, string $label, array $options, string $selected ): string {
		$out  = '<div class="ssm-filter-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		$out .= '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		$out .= '<option value="">All</option>';
		foreach ( $options as $val => $text ) {
			$out .= '<option value="' . esc_attr( (string) $val ) . '"' . selected( $selected, (string) $val, false ) . '>' . esc_html( $text ) . '</option>';
		}
		$out .= '</select></div>';
		return $out;
	}

	private static function format_points( int $hundredths ): string {
		if ( 0 === $hundredths % 100 ) {
			return (string) intdiv( $hundredths, 100 );
		}
		return rtrim( number_format( $hundredths / 100, 2, '.', '' ), '0' );
	}
}
