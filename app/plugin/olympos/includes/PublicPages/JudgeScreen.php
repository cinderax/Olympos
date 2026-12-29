<?php
namespace SchoolSportsMeet\PublicPages;

use SchoolSportsMeet\Repository\{AttemptRepository, EditionRepository, EventRepository, HouseRepository, LookupRepository, ResultRepository, ResultSetRepository, RoundRepository, StartListRepository};
use SchoolSportsMeet\Domain\Scoring\{Attempts, HighJump, PlaceAssigner};
use SchoolSportsMeet\Services\{DrawService, EntryService, JudgeService, ResultService};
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
			$row      = (array) $row;
			$attempts = array_map( 'sanitize_text_field', (array) ( $row['attempts'] ?? array() ) );
			$jumps    = array_map( 'sanitize_text_field', (array) ( $row['jumps'] ?? array() ) );
			$rows[]   = array_map( 'sanitize_text_field', array_filter( $row, 'is_scalar' ) ) + array( 'attempts' => $attempts ) + ( $jumps ? array( 'jumps' => $jumps ) : array() );
		}
		if ( 'bars' === ( $_POST['do'] ?? '' ) && JudgeService::may_enter( $round ) ) {
			$bars = array();
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_POST['bars'] ?? '' ) ) ) as $text ) {
				$value = Performance::parse( trim( $text ), 'height' )[0];
				if ( $value ) {
					$bars[] = $value;
				}
			}
			sort( $bars );
			update_option( 'ssm_bars_' . $round, array_slice( array_unique( $bars ), 0, 18 ), false );
			wp_safe_redirect( wp_get_referer() ?: home_url( '/' ) );
			exit;
		}
		$submit = 'submit' === ( $_POST['do'] ?? '' );
		$error  = ( new JudgeService() )->record( $round, $rows, absint( $_POST['version'] ?? 0 ), $submit );
		set_transient( 'ssm_judge_msg_' . get_current_user_id(), array( $error ?: ( $submit ? 'Sent to the meet teacher.' : 'Draft saved.' ), '' === $error, $round, $error ? array_column( $rows, null, 'competitor' ) : array() ), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( wp_get_referer() ?: home_url( '/' ) );
		exit;
	}

	private static function attempt_fields( string $n, int $count, array $typed ): string {
		$out = '';
		for ( $i = 0; $i < $count; $i++ ) {
			$out .= '<input name="' . $n . '[attempts][' . $i . ']" value="' . esc_attr( (string) ( $typed[ $i ] ?? '' ) ) . '" size="6" placeholder="Try ' . ( $i + 1 ) . '" aria-label="Attempt ' . ( $i + 1 ) . '"> ';
		}
		return $out . '<small style="display:block">x = foul, - = pass</small>';
	}

	private static function jump_fields( string $n, array $bars, array $card ): string {
		$out = '';
		foreach ( $bars as $height ) {
			$out .= '<label>' . esc_html( Performance::format( $height, 'height' ) ) . ' <select name="' . $n . '[jumps][' . (int) $height . ']">';
			foreach ( HighJump::MARKS as $mark ) {
				$out .= '<option value="' . esc_attr( $mark ) . '"' . selected( $card[ $height ] ?? '', $mark, false ) . '>' . esc_html( $mark ) . '</option>';
			}
			$out .= '</select></label> ';
		}
		return $out . '<br>';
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
		wp_enqueue_script( 'ssm-judge', plugins_url( 'assets/judge.js', dirname( __DIR__ ) ), array(), SSM_VERSION, true );
		$out = '<section class="ssm-card" id="ssm-judge"' . '><h2 class="ssm-heading">Your events</h2><p id="ssm-offline" class="ssm-note" role="alert" hidden>No signal. Keep this page open; what you type is kept on this phone. Send it when the signal returns.</p>';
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
				// Places that only repeat what the marks give are left blank, so edits recalculate them.
				$values = array();
				foreach ( $set ? ( new ResultRepository() )->for_set( (int) $set['id'] ) : array() as $r ) {
					if ( null !== $r['performance_value'] && 'finished' === $r['outcome'] ) {
						$values[ (int) ( $r['team_id'] ?: $r['participant_id'] ) ] = (int) $r['performance_value'];
					}
				}
				$distance = 'distance' === $type['measure'];
				$tries    = $distance && $set ? ( new AttemptRepository() )->for_set( (int) $set['id'] ) : array();
				$high     = 'height' === $type['measure'];
				$bars     = $high ? array_map( 'intval', (array) get_option( 'ssm_bars_' . $id, array() ) ) : array();
				$cards    = array();
				foreach ( $high && $set ? ( new AttemptRepository() )->for_set( (int) $set['id'] ) : array() as $key => $list ) {
					foreach ( $list as $entry ) {
						list( $height, $mark )      = array_pad( explode( '=', $entry, 2 ), 2, '' );
						$cards[ $key ][ (int) $height ] = $mark;
					}
				}
				$auto     = $high ? array_map( fn( $r ) => $r['place'], HighJump::rank( $cards ) ) : ( $distance
					? Attempts::places( array_map( fn( $list ) => array_values( array_filter( array_map( fn( $v ) => Performance::parse( (string) $v, 'distance' )[0] ?? null, $list ) ) ), $tries ) )
					: PlaceAssigner::from_performances( $values, 'lowest_wins' === $type['rank_order'] ) );
				$manual = false;
				foreach ( $saved as $key => $v ) {
					$manual = $manual || ( '' !== $v['position'] && (int) $v['position'] !== (int) ( $auto[ $key ] ?? 0 ) );
				}
				foreach ( $saved as $key => $v ) {
					$saved[ $key ]['position'] = $manual ? $v['position'] : '';
					$saved[ $key ]['attempts'] = $tries[ $key ] ?? array( $v['performance'] );
					$saved[ $key ]['jumps']    = $cards[ $key ] ?? array();
				}
				$attempts = (int) ( EntryService::rules( (int) $edition['id'] )['attempts'] ?? 3 );
				$names    = DrawService::labels( $e, array_column( $list, 'competitor_id' ), (string) $edition['name_display'] );
				$out  .= '<form class="ssm-judge-form" data-key="ssm:' . (int) $user->ID . ':' . $id . ':' . (int) ( $set['row_version'] ?? 0 ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_judge"><input type="hidden" name="round_id" value="' . $id . '"><input type="hidden" name="version" value="' . (int) ( $set['row_version'] ?? 0 ) . '">' . wp_nonce_field( 'ssm_judge', '_wpnonce', true, false );
				if ( $high ) {
					$out .= '<p><label>Bar heights, e.g. 1.20, 1.25, 1.30 <input name="bars" value="' . esc_attr( implode( ', ', array_map( fn( $h ) => Performance::format( $h, 'height' ), $bars ) ) ) . '"></label> <button class="ssm-btn ssm-btn-secondary" name="do" value="bars">Set bars</button> <small>Save a draft before changing bars.</small></p>';
				}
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
						. ( $distance ? self::attempt_fields( $n, $attempts, (array) ( $v['attempts'] ?? array() ) ) : ( $high ? self::jump_fields( $n, $bars, (array) ( $v['jumps'] ?? array() ) ) : ( 'none' === $type['measure'] ? '' : '<input name="' . $n . '[performance]" value="' . esc_attr( $v['performance'] ) . '" placeholder="Result" aria-label="Result" inputmode="decimal"> ' ) ) )
						. '<input name="' . $n . '[position]" value="' . esc_attr( $v['position'] ) . '" placeholder="Place (auto)" aria-label="Place" inputmode="numeric" size="4"> '
						. '<select name="' . $n . '[outcome]" aria-label="What happened">' . $opts . '</select></fieldset>';
				}
				$out .= '<button class="ssm-btn ssm-btn-secondary" name="do" value="save">Save draft</button> <button class="ssm-btn" name="do" value="submit">Submit results</button></form></details>';
			}
		}
		return $out . '</section>';
	}
}
