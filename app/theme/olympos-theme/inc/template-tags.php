<?php
/**
 * Reusable template helpers for Olympos Theme.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Safely render a plugin shortcode if registered, otherwise return fallback HTML.
 * Ensures the website never breaks when the Olympos plugin is deactivated or unavailable.
 *
 * @param string               $tag      Shortcode tag without brackets (e.g. 'ssm_standings').
 * @param array<string,scalar> $atts     Optional shortcode attributes.
 * @param string               $fallback Plain-text fallback message when shortcode is missing.
 */
function olympos_theme_render_shortcode( string $tag, array $atts = array(), string $fallback = '' ): string {
	if ( ! shortcode_exists( $tag ) ) {
		if ( '' === $fallback ) {
			return '';
		}
		return '<p class="ol-notice">' . esc_html( $fallback ) . '</p>';
	}

	$pairs = array();
	foreach ( $atts as $key => $value ) {
		$pairs[] = sanitize_key( (string) $key ) . '="' . esc_attr( (string) $value ) . '"';
	}

	$shortcode = '[' . $tag . ( $pairs ? ' ' . implode( ' ', $pairs ) : '' ) . ']';

	try {
		return do_shortcode( $shortcode );
	} catch ( Throwable $e ) {
		if ( '' === $fallback ) {
			return '';
		}
		return '<p class="ol-notice">' . esc_html( $fallback ) . '</p>';
	}
}

/**
 * Render an allow-listed Olympos shortcode from a page builder.
 *
 * @param array<string, string> $atts Shortcode attributes.
 */
function olympos_theme_component_shortcode( array $atts = array() ): string {
	$atts = shortcode_atts( array( 'name' => '' ), $atts, 'olympos_component' );
	$components = array(
		'ssm_countdown'      => 'The countdown is currently unavailable.',
		'ssm_standings'      => 'House standings are currently unavailable.',
		'ssm_timetable'      => 'The event timetable is currently unavailable.',
		'ssm_results'        => 'Approved results are currently unavailable.',
		'ssm_announcements'  => 'Official announcements are currently unavailable.',
	);
	$tag = sanitize_key( (string) $atts['name'] );
	if ( ! isset( $components[ $tag ] ) ) {
		return '<p class="ol-notice">' . esc_html( 'Choose a supported Olympos component.' ) . '</p>';
	}

	$shortcode_atts = array();
	if ( 'ssm_standings' === $tag ) {
		$shortcode_atts['show_medals'] = 1;
	} elseif ( in_array( $tag, array( 'ssm_results', 'ssm_announcements' ), true ) ) {
		$shortcode_atts['limit'] = 3;
	}

	return '<div class="ol-shortcode-shell">' . olympos_theme_render_shortcode( $tag, $shortcode_atts, $components[ $tag ] ) . '</div>';
}

/**
 * Check whether the current post content already contains any Olympos plugin shortcode.
 */
function olympos_theme_content_has_ssm_shortcode( string $content ): bool {
	return str_contains( $content, '[ssm_' ) || has_shortcode( $content, 'olympos_component' );
}

/**
 * Default navigation menu when no WordPress menu is assigned to 'primary'.
 */
function olympos_theme_fallback_nav(): void {
	$pages = array(
		'standings'     => 'Standings',
		'timetable'     => 'Timetable',
		'results'       => 'Results',
		'announcements' => 'News',
	);
	$items = array(
		array( 'Home', home_url( '/' ), is_front_page() ),
	);
	foreach ( $pages as $slug => $label ) {
		$items[] = array( $label, home_url( '/' . $slug . '/' ), is_page( $slug ) );
	}

	echo '<ul class="ol-nav-list">';
	foreach ( $items as list( $label, $url, $current ) ) {
		printf(
			'<li class="%s"><a href="%s"%s>%s</a></li>',
			$current ? 'current-menu-item' : '',
			esc_url( $url ),
			$current ? ' aria-current="page"' : '',
			esc_html( $label )
		);
	}
	echo '</ul>';
}

/**
 * Build a URL pointing to a page slug if published, or a home anchor fallback.
 */
function olympos_theme_section_url( string $slug, string $anchor ): string {
	$page = get_page_by_path( $slug );
	if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
		return (string) get_permalink( $page );
	}
	return home_url( '/#' . ltrim( $anchor, '#' ) );
}

/**
 * Banner heading, text and guardian warrior for the current inner page.
 *
 * @param string $title Page title.
 * @return array{title: string, kicker: string, text: string, warrior: string}
 */
function olympos_theme_banner_args( string $title ): array {
	$known = array(
		'standings'     => array( 'Official meet tally', 'Points, medals, and rankings across the college houses.', 'nandimitra' ),
		'timetable'     => array( 'Schedule · Asia/Colombo', 'Every track, field, relay, swimming, and team event.', 'bharana' ),
		'results'       => array( 'Approved marks and places', 'Verified house points and podium finishes.', 'phussadeva' ),
		'announcements' => array( 'Meet desk notices', 'Official notices, deadlines, and practice times.', 'theraputtabhaya' ),
	);
	foreach ( $known as $slug => list( $kicker, $text, $warrior ) ) {
		if ( is_page( $slug ) ) {
			return compact( 'title', 'kicker', 'text', 'warrior' );
		}
	}

	// Other pages take turns, and keep the same guardian between visits.
	$ids = array_keys( olympos_theme_warriors() );
	return array(
		'title'   => $title,
		'kicker'  => 'OLYMPOS',
		'text'    => '',
		'warrior' => $ids[ (int) get_the_ID() % count( $ids ) ],
	);
}

/**
 * The widget a public meet page shows when nothing has been written in it.
 *
 * The menu links to these slugs, so an empty page must still show its data.
 *
 * @return array{}|array{0: string, 1: array<string,int>, 2: string} Tag, attributes, fallback.
 */
function olympos_theme_default_widget(): array {
	$widgets = array(
		'standings'     => array( 'ssm_standings', array( 'show_medals' => 1 ), 'House standings will appear here once the Olympos plugin is active.' ),
		'timetable'     => array( 'ssm_timetable', array(), 'The event timetable will appear here once the Olympos plugin is active.' ),
		'results'       => array( 'ssm_results', array(), 'Approved results will appear here once the Olympos plugin is active.' ),
		'announcements' => array( 'ssm_announcements', array( 'limit' => 0 ), 'Official announcements will appear here once the Olympos plugin is active.' ),
	);
	foreach ( $widgets as $slug => $widget ) {
		if ( is_page( $slug ) ) {
			return $widget;
		}
	}
	return array();
}

/**
 * Whether the current page's editor content shows nothing at all.
 */
function olympos_theme_is_blank_page(): bool {
	// Elementor keeps its layout outside the editor content.
	if ( 'builder' === get_post_meta( (int) get_the_ID(), '_elementor_edit_mode', true ) && did_action( 'elementor/loaded' ) ) {
		return false;
	}
	// Ignore block markers and the empty paragraph the editor leaves behind.
	$content = preg_replace( '/<!--.*?-->|<p[^>]*>(\s|&nbsp;)*<\/p>/s', '', (string) get_the_content() );
	return '' === trim( (string) $content );
}
