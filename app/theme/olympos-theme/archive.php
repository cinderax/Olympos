<?php
/**
 * Archive template.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<?php
get_template_part(
	'template-parts/page-banner',
	null,
	array(
		'title'   => get_the_archive_title(),
		'kicker'  => 'Archive',
		'text'    => get_the_archive_description(),
		'warrior' => 'labhiyavasabha',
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
				<p>No items found in this archive.</p>
			</div>
		<?php endif; ?>
	</div>
</section>

<?php
get_footer();
