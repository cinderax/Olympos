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

$standings_url     = olympos_theme_section_url( 'standings', 'standings' );
$timetable_url     = olympos_theme_section_url( 'timetable', 'timetable' );
$results_url       = olympos_theme_section_url( 'results', 'results' );
$announcements_url = olympos_theme_section_url( 'announcements', 'announcements' );
$warriors_url      = olympos_theme_section_url( 'warriors', 'warriors' );

get_template_part( 'template-parts/hero' );

// Everything echoed with a phpcs:ignore below is escaped by the helper that builds it.
?>

<section class="ol-countdown-band" aria-label="Sports Meet countdown">
	<div class="ol-flank ol-flank--left"><?php echo olympos_theme_warrior_art( 'suranimala', 'side-left', 1.62 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<div class="ol-flank ol-flank--right"><?php echo olympos_theme_warrior_art( 'bharana', 'side-right', 1.62 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<div class="ol-countdown-shell">
		<?php echo olympos_theme_render_shortcode( 'ssm_countdown', array(), 'The countdown will appear here when the Olympos plugin is active.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</section>

<nav class="ol-container ol-tiles" aria-label="Explore meet information">
	<?php
	$tiles = array(
		array( 'Standings', 'Which house is in front', $standings_url, 'nandimitra' ),
		array( 'Timetable', 'What happens next, and where', $timetable_url, 'bharana' ),
		array( 'Results', 'Approved places and marks', $results_url, 'phussadeva' ),
		array( 'News', 'Updates from the meet desk', $announcements_url, 'theraputtabhaya' ),
	);
	foreach ( $tiles as list( $title, $text, $url, $warrior ) ) :
		?>
		<a class="ol-tile" href="<?php echo esc_url( $url ); ?>">
			<?php echo olympos_theme_warrior_art( $warrior, 'tile' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<strong><?php echo esc_html( $title ); ?></strong>
			<span><?php echo esc_html( $text ); ?></span>
		</a>
	<?php endforeach; ?>
</nav>

<?php get_template_part( 'template-parts/warriors' ); ?>

<?php if ( '' !== $front_content ) : ?>
	<section class="ol-section">
		<div class="ol-container ol-prose ol-front-content">
			<?php echo $front_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output of the_content filter. ?>
		</div>
	</section>
<?php endif; ?>

<?php if ( ! $has_custom_shortcodes ) : ?>
	<section id="announcements" class="ol-section ol-band ol-band--tint" aria-label="Official announcements">
		<div class="ol-flank ol-flank--right ol-flank--wide"><?php echo olympos_theme_warrior_art( 'theraputtabhaya', 'side-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<div class="ol-shell">
			<div class="ol-shortcode-shell ol-panel">
				<?php echo olympos_theme_render_shortcode( 'ssm_announcements', array( 'limit' => 2 ), 'Official announcements will appear here once the Olympos plugin is active.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<a class="ol-btn ol-btn--small" href="<?php echo esc_url( $announcements_url ); ?>">All announcements</a>
			</div>
		</div>
	</section>

	<section id="standings" class="ol-section ol-band" aria-label="House standings">
		<div class="ol-flank ol-flank--left"><?php echo olympos_theme_warrior_art( 'nandimitra', 'side-left' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<div class="ol-shell">
			<div class="ol-shortcode-shell ol-panel">
				<?php echo olympos_theme_render_shortcode( 'ssm_standings', array( 'show_medals' => 1 ), 'House standings will appear here once the Olympos plugin is active.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<a class="ol-btn ol-btn--small" href="<?php echo esc_url( $standings_url ); ?>">Full standings</a>
			</div>
		</div>
	</section>

	<section id="timetable" class="ol-section ol-band ol-band--tint" aria-label="Event timetable">
		<div class="ol-flank ol-flank--right ol-flank--wide"><?php echo olympos_theme_warrior_art( 'khanjadeva', 'side-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<div class="ol-shell">
			<ul class="ol-pairs">
				<?php
				$warriors = olympos_theme_warriors();
				$pairs    = array(
					'bharana'    => 'Sprints',
					'suranimala' => 'Distance running',
					'phussadeva' => 'Throws',
					'nandimitra' => 'Shot put',
				);
				foreach ( $pairs as $id => $label ) :
					?>
					<li>
						<a class="ol-tile ol-tile--pair" href="<?php echo esc_url( olympos_theme_warrior_url( $id ) ); ?>" data-warrior="<?php echo esc_attr( $id ); ?>">
							<?php echo olympos_theme_warrior_art( $id, 'tile' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span><?php echo esc_html( $label ); ?></span>
							<strong><?php echo esc_html( (string) $warriors[ $id ]['name'] ); ?></strong>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
			<div class="ol-shortcode-shell ol-panel">
				<?php echo olympos_theme_render_shortcode( 'ssm_timetable', array(), 'The event timetable will appear here once the Olympos plugin is active.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<a class="ol-btn ol-btn--small" href="<?php echo esc_url( $timetable_url ); ?>">Search the full timetable</a>
			</div>
		</div>
	</section>

	<section id="results" class="ol-section ol-band" aria-label="Latest approved results">
		<div class="ol-flank ol-flank--left"><?php echo olympos_theme_warrior_art( 'phussadeva', 'side-left' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<div class="ol-shell">
			<div class="ol-shortcode-shell ol-panel">
				<?php echo olympos_theme_render_shortcode( 'ssm_results', array( 'limit' => 1 ), 'Approved results will appear here once the Olympos plugin is active.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<a class="ol-btn ol-btn--small" href="<?php echo esc_url( $results_url ); ?>">All approved results</a>
			</div>
		</div>
	</section>

	<?php if ( ! $has_photo_gallery ) : ?>
		<section class="ol-section ol-moments" aria-labelledby="ol-moments-title">
			<div class="ol-container">
				<h2 id="ol-moments-title" class="ol-section-title">Moments from the meet</h2>
				<p class="ol-section-intro">The Dasa Maha Yodhayo, drawn by <?php echo esc_html( OLYMPOS_THEME_ARTIST ); ?>, beside the sports of OLYMPOS.</p>
				<div class="ol-moment-grid">
					<?php
					$moments = array(
						array( 'Track & Field', 'Speed and power finals', 'velusumana', $timetable_url ),
						array( 'House relays', 'Team baton exchanges', 'mahasona', $results_url ),
						array( 'Field events', 'Throws and the jump runway', 'gotaimbara', $warriors_url ),
					);
					foreach ( $moments as list( $title, $caption, $warrior, $url ) ) :
						?>
						<a class="ol-moment" href="<?php echo esc_url( $url ); ?>">
							<?php echo olympos_theme_warrior_art( $warrior, 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span class="ol-moment-text">
								<span><?php echo esc_html( $caption ); ?></span>
								<strong><?php echo esc_html( $title ); ?></strong>
							</span>
						</a>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<section class="ol-section ol-disciplines" aria-labelledby="ol-disciplines-title">
		<div class="ol-container">
			<h2 id="ol-disciplines-title" class="ol-section-title">Five ways to score for your house</h2>
			<p class="ol-section-intro">Follow the schedule and official results across every discipline.</p>
			<ul class="ol-discipline-grid">
				<?php
				$warriors    = olympos_theme_warriors();
				$disciplines = array(
					array( 'Track', 'Sprints, distance events, and track finals.', 'bharana' ),
					array( 'Field', 'Jumps and throws, with official marks.', 'phussadeva' ),
					array( 'Relays', 'House teams competing together.', 'velusumana' ),
					array( 'Swimming', 'Aquatic events and relay competitions.', 'suranimala' ),
					array( 'Indoor & Team', 'Place-based contests and team games.', 'gotaimbara' ),
				);
				foreach ( $disciplines as list( $title, $text, $id ) ) :
					?>
					<li>
						<a class="ol-discipline" href="<?php echo esc_url( $timetable_url ); ?>">
							<?php echo olympos_theme_warrior_art( $id, 'tile' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<strong><?php echo esc_html( $title ); ?></strong>
							<span><?php echo esc_html( $text ); ?></span>
							<em><?php echo esc_html( (string) $warriors[ $id ]['name'] ); ?></em>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
			<a class="ol-btn ol-btn--dark" href="<?php echo esc_url( $timetable_url ); ?>">Explore the timetable</a>
		</div>
	</section>
<?php endif; ?>

<aside class="ol-history">
	<div class="ol-container">
		<p><strong>Historical note:</strong> the Dasa Maha Yodhayo served King Dutugemunu (reigned c. 161–137 BC), who united the country from Anuradhapura after defeating King Ellalan.</p>
		<?php if ( ! str_contains( $warriors_url, '#' ) ) : ?>
			<a href="<?php echo esc_url( $warriors_url ); ?>">Read about the warriors</a>
		<?php endif; ?>
	</div>
</aside>

<?php
get_footer();
