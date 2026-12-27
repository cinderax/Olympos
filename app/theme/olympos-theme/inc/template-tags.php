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
 * Check whether the current post content already contains any Olympos plugin shortcode.
 */
function olympos_theme_content_has_ssm_shortcode( string $content ): bool {
	return str_contains( $content, '[ssm_' );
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
