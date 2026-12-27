<?php
namespace SchoolSportsMeet\PublicPages;

use SchoolSportsMeet\Repository\{EventRepository, LookupRepository, ParticipantRepository, TeamRepository};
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
				for ( $i = 0; $i < RelayService::size( $rules ); $i++ ) {
					$n    = "leg[{$i}]";
					$out .= '<fieldset style="flex-basis:100%"><legend>Runner ' . ( $i + 1 ) . '</legend>'
						. '<input name="' . $n . '[school_ref]" placeholder="Admission number" aria-label="Admission number" required> '
						. '<input name="' . $n . '[name]" placeholder="Full name (new athletes)" aria-label="Full name"> '
						. '<input type="date" name="' . $n . '[dob]" aria-label="Date of birth"> '
						. '<select name="' . $n . '[division_id]" aria-label="Division">' . $divisions . '</select></fieldset>';
				}
				$out .= '<button class="ssm-btn" name="relay_add" value="1">Send team to house teacher</button></form>';
			}
		}
		$people = new ParticipantRepository();
		$repo   = new TeamRepository();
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
			$out .= $open_form . '<span style="flex:1 1 100%"><strong>' . esc_html( $t['event_name'] ) . '</strong><br>' . esc_html( $names . ' · ' . $t['status'] . ( $t['entries_locked_at'] ? ' · locked' : '' ) ) . '</span>' . $actions . '</form>';
		}
		return $out . '</section>';
	}
}
