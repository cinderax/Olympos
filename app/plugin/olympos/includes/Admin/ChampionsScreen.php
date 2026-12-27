<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Domain\Scoring\Champions;
use SchoolSportsMeet\Repository\{EditionRepository, LookupRepository, ParticipantRepository, ResultRepository};

defined( 'ABSPATH' ) || exit;

/** Sports Meet > Champions: a medal report to help the committee decide. Awards no points. */
final class ChampionsScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'Champions', 'Champions', Capabilities::VIEW_PARTICIPANTS, 'ssm-champions', array( $this, 'render' ) ), 20 );
	}

	public function render(): void {
		echo '<div class="wrap ssm-wrap"><h1>Individual champions</h1><p>From approved results: most golds, then silvers, then bronzes. This report adds no house points.</p>';
		$edition = ( new EditionRepository() )->current();
		$id      = (int) ( $edition['id'] ?? 0 );
		$medals  = array_map( fn( $r ) => array( 'group' => $r['grp'], 'id' => (int) $r['participant_id'], 'medal' => $r['medal'] ), $id ? ( new ResultRepository() )->approved_medals( $id ) : array() );
		$ages    = array_column( ( new LookupRepository( 'age_groups' ) )->for_edition( $id ), 'name', 'id' );
		$divs    = array_column( ( new LookupRepository( 'divisions' ) )->for_edition( $id ), 'name', 'id' );
		foreach ( Champions::rank( $medals ) as $group => $rows ) {
			list( $age, $div ) = array_pad( explode( ':', $group ), 2, '' );
			$people            = ( new ParticipantRepository() )->find_many( array_column( $rows, 'id' ) );
			echo '<h2>' . esc_html( trim( ( $ages[ $age ] ?? 'All ages' ) . ' ' . ( $divs[ $div ] ?? '' ) ) ) . '</h2><table class="widefat striped"><thead><tr><th>Rank</th><th>Athlete</th><th>Gold</th><th>Silver</th><th>Bronze</th></tr></thead><tbody>';
			foreach ( array_slice( $rows, 0, 10 ) as $r ) {
				echo '<tr><td>' . (int) $r['rank'] . '</td><td>' . esc_html( $people[ $r['id'] ]['display_name'] ?? '?' ) . '</td><td>' . (int) $r['gold'] . '</td><td>' . (int) $r['silver'] . '</td><td>' . (int) $r['bronze'] . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}
}
