<?php
/**
 * Home hero: the wordmark with Velusumana standing in front of it.
 *
 * A featured image on the static front page replaces the centre figure.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

$figure_id    = is_page() ? (int) get_post_thumbnail_id() : 0;
$image_url    = olympos_theme_warrior_image_url( 'velusumana' );
$description  = get_bloginfo( 'description', 'display' );
$warriors_url = olympos_theme_section_url( 'warriors', 'warriors' );
?>
<section class="ol-hero" aria-labelledby="ol-home-title">
	<div class="ol-hero-mist" aria-hidden="true"></div>
	<svg class="ol-hero-stupa" aria-hidden="true" viewBox="0 0 1440 420" preserveAspectRatio="xMidYMax slice" focusable="false">
		<path d="M0 360 Q220 330 460 355 T920 340 L1080 340 L1080 322 Q1080 230 1170 218 L1170 198 L1182 198 L1182 162 L1190 122 L1198 162 L1198 198 L1210 198 L1210 218 Q1300 230 1300 322 L1300 340 L1440 348 L1440 420 L0 420 Z" />
		<path d="M1126 328h128v14h-128zM1156 214h68v12h-68z" />
	</svg>
	<div class="ol-rain" aria-hidden="true"></div>
	<div class="ol-hero-flank ol-hero-flank--left"><?php echo olympos_theme_warrior_art( 'nandimitra', 'side-left', 1.58 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper. ?></div>
	<div class="ol-hero-flank ol-hero-flank--right"><?php echo olympos_theme_warrior_art( 'suranimala', 'side-right', 1.52 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>

	<h1 id="ol-home-title" class="ol-hero-title">OLYMPOS</h1>

	<div class="ol-hero-figure">
		<?php if ( $figure_id ) : ?>
			<?php echo wp_get_attachment_image( $figure_id, 'full', false, array( 'class' => 'ol-hero-photo' ) ); ?>
		<?php elseif ( $image_url ) : ?>
			<a href="<?php echo esc_url( olympos_theme_warrior_url( 'velusumana' ) ); ?>" data-warrior="velusumana" aria-label="About Velusumana">
				<svg viewBox="0 0 1920 1920" aria-hidden="true" focusable="false">
					<defs>
						<filter id="ol-feather" x="-5%" y="-5%" width="110%" height="110%"><feGaussianBlur stdDeviation="16" /></filter>
						<linearGradient id="ol-fade" x1="0" y1="0" x2="0" y2="1">
							<stop offset="0" stop-color="#fff" /><stop offset="0.76" stop-color="#fff" /><stop offset="0.96" stop-color="#000" />
						</linearGradient>
						<mask id="ol-cut">
							<rect width="1920" height="1920" fill="#000" />
							<g filter="url(#ol-feather)">
								<path fill="url(#ol-fade)" d="M970 38C1030 36 1085 78 1105 130C1138 162 1170 220 1166 295C1192 340 1185 430 1160 515C1220 545 1295 585 1360 610C1465 610 1545 675 1542 785C1538 850 1502 910 1478 948C1510 1095 1555 1270 1582 1435C1608 1590 1625 1750 1630 1920L340 1920C345 1745 365 1570 398 1410C425 1255 460 1085 488 930C462 882 440 810 448 735C462 640 538 592 645 595C715 568 785 532 842 505C822 420 822 320 852 248C860 175 900 115 935 88C942 58 955 40 970 38Z" />
							</g>
						</mask>
					</defs>
					<image href="<?php echo esc_url( $image_url ); ?>" width="1920" height="1920" mask="url(#ol-cut)" />
				</svg>
			</a>
		<?php endif; ?>
	</div>

	<div class="ol-hero-shade" aria-hidden="true"></div>

	<div class="ol-container ol-hero-bar">
		<div>
			<p class="ol-hero-subtitle">Inter-House Sports Meet</p>
			<p class="ol-hero-school"><?php echo esc_html( $description ? $description : 'C.W.W. Kannangara Central College, Mathugama' ); ?></p>
			<p class="ol-hero-credit">
				Featuring the Dasa Maha Yodhayo · Artwork by
				<a href="<?php echo esc_url( $warriors_url ); ?>"><?php echo esc_html( OLYMPOS_THEME_ARTIST ); ?></a>
			</p>
		</div>
		<div class="ol-hero-actions">
			<a class="ol-btn" href="<?php echo esc_url( olympos_theme_section_url( 'standings', 'standings' ) ); ?>">House standings</a>
			<a class="ol-btn ol-btn--outline" href="<?php echo esc_url( olympos_theme_section_url( 'timetable', 'timetable' ) ); ?>">Event timetable</a>
		</div>
	</div>
</section>
