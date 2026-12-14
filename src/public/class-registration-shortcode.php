<?php
/**
 * The registration page: people and clubs registering for competitions.
 *
 * @package PhotoCompetitionManager\Frontend
 */

namespace PhotoCompetitionManager\Frontend;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Service\Competition_Entry;
use PhotoCompetitionManager\Service\Competition_Labels;
use PhotoCompetitionManager\Service\Registration;
use PhotoCompetitionManager\Service\Unsubscribe_Link;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Support\Link_Request_Form;

use function PhotoCompetitionManager\Support\format_site_date;
use function PhotoCompetitionManager\Support\utc_time;

/**
 * Shortcode [competition_registration]. Lists every competition open for
 * registration, each with a form asking only for an email address. The
 * emailed link brings the person back here to finish signing up: a member
 * checks their name, a new address gives a name and grade. Mail scanners
 * open links, so only a POST enters anyone. The rules are Registration's.
 *
 * @since 0.6.0
 */
class Registration_Shortcode {

	const SHORTCODE = 'competition_registration';

	/**
	 * The emailed link's page's button name, and its nonce action.
	 */
	const CONFIRM = 'photo_comp_registration_confirm';

	/**
	 * Field a bot fills in and a person never sees. Named so autofill doesn't
	 * recognise it: a filled one gets the usual reply and sends nothing.
	 */
	const HONEYPOT = 'photo_comp_hp';

	/**
	 * Registration, made when the page is shown: the shortcode is set up on every request.
	 *
	 * @var Registration|null
	 */
	private $registration;

	/**
	 * The competition whose form gets what was posted back, after a refusal or a stale form.
	 *
	 * @var int
	 */
	private $refill_id = 0;

	/**
	 * The registration form's nonce and email field.
	 *
	 * @var Link_Request_Form
	 */
	private $form;

	/**
	 * Constructor.
	 *
	 * @param Registration|null $registration Registration.
	 */
	public function __construct( ?Registration $registration = null ) {
		$this->registration = $registration;
		$this->form         = new Link_Request_Form( 'photo_comp_register', 'photo_comp_register_nonce' );
	}

	/**
	 * Attach hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render' ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes (unused).
	 * @return string
	 */
	public function render( $atts ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Shortcode signature requires $atts.
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- DONOTCACHEPAGE is a WP Super Cache constant.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

		$page_url = (string) get_permalink();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The key is its own authentication.
		$key = isset( $_GET[ Registration::QUERY_ARG ] ) && is_string( $_GET[ Registration::QUERY_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ Registration::QUERY_ARG ] ) ) : '';

		ob_start();
		echo '<div class="photo-comp-registration">';

		if ( '' === $key || ! $this->render_confirmation( $key ) ) {
			$this->render_form_page( $page_url );
		}
		echo '</div>';

		return (string) ob_get_clean();
	}

	/**
	 * Show the outcome of a posted form, if any, and the competitions open for registration.
	 *
	 * @param string $page_url This page's URL, for the emailed link.
	 * @return void
	 */
	private function render_form_page( string $page_url ): void {
		$message = (string) $this->form->handle(
			function ( string $email ) use ( $page_url ): string {
				return $this->register_from_post( $email, $page_url );
			}
		);

		// A stale form is filled back in, as a refused one is.
		$this->refill_id = $this->refill_id ? $this->refill_id : absint( $this->form->refill( 'competition_id' ) );

		echo wp_kses_post( $message );
		$this->render_competitions();
	}

	/**
	 * Register from the posted form.
	 *
	 * @param string $email    Address typed in.
	 * @param string $page_url This page.
	 * @return string Message to show.
	 */
	private function register_from_post( string $email, string $page_url ): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Link_Request_Form::handle() checked the nonce.
		$competition_id = isset( $_POST['competition_id'] ) ? absint( $_POST['competition_id'] ) : 0;
		$opt_out        = ! empty( $_POST['stop_announcements'] );
		$honeypot       = isset( $_POST[ self::HONEYPOT ] ) && is_string( $_POST[ self::HONEYPOT ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ self::HONEYPOT ] ) ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$sent = '<p class="success">' . esc_html__( "Check your email. We've sent you a link to finish signing up.", 'photo-competition-manager' ) . '</p>';

		// A bot filled in the field people can't see: tell it what a person is told.
		if ( '' !== $honeypot ) {
			return $sent;
		}

		$result = $this->registration()->request( $competition_id, $email, $page_url, $opt_out );
		if ( true === $result ) {
			return $sent;
		}

		$this->refill_id = $competition_id;

		return '<p class="error">' . esc_html( $result->get_error_message() ) . '</p>';
	}

	/**
	 * Show the form to finish signing up from a link, why it wouldn't enter anyone, or the outcome once it's submitted.
	 *
	 * @param string $key Key from the link.
	 * @return bool False when the page should list the competitions too: the link isn't valid, or it was refused.
	 */
	private function render_confirmation( string $key ): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- This is the nonce check.
		$pressed = isset( $_POST[ self::CONFIRM ] );
		$nonce   = isset( $_POST['photo_comp_registration_nonce'] ) && is_string( $_POST['photo_comp_registration_nonce'] ) ? sanitize_key( wp_unslash( $_POST['photo_comp_registration_nonce'] ) ) : '';
		$posted  = array(
			'name'  => isset( $_POST['registration_name'] ) && is_string( $_POST['registration_name'] ) ? sanitize_text_field( wp_unslash( $_POST['registration_name'] ) ) : '',
			'grade' => isset( $_POST['registration_grade'] ) && is_string( $_POST['registration_grade'] ) ? sanitize_title( wp_unslash( $_POST['registration_grade'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$error = '';
		if ( $pressed && false !== wp_verify_nonce( $nonce, self::CONFIRM ) ) {
			$outcome = $this->registration()->confirm( $key, $posted['name'], $posted['grade'] );
			if ( 'invalid_input' !== $outcome['status'] ) {
				$this->render_outcome( $outcome );
				return $this->ends_here( $outcome );
			}
			$error = $outcome['message'];
		} elseif ( $pressed ) {
			$error = __( 'This form has expired. Please press the button again.', 'photo-competition-manager' );
		}

		$registration = $this->registration()->pending( $key );
		if ( ! $registration ) {
			echo '<p class="notice">' . esc_html__( 'This link has expired or has already been used. Sign up again below to get a new one.', 'photo-competition-manager' ) . '</p>';
			return false;
		}

		// Shown in place of the form, and the link isn't used up, so it works once an admin fixes the reason.
		$blocked = $this->registration()->wont_enter( $registration );
		if ( null !== $blocked ) {
			$this->render_outcome( $blocked );
			if ( 'already_entrant' === $blocked['status'] && $registration->stop_announcements ) {
				$this->render_stop_link( $registration->member );
			}
			return $this->ends_here( $blocked );
		}

		if ( '' !== $error ) {
			echo '<p class="error">' . esc_html( $error ) . '</p>';
		}

		$this->render_finish_form( $registration, $pressed ? $posted : null );

		return true;
	}

	/**
	 * The form on the emailed link's page. A member checks their name and
	 * sees their grade, which only an admin changes; a new address gives a
	 * name and grade.
	 *
	 * @param object                                  $registration Registration row from pending().
	 * @param array{name: string, grade: string}|null $posted       What was submitted, to fill back in, or null.
	 * @return void
	 */
	private function render_finish_form( object $registration, ?array $posted ): void {
		$competition = $registration->competition;
		$member      = $registration->member;
		$labels      = new Competition_Labels();
		$title       = $labels->title_for_everyone( $competition );
		$interclub   = Competition_Settings::is_interclub( $competition );
		// A registration made before the email was asked for first holds a name and grade.
		$name  = null !== $posted ? $posted['name'] : ( $member ? (string) $member->name : (string) $registration->name );
		$grade = null !== $posted ? $posted['grade'] : (string) $registration->grade;
		/* translators: %s: Competition title */
		$button = $member ? sprintf( __( 'Sign me up for %s', 'photo-competition-manager' ), $title ) : __( 'Sign up', 'photo-competition-manager' );
		?>
		<form method="post" class="photo-comp-form photo-comp-registration-confirm">
			<?php wp_nonce_field( self::CONFIRM, 'photo_comp_registration_nonce' ); ?>
			<p>
				<?php
				/* translators: 1: Competition title, 2: Email address */
				echo esc_html( sprintf( __( 'Finish signing up for %1$s with %2$s.', 'photo-competition-manager' ), $title, $registration->email ) );
				?>
			</p>
			<p>
				<label for="photo-comp-registration-name"><?php echo $interclub ? esc_html__( "Club's name", 'photo-competition-manager' ) : esc_html__( 'Your name', 'photo-competition-manager' ); ?></label>
				<input type="text" id="photo-comp-registration-name" name="registration_name" maxlength="<?php echo esc_attr( (string) Members_Repository::NAME_MAX_LENGTH ); ?>" value="<?php echo esc_attr( $name ); ?>" required />
			</p>
			<?php if ( $member ) : ?>
				<p class="photo-comp-registration-grade">
					<?php
					/* translators: %s: Grade name */
					echo esc_html( sprintf( __( 'Grade: %s', 'photo-competition-manager' ), $labels->grade_label( $competition, (string) $member->grade ) ) );
					?>
					<br />
					<?php esc_html_e( 'If your grade is wrong, ask the competition organiser to change it.', 'photo-competition-manager' ); ?>
				</p>
			<?php else : ?>
				<p>
					<label for="photo-comp-registration-grade"><?php esc_html_e( 'Grade', 'photo-competition-manager' ); ?></label>
					<select id="photo-comp-registration-grade" name="registration_grade" required>
						<option value=""><?php esc_html_e( 'Choose a grade', 'photo-competition-manager' ); ?></option>
						<?php foreach ( $this->registration()->grade_choices( $competition ) as $slug => $label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>"<?php selected( $grade, $slug ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php endif; ?>
			<p>
				<button type="submit" name="<?php echo esc_attr( self::CONFIRM ); ?>" value="1" class="button"><?php echo esc_html( $button ); ?></button>
			</p>
		</form>
		<?php
	}

	/**
	 * Whether the page stops at an outcome. After a refusal or a dead link
	 * it lists the competitions too, since the reason often says to
	 * sign up again.
	 *
	 * @param array{status: string, message: string} $outcome Outcome.
	 * @return bool
	 */
	private function ends_here( array $outcome ): bool {
		return in_array( $outcome['status'], array( 'registered', 'already_entrant' ), true );
	}

	/**
	 * Show what confirming did, or why it wouldn't enter anyone.
	 *
	 * @param array{status: string, message: string} $outcome Outcome.
	 * @return void
	 */
	private function render_outcome( array $outcome ): void {
		$classes = array(
			'registered'      => 'success',
			'already_entrant' => 'notice',
		);
		echo '<p class="' . esc_attr( $classes[ $outcome['status'] ] ?? 'error' ) . '">' . esc_html( $outcome['message'] ) . '</p>';
	}

	/**
	 * The link to stop announcements, for an entrant who ticked the opt-out
	 * box. They have nothing to finish, so the tick isn't applied, and opening
	 * the emailed link must not change anything.
	 *
	 * @param object $member Member row.
	 * @return void
	 */
	private function render_stop_link( object $member ): void {
		if ( ( new Announcements() )->stopped( $member ) ) {
			return;
		}

		echo '<p>' . esc_html__( 'You asked not to be emailed about future competitions. Use this link to stop those emails:', 'photo-competition-manager' )
			. ' <a href="' . esc_url( ( new Unsubscribe_Link() )->url( $member ) ) . '">' . esc_html__( 'Stop emails about future competitions', 'photo-competition-manager' ) . '</a></p>';
	}

	/**
	 * List the competitions open for registration, each with its form.
	 *
	 * @return void
	 */
	private function render_competitions(): void {
		$competitions = $this->registration()->open_competitions();

		if ( ! $competitions ) {
			echo '<p>' . esc_html__( 'No competitions are open for registration at the moment.', 'photo-competition-manager' ) . '</p>';
			return;
		}

		$labels = new Competition_Labels();

		foreach ( $competitions as $competition ) {
			$id        = (int) $competition->id;
			$interclub = Competition_Settings::is_interclub( $competition );
			$refill    = $id === $this->refill_id;
			$value     = function ( string $field ) use ( $refill ): string {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only fills the form back in; nothing is saved.
				return $refill && isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
			};
			?>
			<section class="photo-comp-registration-competition">
				<h3><?php echo esc_html( $labels->title_for_everyone( $competition ) ); ?></h3>
				<?php if ( ! empty( $competition->open_date ) && $competition->open_date > utc_time() ) : ?>
					<p class="photo-comp-registration-dates">
						<?php
						/* translators: %s: Date uploads open */
						echo esc_html( sprintf( __( 'Uploads open on %s', 'photo-competition-manager' ), format_site_date( $competition->open_date ) ) );
						?>
					</p>
				<?php elseif ( ! empty( $competition->close_date ) ) : ?>
					<p class="photo-comp-registration-dates">
						<?php
						/* translators: %s: Date uploads close */
						echo esc_html( sprintf( __( 'Uploads are open and close on %s', 'photo-competition-manager' ), format_site_date( $competition->close_date ) ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( Competition_Entry::has_fee( $competition ) ) : ?>
					<p class="photo-comp-registration-fee">
						<?php
						/* translators: %s: Entry fee, such as "€20" */
						echo esc_html( sprintf( __( 'Entry fee: %s', 'photo-competition-manager' ), $competition->entry_fee ) );
						?>
					</p>
				<?php endif; ?>
				<form method="post" class="photo-comp-form photo-comp-registration-form">
					<?php $this->form->nonce_field(); ?>
					<input type="hidden" name="competition_id" value="<?php echo esc_attr( (string) $id ); ?>" />
					<?php if ( $interclub ) : ?>
						<p class="notice photo-comp-registration-club-email"><?php esc_html_e( "Use an address only the club uses. An address you already use to enter competitions yourself can't also be your club's.", 'photo-competition-manager' ); ?></p>
					<?php endif; ?>
					<p>
						<label for="photo-comp-registration-email-<?php echo esc_attr( (string) $id ); ?>"><?php echo $interclub ? esc_html__( "Club's email address", 'photo-competition-manager' ) : esc_html__( 'Your email address', 'photo-competition-manager' ); ?></label>
						<input type="email" id="photo-comp-registration-email-<?php echo esc_attr( (string) $id ); ?>" name="member_email" value="<?php echo esc_attr( $value( 'member_email' ) ); ?>" aria-describedby="photo-comp-registration-email-help-<?php echo esc_attr( (string) $id ); ?>" required />
						<small id="photo-comp-registration-email-help-<?php echo esc_attr( (string) $id ); ?>"><?php echo esc_html( Announcements::sign_up_notice() ); ?></small>
					</p>
					<p>
						<label class="photo-comp-checkbox">
							<input type="checkbox" name="stop_announcements" value="1"<?php checked( '' !== $value( 'stop_announcements' ) ); ?> />
							<span><?php esc_html_e( "Don't email me about future competitions", 'photo-competition-manager' ); ?></span>
						</label>
					</p>
					<p class="photo-comp-registration-hp" aria-hidden="true" style="position: absolute; left: -9999px;">
						<label for="photo-comp-registration-hp-<?php echo esc_attr( (string) $id ); ?>"><?php esc_html_e( 'Leave this empty', 'photo-competition-manager' ); ?></label>
						<input type="text" id="photo-comp-registration-hp-<?php echo esc_attr( (string) $id ); ?>" name="<?php echo esc_attr( self::HONEYPOT ); ?>" value="" tabindex="-1" autocomplete="off" />
					</p>
					<p>
						<button type="submit" name="photo_comp_register" value="1" class="button"><?php esc_html_e( 'Sign up', 'photo-competition-manager' ); ?></button>
					</p>
				</form>
			</section>
			<?php
		}
	}

	/**
	 * Registration, made on first use.
	 *
	 * @return Registration
	 */
	private function registration(): Registration {
		if ( ! $this->registration ) {
			$this->registration = new Registration();
		}

		return $this->registration;
	}
}
