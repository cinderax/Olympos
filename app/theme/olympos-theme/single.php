<?php
/**
 * Single post template.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	$banner         = olympos_theme_banner_args( get_the_title() );
	$banner['text'] = esc_html( 'Published ' . get_the_date() );
	get_template_part( 'template-parts/page-banner', null, $banner );
	?>

	<section class="ol-section">
		<div class="ol-container ol-container--narrow">
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'ol-card ol-prose' ); ?>>
				<?php if ( has_post_thumbnail() ) : ?>
					<div class="ol-featured-image">
						<?php the_post_thumbnail( 'large' ); ?>
					</div>
				<?php endif; ?>

				<?php
				the_content();
				wp_link_pages();
				?>
			</article>

			<div class="ol-pagination">
				<?php the_post_navigation(); ?>
			</div>
		</div>
	</section>
	<?php
endwhile;

get_footer();
