<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\{EditionRepository, HouseRepository, LookupRepository, ParticipantRepository};
use SchoolSportsMeet\Services\{AwardService, ChampionService};

defined( 'ABSPATH' ) || exit;

/** Sports Meet > Champions: the school's champion rules, current leaders and bonus points. */
final class ChampionsScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'Champions', 'Champions', Capabilities::VIEW_PARTICIPANTS, 'ssm-champions', array( $this, 'render' ) ), 20 );
		add_action( 'admin_post_ssm_champion', array( $this, 'save' ) );
	}

	private static function edition_id(): int {
		return (int) ( ( new EditionRepository() )->current()['id'] ?? 0 );
	}

	public function save(): void {
		if ( ! current_user_can( Capabilities::VIEW_PARTICIPANTS ) ) {
			wp_die( 'Not allowed.', '', 403 );
		}
		check_admin_referer( 'ssm_champion' );
		$id   = self::edition_id();
		$post = wp_unslash( $_POST );
		if ( isset( $post['save_rules'] ) ) {
			$error = ( new ChampionService() )->save( $id, (array) ( $post['cat'] ?? array() ) );
		} else {
			$key    = sanitize_text_field( $post['award_key'] ?? '' );
			$points = sanitize_text_field( $post['points'] ?? '' );
			$winner = absint( $post['winner'] ?? 0 );
			$reason = 'Champion bonus';
			$house  = $winner;
			if ( 'athlete' === ( $post['who'] ?? '' ) ) {
				$athlete = ( new ParticipantRepository() )->find( $winner );
				$house   = $athlete && (int) $athlete['edition_id'] === $id ? (int) $athlete['house_id'] : 0;
			}
			$error = ( new AwardService() )->give( $id, $house, $points, $reason, $key . ':' . $winner );
		}
		set_transient( 'ssm_champion_msg_' . get_current_user_id(), $error ?: 'Saved.', MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-champions' ) );
		exit;
	}

	private function form(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_champion">';
		wp_nonce_field( 'ssm_champion' );
	}

	private function rules_form( int $id, array $categories ): void {
		$types = ( new LookupRepository( 'event_types' ) )->for_edition( $id, false );
		$next  = $categories ? max( array_keys( $categories ) ) + 1 : 0;
		echo '<details><summary><strong>Champion rules</strong> (ask the meet teacher, then set them here)</summary>';
		$this->form();
		foreach ( $categories + array( $next => array( 'name' => '', 'who' => 'athlete', 'types' => array(), 'split' => 1, 'method' => 'firsts', 'min_first' => 0 ) ) as $k => $c ) {
			$n = 'cat[' . (int) $k . ']';
			echo '<fieldset style="border:1px solid #ccd0d4;padding:8px 12px;margin:8px 0"><legend>' . ( '' === $c['name'] ? 'Add a category' : esc_html( $c['name'] ) ) . '</legend>';
			echo '<label>Name <input name="' . $n . '[name]" value="' . esc_attr( $c['name'] ) . '" placeholder="e.g. Track champion"></label> (clear the name to delete)<p>Counts these event types: ';
			foreach ( $types as $t ) {
				echo '<label style="margin-right:1em"><input type="checkbox" name="' . $n . '[types][]" value="' . (int) $t['id'] . '"' . checked( in_array( (int) $t['id'], $c['types'], true ), true, false ) . '> ' . esc_html( $t['name'] ) . '</label>';
			}
			echo '</p><p><label>Winner is <select name="' . $n . '[who]"><option value="athlete"' . selected( $c['who'], 'athlete', false ) . '>an athlete</option><option value="house"' . selected( $c['who'], 'house', false ) . '>a house (team champion)</option></select></label> ';
			echo '<label>Decided by <select name="' . $n . '[method]"><option value="firsts"' . selected( $c['method'], 'firsts', false ) . '>most 1st places, then 2nd, then 3rd</option><option value="points"' . selected( $c['method'], 'points', false ) . '>most points, then places</option></select></label> ';
			echo '<label>1st places needed <input type="number" min="0" style="width:4em" name="' . $n . '[min_first]" value="' . (int) $c['min_first'] . '"></label> ';
			echo '<label><input type="checkbox" name="' . $n . '[split]" value="1"' . checked( $c['split'], 1, false ) . '> One per age group and division</label></p></fieldset>';
		}
		echo '<p><button class="button button-primary" name="save_rules" value="1">Save rules</button></p></form></details>';
	}

	public function render(): void {
		echo '<div class="wrap ssm-wrap"><h1>Champions</h1>';
		$msg = get_transient( 'ssm_champion_msg_' . get_current_user_id() );
		if ( $msg ) {
			delete_transient( 'ssm_champion_msg_' . get_current_user_id() );
			echo '<div class="notice notice-info"><p>' . esc_html( $msg ) . '</p></div>';
		}
		$id = self::edition_id();
		if ( ! $id ) {
			echo '<p>Make a meet current first.</p></div>';
			return;
		}
		$categories = ChampionService::categories( $id );
		if ( current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			$this->rules_form( $id, $categories );
		}
		echo '<p>Leaders from approved results. Bonus points are given only when you press Give.</p>';
		$ages   = array_column( ( new LookupRepository( 'age_groups' ) )->for_edition( $id ), 'name', 'id' );
		$divs   = array_column( ( new LookupRepository( 'divisions' ) )->for_edition( $id ), 'name', 'id' );
		$houses = array_column( ( new HouseRepository() )->for_edition( $id, false ), 'name', 'id' );
		foreach ( $categories as $k => $c ) {
			echo '<h2>' . esc_html( $c['name'] ) . '</h2>';
			$groups = ChampionService::leaders( $id, $c );
			if ( ! $groups ) {
				echo '<p>No one qualifies yet.</p>';
			}
			foreach ( $groups as $group => $rows ) {
				list( $age, $div ) = array_pad( explode( ':', (string) $group ), 2, '' );
				$people            = 'athlete' === $c['who'] ? ( new ParticipantRepository() )->find_many( array_column( $rows, 'id' ) ) : array();
				if ( 'all' !== $group ) {
					echo '<h3>' . esc_html( trim( ( $ages[ $age ] ?? 'All ages' ) . ' ' . ( $divs[ $div ] ?? '' ) ) ) . '</h3>';
				}
				echo '<table class="widefat striped"><thead><tr><th>Rank</th><th>Name</th><th>1st</th><th>2nd</th><th>3rd</th><th>Points</th><th>Bonus to house</th></tr></thead><tbody>';
				foreach ( array_slice( $rows, 0, 5 ) as $r ) {
					$name = 'athlete' === $c['who'] ? ( $people[ $r['id'] ]['display_name'] ?? '?' ) : ( $houses[ $r['id'] ] ?? '?' );
					echo '<tr><td>' . (int) $r['rank'] . '</td><td>' . esc_html( $name ) . '</td><td>' . (int) $r['gold'] . '</td><td>' . (int) $r['silver'] . '</td><td>' . (int) $r['bronze'] . '</td><td>' . esc_html( (string) ( $r['points'] / 100 ) ) . '</td><td>';
					if ( 1 === $r['rank'] && current_user_can( Capabilities::APPROVE_RESULTS ) ) {
						$this->form();
						echo '<input type="hidden" name="winner" value="' . (int) $r['id'] . '"><input type="hidden" name="who" value="' . esc_attr( $c['who'] ) . '"><input type="hidden" name="award_key" value="' . esc_attr( 'champion:' . $k . ':' . $group ) . '"><input name="points" size="5" placeholder="Points" required> <button class="button">Give</button></form>';
					}
					echo '</td></tr>';
				}
				echo '</tbody></table>';
			}
		}
		echo '</div>';
	}
}
