<?php
/**
 * Email Templates Controller
 *
 * @package PhotoCompetitionManager\Admin
 */

namespace PhotoCompetitionManager\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Admin\Traits\Current_Plugin_Page;
use PhotoCompetitionManager\Admin\Traits\Form_Rendering;
use PhotoCompetitionManager\Service\Email_Kinds;
use PhotoCompetitionManager\Service\Email_Service;

/**
 * Manage email template settings.
 *
 * @package PhotoCompetitionManager\Admin
 */
class Email_Templates_Controller {

	use Current_Plugin_Page;
	use Form_Rendering;

	/**
	 * Register hooks for this controller.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Enqueue the email templates page's styles and Restore default script.
	 *
	 * @since 0.4.0 Enqueues the Restore default script.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		if ( ! self::is_page_hook( $hook, 'photo-competition-manager-email-templates' ) ) {
			return;
		}

		// Register and enqueue a dummy style handle to attach inline styles to.
		wp_register_style( 'photo-comp-email-templates-style', '', array(), PHOTO_COMPETITION_MANAGER_VERSION );
		wp_enqueue_style( 'photo-comp-email-templates-style' );

		$inline_css = '.photo-comp-email-templates .card{max-width:none;} .photo-comp-email-templates .form-table{max-width:none;} .photo-comp-email-templates .form-table th{width:180px;} .photo-comp-email-templates .form-table td{padding-right:0;} .photo-comp-template-edited{display:inline-block;margin-left:8px;padding:2px 8px;border-radius:2px;background:#dcdcde;color:#1d2327;font-size:12px;font-weight:400;vertical-align:middle;}';
		wp_add_inline_style( 'photo-comp-email-templates-style', $inline_css );

		wp_enqueue_script(
			'photo-comp-admin-email-templates',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/js/admin-email-templates.js',
			array(),
			PHOTO_COMPETITION_MANAGER_VERSION,
			true
		);
	}

	/**
	 * Handle admin post actions.
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			return;
		}

		$action = '';

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Safe read of action for routing; actual data processing requires nonce check below.
		if ( isset( $_POST['photo_competition_action'] ) ) {
			$action = sanitize_key( wp_unslash( $_POST['photo_competition_action'] ) );
		}

		if ( 'save_email_templates' === $action ) {
			check_admin_referer( 'photo_competition_email_templates' );

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below per field.
			$raw_templates = isset( $_POST['templates'] ) && is_array( $_POST['templates'] ) ? wp_unslash( $_POST['templates'] ) : array();

			update_option( 'photo_comp_email_templates', $this->templates_to_store( $raw_templates ) );

			add_settings_error(
				'photo_competition_email_templates',
				'templates_saved',
				__( 'Email templates saved successfully.', 'photo-competition-manager' ),
				'updated'
			);

			$this->redirect_with_settings_errors( admin_url( 'admin.php?page=photo-competition-manager-email-templates' ) );
		}
	}

	/**
	 * What to store from the posted form: a notification's switch once it has
	 * been set away from its default, and a kind's subject and body only where
	 * either differs from its default, so the rest keep following their
	 * defaults. A kind missing from the post keeps what was stored.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $raw_templates Posted templates, unslashed.
	 * @return array<string, array<string, mixed>>
	 */
	private function templates_to_store( array $raw_templates ): array {
		$email_service = new Email_Service();
		$saved         = (array) get_option( 'photo_comp_email_templates', array() );
		$templates     = array();

		foreach ( Email_Kinds::all() as $kind => $definition ) {
			if ( ! isset( $raw_templates[ $kind ] ) || ! is_array( $raw_templates[ $kind ] ) ) {
				if ( ! empty( $saved[ $kind ] ) ) {
					$templates[ $kind ] = $saved[ $kind ];
				}
				continue;
			}

			$posted = $raw_templates[ $kind ];
			$stored = array();

			if ( $definition['notification'] ) {
				$enabled = isset( $posted['enabled'] ) && '1' === $posted['enabled'];
				// Once switched away from its default, the switch stays the admin's choice.
				if ( $enabled !== $definition['on_by_default'] || isset( $saved[ $kind ]['enabled'] ) ) {
					$stored['enabled'] = $enabled;
				}
			}

			// An emptied field sends the default, so it is saved as the default.
			$subject = isset( $posted['subject'] ) ? sanitize_text_field( $posted['subject'] ) : '';
			$body    = isset( $posted['body'] ) ? wp_kses_post( $posted['body'] ) : '';
			$subject = '' !== trim( $subject ) ? $subject : $definition['subject'];
			$body    = '' !== trim( $body ) ? $body : $definition['body'];
			if ( ! $email_service->is_default_template( $kind, $subject, $body ) ) {
				$stored['subject'] = $subject;
				$stored['body']    = $body;
			}

			if ( $stored ) {
				$templates[ $kind ] = $stored;
			}
		}

		return $templates;
	}

	/**
	 * Render email templates page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'photo-competition-manager' ) );
		}

		settings_errors( 'photo_competition_email_templates' );

		$email_service = new Email_Service();
		$templates     = array();
		foreach ( Email_Kinds::all() as $kind => $definition ) {
			$template           = $email_service->get_template( $kind );
			$templates[ $kind ] = array(
				'name'            => $definition['label'],
				'description'     => $definition['description'],
				'notification'    => $definition['notification'],
				'enabled'         => $email_service->is_template_enabled( $kind ),
				'edited'          => ! $email_service->is_default_template( $kind, $template['subject'], $template['body'] ),
				'default_subject' => $definition['subject'],
				'default_body'    => $definition['body'],
				'merge_tags'      => wp_list_pluck( Email_Kinds::tags( $kind ), 'description' ),
			) + $template;
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Email Templates', 'photo-competition-manager' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Customize the email templates sent to members. Use merge tags to personalize messages.', 'photo-competition-manager' ) . '</p>';

		echo '<form method="post" class="photo-comp-email-templates">';
		wp_nonce_field( 'photo_competition_email_templates' );
		echo '<input type="hidden" name="photo_competition_action" value="save_email_templates" />';

		foreach ( $templates as $template_key => $template ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_template_section( $template_key, $template );
		}

		submit_button( __( 'Save Email Templates', 'photo-competition-manager' ) );

		echo '</form>';
		echo '</div>';
	}

	/**
	 * Render a single template section.
	 *
	 * @param string               $template_key Template key.
	 * @param array<string, mixed> $template     Template data.
	 * @return string
	 */
	private function render_template_section( string $template_key, array $template ): string {
		return $this->render_template(
			'admin/email-templates/template-card.php',
			array(
				'template_key' => $template_key,
				'template'     => $template,
			)
		);
	}
}
