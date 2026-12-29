<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Services\LookupService;
use SchoolSportsMeet\Services\SetupCopyService;

defined( 'ABSPATH' ) || exit;

/** Event types, age groups, divisions and venues for one edition. */
final class SetupPage extends AbstractPage {

	private const PAGE = 'ssm-setup';

	/** @param array<string, LookupRepository> $lookups */
	public function __construct(
		private EditionRepository $editions,
		private array $lookups,
		private LookupService $service,
		private SetupCopyService $copier
	) {}

	public function register(): void {
		add_action( 'admin_post_ssm_save_lookup', array( $this, 'handle_save' ) );
		add_action( 'admin_post_ssm_toggle_lookup', array( $this, 'handle_toggle' ) );
		add_action( 'admin_post_ssm_delete_lookup', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_ssm_copy_setup', array( $this, 'handle_copy' ) );
	}

	public function render(): void {
		$this->require_cap( Capabilities::ACCESS );

		echo '<div class="wrap ssm-wrap"><h1>Event Setup</h1>';
		Flash::render();

		[ $edition, $all ] = $this->resolve_edition( $this->editions );
		if ( null === $edition ) {
			echo '<p>Create an edition first.</p></div>';
			return;
		}
		$edition_id = (int) $edition['id'];
		$kind       = $this->get_key( 'tab', 'event_types' );
		if ( ! isset( LookupService::KINDS[ $kind ] ) ) {
			$kind = 'event_types';
		}
		$read_only = 'archived' === $edition['status'];
		$can       = current_user_can( Capabilities::MANAGE_EVENTS ) && ! $read_only;

		$this->render_edition_picker( self::PAGE, $all, $edition_id, array( 'tab' => $kind ) );
		if ( $read_only ) {
			echo '<div class="notice notice-info inline"><p>This edition is archived and read-only.</p></div>';
		}
		echo '<p class="description">Define these first. Events pick from them, and CSV files must use exactly these names.</p>';
		$this->render_tabs( $edition_id, $kind );

		if ( $can && $this->copier->is_empty( $edition_id ) ) {
			$this->render_copy( $all, $edition_id );
		}
		$this->render_list( $kind, $edition_id, $can );
		if ( $can ) {
			$item = $this->get_int( 'item' ) ? $this->lookups[ $kind ]->find( $this->get_int( 'item' ) ) : null;
			if ( null !== $item && (int) $item['edition_id'] !== $edition_id ) {
				$item = null;
			}
			$this->render_form( $kind, $edition_id, $item );
		}
		echo '</div>';
	}

	private function render_tabs( int $edition_id, string $active ): void {
		echo '<h2 class="nav-tab-wrapper">';
		foreach ( LookupService::KINDS as $kind => $labels ) {
			$count = $this->lookups[ $kind ]->count_for_edition( $edition_id );
			echo '<a class="nav-tab' . ( $kind === $active ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'tab' => $kind ) ) ) . '">' . esc_html( $labels[1] . ' (' . $count . ')' ) . '</a>';
		}
		echo '</h2>';
	}

	/** @param array<int, array<string, mixed>> $all */
	private function render_copy( array $all, int $edition_id ): void {
		$sources = array();
		foreach ( $all as $row ) {
			if ( (int) $row['id'] !== $edition_id && $this->copier->has_content( (int) $row['id'] ) ) {
				$sources[ (int) $row['id'] ] = $row['title'] . ' (' . $row['edition_year'] . ')';
			}
		}
		if ( ! $sources ) {
			return;
		}
		echo '<div class="ssm-card"><h2>Copy from a previous edition</h2><p>Copies event types, age groups, divisions, venues, events and rounds. Timetable times are not copied.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_copy_setup">';
		wp_nonce_field( 'ssm_copy_setup' );
		echo '<input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '"><select name="source_id">' . $this->options_html( $sources, '' ) . '</select> '; // phpcs:ignore WordPress.Security.EscapeOutput
		submit_button( 'Copy setup', 'secondary', 'submit', false );
		echo '</form></div>';
	}

	private function render_list( string $kind, int $edition_id, bool $can ): void {
		$rows = $this->lookups[ $kind ]->for_edition( $edition_id );
		if ( ! $rows ) {
			echo '<p>Nothing here yet.</p>';
			return;
		}
		$is_type = 'event_types' === $kind;
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>Order</th><th>Name</th>' . ( $is_type ? '<th>Measured by</th><th>Relay</th>' : '' ) . '<th>Used by</th><th>Status</th>' . ( $can ? '<th>Actions</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$id   = (int) $row['id'];
			$used = $this->service->usage( $kind, $id );
			echo '<tr><td>' . esc_html( (string) $row['sort_order'] ) . '</td><td><strong>' . esc_html( (string) $row['name'] ) . '</strong></td>';
			if ( $is_type ) {
				echo '<td>' . esc_html( LookupService::MEASURES[ $row['measure'] ] ?? (string) $row['measure'] ) . '</td><td>' . ( (int) $row['is_relay'] ? 'Yes' : 'No' ) . '</td>';
			}
			echo '<td>' . esc_html( (string) $used ) . '</td><td>' . esc_html( (int) $row['is_active'] ? 'Active' : 'Inactive' ) . '</td>';
			if ( $can ) {
				$fields = array( 'kind' => $kind, 'id' => $id, 'edition_id' => $edition_id );
				echo '<td class="ssm-actions"><a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'tab' => $kind, 'item' => $id ) ) ) . '">Edit</a>';
				$this->action_button( 'ssm_toggle_lookup', 'ssm_toggle_lookup', $fields + array( 'active' => (int) $row['is_active'] ? 0 : 1 ), (int) $row['is_active'] ? 'Deactivate' : 'Activate' );
				if ( 0 === $used ) {
					$this->action_button( 'ssm_delete_lookup', 'ssm_delete_lookup', $fields, 'Delete', 'button-link button-link-delete', 'Delete this item?' );
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/** @param array<string, mixed>|null $item */
	private function render_form( string $kind, int $edition_id, ?array $item ): void {
		$labels = LookupService::KINDS[ $kind ];
		$values = Flash::pull_input( 'lookup_' . $kind ) ?? array(
			'name'       => $item['name'] ?? '',
			'sort_order' => $item['sort_order'] ?? '',
			'measure'    => $item['measure'] ?? 'time',
			'is_relay'   => $item['is_relay'] ?? 0,
		);
		$item_id = $item ? (int) $item['id'] : 0;

		echo '<div class="ssm-card"><h2>' . esc_html( ( $item ? 'Edit ' : 'Add ' ) . strtolower( $labels[0] ) ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-form"><input type="hidden" name="action" value="ssm_save_lookup">';
		wp_nonce_field( 'ssm_save_lookup' );
		echo '<input type="hidden" name="kind" value="' . esc_attr( $kind ) . '"><input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '">';
		echo '<input type="hidden" name="id" value="' . esc_attr( (string) $item_id ) . '"><input type="hidden" name="row_version" value="' . esc_attr( (string) ( $item['row_version'] ?? 0 ) ) . '">';
		echo '<table class="form-table" role="presentation">';

		$name_help = array(
			'event_types' => 'For example: 100 m, 4 x 100 m Relay, Long Jump.',
			'age_groups'  => 'For example: Under 13, Under 15, Open.',
			'divisions'   => 'For example: Boys, Girls, Mixed.',
			'venues'      => 'For example: Main track, Long jump pit.',
		);
		$this->row_text( 'name', 'Name', (string) $values['name'], 'required maxlength="100"', $name_help[ $kind ] );
		if ( 'event_types' === $kind ) {
			$this->row_select( 'measure', 'Measured by', LookupService::MEASURES, (string) $values['measure'], 'Decides who wins: the lowest time, or the highest distance, height or points.' );
			echo '<tr><th>Relay</th><td><label><input type="checkbox" name="is_relay" value="1"' . checked( (bool) $values['is_relay'], true, false ) . '> A team event (relay)</label></td></tr>';
		}
		$this->row_text( 'sort_order', 'Display order', (string) $values['sort_order'], 'min="0"', 'Lower numbers first. Leave empty to add at the end.', 'number' );
		echo '</table>';
		submit_button( $item ? 'Save changes' : 'Add' );
		if ( $item ) {
			echo '<a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'tab' => $kind ) ) ) . '">Cancel</a>';
		}
		echo '</form></div>';
	}

	public function handle_save(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_save_lookup' );

		$kind       = $this->post( 'kind' );
		$edition_id = $this->post_int( 'edition_id' );
		$id         = $this->post_int( 'id' );
		$input      = array(
			'name'       => $this->post( 'name' ),
			'sort_order' => $this->post( 'sort_order' ),
			'measure'    => $this->post( 'measure' ),
			'is_relay'   => $this->post_bool( 'is_relay' ) ? 1 : 0,
		);

		$result = $id ? $this->service->update( $kind, $id, $input, $this->post_int( 'row_version' ) ) : $this->service->create( $kind, $edition_id, $input );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			Flash::store_input( 'lookup_' . $kind, $input );
			$this->redirect( $this->url( self::PAGE, array_filter( array( 'edition_id' => $edition_id, 'tab' => $kind, 'item' => $id ) ) ) );
		}
		Flash::add( 'success', $id ? 'Saved.' : 'Added.' );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'tab' => $kind ) ) );
	}

	public function handle_toggle(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_toggle_lookup' );

		$kind   = $this->post( 'kind' );
		$result = $this->service->set_active( $kind, $this->post_int( 'id' ), (bool) $this->post_int( 'active' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Updated.' : $result->errors );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ), 'tab' => $kind ) ) );
	}

	public function handle_delete(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_delete_lookup' );

		$kind   = $this->post( 'kind' );
		$result = $this->service->delete( $kind, $this->post_int( 'id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Deleted.' : $result->errors );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ), 'tab' => $kind ) ) );
	}

	public function handle_copy(): void {
		$this->require_cap( Capabilities::MANAGE_EVENTS );
		check_admin_referer( 'ssm_copy_setup' );

		$result = $this->copier->copy( $this->post_int( 'source_id' ), $this->post_int( 'edition_id' ) );
		Flash::add(
			$result->ok ? 'success' : 'error',
			$result->ok ? sprintf( 'Copied %d setup items, %d events and %d rounds.', $result->data['lists'], $result->data['events'], $result->data['rounds'] ) : $result->errors
		);
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ) ) ) );
	}
}
