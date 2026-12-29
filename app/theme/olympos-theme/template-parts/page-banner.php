<?php
/**
 * Inner page banner with a guardian warrior.
 *
 * @package OlymposTheme
 *
 * @var array<string, mixed> $args {title: string, kicker: string, text: string, warrior: string}
 */

defined( 'ABSPATH' ) || exit;

$warriors = olympos_theme_warriors();
$id       = isset( $args['warrior'], $warriors[ $args['warrior'] ] ) ? $args['warrior'] : 'velusumana';
?>
<div class="ol-banner">
	<?php echo olympos_theme_warrior_art( $id, 'banner' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper. ?>
	<div class="ol-container ol-banner-inner">
		<?php if ( ! empty( $args['kicker'] ) ) : ?>
			<p class="ol-kicker"><?php echo esc_html( $args['kicker'] ); ?></p>
		<?php endif; ?>
		<h1 class="ol-page-title"><?php echo wp_kses_post( $args['title'] ?? '' ); ?></h1>
		<?php if ( ! empty( $args['text'] ) ) : ?>
			<div class="ol-banner-text"><?php echo wp_kses_post( $args['text'] ); ?></div>
		<?php endif; ?>
		<a class="ol-guardian" href="<?php echo esc_url( olympos_theme_warrior_url( $id ) ); ?>" data-warrior="<?php echo esc_attr( $id ); ?>">
			Guardian: <b><?php echo esc_html( (string) $warriors[ $id ]['name'] ); ?></b>
			<span class="ol-si" lang="si"><?php echo esc_html( (string) $warriors[ $id ]['si'] ); ?></span>
		</a>
	</div>
</div>
