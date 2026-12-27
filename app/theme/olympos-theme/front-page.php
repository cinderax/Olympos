<?php
/**
 * Front page / landing page template.
 *
 * Renders the Olympos hero and live Sports Meet overview using guarded
 * plugin shortcodes so the site stays healthy even if the plugin is inactive.
 * If a static front page already contains [ssm_*] shortcodes in its editor
 * content, only that content is rendered below the hero to avoid duplicates.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

get_header();

$has_custom_shortcodes = false;
$front_content         = '';

if ( is_page() && have_posts() ) {
	the_post();
	$raw_content           = (string) get_the_content();
	$has_custom_shortcodes = olympos_theme_content_has_ssm_shortcode( $raw_content );
	if ( '' !== trim( $raw_content ) ) {
		$front_content = (string) apply_filters( 'the_content', $raw_content );
	}
}

$standings_url     = olympos_theme_section_url( 'standings', 'standings' );
$timetable_url     = olympos_theme_section_url( 'timetable', 'timetable' );
$results_url       = olympos_theme_section_url( 'results', 'results' );
$announcements_url = olympos_theme_section_url( 'announcements', 'announcements' );
?>

<section class="ol-hero">
	<div class="ol-container ol-hero-grid">
		<div>
			<p class="ol-hero-eyebrow">Annual Inter-House Sports Meet</p>
			<h1 class="ol-hero-title"><?php bloginfo( 'name' ); ?></h1>
			<?php
			$description = get_bloginfo( 'description', 'display' );
			if ( $description ) :
				?>
				<p class="ol-hero-lead"><?php echo esc_html( $description ); ?></p>
			<?php else : ?>
				<p class="ol-hero-lead">Follow live house standings, event timetables, approved results, and official announcements.</p>
			<?php endif; ?>

			<div class="ol-hero-actions">
				<a class="ol-btn ol-btn--primary" href="<?php echo esc_url( $standings_url ); ?>">View Standings</a>
				<a class="ol-btn ol-btn--outline" href="<?php echo esc_url( $timetable_url ); ?>">Event Timetable</a>
			</div>
		</div>

		<div class="ol-hero-widget">
			<?php
			echo olympos_theme_render_shortcode(
				'ssm_countdown',
				array(),
				'Countdown will appear here when the Olympos plugin is active.'
			); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by shortcode / helper.
			?>
		</div>
	</div>
</section>

<?php if ( '' !== $front_content ) : ?>
	<section class="ol-section">
		<div class="ol-container ol-prose">
			<?php echo $front_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output of the_content filter. ?>
		</div>
	</section>
<?php endif; ?>

<?php if ( ! $has_custom_shortcodes ) : ?>
	<section id="announcements" class="ol-section">
		<div class="ol-container">
			<div class="ol-section-header">
				<h2 class="ol-section-title">Announcements</h2>
				<a class="ol-section-link" href="<?php echo esc_url( $announcements_url ); ?>">All announcements</a>
			</div>
			<div class="ol-card">
				<?php
				echo olympos_theme_render_shortcode(
					'ssm_announcements',
					array( 'limit' => 5 ),
					'Official announcements will appear here once the Olympos plugin is active.'
				); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
		</div>
	</section>

	<section id="standings" class="ol-section ol-section--alt">
		<div class="ol-container">
			<div class="ol-section-header">
				<h2 class="ol-section-title">House Standings</h2>
				<a class="ol-section-link" href="<?php echo esc_url( $standings_url ); ?>">Full standings</a>
			</div>
			<div class="ol-card">
				<?php
				echo olympos_theme_render_shortcode(
					'ssm_standings',
					array(),
					'House standings will appear here once the Olympos plugin is active.'
				); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
		</div>
	</section>

	<section id="timetable" class="ol-section">
		<div class="ol-container">
			<div class="ol-section-header">
				<h2 class="ol-section-title">Event Timetable</h2>
				<a class="ol-section-link" href="<?php echo esc_url( $timetable_url ); ?>">Full timetable</a>
			</div>
			<div class="ol-card">
				<?php
				echo olympos_theme_render_shortcode(
					'ssm_timetable',
					array( 'today' => 1 ),
					'The event timetable will appear here once the Olympos plugin is active.'
				); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
		</div>
	</section>

	<section id="results" class="ol-section ol-section--alt">
		<div class="ol-container">
			<div class="ol-section-header">
				<h2 class="ol-section-title">Latest Approved Results</h2>
				<a class="ol-section-link" href="<?php echo esc_url( $results_url ); ?>">All results</a>
			</div>
			<div class="ol-card">
				<?php
				echo olympos_theme_render_shortcode(
					'ssm_results',
					array( 'limit' => 6 ),
					'Approved results will appear here once the Olympos plugin is active.'
				); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
		</div>
	</section>
<?php endif; ?>

<?php
get_footer();
