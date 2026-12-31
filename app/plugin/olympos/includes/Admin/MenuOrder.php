<?php
namespace SchoolSportsMeet\Admin;

defined( 'ABSPATH' ) || exit;

/** Lists the Olympos menu A to Z. Dashboard stays first, because the menu opens its first item. */
final class MenuOrder {

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'sort' ), 999 );
	}

	public function sort(): void {
		global $submenu;
		if ( empty( $submenu['ssm'] ) ) {
			return;
		}
		usort(
			$submenu['ssm'], // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			fn( $a, $b ) => array( 'ssm' !== $a[2], strtolower( $a[0] ) ) <=> array( 'ssm' !== $b[2], strtolower( $b[0] ) )
		);
	}
}
