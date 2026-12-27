<?php
/**
 * Front page / landing page template.
 *
 * Renders the public Sports Meet overview using guarded plugin shortcodes.
 * Static-page content containing Olympos shortcodes replaces the automatic
 * overview sections to avoid duplicate widgets.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

get_header();

$has_custom_shortcodes = false;
$has_photo_gallery    = false;
$front_content         = '';

if ( is_page() && have_posts() ) {
	the_post();
	if ( did_action( 'elementor/loaded' ) && 'builder' === get_post_meta( get_the_ID(), '_elementor_edit_mode', true ) ) {
		the_content();
		get_footer();
		return;
	}
	$raw_content           = (string) get_the_content();
	$has_custom_shortcodes = olympos_theme_content_has_ssm_shortcode( $raw_content );
	$has_photo_gallery     = has_block( 'core/gallery', get_post() ) || has_shortcode( $raw_content, 'gallery' );
	if ( '' !== trim( $raw_content ) ) {
		$front_content = (string) apply_filters( 'the_content', $raw_content );
	}
}

$hero_image_id    = get_post_thumbnail_id();
$description       = get_bloginfo( 'description', 'display' );
$standings_url     = olympos_theme_section_url( 'standings', 'standings' );
$timetable_url     = olympos_theme_section_url( 'timetable', 'timetable' );
$results_url       = olympos_theme_section_url( 'results', 'results' );
$announcements_url = olympos_theme_section_url( 'announcements', 'announcements' );
?>

<section class="ol-hero" aria-labelledby="ol-home-title">
	<div class="ol-hero-media">
		<?php if ( $hero_image_id ) : ?>
			<?php
			echo wp_get_attachment_image(
				$hero_image_id,
				'full',
				false,
				array(
					'class'         => 'ol-hero-image',
					'fetchpriority' => 'high',
				)
			); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by wp_get_attachment_image().
			?>
		<?php else : ?>
			<div class="ol-hero-placeholder" aria-hidden="true">
				<svg viewBox="0 0 1600 900" preserveAspectRatio="xMidYMid slice" focusable="false">
					<defs>
						<linearGradient id="ol-hero-fallback" x1="0" y1="0" x2="1" y2="1">
							<stop offset="0" stop-color="#24302b" />
							<stop offset=".52" stop-color="#111815" />
							<stop offset="1" stop-color="#050706" />
						</linearGradient>
						<radialGradient id="ol-hero-glow">
							<stop offset="0" stop-color="#c9ff32" stop-opacity=".5" />
							<stop offset="1" stop-color="#c9ff32" stop-opacity="0" />
						</radialGradient>
					</defs>
					<rect width="1600" height="900" fill="url(#ol-hero-fallback)" />
					<ellipse cx="1120" cy="360" rx="570" ry="480" fill="url(#ol-hero-glow)" />
					<g fill="none" stroke="#d9ff72" stroke-opacity=".55">
						<path stroke-width="3" d="M820 900c72-310 184-548 340-716M1010 900c72-310 184-548 340-716M1200 900c72-310 184-548 340-716M1390 900c72-310 184-548 340-716" />
						<path stroke-width="2" stroke-opacity=".25" d="M655 900c72-310 184-548 340-716" />
					</g>
					<path fill="#c9ff32" fill-opacity=".18" d="M0 900h1600v-90c-280-80-470-115-680-87C608 756 337 887 0 760z" />
				</svg>
			</div>
		<?php endif; ?>
	</div>
	<?php if ( ! $hero_image_id ) : ?>
		<span class="ol-hero-placeholder-label">School photo placeholder</span>
	<?php endif; ?>
	<div class="ol-hero-scrim" aria-hidden="true"></div>
	<div class="ol-container ol-hero-content">
		<p class="ol-hero-eyebrow">C.W.W. Kannangara Central College · Mathugama</p>
		<h1 id="ol-home-title" class="ol-hero-title">OLYMPOS</h1>
		<p class="ol-hero-subtitle">Inter-House Sports Meet</p>
		<p class="ol-hero-lead">
			<?php
			echo esc_html(
				$description
					? $description
					: 'Follow the meet: official announcements, house standings, the event timetable, and approved results.'
			);
			?>
		</p>
		<div class="ol-hero-actions">
			<a class="ol-btn ol-btn--primary" href="<?php echo esc_url( $standings_url ); ?>">Explore the meet <span aria-hidden="true">↗</span></a>
			<a class="ol-btn ol-btn--outline" href="<?php echo esc_url( $timetable_url ); ?>">Event timetable</a>
		</div>
	</div>
</section>

<section class="ol-countdown-band" aria-label="Sports Meet countdown">
	<div class="ol-container ol-shortcode-shell ol-countdown-shell">
		<?php
		echo olympos_theme_render_shortcode(
			'ssm_countdown',
			array(),
			'The countdown will appear here when the Olympos plugin is active.'
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by shortcode / helper.
		?>
	</div>
</section>

<nav class="ol-quick-links" aria-label="Explore meet information">
	<div class="ol-container ol-quick-links-grid">
		<a class="ol-quick-link" href="<?php echo esc_url( $standings_url ); ?>">
			<span class="ol-quick-link-label">House race</span>
			<strong>Standings</strong>
			<span class="ol-quick-link-arrow" aria-hidden="true">↗</span>
		</a>
		<a class="ol-quick-link" href="<?php echo esc_url( $timetable_url ); ?>">
			<span class="ol-quick-link-label">What’s next</span>
			<strong>Timetable</strong>
			<span class="ol-quick-link-arrow" aria-hidden="true">↗</span>
		</a>
		<a class="ol-quick-link" href="<?php echo esc_url( $results_url ); ?>">
			<span class="ol-quick-link-label">Official marks</span>
			<strong>Results</strong>
			<span class="ol-quick-link-arrow" aria-hidden="true">↗</span>
		</a>
		<a class="ol-quick-link" href="<?php echo esc_url( $announcements_url ); ?>">
			<span class="ol-quick-link-label">From the meet desk</span>
			<strong>Announcements</strong>
			<span class="ol-quick-link-arrow" aria-hidden="true">↗</span>
		</a>
	</div>
</nav>

<?php if ( '' !== $front_content ) : ?>
	<section class="ol-section">
		<div class="ol-container ol-prose ol-front-content">
			<?php echo $front_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output of the_content filter. ?>
		</div>
	</section>
<?php endif; ?>

<?php if ( ! $has_custom_shortcodes ) : ?>
	<?php if ( ! $has_photo_gallery ) : ?>
		<section class="ol-section ol-section--gallery" aria-labelledby="ol-gallery-title">
			<div class="ol-container">
				<div class="ol-section-heading">
					<p class="ol-section-kicker">From the grounds</p>
					<h2 id="ol-gallery-title" class="ol-section-title">Moments from the meet.</h2>
					<p class="ol-section-intro">Photo placeholders for now. Add a school photo gallery to the front page to replace them.</p>
				</div>
				<div class="ol-photo-grid">
					<article class="ol-photo-card ol-photo-card--track">
						<div class="ol-photo-art" aria-hidden="true">
							<svg viewBox="0 0 600 760" focusable="false">
								<path d="M-40 760C45 430 183 185 380-20M60 790C145 460 283 215 480 10M160 820C245 490 383 245 580 40" />
								<circle cx="410" cy="224" r="44" />
								<path d="m394 275-55 113 95 60 69-86m-164 39-94 112m170-66 52 120m-123-255 97-46 61 49" />
							</svg>
						</div>
						<div class="ol-photo-caption"><span>Photo placeholder</span><h3>Track &amp; field</h3></div>
					</article>
					<article class="ol-photo-card ol-photo-card--relay">
						<div class="ol-photo-art" aria-hidden="true">
							<svg viewBox="0 0 600 760" focusable="false">
								<path d="M-30 760C50 450 190 190 405-20M70 790C150 480 290 220 505 10M170 820C250 510 390 250 605 40" />
								<path d="M110 500h285" />
								<circle cx="222" cy="375" r="39" />
								<path d="m210 420-58 117 80 54 81-104m-161 47-87 99m169-85 28 132m-92-263 105-36 64 64" />
							</svg>
						</div>
						<div class="ol-photo-caption"><span>Photo placeholder</span><h3>House relays</h3></div>
					</article>
					<article class="ol-photo-card ol-photo-card--field">
						<div class="ol-photo-art" aria-hidden="true">
							<svg viewBox="0 0 600 760" focusable="false">
								<path d="M-30 760C50 450 190 190 405-20M70 790C150 480 290 220 505 10M170 820C250 510 390 250 605 40" />
								<circle cx="344" cy="210" r="42" />
								<path d="m328 258-75 109 55 87 106-47m-161-40-104 81m205-64 87 99m-154-225 109 1 53 80" />
							</svg>
						</div>
						<div class="ol-photo-caption"><span>Photo placeholder</span><h3>Field events</h3></div>
					</article>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<section id="announcements" class="ol-section ol-section--paper" aria-label="Official announcements">
		<div class="ol-container ol-shortcode-shell">
			<p class="ol-section-kicker">Meet desk</p>
			<?php
			echo olympos_theme_render_shortcode(
				'ssm_announcements',
				array( 'limit' => 3 ),
				'Official announcements will appear here once the Olympos plugin is active.'
			); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
			<a class="ol-section-link" href="<?php echo esc_url( $announcements_url ); ?>">All announcements <span aria-hidden="true">→</span></a>
		</div>
	</section>

	<section id="standings" class="ol-section ol-section--alt" aria-label="House standings">
		<div class="ol-container ol-shortcode-shell">
			<p class="ol-section-kicker">The house race</p>
			<?php
			echo olympos_theme_render_shortcode(
				'ssm_standings',
				array( 'show_medals' => 1 ),
				'House standings will appear here once the Olympos plugin is active.'
			); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
			<a class="ol-section-link" href="<?php echo esc_url( $standings_url ); ?>">Full standings <span aria-hidden="true">→</span></a>
		</div>
	</section>

	<section id="timetable" class="ol-section" aria-label="Event timetable">
		<div class="ol-container ol-shortcode-shell">
			<p class="ol-section-kicker">On the schedule</p>
			<?php
			echo olympos_theme_render_shortcode(
				'ssm_timetable',
				array(),
				'The event timetable will appear here once the Olympos plugin is active.'
			); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
			<a class="ol-section-link" href="<?php echo esc_url( $timetable_url ); ?>">Search the full timetable <span aria-hidden="true">→</span></a>
		</div>
	</section>

	<section id="results" class="ol-section ol-section--alt" aria-label="Latest approved results">
		<div class="ol-container ol-shortcode-shell">
			<p class="ol-section-kicker">Official results</p>
			<?php
			echo olympos_theme_render_shortcode(
				'ssm_results',
				array( 'limit' => 3 ),
				'Approved results will appear here once the Olympos plugin is active.'
			); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
			<a class="ol-section-link" href="<?php echo esc_url( $results_url ); ?>">All approved results <span aria-hidden="true">→</span></a>
		</div>
	</section>

	<section class="ol-section ol-section--disciplines" aria-labelledby="ol-disciplines-title">
		<div class="ol-container">
			<div class="ol-section-heading">
				<p class="ol-section-kicker">Every event matters</p>
				<h2 id="ol-disciplines-title" class="ol-section-title">The meet is more than a finish line.</h2>
				<p class="ol-section-intro">Follow the published schedule and official results across the meet’s disciplines.</p>
			</div>

			<div class="ol-discipline-grid">
				<article class="ol-discipline-card">
					<span class="ol-discipline-number" aria-hidden="true">01</span>
					<h3>Track</h3>
					<p>Sprints, distance events, and track finals.</p>
				</article>
				<article class="ol-discipline-card">
					<span class="ol-discipline-number" aria-hidden="true">02</span>
					<h3>Field</h3>
					<p>Jumps and throws, with official marks.</p>
				</article>
				<article class="ol-discipline-card">
					<span class="ol-discipline-number" aria-hidden="true">03</span>
					<h3>Relays</h3>
					<p>House teams competing together.</p>
				</article>
				<article class="ol-discipline-card">
					<span class="ol-discipline-number" aria-hidden="true">04</span>
					<h3>Swimming</h3>
					<p>Aquatic events and relay competitions.</p>
				</article>
				<article class="ol-discipline-card">
					<span class="ol-discipline-number" aria-hidden="true">05</span>
					<h3>Indoor &amp; Team</h3>
					<p>Place-based contests and team games.</p>
				</article>
			</div>

			<a class="ol-btn ol-btn--dark" href="<?php echo esc_url( $timetable_url ); ?>">Explore the timetable</a>
		</div>
	</section>
<?php endif; ?>

<?php
get_footer();
