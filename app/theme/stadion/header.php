<?php
/**
 * Site header template.
 *
 * @package Stadion
 */

defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="ol-skip-link" href="#main-content">Skip to content</a>

<header class="ol-header">
	<div class="ol-container ol-header-inner">
		<a class="ol-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php if ( has_custom_logo() ) : ?>
				<?php the_custom_logo(); ?>
			<?php endif; ?>
			<span class="ol-brand-title"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
		</a>

		<nav id="ol-primary-nav" class="ol-nav" aria-label="Primary navigation">
			<?php
			wp_nav_menu(
				array(
					'theme_location' => 'primary',
					'container'      => false,
					'menu_class'     => 'ol-nav-list',
					'fallback_cb'    => 'stadion_fallback_nav',
					'depth'          => 2,
				)
			);
			?>
			<a class="ol-nav-warriors" href="<?php echo esc_url( stadion_section_url( 'warriors', 'warriors' ) ); ?>"<?php echo is_page( 'warriors' ) ? ' aria-current="page"' : ''; ?>>Ten Warriors</a>
		</nav>

		<div class="ol-header-actions">
			<a class="ol-btn ol-btn--small ol-header-cta" href="<?php echo esc_url( stadion_section_url( 'warriors', 'warriors' ) ); ?>"<?php echo is_page( 'warriors' ) ? ' aria-current="page"' : ''; ?>>Ten Warriors</a>
			<button class="ol-nav-toggle" type="button" aria-expanded="false" aria-controls="ol-primary-nav">
				Menu
			</button>
		</div>
	</div>
</header>

<main id="main-content" class="ol-main">
