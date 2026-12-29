<?php
/**
 * The ten warrior cards.
 *
 * @package OlymposTheme
 *
 * @var array<string, mixed> $args {anchors: bool} Give each card an id to link to.
 */

defined( 'ABSPATH' ) || exit;

$anchors = ! empty( $args['anchors'] );
?>
<ul class="ol-warrior-grid">
	<?php foreach ( olympos_theme_warriors() as $id => $warrior ) : ?>
		<li<?php echo $anchors ? ' id="' . esc_attr( 'warrior-' . $id ) . '"' : ''; ?>>
			<a class="ol-warrior" href="<?php echo esc_url( olympos_theme_warrior_url( $id ) ); ?>" data-warrior="<?php echo esc_attr( $id ); ?>">
				<?php echo olympos_theme_warrior_art( $id, 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper. ?>
				<span class="ol-warrior-text">
					<strong><?php echo esc_html( (string) $warrior['name'] ); ?></strong>
					<span class="ol-si" lang="si"><?php echo esc_html( (string) $warrior['si'] ); ?></span>
					<span class="ol-warrior-short"><?php echo esc_html( (string) $warrior['short'] ); ?></span>
					<span class="ol-warrior-event"><?php echo esc_html( (string) $warrior['event'] ); ?></span>
				</span>
			</a>
		</li>
	<?php endforeach; ?>
</ul>
