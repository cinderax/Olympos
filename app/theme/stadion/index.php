<?php
/**
 * Fallback index template.
 *
 * @package Stadion
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<?php
get_template_part(
	'template-parts/page-banner',
	null,
	array(
		'title'   => is_home() && ! is_front_page() ? single_post_title( '', false ) : get_bloginfo( 'name' ),
		'kicker'  => get_bloginfo( 'name' ),
		'warrior' => 'mahasona',
	)
);
?>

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
