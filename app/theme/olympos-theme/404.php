<?php
/**
 * 404 Not Found template.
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
		'title'   => 'Page not found',
		'kicker'  => 'Error 404',
		'warrior' => 'nandimitra',
	)
);
?>

<section class="ol-section">
	<div class="ol-container ol-container--narrow">
		<div class="ol-card ol-prose">
			<p>The page you are looking for does not exist or may have moved.</p>
			<p>
				<a class="ol-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>">Return to Home</a>
			</p>
		</div>
	</div>
</section>

<?php
get_footer();
