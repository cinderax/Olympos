<?php
namespace SchoolSportsMeet\PublicPages;

defined( 'ABSPATH' ) || exit;

/** A bare countdown page at /?ssm_countdown=1, for an iframe on the main school site. */
final class CountdownEmbed {

	public function register(): void {
		add_action( 'template_redirect', array( $this, 'show' ) );
	}

	public function show(): void {
		if ( ! isset( $_GET['ssm_countdown'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		add_filter( 'show_admin_bar', '__return_false' );
		$countdown = do_shortcode( '[ssm_countdown]' );
		echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Sports meet countdown</title>';
		wp_print_styles();
		echo '</head><body style="margin:0">' . $countdown; // phpcs:ignore WordPress.Security.EscapeOutput
		wp_print_footer_scripts();
		echo '</body></html>';
		exit;
	}
}
