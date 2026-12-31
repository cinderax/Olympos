<?php
namespace SchoolSportsMeet\Services;

defined( 'ABSPATH' ) || exit;

/** Creates the public pages with their shortcodes. Never changes a page that already exists. */
final class PageSetupService {

	/** slug => title, shortcodes. The theme's menu links use these slugs. */
	private const PAGES = array(
		'home'          => array( 'Home', array( 'ssm_countdown', 'ssm_announcements limit="2"', 'ssm_standings show_medals="1"', 'ssm_timetable', 'ssm_results limit="1"' ) ),
		'standings'     => array( 'Standings', array( 'ssm_standings show_medals="1"' ) ),
		'timetable'     => array( 'Timetable', array( 'ssm_timetable' ) ),
		'results'       => array( 'Results', array( 'ssm_results' ) ),
		'announcements' => array( 'Announcements', array( 'ssm_announcements' ) ),
		'warriors'      => array( 'Warriors', array() ),
		'staff-login'   => array( 'Staff login', array( 'ssm_login' ) ),
		'share'         => array( 'Share', array( 'ssm_share' ) ),
	);

	/** @return int How many pages were created. */
	public function create(): int {
		$created = 0;
		foreach ( self::PAGES as $slug => list( $title, $codes ) ) {
			if ( null !== get_page_by_path( $slug ) ) {
				continue;
			}
			$blocks = array_map( fn( $code ) => "<!-- wp:shortcode -->\n[{$code}]\n<!-- /wp:shortcode -->", $codes );
			$id     = wp_insert_post(
				array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => $slug, 'post_content' => implode( "\n\n", $blocks ) )
			);
			if ( $id && ! is_wp_error( $id ) ) {
				++$created;
			}
		}
		// Use Home as the front page only if the site has not chosen one.
		$home = get_page_by_path( 'home' );
		if ( $home && ( 'page' !== get_option( 'show_on_front' ) || ! get_option( 'page_on_front' ) ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $home->ID );
		}
		return $created;
	}
}
