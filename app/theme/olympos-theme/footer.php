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
	<div class="ol-container">
		<div class="ol-footer-inner">
			<div>
				<p class="ol-footer-title">OLYMPOS</p>
				<p>C.W.W. Kannangara Central College · Mathugama</p>
			</div>

			<?php if ( has_nav_menu( 'footer' ) ) : ?>
				<nav aria-label="Footer navigation">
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
				</nav>
			<?php endif; ?>
		</div>

		<div class="ol-footer-bottom">
			&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> OLYMPOS · C.W.W. Kannangara Central College.
		</div>
	</div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
