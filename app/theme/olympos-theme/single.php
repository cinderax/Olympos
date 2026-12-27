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
	?>
	<div class="ol-page-header">
		<div class="ol-container ol-container--narrow">
			<h1 class="ol-page-title"><?php the_title(); ?></h1>
			<p class="ol-page-meta">
				Published <?php echo esc_html( get_the_date() ); ?>
			</p>
		</div>
	</div>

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
