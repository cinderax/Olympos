<?php
/**
 * Site header template.
 *
 * @package OlymposTheme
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
			<span class="ol-brand-text">
				<span class="ol-brand-title"><?php bloginfo( 'name' ); ?></span>
				<?php
				$tagline = get_bloginfo( 'description', 'display' );
				if ( $tagline ) :
					?>
					<span class="ol-brand-tagline"><?php echo esc_html( $tagline ); ?></span>
				<?php endif; ?>
			</span>
		</a>

		<button class="ol-nav-toggle" type="button" aria-expanded="false" aria-controls="ol-primary-nav">
			Menu
		</button>

		<nav id="ol-primary-nav" class="ol-nav" aria-label="Primary navigation">
			<?php
			wp_nav_menu(
				array(
					'theme_location' => 'primary',
					'container'      => false,
					'menu_class'     => 'ol-nav-list',
					'fallback_cb'    => 'olympos_theme_fallback_nav',
					'depth'          => 2,
				)
			);
			?>
		</nav>
	</div>
</header>

<main id="main-content" class="ol-main">
