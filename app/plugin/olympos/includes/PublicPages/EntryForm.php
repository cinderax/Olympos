<?php
namespace SchoolSportsMeet\PublicPages;

use SchoolSportsMeet\Repository\{ChangeRequestRepository, EditionRepository, ParticipantRepository, EntryRepository, EventRepository, HouseRepository, LookupRepository};
use SchoolSportsMeet\Services\{ClashService, EntryService};

defined( 'ABSPATH' ) || exit;

/** A sports captain's entry screen. The house always comes from the account, never the request. */
final class EntryForm {

	public function register(): void {
		add_action( 'admin_post_ssm_entry', array( $this, 'handle' ) );
	}

	/** @return array{0: int, 1: int, 2: string}|null edition id, house id and role */
	private static function scope(): ?array {
		$user    = wp_get_current_user();
		$edition = ( new EditionRepository() )->current();
		if ( ! $edition || ! array_intersect( array( 'ssm_captain', 'ssm_house_teacher' ), $user->roles ) || get_user_meta( $user->ID, 'ssm_disabled', true ) ) {
			return null;
		}
		$code = (string) get_user_meta( $user->ID, 'ssm_house', true );
		foreach ( ( new HouseRepository() )->for_edition( (int) $edition['id'], false ) as $house ) {
			if ( $house['short_code'] === $code ) {
				return array( (int) $edition['id'], (int) $house['id'], in_array( 'ssm_captain', $user->roles, true ) ? 'ssm_captain' : 'ssm_house_teacher' );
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
		$in = array_map( 'sanitize_text_field', array_filter( wp_unslash( $_POST ), 'is_scalar' ) );
		$captain = 'ssm_captain' === $scope[2];
		$old     = array();
		if ( isset( $_POST['relay_add'] ) || isset( $_POST['relay_act'] ) || isset( $_POST['relay_change'] ) ) {
			$error = RelayForm::handle( $scope, wp_unslash( $_POST ) );
		} elseif ( ! empty( $in['remove'] ) ) {
			$open  = EntryService::rules( $scope[0] )['open'];
			$error = $captain && $open && ( new EntryRepository() )->delete_editable( absint( $in['remove'] ), $scope[1] ) ? '' : 'That entry cannot be removed.';
		} elseif ( ! empty( $in['change'] ) ) {
			list( $kind, $id ) = array_pad( explode( ':', $in['change'] ), 2, 0 );
			$error             = $captain ? 'Only the house teacher asks for changes.' : ( new EntryService() )->request_change( $scope[0], $scope[1], absint( $id ), $kind, $in );
		} elseif ( ! empty( $in['move'] ) ) {
			list( $do, $id ) = array_pad( explode( ':', $in['move'] ), 2, 0 );
			$error           = ( new EntryService() )->transition( $scope[2], $scope[0], $scope[1], $do, absint( $id ), (string) ( $in['note'] ?? '' ) );
		} else {
			$error = $captain ? ( new EntryService() )->add( $scope[0], $scope[1], absint( $in['event_id'] ?? 0 ), $in ) : 'Only the captain adds entries.';
			// Keep what was typed after a refusal; after success keep only the event.
			$old = $error ? $in : array( 'event_id' => $in['event_id'] ?? 0 );
		}
		set_transient( 'ssm_entry_msg_' . get_current_user_id(), array( $error ?: 'Saved.', '' === $error, $old ), MINUTE_IN_SECONDS );
		wp_safe_redirect( wp_get_referer() ?: home_url( '/' ) );
		exit;
	}

	private static function open_form(): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-filter-form"><input type="hidden" name="action" value="ssm_entry">' . wp_nonce_field( 'ssm_entry', '_wpnonce', true, false );
	}

	private static function field( string $label, string $control ): string {
		return '<label class="ssm-filter-field">' . esc_html( $label ) . $control . '</label>';
	}

	private static function button( string $name, string $value, string $label, bool $main = false ): string {
		return '<button class="ssm-btn' . ( $main ? '' : ' ssm-btn-secondary' ) . '" name="' . $name . '" value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</button>';
	}

	public static function render(): string {
		$scope = self::scope();
		if ( ! $scope ) {
			return '';
		}
		$captain = 'ssm_captain' === $scope[2];
		$rules   = EntryService::rules( $scope[0] );
		$mine    = ( new EntryRepository() )->for_house( $scope[0], $scope[1] );
		$count   = array_count_values( array_column( $mine, 'event_id' ) );
		$flash   = get_transient( 'ssm_entry_msg_' . get_current_user_id() );
		delete_transient( 'ssm_entry_msg_' . get_current_user_id() );
		list( $msg, $good, $old ) = is_array( $flash ) ? $flash : array( '', true, array() );
		$out = '<section class="ssm-card"><h2 class="ssm-heading">' . ( $captain ? 'Event entries' : 'Entries to approve' ) . '</h2>';
		if ( $msg ) {
			$out .= '<p role="' . ( $good ? 'status' : 'alert' ) . '" style="padding:.75rem 1rem;border-inline-start:5px solid ' . ( $good ? '#1a4a2e;background:#d9e8dc' : '#8f1d1d;background:#f8dede' ) . '">' . esc_html( $msg ) . '</p>';
		}
		if ( $captain && $rules['open'] ) {
			$relay  = array_column( array_filter( ( new LookupRepository( 'event_types' ) )->for_edition( $scope[0] ), fn( $t ) => (int) $t['is_relay'] ), 'id' );
			$events = '';
			foreach ( ( new EventRepository() )->for_edition( $scope[0] ) as $e ) {
				if ( 'active' === $e['status'] && ! $e['entries_locked_at'] && ! in_array( $e['event_type_id'], $relay, false ) ) {
					$events .= '<option value="' . (int) $e['id'] . '"' . selected( (int) ( $old['event_id'] ?? 0 ), (int) $e['id'], false ) . '>' . esc_html( $e['name'] . ' (' . ( $count[ $e['id'] ] ?? 0 ) . ')' ) . '</option>';
				}
			}
			$divisions = '';
			foreach ( ( new LookupRepository( 'divisions' ) )->for_edition( $scope[0], false ) as $d ) {
				$divisions .= EntryService::is_open_division( $d['name'] ) ? '' : '<option value="' . (int) $d['id'] . '"' . selected( (int) ( $old['division_id'] ?? 0 ), (int) $d['id'], false ) . '>' . esc_html( $d['name'] ) . '</option>';
			}
			$value = fn( $key ) => ' value="' . esc_attr( (string) ( $old[ $key ] ?? '' ) ) . '"';
			$out  .= self::open_form()
				. '<label class="ssm-filter-field" style="flex-basis:100%">Event (entries)<select name="event_id" required>' . $events . '</select></label>'
				. self::field( 'Admission number', '<input name="school_ref" required' . $value( 'school_ref' ) . '>' )
				. self::field( 'Full name (English)', '<input name="name"' . $value( 'name' ) . '>' )
				. self::field( 'Date of birth', '<input type="date" name="dob"' . $value( 'dob' ) . '>' )
				. self::field( 'Division', '<select name="division_id">' . $divisions . '</select>' )
				. '<button class="ssm-btn" type="submit">Save as draft</button></form><p class="ssm-meta">For an athlete you have already added, the event and admission number are enough.</p>';
		} elseif ( $captain ) {
			$out .= '<p>Entries are closed.</p>';
		}
		$waiting   = 0;
		$requests  = ( new ChangeRequestRepository() )->latest_for_house( $scope[1] );
		$divisions = '';
		foreach ( ( new LookupRepository( 'divisions' ) )->for_edition( $scope[0], false ) as $d ) {
			$divisions .= EntryService::is_open_division( $d['name'] ) ? '' : '<option value="' . (int) $d['id'] . '">' . esc_html( $d['name'] ) . '</option>';
		}
		foreach ( $mine as $m ) {
			$actions = '';
			$locked  = (bool) $m['entries_locked_at'];
			if ( ! $locked && $captain && $rules['open'] && in_array( $m['status'], array( 'draft', 'returned' ), true ) ) {
				++$waiting;
				$actions = self::button( 'remove', $m['id'], 'Remove' );
			} elseif ( ! $locked && ! $captain && 'submitted' === $m['status'] ) {
				++$waiting;
				$actions = self::button( 'move', 'approve:' . $m['id'], 'Approve', true ) . '<input name="note" maxlength="190" placeholder="Reason to return" aria-label="Reason to return">' . self::button( 'move', 'return:' . $m['id'], 'Return' );
			}
			$request = $requests[ $m['id'] ] ?? '';
			if ( $locked && ! $captain && 'approved' === $m['status'] && 'pending' !== $request ) {
				$actions = '<details style="flex-basis:100%"><summary>Ask for a change</summary>'
					. self::field( 'Reason (required)', '<input name="reason" maxlength="190">' )
					. self::button( 'change', 'withdraw:' . $m['id'], 'Ask to withdraw' )
					. '<p class="ssm-meta">To replace instead, give the new athlete. An athlete already added needs only the admission number.</p>'
					. self::field( 'Admission number', '<input name="school_ref">' )
					. self::field( 'Full name (English)', '<input name="name">' )
					. self::field( 'Date of birth', '<input type="date" name="dob">' )
					. self::field( 'Division', '<select name="division_id">' . $divisions . '</select>' )
					. self::button( 'change', 'replace:' . $m['id'], 'Ask to replace' ) . '</details>';
			}
			$out .= self::open_form() . '<span style="flex:1 1 100%"><strong>' . esc_html( $m['event_name'] ) . '</strong><br>' . esc_html( $m['display_name'] . ' · ' . $m['school_ref'] . ( $captain ? '' : ' · born ' . $m['date_of_birth'] ) . ' · ' . $m['status'] . ( $locked ? ' · locked' : '' ) . ( $request ? ' · change ' . $request : '' ) )
				. ( $m['return_note'] ? '<br><em>Returned: ' . esc_html( $m['return_note'] ) . '</em>' : '' ) . '</span>' . $actions . '</form>';
		}
		if ( $waiting ) {
			$out .= self::open_form() . self::button( 'move', $captain ? 'submit' : 'approve', $captain ? 'Submit all to house teacher' : 'Approve all waiting', true ) . '</form>';
		}
		$clashes = ClashService::for_edition( $scope[0], $scope[1] );
		if ( $clashes ) {
			$people = ( new ParticipantRepository() )->find_many( array_column( $clashes, 'athlete' ) );
			$out   .= '<p class="ssm-note" role="alert">Timetable clashes:';
			foreach ( $clashes as $c ) {
				$out .= '<br>' . esc_html( ( $people[ $c['athlete'] ]['display_name'] ?? '?' ) . ': ' . $c['a'] . ' and ' . $c['b'] . ' are at the same time.' );
			}
			$out .= '</p>';
		}
		return $out . '</section>' . RelayForm::render( $scope, self::open_form() );
	}
}
