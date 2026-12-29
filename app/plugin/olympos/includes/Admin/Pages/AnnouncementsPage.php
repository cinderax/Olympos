<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\AnnouncementRepository;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Services\AnnouncementService;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AnnouncementsPage extends AbstractPage {

	private const PAGE = 'ssm-announcements';

	public function __construct(
		private EditionRepository $editions,
		private AnnouncementRepository $announcements,
		private AnnouncementService $service
	) {}

	public function register(): void {
		add_action( 'admin_post_ssm_save_announcement', array( $this, 'handle_save' ) );
		add_action( 'admin_post_ssm_announcement_status', array( $this, 'handle_status' ) );
		add_action( 'admin_post_ssm_delete_announcement', array( $this, 'handle_delete' ) );
	}

	public function render(): void {
		$this->require_cap( Capabilities::ACCESS );

		echo '<div class="wrap ssm-wrap"><h1>Announcements</h1>';
		Flash::render();

		[ $edition, $all ] = $this->resolve_edition( $this->editions );
		if ( null === $edition ) {
			echo '<p>Create an edition first.</p></div>';
			return;
		}
		$edition_id = (int) $edition['id'];
		$this->render_edition_picker( self::PAGE, $all, $edition_id );

		$view = $this->get_key( 'view', 'list' );
		if ( in_array( $view, array( 'new', 'edit' ), true ) && current_user_can( Capabilities::MANAGE_ANNOUNCEMENTS ) ) {
			$this->render_form( $edition, 'edit' === $view ? $this->get_int( 'id' ) : 0 );
		} else {
			$this->render_list( $edition );
		}
		echo '</div>';
	}

	/** @param array<string, mixed> $edition */
	private function render_list( array $edition ): void {
		$edition_id = (int) $edition['id'];
		$timezone   = (string) $edition['timezone'];
		$items      = $this->announcements->for_edition( $edition_id );
		$can        = current_user_can( Capabilities::MANAGE_ANNOUNCEMENTS ) && 'archived' !== $edition['status'];

		if ( $can ) {
			echo '<p><a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'view' => 'new' ) ) ) . '" class="button button-primary">Add announcement</a></p>';
		}
		if ( ! $items ) {
			echo '<p>No announcements yet for this edition.</p>';
			return;
		}

		echo '<table class="wp-list-table widefat striped"><thead><tr><th>Title</th><th>Priority</th><th>Status</th><th>Publish</th><th>Expires</th><th>Actions</th></tr></thead><tbody>';
		foreach ( $items as $item ) {
			$id     = (int) $item['id'];
			$status = (string) $item['status'];
			$prio   = (string) $item['priority'];
			echo '<tr><td><strong>' . esc_html( (string) $item['title'] ) . '</strong><br><span class="description">' . esc_html( wp_trim_words( (string) $item['body'], 18 ) ) . '</span></td>';
			echo '<td>' . esc_html( AnnouncementService::PRIORITIES[ $prio ] ?? $prio ) . '</td>';
			echo '<td><span class="ssm-status ssm-status-' . esc_attr( $status ) . '">' . esc_html( AnnouncementService::STATUSES[ $status ] ?? $status ) . '</span></td>';
			echo '<td>' . esc_html( Time::format_utc( $item['publish_at'], $timezone ) ) . '</td>';
			echo '<td>' . esc_html( Time::format_utc( $item['expires_at'], $timezone ) ) . '</td>';
			echo '<td class="ssm-actions">';
			if ( $can ) {
				echo '<a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'view' => 'edit', 'id' => $id ) ) ) . '">Edit</a>';
				if ( 'published' !== $status ) {
					$this->action_button( 'ssm_announcement_status', 'ssm_announcement_status_' . $id, array( 'id' => $id, 'edition_id' => $edition_id, 'status' => 'published' ), 'Publish' );
				}
				if ( 'draft' !== $status ) {
					$this->action_button( 'ssm_announcement_status', 'ssm_announcement_status_' . $id, array( 'id' => $id, 'edition_id' => $edition_id, 'status' => 'draft' ), 'Move to draft' );
				}
				if ( 'archived' !== $status ) {
					$this->action_button( 'ssm_announcement_status', 'ssm_announcement_status_' . $id, array( 'id' => $id, 'edition_id' => $edition_id, 'status' => 'archived' ), 'Archive' );
				}
				$this->action_button( 'ssm_delete_announcement', 'ssm_delete_announcement_' . $id, array( 'id' => $id, 'edition_id' => $edition_id ), 'Delete', 'button-link', 'Delete this announcement permanently?' );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/** @param array<string, mixed> $edition */
	private function render_form( array $edition, int $id ): void {
		$edition_id = (int) $edition['id'];
		$timezone   = (string) $edition['timezone'];
		$existing   = $id > 0 ? $this->announcements->find( $id ) : null;
		if ( $id > 0 && ( null === $existing || (int) $existing['edition_id'] !== $edition_id ) ) {
			echo '<p>Announcement not found.</p>';
			return;
		}
		$old = Flash::old();
		$val = static fn( string $key, string $default = '' ): string => array_key_exists( $key, $old )
			? (string) $old[ $key ]
			: (string) ( $existing[ $key ] ?? $default );

		$pub_val = array_key_exists( 'publish_at', $old ) ? (string) $old['publish_at'] : Time::utc_to_input( $existing['publish_at'] ?? null, $timezone );
		$exp_val = array_key_exists( 'expires_at', $old ) ? (string) $old['expires_at'] : Time::utc_to_input( $existing['expires_at'] ?? null, $timezone );

		echo '<h2>' . ( $existing ? 'Edit announcement' : 'Add announcement' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ssm_save_announcement' );
		echo '<input type="hidden" name="action" value="ssm_save_announcement">';
		echo '<input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '">';
		echo '<input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
		echo '<input type="hidden" name="row_version" value="' . esc_attr( (string) ( $existing['row_version'] ?? 1 ) ) . '">';
		echo '<table class="form-table">';

		echo '<tr><th><label for="ssm-ann-title">Title</label></th><td><input id="ssm-ann-title" name="title" type="text" class="regular-text" required value="' . esc_attr( $val( 'title' ) ) . '"></td></tr>';
		echo '<tr><th><label for="ssm-ann-body">Message</label></th><td><textarea id="ssm-ann-body" name="body" rows="5" class="large-text" required>' . esc_textarea( $val( 'body' ) ) . '</textarea></td></tr>';

		echo '<tr><th><label for="ssm-ann-prio">Priority</label></th><td><select id="ssm-ann-prio" name="priority">';
		$cur_prio = $val( 'priority', 'normal' );
		foreach ( AnnouncementService::PRIORITIES as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $cur_prio, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';

		echo '<tr><th><label for="ssm-ann-status">Status</label></th><td><select id="ssm-ann-status" name="status">';
		$cur_status = $val( 'status', 'draft' );
		foreach ( AnnouncementService::STATUSES as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $cur_status, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';

		echo '<tr><th><label for="ssm-ann-pub">Publish at</label></th><td><input id="ssm-ann-pub" name="publish_at" type="datetime-local" value="' . esc_attr( $pub_val ) . '"> <span class="description">Optional (' . esc_html( $timezone ) . '). Leave empty to publish immediately.</span></td></tr>';
		echo '<tr><th><label for="ssm-ann-exp">Expires at</label></th><td><input id="ssm-ann-exp" name="expires_at" type="datetime-local" value="' . esc_attr( $exp_val ) . '"> <span class="description">Optional (' . esc_html( $timezone ) . ').</span></td></tr>';
		echo '<tr><th><label for="ssm-ann-link">Link URL</label></th><td><input id="ssm-ann-link" name="link_url" type="url" class="regular-text" placeholder="https://..." value="' . esc_attr( $val( 'link_url' ) ) . '"></td></tr>';
		$attachment_id = (int) $val( 'attachment_id', 0 );
		echo '<tr><th><label for="ssm-ann-attachment">Attachment</label></th><td><input type="hidden" id="ssm-ann-attachment" name="attachment_id" value="' . esc_attr( (string) $attachment_id ) . '">';
		echo '<span id="ssm-ann-attachment-preview">';
		if ( $attachment_id > 0 ) {
			echo '<span>' . esc_html( basename( (string) wp_get_attachment_url( $attachment_id ) ) ) . '</span>';
		}
		echo '</span> <button type="button" class="button ssm-media-button" data-target="ann-attachment" data-preview="ssm-ann-attachment-preview">Choose attachment</button></td></tr>';
		echo '<tr><th>Pin</th><td><label><input type="checkbox" name="is_pinned" value="1"' . checked( 1 === (int) $val( 'is_pinned', 0 ), true, false ) . '> Pin this announcement at the top</label></td></tr>';

		echo '</table>';
		submit_button( $existing ? 'Save announcement' : 'Create announcement' );
		echo ' <a class="button button-secondary" href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) ) . '">Cancel</a></form>';
	}

	public function handle_save(): void {
		$this->require_cap( Capabilities::MANAGE_ANNOUNCEMENTS );
		check_admin_referer( 'ssm_save_announcement' );

		$edition_id = $this->post_int( 'edition_id' );
		$id         = $this->post_int( 'id' );
		$input      = array(
			'title'      => $this->post( 'title' ),
			'body'       => $this->post_textarea( 'body' ),
			'priority'   => $this->post( 'priority', 'normal' ),
			'status'     => $this->post( 'status', 'draft' ),
			'publish_at' => $this->post( 'publish_at' ),
			'expires_at' => $this->post( 'expires_at' ),
			'link_url'   => $this->post( 'link_url' ),
			'attachment_id' => $this->post_int( 'attachment_id' ),
			'is_pinned'     => $this->post_bool( 'is_pinned' ),
		);

		$result = $id > 0
			? $this->service->update( $id, $input, $this->post_int( 'row_version' ) )
			: $this->service->create( $edition_id, $input );

		if ( $result->ok ) {
			Flash::success( $id > 0 ? 'Announcement updated.' : 'Announcement created.' );
			$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) );
		}

		Flash::error( $result->errors, $input );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'view' => $id > 0 ? 'edit' : 'new', 'id' => $id ) ) );
	}

	public function handle_status(): void {
		$this->require_cap( Capabilities::MANAGE_ANNOUNCEMENTS );
		$id         = $this->post_int( 'id' );
		$edition_id = $this->post_int( 'edition_id' );
		check_admin_referer( 'ssm_announcement_status_' . $id );

		$result = $this->service->set_status( $id, $this->post( 'status' ) );
		if ( $result->ok ) {
			Flash::success( 'Announcement status updated.' );
		} else {
			Flash::error( $result->errors );
		}
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) );
	}

	public function handle_delete(): void {
		$this->require_cap( Capabilities::MANAGE_ANNOUNCEMENTS );
		$id         = $this->post_int( 'id' );
		$edition_id = $this->post_int( 'edition_id' );
		check_admin_referer( 'ssm_delete_announcement_' . $id );

		$result = $this->service->delete( $id );
		if ( $result->ok ) {
			Flash::success( 'Announcement deleted.' );
		} else {
			Flash::error( $result->errors );
		}
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) );
	}
}
