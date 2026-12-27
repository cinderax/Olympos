<?php
namespace SchoolSportsMeet\PublicPages;

use SchoolSportsMeet\Repository\{EditionRepository, EntryRepository, EventRepository, HouseRepository, LookupRepository};
use SchoolSportsMeet\Services\EntryService;

defined( 'ABSPATH' ) || exit;

/** A sports captain's entry screen. The house always comes from the account, never the request. */
final class EntryForm {

	public function register(): void {
		add_action( 'admin_post_ssm_entry', array( $this, 'handle' ) );
	}

	/** @return array{0: int, 1: int}|null edition id and house id for the logged-in captain */
	private static function scope(): ?array {
		$user    = wp_get_current_user();
		$edition = ( new EditionRepository() )->current();
		if ( ! $edition || ! in_array( 'ssm_captain', $user->roles, true ) || get_user_meta( $user->ID, 'ssm_disabled', true ) ) {
			return null;
		}
		$code = (string) get_user_meta( $user->ID, 'ssm_house', true );
		foreach ( ( new HouseRepository() )->for_edition( (int) $edition['id'], false ) as $house ) {
			if ( $house['short_code'] === $code ) {
				return array( (int) $edition['id'], (int) $house['id'] );
			}
		}
		return null;
	}

	public function handle(): void {
		check_admin_referer( 'ssm_entry' );
		$scope = self::scope();
		if ( ! $scope ) {
			wp_die( 'You cannot make entries.', '', 403 );
		}
		$in = array_map( 'sanitize_text_field', wp_unslash( $_POST ) );
		if ( ! empty( $in['remove'] ) ) {
			$open  = EntryService::rules( $scope[0] )['open'];
			$error = $open && ( new EntryRepository() )->delete_pending( absint( $in['remove'] ), $scope[1] ) ? '' : 'That entry cannot be removed.';
		} else {
			$error = ( new EntryService() )->add( $scope[0], $scope[1], absint( $in['event_id'] ?? 0 ), $in );
		}
		set_transient( 'ssm_entry_msg_' . get_current_user_id(), $error ?: 'Saved.', MINUTE_IN_SECONDS );
		wp_safe_redirect( wp_get_referer() ?: home_url( '/' ) );
		exit;
	}

	private static function open_form(): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-filter-form"><input type="hidden" name="action" value="ssm_entry">' . wp_nonce_field( 'ssm_entry', '_wpnonce', true, false );
	}

	private static function field( string $label, string $control ): string {
		return '<label class="ssm-filter-field">' . esc_html( $label ) . $control . '</label>';
	}

	public static function render(): string {
		$scope = self::scope();
		if ( ! $scope ) {
			return '';
		}
		$rules = EntryService::rules( $scope[0] );
		$mine  = ( new EntryRepository() )->for_house( $scope[0], $scope[1] );
		$count = array_count_values( array_column( $mine, 'event_id' ) );
		$msg   = get_transient( 'ssm_entry_msg_' . get_current_user_id() );
		delete_transient( 'ssm_entry_msg_' . get_current_user_id() );
		$out = '<section class="ssm-card"><h2 class="ssm-heading">Event entries</h2>' . ( $msg ? '<p class="ssm-note" role="status">' . esc_html( $msg ) . '</p>' : '' );
		if ( ! $rules['open'] ) {
			$out .= '<p>Entries are closed.</p>';
		} else {
			$events = '';
			$relay = array_column( array_filter( ( new LookupRepository( 'event_types' ) )->for_edition( $scope[0] ), fn( $t ) => (int) $t['is_relay'] ), 'id' );
			foreach ( ( new EventRepository() )->for_edition( $scope[0] ) as $e ) {
				if ( 'active' !== $e['status'] || in_array( $e['event_type_id'], $relay, false ) ) {
					continue;
				}
				$events .= '<option value="' . (int) $e['id'] . '">' . esc_html( $e['name'] . ' (' . ( $count[ $e['id'] ] ?? 0 ) . ' entered)' ) . '</option>';
			}
			$divisions = '';
			foreach ( ( new LookupRepository( 'divisions' ) )->for_edition( $scope[0], false ) as $d ) {
				$divisions .= EntryService::is_open_division( $d['name'] ) ? '' : '<option value="' . (int) $d['id'] . '">' . esc_html( $d['name'] ) . '</option>';
			}
			$out .= self::open_form()
				. self::field( 'Event', '<select name="event_id" required>' . $events . '</select>' )
				. self::field( 'Admission number', '<input name="school_ref" required>' )
				. self::field( 'Full name (English)', '<input name="name">' )
				. self::field( 'Date of birth', '<input type="date" name="dob">' )
				. self::field( 'Division', '<select name="division_id">' . $divisions . '</select>' )
				. '<button class="ssm-btn" type="submit">Add to event</button></form><p class="ssm-meta">For an athlete you have already added, the event and admission number are enough.</p>';
		}
		foreach ( $mine as $m ) {
			$out .= self::open_form() . '<span style="flex:1"><strong>' . esc_html( $m['event_name'] ) . '</strong><br>' . esc_html( $m['display_name'] . ' · ' . $m['school_ref'] . ' · ' . $m['status'] ) . '</span>'
				. ( $rules['open'] && 'pending' === $m['status'] ? '<button class="ssm-btn ssm-btn-secondary" name="remove" value="' . (int) $m['id'] . '">Remove</button>' : '' ) . '</form>';
		}
		return $out . '</section>';
	}
}
