<?php
/**
 * Ten Warriors page. Used by the page with the slug "warriors".
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

get_header();

get_template_part(
	'template-parts/page-banner',
	null,
	array(
		'title'   => 'The Ten Giant Warriors',
		'kicker'  => 'දස මහා යෝධයෝ · Mahavamsa, chapter 23',
		'text'    => 'Every discipline at OLYMPOS draws its spirit from the ten champions of King Dutugemunu (reigned c. 161–137 BC). Artwork by ' . OLYMPOS_THEME_ARTIST . '.',
		'warrior' => 'velusumana',
	)
);

$timetable_url = olympos_theme_section_url( 'timetable', 'timetable' );
?>
<section class="ol-section">
	<div class="ol-container">
		<?php
		while ( have_posts() ) :
			the_post();
			if ( '' !== trim( (string) get_the_content() ) ) :
				?>
				<div class="ol-prose ol-front-content"><?php the_content(); ?></div>
				<?php
			endif;
		endwhile;

		get_template_part( 'template-parts/warrior-grid', null, array( 'anchors' => true ) );
		?>

		<div class="ol-card ol-champions">
			<h2 class="ol-section-title">Champions and meet events</h2>
			<p class="ol-section-intro">Each warrior’s feat pairs with a modern sport.</p>
			<div class="ol-table-scroll" tabindex="0" role="region" aria-label="Warriors and their events">
				<table>
					<thead>
						<tr><th scope="col">Warrior</th><th scope="col">Known for</th><th scope="col">Event</th><th scope="col">Schedule</th></tr>
					</thead>
					<tbody>
						<?php foreach ( olympos_theme_warriors() as $id => $warrior ) : ?>
							<tr>
								<th scope="row">
									<a class="ol-champion" href="<?php echo esc_url( olympos_theme_warrior_url( $id ) ); ?>" data-warrior="<?php echo esc_attr( $id ); ?>">
										<?php echo olympos_theme_warrior_art( $id, 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper. ?>
										<span>
											<?php echo esc_html( (string) $warrior['name'] ); ?>
											<span class="ol-si" lang="si"><?php echo esc_html( (string) $warrior['si'] ); ?></span>
										</span>
									</a>
								</th>
								<td><?php echo esc_html( (string) $warrior['known'] ); ?></td>
								<td class="ol-green"><?php echo esc_html( (string) $warrior['event'] ); ?></td>
								<td><a href="<?php echo esc_url( $timetable_url ); ?>">View <span aria-hidden="true">→</span></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>

		<p class="ol-credits">
			All ten portraits are the work of <span class="ol-green"><?php echo esc_html( OLYMPOS_THEME_ARTIST ); ?></span>.
			Select a warrior to see the full artwork. Stories follow the Mahavamsa, chapter 23.
		</p>
	</div>
</section>
<?php
get_footer();
