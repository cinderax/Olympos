<?php
namespace SchoolSportsMeet\PublicPages;

use SchoolSportsMeet\Repository\{EditionRepository, EventRepository, HouseRepository, LookupRepository, ResultRepository, ResultSetRepository, RoundRepository, StartListRepository};
use SchoolSportsMeet\Services\{DrawService, JudgeService, ResultService};
use SchoolSportsMeet\Support\Performance;

defined( 'ABSPATH' ) || exit;

/** A judge's phone screen on the login page. Only assigned events are shown. */
final class JudgeScreen {

	public function register(): void {
		add_action( 'admin_post_ssm_judge', array( $this, 'handle' ) );
	}

	public function handle(): void {
		check_admin_referer( 'ssm_judge' );
		$round = absint( $_POST['round_id'] ?? 0 );
		$rows  = array();
		foreach ( (array) wp_unslash( $_POST['row'] ?? array() ) as $row ) {
			$rows[] = array_map( 'sanitize_text_field', (array) $row );
		}
		$submit = 'submit' === ( $_POST['do'] ?? '' );
		$error  = ( new JudgeService() )->record( $round, $rows, absint( $_POST['version'] ?? 0 ), $submit );
		set_transient( 'ssm_judge_msg_' . get_current_user_id(), array( $error ?: ( $submit ? 'Sent to the meet teacher.' : 'Draft saved.' ), '' === $error, $round, $error ? array_column( $rows, null, 'competitor' ) : array() ), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( wp_get_referer() ?: home_url( '/' ) );
		exit;
	}

	public static function render(): string {
		$user    = wp_get_current_user();
		$edition = ( new EditionRepository() )->current();
		if ( ! $edition || ! in_array( 'ssm_judge', $user->roles, true ) || get_user_meta( $user->ID, 'ssm_disabled', true ) ) {
			return '';
		}
		$flash = get_transient( 'ssm_judge_msg_' . $user->ID );
		delete_transient( 'ssm_judge_msg_' . $user->ID );
		list( $msg, $good, $at, $typed ) = is_array( $flash ) ? $flash : array( '', true, 0, array() );
		$out = '<section class="ssm-card"><h2 class="ssm-heading">Your events</h2>';
		if ( $msg ) {
			$out .= '<p class="ssm-note" role="' . ( $good ? 'status' : 'alert' ) . '">' . esc_html( $msg ) . '</p>';
		}
		$houses = array_column( ( new HouseRepository() )->for_edition( (int) $edition['id'], false ), 'name', 'id' );
		$mine   = JudgeService::events( $user->ID );
		foreach ( ( new EventRepository() )->for_edition( (int) $edition['id'], array( 'status' => 'active' ) ) as $e ) {
			if ( ! in_array( (int) $e['id'], $mine, true ) ) {
				continue;
			}
			$type = ( new LookupRepository( 'event_types' ) )->find( (int) $e['event_type_id'] );
			foreach ( ( new RoundRepository() )->for_event( (int) $e['id'] ) as $round ) {
				$id   = (int) $round['id'];
				$list = ( new StartListRepository() )->for_round( $id );
				$sets = new ResultSetRepository();
				$set  = $sets->open_for_round( $id );
				$done = $sets->published_for_round( $id ) ? 'Approved' : ( $set && 'submitted' === $set['status'] ? 'Waiting for the meet teacher' : '' );
				$out .= '<details' . ( $at === $id ? ' open' : '' ) . '><summary><strong>' . esc_html( $e['name'] . ' · ' . $round['name'] ) . '</strong> ' . esc_html( $done ) . '</summary>';
				if ( $done || ! $list ) {
					$out .= ( $done ? '' : '<p>No start list yet.</p>' ) . '</details>';
					continue;
				}
				if ( $set && 'returned' === $set['status'] ) {
					$out .= '<p class="ssm-note">Returned: ' . esc_html( (string) $set['review_note'] ) . '</p>';
				}
				$saved = array();
				foreach ( $set ? ( new ResultRepository() )->for_set( (int) $set['id'] ) : array() as $r ) {
					$saved[ (int) ( $r['team_id'] ?: $r['participant_id'] ) ] = array(
						'position'    => (string) $r['position'],
						'outcome'     => (string) $r['outcome'],
						'performance' => null === $r['performance_value'] ? '' : Performance::format( (int) $r['performance_value'], $type['measure'] ),
					);
				}
				$names = DrawService::labels( $e, array_column( $list, 'competitor_id' ), (string) $edition['name_display'] );
				$out  .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_judge"><input type="hidden" name="round_id" value="' . $id . '"><input type="hidden" name="version" value="' . (int) ( $set['row_version'] ?? 0 ) . '">' . wp_nonce_field( 'ssm_judge', '_wpnonce', true, false );
				foreach ( $list as $i => $c ) {
					$key  = (int) $c['competitor_id'];
					$v    = ( $at === $id && isset( $typed[ $key ] ) ? $typed[ $key ] : ( $saved[ $key ] ?? array() ) ) + array( 'position' => '', 'outcome' => 'finished', 'performance' => '' );
					$n    = "row[{$i}]";
					$opts = '';
					foreach ( ResultService::OUTCOMES as $value => $label ) {
						$opts .= '<option value="' . $value . '"' . selected( $v['outcome'], $value, false ) . '>' . esc_html( $label ) . '</option>';
					}
					$out .= '<fieldset><legend>Row ' . ( $i + 1 ) . ': heat ' . (int) $c['heat'] . ', lane ' . (int) $c['lane'] . ' · ' . esc_html( ( $names[ $key ] ?? '' ) . ' · ' . ( $houses[ $c['house_id'] ] ?? '' ) ) . '</legend>'
						. '<input type="hidden" name="' . $n . '[competitor]" value="' . $key . '">'
						. '<input name="' . $n . '[performance]" value="' . esc_attr( $v['performance'] ) . '" placeholder="Result" aria-label="Result" inputmode="decimal"> '
						. '<input name="' . $n . '[position]" value="' . esc_attr( $v['position'] ) . '" placeholder="Place" aria-label="Place" inputmode="numeric" size="4"> '
						. '<select name="' . $n . '[outcome]" aria-label="What happened">' . $opts . '</select></fieldset>';
				}
				$out .= '<button class="ssm-btn ssm-btn-secondary" name="do" value="save">Save draft</button> <button class="ssm-btn" name="do" value="submit">Submit results</button></form></details>';
			}
		}
		return $out . '</section>';
	}
}
