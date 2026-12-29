<?php
/**
 * Home section: the Ten Giant Warriors.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;
?>
<section id="warriors" class="ol-section ol-warriors" aria-labelledby="ol-warriors-title">
	<div class="ol-container">
		<div class="ol-split-heading">
			<div>
				<h2 id="ol-warriors-title" class="ol-section-title">The Ten Giant Warriors</h2>
				<p class="ol-section-intro"><span class="ol-si" lang="si">දස මහා යෝධයෝ</span>, the ten legendary champions who served King Dutugemunu (reigned c. 161–137 BC). Select a warrior to read the story and the linked event.</p>
			</div>
			<p class="ol-split-aside">
				<?php $warriors_url = olympos_theme_section_url( 'warriors', 'warriors' ); ?>
				<?php if ( ! str_contains( $warriors_url, '#' ) ) : ?>
					<a href="<?php echo esc_url( $warriors_url ); ?>">Explore the full gallery and events <span aria-hidden="true">→</span></a>
				<?php endif; ?>
				<span>Artwork by <?php echo esc_html( OLYMPOS_THEME_ARTIST ); ?></span>
			</p>
		</div>
		<?php get_template_part( 'template-parts/warrior-grid' ); ?>
	</div>
</section>
