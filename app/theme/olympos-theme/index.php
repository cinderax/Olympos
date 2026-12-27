<?php
/**
 * Fallback index template.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="ol-page-header">
	<div class="ol-container">
		<h1 class="ol-page-title"><?php is_home() && ! is_front_page() ? single_post_title() : bloginfo( 'name' ); ?></h1>
	</div>
</div>

<section class="ol-section">
	<div class="ol-container">
		<?php if ( have_posts() ) : ?>
			<div class="ol-post-grid">
				<?php
				while ( have_posts() ) :
					the_post();
					?>
					<article id="post-<?php the_ID(); ?>" <?php post_class( 'ol-card ol-post-card' ); ?>>
						<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
						<p class="ol-post-meta"><?php echo esc_html( get_the_date() ); ?></p>
						<div><?php the_excerpt(); ?></div>
					</article>
					<?php
				endwhile;
				?>
			</div>

			<div class="ol-pagination">
				<?php the_posts_pagination(); ?>
			</div>
		<?php else : ?>
			<div class="ol-card">
				<p>No posts have been published yet.</p>
			</div>
		<?php endif; ?>
	</div>
</section>

<?php
get_footer();
