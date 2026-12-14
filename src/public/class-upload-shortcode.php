<?php
/**
 * Handle upload form shortcode.
 *
 * @package PhotoCompetitionManager\Frontend
 */

namespace PhotoCompetitionManager\Frontend;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Upload_Token_Repository;
use PhotoCompetitionManager\Service\Competition_Labels;
use PhotoCompetitionManager\Service\Competition_Entry;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Email_Service;
use PhotoCompetitionManager\Service\Actor;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Service\Upload_Link_Service;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Support\Link_Request_Form;
use PhotoCompetitionManager\Support\Oversized_Post;

/**
 * Upload shortcode handler.
 *
 * @since 0.1.0
 */
class Upload_Shortcode {

	/**
	 * The form asking for an upload link.
	 *
	 * @var Link_Request_Form|null
	 */
	private $link_form;

	/**
	 * Message key for each upload refusal someone can act on. Any other error says 'upload_failed'.
	 *
	 * @var array<string, string>
	 */
	private const UPLOAD_REFUSALS = array(
		'quota_exceeded'       => 'quota_exceeded',
		'competition_closed'   => 'uploads_closed',
		'category_has_votes'   => 'category_has_votes',
		'voting_started'       => 'voting_started',
		'invalid_category'     => 'invalid_category',
		'file_too_large'       => 'file_too_large',
		'invalid_format'       => 'wrong_file_type',
		'invalid_file'         => 'wrong_file_type',
		'invalid_mime'         => 'wrong_file_type',
		'invalid_image'        => 'invalid_image',
		'photographer_missing' => 'photographer_missing',
		'no_substitutes'       => 'no_substitutes',
		'substitutes_full'     => 'substitutes_full',
		'photographer_limit'   => 'photographer_limit',
	);

	/**
	 * Message key for each delete refusal someone can act on. Any other error says 'delete_failed'.
	 *
	 * @var array<string, string>
	 */
	private const DELETE_REFUSALS = array(
		'competition_closed' => 'deleting_closed',
		'invalid_image'      => 'entry_not_found',
	);

	/**
	 * Entries module.
	 *
	 * @var Entries
	 */
	private $entries;

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions_repo;

	/**
	 * Members repository.
	 *
	 * @var Members_Repository
	 */
	private $members_repo;

	/**
	 * Upload token repository.
	 *
	 * @var Upload_Token_Repository
	 */
	private $token_repo;

	/**
	 * Email service.
	 *
	 * @var Email_Service
	 */
	private $email_service;

	/**
	 * Upload link service.
	 *
	 * @var Upload_Link_Service
	 */
	private $upload_link_service;

	/**
	 * Competition workflow.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Who may enter.
	 *
	 * @var Competition_Entry
	 */
	private $entry;

	/**
	 * Constructor.
	 *
	 * @since 0.4.0 Takes Entries instead of Upload_Handler.
	 *
	 * @param Entries|null                 $entries             Entries module.
	 * @param Competitions_Repository|null $competitions_repo   Competitions repository.
	 * @param Members_Repository|null      $members_repo        Members repository.
	 * @param Upload_Token_Repository|null $token_repo          Token repository.
	 * @param Email_Service|null           $email_service       Email service.
	 * @param Upload_Link_Service|null     $upload_link_service  Upload link service.
	 */
	public function __construct(
		?Entries $entries = null,
		?Competitions_Repository $competitions_repo = null,
		?Members_Repository $members_repo = null,
		?Upload_Token_Repository $token_repo = null,
		?Email_Service $email_service = null,
		?Upload_Link_Service $upload_link_service = null
	) {
		$this->entries             = $entries ?? new Entries();
		$this->competitions_repo   = $competitions_repo ?? new Competitions_Repository();
		$this->workflow            = new Competition_Workflow( $this->competitions_repo );
		$this->members_repo        = $members_repo ?? new Members_Repository();
		$this->token_repo          = $token_repo ?? new Upload_Token_Repository();
		$this->email_service       = $email_service ?? new Email_Service();
		$this->upload_link_service = $upload_link_service ?? new Upload_Link_Service();
		$this->entry               = new Competition_Entry( $this->competitions_repo, $this->members_repo, $this->upload_link_service );
	}

	/**
	 * Register shortcode.
	 */
	public function register(): void {
		add_shortcode( 'competition_upload', array( $this, 'render' ) );
	}

	/**
	 * Enqueue assets for upload shortcode.
	 *
	 * Enqueues assets unconditionally. The wp_localize_script will be called
	 * during shortcode render to pass configuration to JavaScript.
	 */
	public function enqueue_assets(): void {
		$asset_file = PHOTO_COMPETITION_MANAGER_DIR . '/assets/build/drag-drop-upload.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			'photo-comp-drag-drop-upload',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/build/drag-drop-upload.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_enqueue_style(
			'photo-comp-drag-drop-upload',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/build/drag-drop-upload.css',
			array(),
			$asset['version']
		);

		// Enqueue submission category update assets.
		$category_asset_file = PHOTO_COMPETITION_MANAGER_DIR . '/assets/build/submission-category.asset.php';
		if ( file_exists( $category_asset_file ) ) {
			$category_asset = require $category_asset_file;

			wp_enqueue_script(
				'photo-comp-submission-category',
				PHOTO_COMPETITION_MANAGER_URL . 'assets/build/submission-category.js',
				$category_asset['dependencies'],
				$category_asset['version'],
				true
			);

			wp_enqueue_style(
				'photo-comp-submission-category',
				PHOTO_COMPETITION_MANAGER_URL . 'assets/build/submission-category.css',
				array(),
				$category_asset['version']
			);
		}
	}

	/**
	 * Render upload form shortcode.
	 *
	 * @param array<string, string> $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Shortcode signature requires $atts.

		// Enqueue assets when shortcode is actually rendered.
		$this->enqueue_assets();

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- DONOTCACHEPAGE is a WP Super Cache constant.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

		$competition = $this->competitions_repo->find_current_active();
		if ( ! $competition ) {
			return '<p class="error">' . esc_html__( 'No active competition is currently accepting uploads.', 'photo-competition-manager' ) . '</p>';
		}

		$settings = Competition_Settings::parse( $competition->settings );

		// Check for upload token in URL.
		$token_string = $this->token_param();
		$token_record = null;
		$member       = null;

		$message = '';

		if ( $token_string ) {
			$token_record = $this->token_repo->find_valid_token( $token_string );
			if ( $token_record && (int) $token_record->competition_id === (int) $competition->id ) {
				$member = $this->members_repo->find( (int) $token_record->member_id );
			}

			// A member who may no longer enter, such as a removed entrant, is treated as having no link.
			if ( $member && ! $this->entry->may_enter( $competition, $member ) ) {
				$message      = $this->entry->uses_grade_of( $competition, $member )
					? __( 'This upload link is no longer valid for this competition.', 'photo-competition-manager' )
					: __( 'Your grade isn\'t part of this competition, so you can\'t enter it.', 'photo-competition-manager' );
				$message      = '<p class="error">' . esc_html( $message ) . '</p>';
				$token_record = null;
				$member       = null;
			}
		}

		// Handle messages from redirects.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Message display only, no actions.
		if ( isset( $_GET['msg_type'], $_GET['msg_key'], $_GET['msg_time'] ) ) {
			// Only show messages that are less than 30 seconds old to prevent stale messages.
			$msg_time = absint( $_GET['msg_time'] );
			if ( ( time() - $msg_time ) < 30 ) {
				$msg_type = sanitize_text_field( wp_unslash( $_GET['msg_type'] ) );
				$msg_key  = sanitize_text_field( wp_unslash( $_GET['msg_key'] ) );

				// Unknown keys show nothing.
				$msg_text = $this->message_text( $msg_key );
				if ( null !== $msg_text ) {
					$class   = 'success' === $msg_type ? 'success' : 'error';
					$message = '<p class="' . esc_attr( $class ) . '">' . esc_html( $msg_text ) . '</p>';
				}
			}
		}

		// Handle token request form submission.
		$requested = $this->link_form()->handle(
			function ( string $email ) use ( $competition ): string {
				return $this->handle_token_request( $competition, $email );
			}
		);
		$message   = $requested ?? $message;

		// A file over post_max_size reaches here with an empty $_POST, so neither the form's field nor its nonce is left to check.
		if ( $token_record && $member && Oversized_Post::detected() ) {
			$this->redirect_with_message( 'error', 'file_too_large' );
		}

		// Handle upload with token (redirects, doesn't return).
		if (
			$token_record && $member
			&& isset( $_POST['photo_competition_upload'] )
			&& check_admin_referer( 'photo_competition_upload_with_token', 'photo_competition_nonce' )
		) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
			$category = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- $_FILES cannot be sanitized; validated in Entries::add().
			$image_file = isset( $_FILES['image'] ) ? $_FILES['image'] : null;
			$details    = array(
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
				'photographer' => isset( $_POST['photographer'] ) ? sanitize_text_field( wp_unslash( $_POST['photographer'] ) ) : '',
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
				'substitute'   => ! empty( $_POST['substitute'] ),
			);
			$this->handle_token_upload( (int) $competition->id, (int) $member->id, $category, $image_file, $details, Competition_Settings::substitutes( $settings ) > 0 );
		}

		// Handle deletion with token (redirects, doesn't return).
		if (
			$token_record && $member
			&& isset( $_POST['photo_competition_delete'] )
			&& check_admin_referer( 'photo_competition_delete_with_token', 'photo_competition_delete_nonce' )
		) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
			$image_id = isset( $_POST['image_id'] ) ? absint( $_POST['image_id'] ) : 0;
			$this->handle_token_deletion( (int) $competition->id, (int) $member->id, $image_id );
		}

		ob_start();
		$this->render_form( $competition, $message, $token_record, $member, $settings );
		$output = ob_get_clean();
		return $output ? $output : '';
	}

	/**
	 * Handle token request form submission.
	 *
	 * @param object $competition  Competition object.
	 * @param string $member_email Member email (sanitized).
	 * @return string Message to display.
	 */
	private function handle_token_request( $competition, string $member_email ): string {
		if ( empty( $member_email ) ) {
			return '<p class="error">' . esc_html__( 'Please enter your email address.', 'photo-competition-manager' ) . '</p>';
		}

		// Generic success message for security (prevents email enumeration).
		$generic_success = '<p class="success">' . esc_html__( 'If this email is registered, you will receive an upload link shortly. Please check your inbox.', 'photo-competition-manager' ) . '</p>';

		// Delegate creation + email to the upload link service.
		$ok = $this->upload_link_service->send_by_email( (int) $competition->id, $member_email );

		if ( ! $ok ) {
			return '<p class="error">' . esc_html__( 'Failed to send email. Please contact the administrator.', 'photo-competition-manager' ) . '</p>';
		}

		return $generic_success;
	}

	/**
	 * Handle upload with valid token.
	 *
	 * @param int        $competition_id Competition ID.
	 * @param int        $member_id      Member ID.
	 * @param string     $category       Selected category (sanitized).
	 * @param array|null $image_file     Uploaded file array from $_FILES or null.
	 * @param array      $details        Interclub details, as Entries::add() takes them.
	 * @param bool       $takes_substitutes Whether the competition's panels take substitutes.
	 * @return void Redirects after processing.
	 */
	private function handle_token_upload( int $competition_id, int $member_id, string $category, $image_file, array $details, bool $takes_substitutes ): void {
		if ( empty( $category ) ) {
			$this->redirect_with_message( 'error', 'category_missing' );
			return;
		}

		// Check file upload.
		if ( empty( $image_file ) || ! is_array( $image_file ) || ( isset( $image_file['error'] ) && UPLOAD_ERR_NO_FILE === $image_file['error'] ) ) {
			$this->redirect_with_message( 'error', 'image_missing' );
			return;
		}

		// Process upload.
		$result = $this->entries->add( Actor::for_upload_link( $member_id ), $competition_id, $member_id, $category, $image_file, $details );

		if ( is_wp_error( $result ) ) {
			$key = self::UPLOAD_REFUSALS[ $result->get_error_code() ] ?? 'upload_failed';

			// A full panel may still take this image as a substitute.
			if ( 'quota_exceeded' === $key && $takes_substitutes && empty( $details['substitute'] ) ) {
				$key = 'entries_full';
			}

			$this->redirect_with_message( 'error', $key );
			return;
		}

		$this->redirect_with_message( 'success', 'upload_success' );
	}

	/**
	 * Handle deletion with valid token.
	 *
	 * @param int $competition_id Competition ID.
	 * @param int $member_id      Member ID.
	 * @param int $image_id       Image ID to delete.
	 * @return void Redirects after processing.
	 */
	private function handle_token_deletion( int $competition_id, int $member_id, int $image_id ): void {
		if ( ! $image_id ) {
			$this->redirect_with_message( 'error', 'invalid_deletion' );
			return;
		}

		$result = $this->entries->remove( Actor::for_upload_link( $member_id ), $competition_id, $image_id );

		if ( is_wp_error( $result ) ) {
			$this->redirect_with_message( 'error', self::DELETE_REFUSALS[ $result->get_error_code() ] ?? 'delete_failed' );
			return;
		}

		$this->redirect_with_message( 'success', 'delete_success' );
	}

	/**
	 * Read the magic-link upload token from the query string.
	 *
	 * @return string Sanitized token, or empty string if absent.
	 */
	private function token_param(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Magic-link token read only; actions require POST + nonce.
		return isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
	}

	/**
	 * The text shown for a message key from a redirect.
	 *
	 * Only the key travels in the redirect, so a request can't put its own words on the page.
	 *
	 * @since 0.4.0
	 *
	 * @param string $key Message key.
	 * @return string|null Translated text, or null for an unknown key.
	 */
	private function message_text( string $key ): ?string {
		$messages = array(
			'upload_success'       => __( 'Image uploaded successfully!', 'photo-competition-manager' ),
			'delete_success'       => __( 'Image deleted successfully.', 'photo-competition-manager' ),
			'category_missing'     => __( 'Please select a category.', 'photo-competition-manager' ),
			'image_missing'        => __( 'Please select an image to upload.', 'photo-competition-manager' ),
			'invalid_deletion'     => __( 'Invalid deletion request.', 'photo-competition-manager' ),
			'upload_failed'        => __( 'Upload failed. Please try again.', 'photo-competition-manager' ),
			'delete_failed'        => __( 'Failed to delete image. Please try again.', 'photo-competition-manager' ),
			'quota_exceeded'       => __( 'You\'ve already uploaded the maximum number of images for this category.', 'photo-competition-manager' ),
			'uploads_closed'       => __( 'This competition isn\'t accepting uploads right now.', 'photo-competition-manager' ),
			'category_has_votes'   => __( 'This category already has votes, so it can\'t take new entries.', 'photo-competition-manager' ),
			'voting_started'       => __( 'Voting has started in this category, so it can\'t take new entries.', 'photo-competition-manager' ),
			'invalid_category'     => __( 'That category isn\'t part of this competition.', 'photo-competition-manager' ),
			'file_too_large'       => __( 'That image is too big. Check the size limit under the upload form.', 'photo-competition-manager' ),
			'wrong_file_type'      => __( 'That file type isn\'t allowed. Check the formats listed under the upload form.', 'photo-competition-manager' ),
			'invalid_image'        => __( 'That file isn\'t a valid image.', 'photo-competition-manager' ),
			'deleting_closed'      => __( 'Images can\'t be deleted now that uploads have closed.', 'photo-competition-manager' ),
			'entry_not_found'      => __( 'That image wasn\'t found. It may already have been deleted.', 'photo-competition-manager' ),
			'photographer_missing' => __( 'Please give the photographer\'s name.', 'photo-competition-manager' ),
			'no_substitutes'       => __( 'This competition doesn\'t take substitutes.', 'photo-competition-manager' ),
			'substitutes_full'     => __( 'This panel already has all its substitutes.', 'photo-competition-manager' ),
			'entries_full'         => __( 'This panel has all its entries. To add this image as a substitute, tick “This is a substitute” and upload it again.', 'photo-competition-manager' ),
			'photographer_limit'   => __( 'That photographer already has as many images in this panel as they\'re allowed. Substitutes don\'t count.', 'photo-competition-manager' ),
		);

		return $messages[ $key ] ?? null;
	}

	/**
	 * Redirect with a message using query parameters (Post/Redirect/Get pattern).
	 *
	 * @param string $type        Message type (success or error).
	 * @param string $message_key Message key that message_text() knows.
	 * @return void
	 */
	private function redirect_with_message( string $type, string $message_key ): void {
		$token_param = $this->token_param();

		$redirect_url = add_query_arg(
			array(
				'token'    => rawurlencode( $token_param ),
				'msg_type' => $type,
				'msg_key'  => $message_key,
				'msg_time' => time(),
			),
			get_permalink()
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Convert file extensions to accept attribute format.
	 *
	 * @param array<string> $formats Array of file extensions (e.g., ['jpg', 'jpeg']).
	 * @return string Comma-separated MIME types (e.g., 'image/jpg,image/jpeg').
	 */
	private function get_accept_formats( array $formats ): string {
		$mime_types = array();
		foreach ( $formats as $ext ) {
			$mime_types[] = 'image/' . $ext;
		}
		return implode( ',', $mime_types );
	}

	/**
	 * Render the upload form.
	 *
	 * @param object      $competition   Competition object.
	 * @param string      $message       Message to display.
	 * @param object|null $token_record  Token record if validated.
	 * @param object|null $member        Member object if authenticated.
	 * @param array       $settings      Competition settings.
	 */
	private function render_form( $competition, string $message, $token_record, $member, array $settings ): void {
		$categories    = Competition_Settings::get_categories( $settings );
		$constraints   = Competition_Settings::get_upload_constraints( $settings );
		$max_file_size = Competition_Settings::enforced_max_file_size( $constraints );

		// The member's entries, and the categories with a place left: an interclub panel's substitutes included.
		$submissions          = array();
		$available_categories = array();
		$interclub            = $settings['interclub'];

		if ( $member && $token_record ) {
			$submissions = $this->entries->get_member_entries( (int) $competition->id, (int) $member->id );

			foreach ( $this->entries->get_quota_status( $competition, (int) $member->id ) as $status ) {
				if ( $status['remaining'] > 0 ) {
					$available_categories[] = $status;
				}
			}
		}
		?>
		<div class="photo-comp-upload">
			<h2><?php echo esc_html( ( new Competition_Labels() )->title_for( $competition, $member && $token_record ? $member : null ) ); ?></h2>

			<?php if ( $message ) : ?>
				<?php echo wp_kses_post( $message ); ?>
			<?php endif; ?>

			<?php
			// An admin following a member's link from the Submissions screen can still manage their entries.
			$admin_on_link = $member && $token_record && Actor::for_upload_link( (int) $member->id )->is_admin();
			?>
			<?php if ( ! $this->workflow->is_accepting_uploads( $competition ) ) : ?>
				<?php if ( ! $admin_on_link ) : ?>
					<p class="notice"><?php esc_html_e( 'This competition is not currently open for submissions.', 'photo-competition-manager' ); ?></p>
					<?php return; ?>
				<?php endif; ?>
				<p class="notice"><?php esc_html_e( 'Uploads are closed. You are an admin, so you can still manage this member\'s entries.', 'photo-competition-manager' ); ?></p>
			<?php endif; ?>

			<?php if ( ! $token_record || ! $member ) : ?>
				<!-- Token request form -->
				<div class="token-request-section">
					<p><?php esc_html_e( 'To upload images, please enter your registered email address. We will send you a secure upload link.', 'photo-competition-manager' ); ?></p>

					<form method="post" class="photo-comp-form competition-token-request-form">
						<?php $this->link_form()->nonce_field(); ?>

						<p>
							<label for="member_email">
								<?php esc_html_e( 'Your Email Address:', 'photo-competition-manager' ); ?>
								<span class="required">*</span>
							</label>
							<input
								type="email"
								id="member_email"
								name="member_email"
								value="<?php echo esc_attr( $this->link_form()->refill( 'member_email' ) ); ?>"
								required
							/>
							<small><?php esc_html_e( 'Enter the email address associated with your club membership.', 'photo-competition-manager' ); ?></small>
						</p>

						<p>
							<button type="submit" name="photo_competition_request_token" class="button">
								<?php esc_html_e( 'Send Upload Link', 'photo-competition-manager' ); ?>
							</button>
						</p>
					</form>
				</div>
			<?php else : ?>
				<!-- Member is authenticated with valid token, show submissions and upload form -->
				<?php
				// Pass configuration to JavaScript for category update functionality.
				$token_param = $this->token_param();

				// Build category quota data for validation.
				$categories_data = array();
				foreach ( $categories as $cat ) {
					$categories_data[ $cat['slug'] ] = array(
						'label'       => $cat['label'],
						'quota'       => $cat['quota'],
						'substitutes' => Competition_Settings::substitutes( $settings ),
					);
				}

				$category_update_data = array(
					'token'      => $token_param,
					'apiUrl'     => esc_url_raw( rest_url() ),
					'nonce'      => wp_create_nonce( 'wp_rest' ),
					'categories' => $categories_data,
				);

				// Localize for submission category updates.
				wp_localize_script( 'photo-comp-submission-category', 'photoCompCategoryUpdate', $category_update_data );
				wp_set_script_translations( 'photo-comp-submission-category', 'photo-competition-manager' );
				?>

				<p class="member-info">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: member name */
							__( 'Authenticated as: %s', 'photo-competition-manager' ),
							$member->name
						)
					);
					?>
				</p>

				<?php
				// Show existing submissions with category dropdowns and delete buttons.
				if ( ! empty( $submissions ) ) :
					// Two-tap delete confirmation; only needed when there are delete buttons.
					wp_enqueue_script(
						'photo-comp-delete-confirm',
						PHOTO_COMPETITION_MANAGER_URL . 'assets/js/delete-confirm.js',
						array(),
						PHOTO_COMPETITION_MANAGER_VERSION,
						true
					);
					?>
					<div class="member-submissions">
						<h3><?php esc_html_e( 'Your Submissions', 'photo-competition-manager' ); ?></h3>

						<div id="category-change-status" class="category-change-status" style="display: none;"></div>

						<div class="submissions-grid">
							<?php
							// Build form action URL with token to preserve it across submissions.
							$delete_form_action = add_query_arg( 'token', rawurlencode( $token_param ), get_permalink() );
							?>
							<?php foreach ( $submissions as $image ) : ?>
								<div class="submission-item" data-submission-id="<?php echo esc_attr( $image->id ); ?>">
									<?php $preview_url = $image->urls['thumb'] ? $image->urls['thumb'] : $image->urls['full']; ?>
									<?php if ( '' !== $preview_url ) : ?>
										<img src="<?php echo esc_url( $preview_url ); ?>" alt="" />
									<?php else : ?>
										<div class="image-unavailable"><?php esc_html_e( 'Image unavailable', 'photo-competition-manager' ); ?></div>
									<?php endif; ?>
									<form method="post" class="delete-form" action="<?php echo esc_url( $delete_form_action ); ?>">
										<?php wp_nonce_field( 'photo_competition_delete_with_token', 'photo_competition_delete_nonce' ); ?>
										<input type="hidden" name="image_id" value="<?php echo esc_attr( $image->id ); ?>" />
										<?php // Hidden field, not the button's name: the button is disabled on submit, which drops it from the POST. ?>
										<input type="hidden" name="photo_competition_delete" value="1" />
										<button
											type="submit"
											class="button button-small button-link-delete photo-comp-delete-button"
											data-confirm-label="<?php esc_attr_e( 'Tap again to delete', 'photo-competition-manager' ); ?>"
											data-busy-label="<?php esc_attr_e( 'Deleting…', 'photo-competition-manager' ); ?>"
										>
											<?php esc_html_e( 'Delete', 'photo-competition-manager' ); ?>
										</button>
									</form>
									<?php if ( $interclub['enabled'] ) : ?>
										<p class="submission-photographer">
											<?php echo esc_html( $image->photographer ); ?>
											<?php if ( 'substitute' === $image->entry_status ) : ?>
												<span class="submission-status"><?php esc_html_e( 'Substitute', 'photo-competition-manager' ); ?></span>
											<?php elseif ( 'disqualified' === $image->entry_status ) : ?>
												<span class="submission-status"><?php esc_html_e( 'Disqualified', 'photo-competition-manager' ); ?></span>
											<?php endif; ?>
										</p>
									<?php endif; ?>
									<div class="submission-category">
										<label for="category-<?php echo esc_attr( $image->id ); ?>">
											<?php esc_html_e( 'Category:', 'photo-competition-manager' ); ?>
										</label>
										<select
											id="category-<?php echo esc_attr( $image->id ); ?>"
											class="submission-category-select"
											data-submission-id="<?php echo esc_attr( $image->id ); ?>"
											data-original-category="<?php echo esc_attr( $image->category ); ?>"
											data-entry-status="<?php echo esc_attr( $image->entry_status ); ?>"
										>
											<?php foreach ( $categories as $cat ) : ?>
												<option
													value="<?php echo esc_attr( $cat['slug'] ); ?>"
													<?php selected( $image->category, $cat['slug'] ); ?>
												>
													<?php echo esc_html( $cat['label'] ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									</div>
								</div>
							<?php endforeach; ?>
						</div>

						<button type="button" id="save-category-changes" class="button button-primary" style="display: none; margin-top: 20px;">
							<?php esc_html_e( 'Save Category Changes', 'photo-competition-manager' ); ?>
						</button>
					</div>
				<?php endif; ?>

				<?php if ( empty( $available_categories ) ) : ?>
					<p class="notice">
						<?php esc_html_e( 'You have reached the maximum number of submissions for all categories. Thank you!', 'photo-competition-manager' ); ?>
					</p>
				<?php else : ?>
					<!-- Drag and drop bulk upload UI -->
					<h3><?php esc_html_e( 'Upload Images', 'photo-competition-manager' ); ?></h3>

					<div class="photo-comp-drag-drop-zone">
						<div class="drop-zone-icon">📸</div>
						<div class="drop-zone-text">
							<?php esc_html_e( 'Drag and drop your images here', 'photo-competition-manager' ); ?>
						</div>
						<div class="drop-zone-hint">
							<?php esc_html_e( 'or click to select files', 'photo-competition-manager' ); ?>
						</div>
						<button type="button" class="drop-zone-button">
							<?php esc_html_e( 'Select Images', 'photo-competition-manager' ); ?>
						</button>
					</div>

					<input
						type="file"
						id="batch-file-input"
						multiple
						accept="<?php echo esc_attr( $this->get_accept_formats( $constraints['allowed_formats'] ) ); ?>"
					/>

					<div class="photo-comp-preview-grid"></div>

					<button type="button" class="photo-comp-upload-all-btn">
						<?php esc_html_e( 'Upload All', 'photo-competition-manager' ); ?>
					</button>

					<?php // Never hidden, so screen readers announce the batch's outcome and errors written into it. ?>
					<div class="photo-comp-upload-status" role="status" aria-atomic="false"></div>

					<div class="photo-comp-upload-progress"></div>

					<?php
					// Pass configuration to JavaScript for drag-drop upload.
					$categories_js = array();
					foreach ( $categories as $cat ) {
						$categories_js[] = array(
							'slug'  => $cat['slug'],
							'label' => $cat['label'],
							'quota' => $cat['quota'],
						);
					}

					// Localize upload data.
					wp_localize_script(
						'photo-comp-drag-drop-upload',
						'photoCompUpload',
						array(
							'token'          => $token_param,
							'apiUrl'         => esc_url_raw( rest_url() ),
							'nonce'          => wp_create_nonce( 'wp_rest' ),
							'categories'     => $categories_js,
							'quotas'         => array_column( $available_categories, null, 'slug' ),
							'maxFileSize'    => $max_file_size,
							'allowedFormats' => $constraints['allowed_formats'],
							'interclub'      => array(
								'enabled'     => (bool) $interclub['enabled'],
								'substitutes' => Competition_Settings::substitutes( $settings ),
							),
						)
					);

					// The script's messages come from the plugin's language pack, like the rest of the page.
					wp_set_script_translations( 'photo-comp-drag-drop-upload', 'photo-competition-manager' );
					?>

					<!-- Fallback: Traditional single upload -->
					<div class="photo-comp-fallback-upload">
						<h3><?php esc_html_e( 'Or Upload One Image at a Time', 'photo-competition-manager' ); ?></h3>
						<p><?php esc_html_e( 'If the drag-and-drop interface is not working, you can use this traditional upload form.', 'photo-competition-manager' ); ?></p>

						<?php
						// Build form action URL with token to preserve it across submissions.
						$form_action = add_query_arg( 'token', rawurlencode( $token_param ), get_permalink() );
						?>
						<form method="post" enctype="multipart/form-data" class="competition-upload-form" action="<?php echo esc_url( $form_action ); ?>">
							<?php wp_nonce_field( 'photo_competition_upload_with_token', 'photo_competition_nonce' ); ?>

							<?php if ( 1 === count( $available_categories ) ) : ?>
								<?php
								$single_category = $available_categories[0];
								$remaining       = $single_category['remaining'];
								?>
								<p>
									<label>
										<?php esc_html_e( 'Category:', 'photo-competition-manager' ); ?>
									</label>
									<strong><?php echo esc_html( $single_category['label'] ); ?></strong>
									<small>
										<?php
										echo esc_html(
											sprintf(
												/* translators: 1: remaining slots, 2: total places */
												__( '(%1$d of %2$d remaining)', 'photo-competition-manager' ),
												$remaining,
												$single_category['current'] + $remaining
											)
										);
										?>
									</small>
									<input type="hidden" name="category" value="<?php echo esc_attr( $single_category['slug'] ); ?>" />
								</p>
							<?php else : ?>
								<p>
									<label for="category">
										<?php esc_html_e( 'Category:', 'photo-competition-manager' ); ?>
										<span class="required">*</span>
									</label>
									<select id="category" name="category" required>
										<option value=""><?php esc_html_e( '-- Select Category --', 'photo-competition-manager' ); ?></option>
										<?php foreach ( $available_categories as $cat ) : ?>
											<option value="<?php echo esc_attr( $cat['slug'] ); ?>">
												<?php
												echo esc_html(
													sprintf(
														/* translators: 1: category label, 2: remaining slots, 3: total places */
														__( '%1$s (%2$d of %3$d remaining)', 'photo-competition-manager' ),
														$cat['label'],
														$cat['remaining'],
														$cat['current'] + $cat['remaining']
													)
												);
												?>
											</option>
										<?php endforeach; ?>
									</select>
								</p>
							<?php endif; ?>

							<p>
								<label for="image">
									<?php esc_html_e( 'Image:', 'photo-competition-manager' ); ?>
									<span class="required">*</span>
								</label>
								<input
									type="file"
									id="image"
									name="image"
									accept="<?php echo esc_attr( $this->get_accept_formats( $constraints['allowed_formats'] ) ); ?>"
									required
								/>
								<small>
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: max file size in MB, 2: allowed formats, 3: width in pixels, 4: height in pixels */
											__( 'Max size: %1$d MB. Formats: %2$s. Images larger than %3$d × %4$d pixels will be resized to fit.', 'photo-competition-manager' ),
											floor( $max_file_size / MB_IN_BYTES ),
											strtoupper( implode( ', ', $constraints['allowed_formats'] ) ),
											$constraints['max_width'],
											$constraints['max_height']
										)
									);
									?>
								</small>
							</p>

							<?php if ( $interclub['enabled'] ) : ?>
								<p>
									<label for="photographer">
										<?php esc_html_e( 'Photographer:', 'photo-competition-manager' ); ?>
										<span class="required">*</span>
									</label>
									<input type="text" id="photographer" name="photographer" maxlength="191" required />
								</p>
								<?php if ( $interclub['substitutes'] > 0 ) : ?>
									<p>
										<label>
											<input type="checkbox" name="substitute" value="1" />
											<?php esc_html_e( 'This is a substitute', 'photo-competition-manager' ); ?>
										</label>
									</p>
								<?php endif; ?>
							<?php endif; ?>

							<p>
								<button type="submit" name="photo_competition_upload" class="button">
									<?php esc_html_e( 'Upload Image', 'photo-competition-manager' ); ?>
								</button>
							</p>
						</form>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The form asking for an upload link, one per request.
	 *
	 * @return Link_Request_Form
	 */
	private function link_form(): Link_Request_Form {
		if ( ! $this->link_form ) {
			$this->link_form = new Link_Request_Form( 'photo_competition_request_token', 'photo_competition_nonce' );
		}

		return $this->link_form;
	}
}
