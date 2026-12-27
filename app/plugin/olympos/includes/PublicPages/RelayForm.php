<?php
namespace SchoolSportsMeet\PublicPages;

use SchoolSportsMeet\Repository\{ChangeRequestRepository, EventRepository, LookupRepository, ParticipantRepository, TeamRepository};
use SchoolSportsMeet\Services\{EntryService, RelayService};

defined( 'ABSPATH' ) || exit;

/** Relay part of the house staff screen. EntryForm checks the nonce and works out the scope. */
final class RelayForm {

	/** @param array{0: int, 1: int, 2: string} $scope */
	public static function handle( array $scope, array $post ): string {
		$service = new RelayService();
		if ( ! empty( $post['relay_act'] ) ) {
			list( $do, $id ) = array_pad( explode( ':', sanitize_text_field( $post['relay_act'] ) ), 2, 0 );
			return $service->act( $scope[2], $scope[0], $scope[1], absint( $id ), $do );
		}
		if ( ! empty( $post['relay_change'] ) ) {
			list( $kind, $id ) = array_pad( explode( ':', sanitize_text_field( $post['relay_change'] ) ), 2, 0 );
			$in                = array_map( 'sanitize_text_field', array_filter( $post, 'is_scalar' ) );
			return 'ssm_house_teacher' === $scope[2] ? ( new EntryService() )->request_team_change( $scope[0], $scope[1], absint( $id ), $kind, $in ) : 'Only the house teacher asks for changes.';
		}
		if ( 'ssm_captain' !== $scope[2] ) {
			return 'Only the captain enters teams.';
		}
		$legs = array();
		foreach ( (array) ( $post['leg'] ?? array() ) as $leg ) {
			$legs[] = array_map( 'sanitize_text_field', (array) $leg );
		}
		return $service->add( $scope[0], $scope[1], absint( $post['event_id'] ?? 0 ), $legs );
	}

	/** @param array{0: int, 1: int, 2: string} $scope */
	public static function render( array $scope, string $open_form ): string {
		$captain = 'ssm_captain' === $scope[2];
		$rules   = EntryService::rules( $scope[0] );
		$relay   = array_column( array_filter( ( new LookupRepository( 'event_types' ) )->for_edition( $scope[0] ), fn( $t ) => (int) $t['is_relay'] ), 'id' );
		if ( ! $relay ) {
			return '';
		}
		$teams = ( new TeamRepository() )->for_house( $scope[1] );
		$out   = '<section class="ssm-card"><h2 class="ssm-heading">Relay teams</h2>';
		if ( $captain && $rules['open'] ) {
			$options = '';
			foreach ( ( new EventRepository() )->for_edition( $scope[0] ) as $e ) {
				if ( 'active' === $e['status'] && ! $e['entries_locked_at'] && in_array( $e['event_type_id'], $relay, false ) && ! in_array( $e['id'], array_column( $teams, 'event_id' ), false ) ) {
					$options .= '<option value="' . (int) $e['id'] . '">' . esc_html( $e['name'] ) . '</option>';
				}
			}
			if ( $options ) {
				$divisions = '';
				foreach ( ( new LookupRepository( 'divisions' ) )->for_edition( $scope[0], false ) as $d ) {
					$divisions .= EntryService::is_open_division( $d['name'] ) ? '' : '<option value="' . (int) $d['id'] . '">' . esc_html( $d['name'] ) . '</option>';
				}
				$out .= $open_form . '<label class="ssm-filter-field" style="flex-basis:100%">Event<select name="event_id">' . $options . '</select></label>';
				$size = RelayService::size( $rules );
				for ( $i = 0; $i < $size + RelayService::reserves( $rules ); $i++ ) {
					$n    = "leg[{$i}]";
					$out .= '<fieldset style="flex-basis:100%"><legend>' . ( $i < $size ? 'Runner ' . ( $i + 1 ) : 'Reserve ' . ( $i - $size + 1 ) . ' (optional)' ) . '</legend>'
						. '<input name="' . $n . '[school_ref]" placeholder="Admission number" aria-label="Admission number"' . ( $i < $size ? ' required' : '' ) . '> '
						. '<input name="' . $n . '[name]" placeholder="Full name (new athletes)" aria-label="Full name"> '
						. '<input type="date" name="' . $n . '[dob]" aria-label="Date of birth"> '
						. '<select name="' . $n . '[division_id]" aria-label="Division">' . $divisions . '</select></fieldset>';
				}
				$out .= '<button class="ssm-btn" name="relay_add" value="1">Send team to house teacher</button></form>';
			}
		}
		$people = new ParticipantRepository();
		$repo   = new TeamRepository();
		$requests  = ( new ChangeRequestRepository() )->latest_teams( $scope[1] );
		$divisions = '';
		foreach ( ( new LookupRepository( 'divisions' ) )->for_edition( $scope[0], false ) as $d ) {
			$divisions .= EntryService::is_open_division( $d['name'] ) ? '' : '<option value="' . (int) $d['id'] . '">' . esc_html( $d['name'] ) . '</option>';
		}
		foreach ( $teams as $t ) {
			$ids     = $repo->member_ids( (int) $t['id'] );
			$rows    = $people->find_many( $ids );
			$names   = implode( ', ', array_map( fn( $id ) => $rows[ $id ]['display_name'] ?? '?', $ids ) );
			$actions = '';
			if ( ! $t['entries_locked_at'] && 'submitted' === $t['status'] ) {
				if ( ! $captain ) {
					$actions .= '<button class="ssm-btn" name="relay_act" value="approve:' . (int) $t['id'] . '">Approve</button>';
				}
				if ( ! $captain || $rules['open'] ) {
					$actions .= '<button class="ssm-btn ssm-btn-secondary" name="relay_act" value="remove:' . (int) $t['id'] . '">' . ( $captain ? 'Remove' : 'Reject' ) . '</button>';
				}
			}
			$request = $requests[ $t['id'] ] ?? '';
			if ( ! $captain && $t['entries_locked_at'] && 'approved' === $t['status'] && 'pending' !== $request ) {
				$legs = '';
				foreach ( array_slice( $ids, 0, RelayService::size( $rules ) ) as $i => $id ) {
					$legs .= '<option value="' . ( $i + 1 ) . '">' . esc_html( 'Runner ' . ( $i + 1 ) . ': ' . ( $rows[ $id ]['display_name'] ?? '?' ) ) . '</option>';
				}
				$actions = '<details style="flex-basis:100%"><summary>Ask for a change</summary>'
					. '<input name="reason" placeholder="Reason (required)" aria-label="Reason" maxlength="190"> <select name="leg_no" aria-label="Runner to replace">' . $legs . '</select> '
					. '<input name="school_ref" placeholder="Replacement admission number" aria-label="Admission number"> <input name="name" placeholder="Full name (new athletes)" aria-label="Full name"> <input type="date" name="dob" aria-label="Date of birth"> <select name="division_id" aria-label="Division">' . $divisions . '</select> '
					. '<button class="ssm-btn" name="relay_change" value="replace:' . (int) $t['id'] . '">Ask to replace</button> <button class="ssm-btn ssm-btn-secondary" name="relay_change" value="withdraw:' . (int) $t['id'] . '">Ask to withdraw team</button></details>';
			}
			$out .= $open_form . '<span style="flex:1 1 100%"><strong>' . esc_html( $t['event_name'] ) . '</strong><br>' . esc_html( $names . ' · ' . $t['status'] . ( $t['entries_locked_at'] ? ' · locked' : '' ) . ( $request ? ' · change ' . $request : '' ) ) . '</span>' . $actions . '</form>';
		}
		return $out . '</section>';
	}
}
