<?php
/**
 * Site footer template.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;
?>
</main>

<footer class="ol-footer">
	<div class="ol-flank ol-flank--footer"><?php echo olympos_theme_warrior_art( 'gotaimbara', 'footer', 1.38 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper. ?></div>
	<div class="ol-container">
		<div class="ol-footer-inner">
			<div>
				<p class="ol-footer-title">OLYMPOS</p>
				<p class="ol-footer-school">C.W.W. Kannangara Central College, Mathugama</p>
				<p class="ol-footer-credit">Warrior artwork © <b><?php echo esc_html( OLYMPOS_THEME_ARTIST ); ?>.</b></p>
				<p class="ol-footer-credit">Historical basis: Mahavamsa, chapter 23.</p>
				
			</div>

			<nav aria-label="Footer navigation">
				<?php if ( has_nav_menu( 'footer' ) ) : ?>
					<?php
					wp_nav_menu(
						array(
							'theme_location' => 'footer',
							'container'      => false,
							'menu_class'     => 'ol-footer-nav',
							'depth'          => 1,
						)
					);
					?>
				<?php else : ?>
					<ul class="ol-footer-nav">
						<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a></li>
						<li><a href="<?php echo esc_url( olympos_theme_section_url( 'standings', 'standings' ) ); ?>">Standings</a></li>
						<li><a href="<?php echo esc_url( olympos_theme_section_url( 'timetable', 'timetable' ) ); ?>">Timetable</a></li>
						<li><a href="<?php echo esc_url( olympos_theme_section_url( 'results', 'results' ) ); ?>">Results</a></li>
						<li><a href="<?php echo esc_url( olympos_theme_section_url( 'announcements', 'announcements' ) ); ?>">News</a></li>
						<li><a href="<?php echo esc_url( olympos_theme_section_url( 'warriors', 'warriors' ) ); ?>">Ten Warriors</a></li>
					</ul>
				<?php endif; ?>
			</nav>
		</div>

		<p class="ol-footer-bottom">
			&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> OLYMPOS, C.W.W. Kannangara Central College, Mathugama. All rights reserved.
		</p>
	</div>
</footer>

<?php get_template_part( 'template-parts/warrior-dialog' ); ?>

<?php wp_footer(); ?>
</body>
</html>
