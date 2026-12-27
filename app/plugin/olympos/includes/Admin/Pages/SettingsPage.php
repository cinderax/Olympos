<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsPage extends AbstractPage {

	public function register(): void {
		add_action( 'admin_post_ssm_save_settings', array( $this, 'handle_save' ) );
	}

	public function render(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );

		echo '<div class="wrap ssm-wrap"><h1>Sports Meet Settings</h1>';
		Flash::render();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_save_settings">';
		wp_nonce_field( 'ssm_save_settings' );
		echo '<table class="form-table" role="presentation">';
		$this->settings_text_row( 'school_name', 'School or event name', 'text' );
		$this->settings_media_row( 'school_logo_id', 'School logo' );
		$this->settings_media_row( 'hero_image_id', 'Homepage hero image' );
		$this->settings_text_row( 'welcome_message', 'Welcome message', 'textarea' );
		$this->settings_text_row( 'public_about', 'About the Sports Meet', 'textarea' );
		$this->settings_text_row( 'organizing_committee', 'Organizing committee', 'textarea' );
		$this->settings_text_row( 'public_contact', 'Public contact information', 'textarea' );
		$this->settings_text_row( 'school_records', 'School records (one record per line: Event | Record | Athlete or House | Year)', 'textarea' );
		$this->settings_text_row( 'social_facebook', 'Facebook URL', 'text' );
		$this->settings_text_row( 'social_instagram', 'Instagram URL', 'text' );
		$this->settings_text_row( 'social_website', 'School website URL', 'text' );
		echo '<tr><th>Uninstalling</th><td><label><input type="checkbox" name="delete_data_on_uninstall" value="1"' . checked( (bool) Settings::get( 'delete_data_on_uninstall', false ), true, false ) . '> Delete all Sports Meet data when the plugin is deleted</label>';
		echo '<p class="description"><strong>Leave this off.</strong> By default every edition, house and result is kept, because they are the school\'s archive. Tick it only if you really want everything erased on deletion.</p></td></tr></table>';
		submit_button( 'Save settings' );
		echo '</form></div>';
	}

	private function settings_text_row( string $key, string $label, string $type ): void {
		$value = (string) Settings::get( $key, '' );
		echo '<tr><th><label for="ssm-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( 'textarea' === $type ) {
			echo '<textarea id="ssm-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" class="large-text" rows="4">' . esc_textarea( $value ) . '</textarea>';
		} else {
			echo '<input type="text" id="ssm-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" class="regular-text" value="' . esc_attr( $value ) . '">';
		}
		echo '</td></tr>';
	}

	private function settings_media_row( string $key, string $label ): void {
		$id = (int) Settings::get( $key, 0 );
		echo '<tr><th><label for="ssm-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="hidden" id="ssm-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $id ) . '">';
		echo '<div id="ssm-' . esc_attr( $key ) . '-preview">';
		if ( $id > 0 ) {
			echo wp_get_attachment_image( $id, 'thumbnail', false, array( 'style' => 'max-height:96px;width:auto;' ) );
		}
		echo '</div><button type="button" class="button ssm-media-button" data-target="' . esc_attr( $key ) . '" data-preview="ssm-' . esc_attr( $key ) . '-preview">Choose image</button>';
		echo ' <button type="button" class="button ssm-media-clear" data-target="' . esc_attr( $key ) . '" data-preview="ssm-' . esc_attr( $key ) . '-preview">Clear</button>';
		echo '</td></tr>';
	}

	public function handle_save(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ssm_save_settings' );

		Settings::update( array(
			'delete_data_on_uninstall' => $this->post_bool( 'delete_data_on_uninstall' ),
			'school_name'              => $this->post( 'school_name' ),
			'school_logo_id'           => $this->post_int( 'school_logo_id' ),
			'hero_image_id'            => $this->post_int( 'hero_image_id' ),
			'welcome_message'          => $this->post_textarea( 'welcome_message' ),
			'public_about'             => $this->post_textarea( 'public_about' ),
			'organizing_committee'     => $this->post_textarea( 'organizing_committee' ),
			'public_contact'           => $this->post_textarea( 'public_contact' ),
			'school_records'           => $this->post_textarea( 'school_records' ),
			'social_facebook'          => esc_url_raw( $this->post( 'social_facebook' ) ),
			'social_instagram'         => esc_url_raw( $this->post( 'social_instagram' ) ),
			'social_website'           => esc_url_raw( $this->post( 'social_website' ) ),
		) );
		Flash::add( 'success', 'Settings saved.' );
		$this->redirect( $this->url( 'ssm-settings' ) );
	}
}
