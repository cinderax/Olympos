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
	$items = array(
		array( 'label' => 'Home', 'url' => home_url( '/' ) ),
		array( 'label' => 'Standings', 'url' => home_url( '/standings/' ) ),
		array( 'label' => 'Timetable', 'url' => home_url( '/timetable/' ) ),
		array( 'label' => 'Results', 'url' => home_url( '/results/' ) ),
		array( 'label' => 'Announcements', 'url' => home_url( '/announcements/' ) ),
	);

	echo '<ul class="ol-nav-list">';
	foreach ( $items as $item ) {
		printf(
			'<li><a href="%s">%s</a></li>',
			esc_url( $item['url'] ),
			esc_html( $item['label'] )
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
