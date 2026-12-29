<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Services\EditionService;
use SchoolSportsMeet\Services\HouseService;

defined( 'ABSPATH' ) || exit;

final class HousesPage extends AbstractPage {

	private const PAGE = 'ssm-houses';

	public function __construct(
		private EditionRepository $editions,
		private HouseRepository $houses,
		private HouseService $service
	) {}

	public function register(): void {
		add_action( 'admin_post_ssm_save_house', array( $this, 'handle_save' ) );
		add_action( 'admin_post_ssm_toggle_house', array( $this, 'handle_toggle' ) );
		add_action( 'admin_post_ssm_delete_house', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_ssm_copy_houses', array( $this, 'handle_copy' ) );
	}

	public function render(): void {
		$this->require_cap( Capabilities::ACCESS );

		echo '<div class="wrap ssm-wrap"><h1>Houses</h1>';
		Flash::render();

		$all = $this->editions->all();
		if ( ! $all ) {
			echo '<p>Create an edition first. Houses belong to an edition.</p></div>';
			return;
		}

		$selected = $this->get_int( 'edition_id' );
		$edition  = $selected ? $this->editions->find( $selected ) : $this->editions->current();
		if ( null === $edition ) {
			$edition = $all[0];
		}
		$edition_id = (int) $edition['id'];
		$read_only  = 'archived' === $edition['status'];
		$can        = current_user_can( Capabilities::MANAGE_HOUSES ) && ! $read_only;

		$this->render_picker( $all, $edition_id );
		if ( $read_only ) {
			echo '<div class="notice notice-info inline"><p>This edition is archived and read-only.</p></div>';
		}

		$houses = $this->houses->for_edition( $edition_id );
		$this->render_list( $houses, $edition, $can );

		if ( $can ) {
			if ( ! $houses ) {
				$this->render_copy( $all, $edition_id );
			}
			$editing = $this->get_int( 'house_id' ) ? $this->houses->find( $this->get_int( 'house_id' ) ) : null;
			if ( null !== $editing && (int) $editing['edition_id'] !== $edition_id ) {
				$editing = null;
			}
			$this->render_form( $edition_id, $editing );
		}
		echo '</div>';
	}

	/** @param array<int, array<string, mixed>> $all */
	private function render_picker( array $all, int $edition_id ): void {
		echo '<form method="get" class="ssm-picker"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		echo '<label for="ssm-edition-pick">Edition </label><select id="ssm-edition-pick" name="edition_id" onchange="this.form.submit()">';
		foreach ( $all as $row ) {
			echo '<option value="' . esc_attr( (string) $row['id'] ) . '"' . selected( $edition_id, (int) $row['id'], false ) . '>' . esc_html( $row['title'] . ' (' . $row['edition_year'] . ')' ) . '</option>';
		}
		echo '</select> <noscript><button class="button">Show</button></noscript></form>';
	}

	/**
	 * @param array<int, array<string, mixed>> $houses
	 * @param array<string, mixed>             $edition
	 */
	private function render_list( array $houses, array $edition, bool $can ): void {
		if ( ! $houses ) {
			echo '<p>No houses in this edition yet.</p>';
			return;
		}
		$edition_id = (int) $edition['id'];
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>Order</th><th>Colour</th><th>Emblem</th><th>House</th><th>Code</th><th>Captain</th><th>Status</th>' . ( $can ? '<th>Actions</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( $houses as $house ) {
			$id = (int) $house['id'];
			echo '<tr><td>' . esc_html( (string) $house['sort_order'] ) . '</td>';
			echo '<td><span class="ssm-swatch" style="background:' . esc_attr( (string) $house['colour'] ) . '" title="' . esc_attr( (string) $house['colour'] ) . '"></span></td>';
			echo '<td>' . ( $house['emblem_id'] ? wp_get_attachment_image( (int) $house['emblem_id'], array( 40, 40 ) ) : '—' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td><strong>' . esc_html( (string) $house['name'] ) . '</strong>' . ( $house['motto'] ? '<br><em>' . esc_html( (string) $house['motto'] ) . '</em>' : '' ) . '</td>';
			echo '<td>' . esc_html( (string) $house['short_code'] ) . '</td>';
			echo '<td>' . esc_html( (string) ( $house['captain_name'] ?: '—' ) ) . '</td>';
			echo '<td>' . esc_html( (int) $house['is_active'] ? 'Active' : 'Inactive' ) . '</td>';
			if ( $can ) {
				echo '<td class="ssm-actions"><a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'house_id' => $id ) ) ) . '">Edit</a>';
				$this->action_button( 'ssm_toggle_house', 'ssm_toggle_house', array( 'id' => $id, 'edition_id' => $edition_id, 'active' => (int) $house['is_active'] ? 0 : 1 ), (int) $house['is_active'] ? 'Deactivate' : 'Activate' );
				if ( 'setup' === $edition['status'] ) {
					$this->action_button( 'ssm_delete_house', 'ssm_delete_house', array( 'id' => $id, 'edition_id' => $edition_id ), 'Delete', 'button-link button-link-delete', 'Delete this house?' );
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/** @param array<int, array<string, mixed>> $all */
	private function render_copy( array $all, int $edition_id ): void {
		$sources = array();
		$counts  = $this->houses->counts_by_edition();
		foreach ( $all as $row ) {
			if ( (int) $row['id'] !== $edition_id && ! empty( $counts[ (int) $row['id'] ] ) ) {
				$sources[] = $row;
			}
		}
		if ( ! $sources ) {
			return;
		}
		echo '<div class="ssm-card"><h2>Copy houses from another edition</h2><p>Saves retyping. Captains are not copied.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_copy_houses">';
		wp_nonce_field( 'ssm_copy_houses' );
		echo '<input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '"><select name="source_id">';
		foreach ( $sources as $row ) {
			echo '<option value="' . esc_attr( (string) $row['id'] ) . '">' . esc_html( $row['title'] . ' (' . $row['edition_year'] . ')' ) . '</option>';
		}
		echo '</select> ';
		submit_button( 'Copy houses', 'secondary', 'submit', false );
		echo '</form></div>';
	}

	/** @param array<string, mixed>|null $house */
	private function render_form( int $edition_id, ?array $house ): void {
		$values = Flash::pull_input( 'house' ) ?? array(
			'name'              => $house['name'] ?? '',
			'short_code'        => $house['short_code'] ?? '',
			'colour'            => $house['colour'] ?? '#2271b1',
			'emblem_id'         => $house['emblem_id'] ?? 0,
			'motto'             => $house['motto'] ?? '',
			'description'       => $house['description'] ?? '',
			'captain_name'      => $house['captain_name'] ?? '',
			'vice_captain_name' => $house['vice_captain_name'] ?? '',
			'sort_order'        => $house['sort_order'] ?? '',
		);
		$house_id = $house ? (int) $house['id'] : 0;

		echo '<div class="ssm-card"><h2>' . esc_html( $house ? 'Edit house' : 'Add house' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-form"><input type="hidden" name="action" value="ssm_save_house">';
		wp_nonce_field( 'ssm_save_house' );
		echo '<input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '">';
		echo '<input type="hidden" name="id" value="' . esc_attr( (string) $house_id ) . '">';
		echo '<input type="hidden" name="row_version" value="' . esc_attr( (string) ( $house['row_version'] ?? 0 ) ) . '">';
		echo '<table class="form-table" role="presentation">';

		$this->text_row( 'name', 'House name', (string) $values['name'], 'required maxlength="100"' );
		$this->text_row( 'short_code', 'Short code', (string) $values['short_code'], 'required maxlength="10"', 'Letters and numbers, up to 10. Shown in tables.' );
		echo '<tr><th><label for="ssm-colour">Colour</label></th><td><input type="color" id="ssm-colour" name="colour" value="' . esc_attr( (string) $values['colour'] ) . '"></td></tr>';

		$emblem = (int) $values['emblem_id'];
		echo '<tr><th>Emblem</th><td><input type="hidden" id="ssm-emblem-id" name="emblem_id" value="' . esc_attr( (string) $emblem ) . '">';
		echo '<div id="ssm-emblem-preview">' . ( $emblem ? wp_get_attachment_image( $emblem, array( 80, 80 ) ) : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<button type="button" class="button ssm-emblem-select">Choose image</button> <button type="button" class="button-link ssm-emblem-clear">Remove</button></td></tr>';

		$this->text_row( 'motto', 'Motto', (string) $values['motto'], 'maxlength="255"' );
		$this->text_row( 'captain_name', 'House captain', (string) $values['captain_name'], 'maxlength="120"' );
		$this->text_row( 'vice_captain_name', 'Vice captain', (string) $values['vice_captain_name'], 'maxlength="120"' );
		$this->text_row( 'sort_order', 'Display order', (string) $values['sort_order'], 'type="number" min="0"', 'Lower numbers appear first. Leave empty to add at the end.' );

		echo '<tr><th><label for="ssm-hdesc">Description</label></th><td><textarea id="ssm-hdesc" name="description" rows="3" class="large-text">' . esc_textarea( (string) $values['description'] ) . '</textarea></td></tr></table>';
		submit_button( $house ? 'Save house' : 'Add house' );
		if ( $house ) {
			echo '<a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) ) . '">Cancel</a>';
		}
		echo '</form></div>';
	}

	private function text_row( string $name, string $label, string $value, string $attrs = '', string $help = '' ): void {
		$type = false !== strpos( $attrs, 'type="number"' ) ? '' : ' type="text"';
		echo '<tr><th><label for="ssm-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><input' . $type . ' id="ssm-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" class="regular-text" value="' . esc_attr( $value ) . '" ' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	public function handle_save(): void {
		$this->require_cap( Capabilities::MANAGE_HOUSES );
		check_admin_referer( 'ssm_save_house' );

		$edition_id = $this->post_int( 'edition_id' );
		$id         = $this->post_int( 'id' );
		$input      = array(
			'name'              => $this->post( 'name' ),
			'short_code'        => $this->post( 'short_code' ),
			'colour'            => $this->post( 'colour' ),
			'emblem_id'         => $this->post_int( 'emblem_id' ),
			'motto'             => $this->post( 'motto' ),
			'description'       => $this->post_textarea( 'description' ),
			'captain_name'      => $this->post( 'captain_name' ),
			'vice_captain_name' => $this->post( 'vice_captain_name' ),
			'sort_order'        => $this->post( 'sort_order' ),
		);

		$result = $id ? $this->service->update( $id, $input, $this->post_int( 'row_version' ) ) : $this->service->create( $edition_id, $input );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			Flash::store_input( 'house', $input );
			$this->redirect( $this->url( self::PAGE, array_filter( array( 'edition_id' => $edition_id, 'house_id' => $id ) ) ) );
		}
		Flash::add( 'success', $id ? 'House updated.' : 'House added.' );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) );
	}

	public function handle_toggle(): void {
		$this->require_cap( Capabilities::MANAGE_HOUSES );
		check_admin_referer( 'ssm_toggle_house' );

		$result = $this->service->set_active( $this->post_int( 'id' ), (bool) $this->post_int( 'active' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'House updated.' : $result->errors );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ) ) ) );
	}

	public function handle_delete(): void {
		$this->require_cap( Capabilities::MANAGE_HOUSES );
		check_admin_referer( 'ssm_delete_house' );

		$result = $this->service->delete( $this->post_int( 'id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'House deleted.' : $result->errors );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ) ) ) );
	}

	public function handle_copy(): void {
		$this->require_cap( Capabilities::MANAGE_HOUSES );
		check_admin_referer( 'ssm_copy_houses' );

		$result = $this->service->copy_from_edition( $this->post_int( 'source_id' ), $this->post_int( 'edition_id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? sprintf( '%d houses copied.', (int) $result->data['copied'] ) : $result->errors );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ) ) ) );
	}
}
