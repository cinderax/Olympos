<?php
/**
 * Warrior profile dialog. Printed once; theme.js copies a profile into it.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

$timetable_url = olympos_theme_section_url( 'timetable', 'timetable' );
?>
<dialog class="ol-dialog" aria-labelledby="ol-dialog-title">
	<button type="button" class="ol-dialog-close" aria-label="Close warrior profile">×</button>
	<div class="ol-dialog-body"></div>
</dialog>
<?php $number = 0; ?>
<?php foreach ( olympos_theme_warriors() as $id => $warrior ) : ?>
	<template id="<?php echo esc_attr( 'ol-profile-' . $id ); ?>">
		<div class="ol-profile">
			<?php if ( olympos_theme_warrior_image_url( $id ) ) : ?>
				<div class="ol-profile-art">
					<img src="<?php echo esc_url( olympos_theme_warrior_image_url( $id ) ); ?>" width="1200" height="1200" alt="<?php echo esc_attr( $warrior['name'] . ', artwork by ' . OLYMPOS_THEME_ARTIST ); ?>">
				</div>
			<?php endif; ?>
			<div class="ol-profile-text">
				<p class="ol-muted"><?php echo esc_html( sprintf( '%02d', ++$number ) ); ?> · Mahavamsa, chapter 23</p>
				<h2 id="ol-dialog-title"><?php echo esc_html( (string) $warrior['name'] ); ?></h2>
				<p class="ol-si" lang="si"><?php echo esc_html( (string) $warrior['si'] ); ?></p>
				<dl>
					<div><dt>Known for</dt><dd><?php echo esc_html( (string) $warrior['known'] ); ?></dd></div>
					<div><dt>Linked event</dt><dd class="ol-green"><?php echo esc_html( (string) $warrior['event'] ); ?></dd></div>
				</dl>
				<p><?php echo esc_html( (string) $warrior['story'] ); ?></p>
				<div class="ol-profile-foot">
					<a class="ol-btn ol-btn--small" href="<?php echo esc_url( $timetable_url ); ?>">Open the timetable</a>
					<span class="ol-muted">Artwork by <?php echo esc_html( OLYMPOS_THEME_ARTIST ); ?></span>
				</div>
			</div>
		</div>
	</template>
<?php endforeach; ?>
