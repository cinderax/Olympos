<?php
/**
 * Stadion Theme bootstrap.
 *
 * Keeps presentation completely decoupled from the Olympos plugin:
 * no database queries, no scoring logic, and defensive shortcode rendering.
 *
 * @package Stadion
 */

defined( 'ABSPATH' ) || exit;

define( 'STADION_VERSION', '1.0.0' );

require_once get_template_directory() . '/inc/template-tags.php';
require_once get_template_directory() . '/inc/warriors.php';

/**
 * Configure theme supports and navigation menus.
 */
function stadion_setup(): void {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'align-wide' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'wp-block-styles' );
	add_theme_support( 'editor-styles' );
	add_theme_support(
		'html5',
		array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' )
	);
	add_theme_support(
		'custom-logo',
		array(
			'height'      => 72,
			'width'       => 72,
			'flex-height' => true,
			'flex-width'  => true,
		)
	);

	register_nav_menus(
		array(
			'primary' => 'Primary Navigation',
			'footer'  => 'Footer Navigation',
		)
	);

	add_editor_style(
		array(
			'assets/fonts/fonts.css',
			'assets/css/theme.css',
		)
	);
}
add_action( 'after_setup_theme', 'stadion_setup' );

/**
 * Add a defensive shortcode for plugin components used in Elementor content.
 */
function stadion_register_component_shortcode(): void {
	add_shortcode( 'olympos_component', 'stadion_component_shortcode' );
}
add_action( 'init', 'stadion_register_component_shortcode' );

/**
 * Enqueue self-hosted fonts, stylesheet, and lightweight navigation script.
 */
function stadion_enqueue_assets(): void {
	$theme_uri = get_template_directory_uri();

	wp_enqueue_style(
		'stadion-fonts',
		$theme_uri . '/assets/fonts/fonts.css',
		array(),
		STADION_VERSION
	);

	wp_enqueue_style(
		'stadion-main',
		$theme_uri . '/assets/css/theme.css',
		array( 'stadion-fonts' ),
		STADION_VERSION
	);

	wp_enqueue_script(
		'stadion-nav',
		$theme_uri . '/assets/js/theme.js',
		array(),
		STADION_VERSION,
		true
	);
}
add_action( 'wp_enqueue_scripts', 'stadion_enqueue_assets' );

/**
 * Remove unnecessary emoji scripts for leaner page loads on shared hosting.
 */
function stadion_cleanup_head(): void {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
}
add_action( 'init', 'stadion_cleanup_head' );

/** The current meet's name from the plugin, or the site title. */
function stadion_meet_title(): string {
	return (string) apply_filters( 'olympos_meet_title', get_bloginfo( 'name' ) );
}
