<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Repository\{EditionRepository, LookupRepository};
use SchoolSportsMeet\Services\EntryService;

defined( 'ABSPATH' ) || exit;

/** Sports Meet > Entry rules, for the current meet. */
final class EntryRulesScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'Entry rules', 'Entry rules', 'ssm_manage_settings', 'ssm-entry-rules', array( $this, 'render' ) ), 20 );
		add_action( 'admin_post_ssm_entry_rules', array( $this, 'save' ) );
	}

	public function save(): void {
		if ( ! current_user_can( 'ssm_manage_settings' ) ) {
			wp_die( 'Not allowed.', '', 403 );
		}
		check_admin_referer( 'ssm_entry_rules' );
		$id = absint( $_POST['edition_id'] ?? 0 );
		update_option(
			'ssm_entry_rules_' . $id,
			array(
				'open'        => empty( $_POST['open'] ) ? 0 : 1,
				'cutoff'      => sanitize_text_field( wp_unslash( $_POST['cutoff'] ?? '' ) ),
				'max_age'     => array_map( 'absint', (array) ( $_POST['max_age'] ?? array() ) ),
				'per_athlete' => absint( $_POST['per_athlete'] ?? 0 ),
				'per_house'   => absint( $_POST['per_house'] ?? 2 ),
				'relay_size'  => max( 1, min( 10, absint( $_POST['relay_size'] ?? 4 ) ) ),
				'relay_reserves' => min( 4, absint( $_POST['relay_reserves'] ?? 0 ) ),
				'team_size'     => array_filter( array_map( 'absint', (array) ( $_POST['team_size'] ?? array() ) ) ),
				'team_reserves' => array_map( 'absint', array_filter( (array) ( $_POST['team_reserves'] ?? array() ), 'strlen' ) ),
				'attempts'    => max( 1, min( 6, absint( $_POST['attempts'] ?? 3 ) ) ),
				'type'        => array_map( 'absint', (array) ( $_POST['type'] ?? array() ) ),
			),
			false
		);
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-entry-rules&saved=1' ) );
		exit;
	}

	private function row( string $label, string $name, $value, string $type = 'number' ): void {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"></td></tr>';
	}

	public function render(): void {
		$edition = ( new EditionRepository() )->current();
		echo '<div class="wrap ssm-wrap"><h1>Entry rules</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success"><p>Rules saved.</p></div>';
		}
		if ( ! $edition ) {
			echo '<p>Make a meet current first.</p></div>';
			return;
		}
		$id = (int) $edition['id'];
		$r  = EntryService::rules( $id );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_entry_rules"><input type="hidden" name="edition_id" value="' . $id . '">';
		wp_nonce_field( 'ssm_entry_rules' );
		echo '<table class="form-table"><tr><th>Entries open</th><td><input type="checkbox" name="open" value="1"' . checked( $r['open'], 1, false ) . '></td></tr>';
		$this->row( 'Age cut-off', 'cutoff', $r['cutoff'], 'date' );
		foreach ( ( new LookupRepository( 'age_groups' ) )->for_edition( $id, false ) as $g ) {
			$this->row( 'Oldest age allowed: ' . $g['name'], 'max_age[' . $g['id'] . ']', $r['max_age'][ $g['id'] ] ?? '' );
		}
		$this->row( 'Athletes per house per event', 'per_house', $r['per_house'] );
		foreach ( ( new LookupRepository( 'event_types' ) )->for_edition( $id, false ) as $t ) {
			$this->row( 'Different limit for ' . $t['name'] . ' (0 = same)', 'type[' . $t['id'] . ']', $r['type'][ $t['id'] ] ?? 0 );
		}
		foreach ( ( new LookupRepository( 'event_types' ) )->for_edition( $id, false ) as $t ) {
			if ( (int) $t['is_relay'] ) {
				$this->row( 'Players in a ' . $t['name'] . ' team (empty = default)', 'team_size[' . $t['id'] . ']', $r['team_size'][ $t['id'] ] ?? '' );
				$this->row( 'Reserves for ' . $t['name'] . ' (empty = default)', 'team_reserves[' . $t['id'] . ']', $r['team_reserves'][ $t['id'] ] ?? '' );
			}
		}
		$this->row( 'Default team size', 'relay_size', $r['relay_size'] ?? 4 );
		$this->row( 'Default reserves allowed', 'relay_reserves', $r['relay_reserves'] ?? 0 );
		$this->row( 'Attempts for jumps and throws', 'attempts', $r['attempts'] ?? 3 );
		$this->row( 'Events per athlete (0 = no limit)', 'per_athlete', $r['per_athlete'] );
		echo '</table>';
		submit_button( 'Save rules' );
		echo '</form></div>';
	}
}
