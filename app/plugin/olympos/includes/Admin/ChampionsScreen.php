<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Domain\Scoring\Champions;
use SchoolSportsMeet\Services\AwardService;
use SchoolSportsMeet\Repository\{EditionRepository, LookupRepository, ParticipantRepository, ResultRepository};

defined( 'ABSPATH' ) || exit;

/** Sports Meet > Champions: a medal report to help the committee decide. Awards no points. */
final class ChampionsScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'Champions', 'Champions', Capabilities::VIEW_PARTICIPANTS, 'ssm-champions', array( $this, 'render' ) ), 20 );
		add_action( 'admin_post_ssm_champion', array( $this, 'give' ) );
	}

	public function give(): void {
		if ( ! current_user_can( Capabilities::APPROVE_RESULTS ) || ! current_user_can( Capabilities::VIEW_PARTICIPANTS ) ) {
			wp_die( 'Not allowed.', '', 403 );
		}
		check_admin_referer( 'ssm_champion' );
		$id      = (int) ( ( new EditionRepository() )->current()['id'] ?? 0 );
		$athlete = ( new ParticipantRepository() )->find( absint( $_POST['athlete'] ?? 0 ) );
		$group   = sanitize_text_field( wp_unslash( $_POST['group'] ?? '' ) );
		$points  = sanitize_text_field( wp_unslash( $_POST['points'] ?? '' ) );
		$error   = $athlete && (int) $athlete['edition_id'] === $id
			? ( new AwardService() )->give( $id, (int) $athlete['house_id'], $points, 'Champion bonus', 'champion:' . $group . ':' . $athlete['id'] )
			: 'That athlete was not found.';
		set_transient( 'ssm_award_msg_' . get_current_user_id(), $error ?: 'Saved.', MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-awards' ) );
		exit;
	}

	public function render(): void {
		echo '<div class="wrap ssm-wrap"><h1>Individual champions</h1><p>From approved results: most golds, then silvers, then bronzes. The committee decides who gets a bonus; enter the points beside that athlete.</p>';
		$edition = ( new EditionRepository() )->current();
		$id      = (int) ( $edition['id'] ?? 0 );
		$medals  = array_map( fn( $r ) => array( 'group' => $r['grp'], 'id' => (int) $r['participant_id'], 'medal' => $r['medal'] ), $id ? ( new ResultRepository() )->approved_medals( $id ) : array() );
		$ages    = array_column( ( new LookupRepository( 'age_groups' ) )->for_edition( $id ), 'name', 'id' );
		$divs    = array_column( ( new LookupRepository( 'divisions' ) )->for_edition( $id ), 'name', 'id' );
		foreach ( Champions::rank( $medals ) as $group => $rows ) {
			list( $age, $div ) = array_pad( explode( ':', $group ), 2, '' );
			$people            = ( new ParticipantRepository() )->find_many( array_column( $rows, 'id' ) );
			echo '<h2>' . esc_html( trim( ( $ages[ $age ] ?? 'All ages' ) . ' ' . ( $divs[ $div ] ?? '' ) ) ) . '</h2><table class="widefat striped"><thead><tr><th>Rank</th><th>Athlete</th><th>Gold</th><th>Silver</th><th>Bronze</th><th>Bonus to house</th></tr></thead><tbody>';
			foreach ( array_slice( $rows, 0, 10 ) as $r ) {
				echo '<tr><td>' . (int) $r['rank'] . '</td><td>' . esc_html( $people[ $r['id'] ]['display_name'] ?? '?' ) . '</td><td>' . (int) $r['gold'] . '</td><td>' . (int) $r['silver'] . '</td><td>' . (int) $r['bronze'] . '</td><td>';
				if ( current_user_can( Capabilities::APPROVE_RESULTS ) ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_champion"><input type="hidden" name="athlete" value="' . (int) $r['id'] . '"><input type="hidden" name="group" value="' . esc_attr( $group ) . '">';
					wp_nonce_field( 'ssm_champion' );
					echo '<input name="points" size="5" placeholder="Points" required> <button class="button">Give</button></form>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}
}
