<?php
/**
 * Standard page template.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	// Plugin widgets bring their own panels, so they are not boxed a second time.
	$widget      = olympos_theme_is_blank_page() ? olympos_theme_default_widget() : array();
	$has_widgets = $widget || olympos_theme_content_has_ssm_shortcode( (string) get_the_content() );

	get_template_part( 'template-parts/page-banner', null, olympos_theme_banner_args( get_the_title() ) );
	?>
	<section class="ol-section">
		<div class="ol-shell<?php echo $has_widgets ? ' ol-shell--widgets' : ''; ?>">
			<article id="post-<?php the_ID(); ?>" <?php post_class( $has_widgets ? 'ol-shortcode-shell' : 'ol-card ol-prose' ); ?>>
				<?php if ( has_post_thumbnail() ) : ?>
					<div class="ol-featured-image">
						<?php the_post_thumbnail( 'large' ); ?>
					</div>
				<?php endif; ?>

				<?php
				if ( $widget ) {
					echo olympos_theme_render_shortcode( ...$widget ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plugin shortcode output.
				} else {
					the_content();
					wp_link_pages();
				}
				?>
			</article>
		</div>
	</section>
	<?php
endwhile;

get_footer();
