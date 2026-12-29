<?php
namespace SchoolSportsMeet\Admin;

defined( 'ABSPATH' ) || exit;

/** One-time messages and re-filled form input that survive the redirect after a form post. */
final class Flash {

	private static function key(): string {
		return 'ssm_flash_' . get_current_user_id();
	}

	/** @return array{messages: array<int, array{type: string, text: string}>, input: array<string, array<string, mixed>>} */
	private static function load(): array {
		$store = get_transient( self::key() );
		$store = is_array( $store ) ? $store : array();
		return array(
			'messages' => isset( $store['messages'] ) && is_array( $store['messages'] ) ? $store['messages'] : array(),
			'input'    => isset( $store['input'] ) && is_array( $store['input'] ) ? $store['input'] : array(),
		);
	}

	/** @param array{messages: array, input: array} $store */
	private static function save( array $store ): void {
		if ( $store['messages'] || $store['input'] ) {
			set_transient( self::key(), $store, 300 );
		} else {
			delete_transient( self::key() );
		}
	}

	/** @param string|string[] $messages */
	public static function add( string $type, $messages ): void {
		$store = self::load();
		foreach ( (array) $messages as $message ) {
			$store['messages'][] = array( 'type' => $type, 'text' => (string) $message );
		}
		self::save( $store );
	}

	/** @param array<string, mixed> $input */
	public static function store_input( string $form, array $input ): void {
		$store                  = self::load();
		$store['input'][ $form ] = $input;
		self::save( $store );
	}

	/** @return array<string, mixed>|null */
	public static function pull_input( string $form ): ?array {
		$store = self::load();
		if ( ! isset( $store['input'][ $form ] ) ) {
			return null;
		}
		$input = $store['input'][ $form ];
		unset( $store['input'][ $form ] );
		self::save( $store );
		return $input;
	}

	public static function render(): void {
		$store    = self::load();
		$messages = $store['messages'];
		if ( ! $messages ) {
			return;
		}
		$store['messages'] = array();
		self::save( $store );

		foreach ( $messages as $message ) {
			$type = in_array( $message['type'], array( 'success', 'error', 'warning', 'info' ), true ) ? $message['type'] : 'info';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $message['text'] ) . '</p></div>';
		}
	}
}
