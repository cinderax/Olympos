<?php
/**
 * Archive template.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="ol-page-header">
	<div class="ol-container">
		<?php the_archive_title( '<h1 class="ol-page-title">', '</h1>' ); ?>
		<?php the_archive_description( '<div class="ol-page-meta">', '</div>' ); ?>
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
				<p>No items found in this archive.</p>
			</div>
		<?php endif; ?>
	</div>
</section>

<?php
get_footer();
