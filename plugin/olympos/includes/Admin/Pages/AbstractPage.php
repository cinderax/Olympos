<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Repository\EditionRepository;

defined( 'ABSPATH' ) || exit;

/** Shared helpers for admin screens. Form handlers must call require_cap() and check_admin_referer() first. */
abstract class AbstractPage {

	protected function require_cap( string $capability ): void {
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html( 'You do not have permission to do that.' ), '', array( 'response' => 403 ) );
		}
	}

	/** @param array<string, scalar> $args */
	protected function url( string $page, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	protected function redirect( string $url ): never {
		wp_safe_redirect( $url );
		exit;
	}

	// Request readers. Nonce and capability are verified by the calling handler.

	protected function post( string $key, string $default = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : $default;
	}

	protected function post_textarea( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST[ $key ] ) ) : '';
	}

	protected function post_int( string $key ): int {
		// phpcs:ignore WordPress.Security.NonceVerification
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? absint( wp_unslash( (string) $_POST[ $key ] ) ) : 0;
	}

	/** @return int[] a list of ids posted as name[]=1&name[]=2 (zeros kept so positions are preserved) */
	protected function post_int_list( string $key ): array {
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $_POST[ $key ] ) || ! is_array( $_POST[ $key ] ) ) {
			return array();
		}
		return array_values( array_map( fn( $v ) => is_scalar( $v ) ? absint( wp_unslash( (string) $v ) ) : 0, $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	protected function post_bool( string $key ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification
		return ! empty( $_POST[ $key ] );
	}

	protected function get_int( string $key ): int {
		// phpcs:ignore WordPress.Security.NonceVerification
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? absint( wp_unslash( (string) $_GET[ $key ] ) ) : 0;
	}

	/** @return int[] ids from a query string array like name[]=1&name[]=2 */
	protected function get_int_list( string $key ): array {
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $_GET[ $key ] ) || ! is_array( $_GET[ $key ] ) ) {
			return array();
		}
		return array_values( array_map( fn( $v ) => is_scalar( $v ) ? absint( wp_unslash( (string) $v ) ) : 0, $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	protected function get_key( string $key, string $default = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_key( wp_unslash( (string) $_GET[ $key ] ) ) : $default;
	}

	/**
	 * A one-button POST form (for actions like "Set as current").
	 *
	 * @param array<string, scalar> $fields
	 */
	protected function action_button( string $action, string $nonce, array $fields, string $label, string $class = 'button-link', string $confirm = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-inline-form"';
		if ( '' !== $confirm ) {
			echo ' onsubmit="return confirm(' . esc_attr( (string) wp_json_encode( $confirm ) ) . ');"';
		}
		echo '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $nonce ) ) . '">';
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * The edition shown on a screen: ?edition_id= if given, otherwise the current edition, otherwise the newest.
	 *
	 * @return array{0: array<string, mixed>|null, 1: array<int, array<string, mixed>>} selected edition, all editions
	 */
	protected function resolve_edition( EditionRepository $repo ): array {
		$all      = $repo->all();
		$selected = $this->get_int( 'edition_id' );
		$edition  = $selected ? $repo->find( $selected ) : $repo->current();
		if ( null === $edition && $all ) {
			$edition = $all[0];
		}
		return array( $edition, $all );
	}

	/**
	 * @param array<int, array<string, mixed>> $all
	 * @param array<string, scalar>            $hidden extra query args to keep
	 */
	protected function render_edition_picker( string $page, array $all, int $edition_id, array $hidden = array() ): void {
		echo '<form method="get" class="ssm-picker"><input type="hidden" name="page" value="' . esc_attr( $page ) . '">';
		foreach ( $hidden as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		echo '<label for="ssm-edition-pick">Edition </label><select id="ssm-edition-pick" name="edition_id" onchange="this.form.submit()">';
		foreach ( $all as $row ) {
			echo '<option value="' . esc_attr( (string) $row['id'] ) . '"' . selected( $edition_id, (int) $row['id'], false ) . '>' . esc_html( $row['title'] . ' (' . $row['edition_year'] . ')' ) . '</option>';
		}
		echo '</select> <noscript><button class="button">Show</button></noscript></form>';
	}

	/** @param array<string|int, string> $choices value => label */
	protected function options_html( array $choices, $selected ): string {
		$html = '';
		foreach ( $choices as $value => $label ) {
			$html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $selected, (string) $value, false ) . '>' . esc_html( (string) $label ) . '</option>';
		}
		return $html;
	}

	protected function row_text( string $name, string $label, string $value, string $attrs = '', string $help = '', string $type = 'text' ): void {
		echo '<tr><th><label for="ssm-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><input type="' . esc_attr( $type ) . '" id="ssm-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" class="regular-text" value="' . esc_attr( $value ) . '" ' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$this->help( $help );
		echo '</td></tr>';
	}

	/** @param array<string|int, string> $choices */
	protected function row_select( string $name, string $label, array $choices, $selected, string $help = '' ): void {
		echo '<tr><th><label for="ssm-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><select id="ssm-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">' . $this->options_html( $choices, $selected ) . '</select>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$this->help( $help );
		echo '</td></tr>';
	}

	protected function row_textarea( string $name, string $label, string $value, string $help = '' ): void {
		echo '<tr><th><label for="ssm-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><textarea id="ssm-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" rows="3" class="large-text">' . esc_textarea( $value ) . '</textarea>';
		$this->help( $help );
		echo '</td></tr>';
	}

	protected function help( string $text ): void {
		if ( '' !== $text ) {
			echo '<p class="description">' . esc_html( $text ) . '</p>';
		}
	}

	/** The current admin URL, rebuilt from sanitised query args, to come back to after a form post. */
	protected function current_url(): string {
		$args = array();
		foreach ( $_GET as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification
			if ( is_scalar( $value ) ) {
				$args[ sanitize_key( (string) $key ) ] = sanitize_text_field( wp_unslash( (string) $value ) );
			}
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/** Redirect to the page the form came from (hidden _return field), or a default. */
	protected function return_to( string $default ): never {
		$return = isset( $_POST['_return'] ) && is_scalar( $_POST['_return'] ) ? esc_url_raw( wp_unslash( (string) $_POST['_return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$this->redirect( '' !== $return ? $return : $default );
	}
}
