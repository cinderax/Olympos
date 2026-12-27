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
				<p class="ol-footer-title"><?php bloginfo( 'name' ); ?></p>
				<?php
				$tagline = get_bloginfo( 'description', 'display' );
				if ( $tagline ) :
					?>
					<p><?php echo esc_html( $tagline ); ?></p>
				<?php endif; ?>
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
			&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?>.
		</div>
	</div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
