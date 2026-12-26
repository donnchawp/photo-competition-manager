<?php
/**
 * Registration: people and clubs making themselves entrants.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competition_Types_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Registrations_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Support\Email_Configuration;
use WP_Error;

/**
 * A competition for selected entrants can take registrations. Someone types
 * their email address into the form and is emailed a link; nothing else
 * happens until they finish signing up from it. The link's page asks a
 * member to check their name, and a new address for a name and grade;
 * finishing enters them, creating a member for a new address. One address
 * is one member, so a person's address can't register a club, nor a club's
 * a person.
 *
 * Whether an address is a member's, and why a registration is refused, is
 * only ever said on the page the emailed link opens, so the form says
 * nothing about who is a member.
 *
 * @since 0.6.0
 */
class Registration {

	/**
	 * Query argument the key travels in.
	 */
	const QUERY_ARG = 'registration_key';

	/**
	 * How long a link works, unless registration closes first.
	 */
	const LIFETIME = 7 * DAY_IN_SECONDS;

	/**
	 * How long an address waits before it can register for the same competition again.
	 */
	const ADDRESS_WAIT = 5 * MINUTE_IN_SECONDS;

	/**
	 * How long a used link still answers with its outcome, so a double-click on
	 * Confirm isn't told the link has expired.
	 */
	const REPEAT_WAIT = 10 * MINUTE_IN_SECONDS;

	/**
	 * Daily cron event deleting expired registrations.
	 */
	const CLEANUP_HOOK = 'photo_comp_registration_cleanup';

	/**
	 * Current Unix time.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Registrations waiting to be confirmed.
	 *
	 * @var Registrations_Repository
	 */
	private $registrations;

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Members repository.
	 *
	 * @var Members_Repository
	 */
	private $members;

	/**
	 * Entrants repository.
	 *
	 * @var Entrants_Repository
	 */
	private $entrants;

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
	 * Competition labels, for grade names.
	 *
	 * @var Competition_Labels
	 */
	private $labels;

	/**
	 * Email service.
	 *
	 * @var Email_Service
	 */
	private $email;

	/**
	 * Competition types repository.
	 *
	 * @var Competition_Types_Repository
	 */
	private $types;

	/**
	 * Who gets announcements.
	 *
	 * @var Announcements
	 */
	private $announcements;

	/**
	 * Constructor.
	 *
	 * @param callable|null $clock Returns the current Unix time. Defaults to time().
	 */
	public function __construct( ?callable $clock = null ) {
		$this->clock         = $clock ? $clock : 'time';
		$this->registrations = new Registrations_Repository();
		$this->competitions  = new Competitions_Repository();
		$this->members       = new Members_Repository();
		$this->entrants      = new Entrants_Repository();
		$this->workflow      = new Competition_Workflow( $this->competitions );
		$this->entry         = new Competition_Entry( $this->competitions, $this->members );
		$this->labels        = new Competition_Labels();
		$this->email         = new Email_Service();
		$this->types         = new Competition_Types_Repository();
		$this->announcements = new Announcements();
	}

	/**
	 * Whether a competition takes registrations: it's for selected entrants
	 * and registration is turned on. It may not be open for them now.
	 *
	 * @since 0.6.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public static function takes_registrations( object $competition ): bool {
		return Competition_Entry::is_selected( $competition ) && ! empty( $competition->registration_open );
	}

	/**
	 * Whether a competition is open for registration: it's for selected
	 * entrants, takes registrations, is scheduled or accepting uploads, its
	 * entrants can still change, and its registration close date, if any,
	 * hasn't come.
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function is_open( object $competition ): bool {
		if ( ! self::takes_registrations( $competition ) ) {
			return false;
		}

		$closes = (string) ( $competition->registration_closes ?? '' );
		if ( '' !== $closes && $closes <= $this->now() ) {
			return false;
		}

		return in_array( $this->workflow->phase( $competition ), array( Competition_Workflow::PHASE_SCHEDULED, Competition_Workflow::PHASE_ACCEPTING_UPLOADS ), true )
			&& null === $this->entry->change_refusal( $competition );
	}

	/**
	 * The competitions open for registration, the soonest to open first.
	 *
	 * @return object[] Competition rows.
	 */
	public function open_competitions(): array {
		return array_values( array_filter( $this->competitions->all_unclosed_by_open_date(), array( $this, 'is_open' ) ) );
	}

	/**
	 * The grades someone can register in: those the competition's type
	 * uses, with the type's names for them.
	 *
	 * @param object $competition Competition row.
	 * @return array<string, string> Grade slug => name.
	 */
	public function grade_choices( object $competition ): array {
		return array_intersect_key( $this->labels->grade_labels( $competition ), array_flip( $this->labels->used_grades( $competition ) ) );
	}

	/**
	 * Turn registration on or off, with the day it closes, or none.
	 *
	 * @param object      $competition Competition row.
	 * @param bool        $open        Whether it takes registrations.
	 * @param string|null $closes      When registration closes (UTC), or null for when uploads close.
	 * @return true|WP_Error 'not_selected_mode', or the update's error.
	 */
	public function set_registration( object $competition, bool $open, ?string $closes ) {
		if ( ! Competition_Entry::is_selected( $competition ) ) {
			return new WP_Error( 'not_selected_mode', __( 'Only a competition for selected entrants can take registrations.', 'photo-competition-manager' ) );
		}

		$updated = $this->competitions->update(
			(int) $competition->id,
			array(
				'registration_open'   => $open,
				'registration_closes' => $closes,
			)
		);

		return is_wp_error( $updated ) ? $updated : true;
	}

	/**
	 * Sign up for a competition: email a link to finish signing up.
	 *
	 * A closed competition or a bad address is refused, saying why.
	 * Otherwise the answer is always the same, whatever the address: who
	 * is a member, and why they couldn't enter, is only said to the
	 * address's owner. An address can ask for a competition once every few
	 * minutes, or straight away when the email couldn't be sent.
	 *
	 * @since 0.6.0
	 * @since 0.7.0 Takes only the email address; the name and grade are asked for on the link's page.
	 *              Takes whether they opted out of announcements, which counts once they finish.
	 * @since 0.8.0 Says when the email couldn't be sent.
	 *
	 * @param int    $competition_id     Competition ID.
	 * @param string $email              Email address typed in.
	 * @param string $page_url           URL of the registration page.
	 * @param bool   $stop_announcements Whether they opted out of announcements.
	 * @return true|WP_Error 'registration_closed', 'invalid_email' or 'registration_not_sent'.
	 */
	public function request( int $competition_id, string $email, string $page_url, bool $stop_announcements = false ) {
		$email       = strtolower( sanitize_email( $email ) );
		$competition = $this->competitions->find( $competition_id );

		if ( ! $competition || ! $this->is_open( $competition ) ) {
			return new WP_Error( 'registration_closed', __( 'Registration for this competition has closed.', 'photo-competition-manager' ) );
		}

		if ( ! is_email( $email ) || strlen( $email ) > Members_Repository::EMAIL_MAX_LENGTH ) {
			return new WP_Error( 'invalid_email', __( 'Enter a valid email address.', 'photo-competition-manager' ) );
		}

		$address_key = 'photo_comp_registration_email_' . md5( $email . '|' . (int) $competition->id );
		if ( get_transient( $address_key ) ) {
			// No new link is sent, so the one they have carries the choice.
			if ( $stop_announcements ) {
				$this->registrations->stop_announcements( (int) $competition->id, $email );
			}
			return true;
		}
		set_transient( $address_key, 1, self::ADDRESS_WAIT );

		// Registration closing stops the link too: confirm() refuses it, saying so.
		$key = bin2hex( random_bytes( 32 ) );
		$id  = $this->registrations->create(
			array(
				'competition_id'     => (int) $competition->id,
				'name'               => '',
				'email'              => $email,
				'grade'              => '',
				'token_hash'         => hash( 'sha256', $key ),
				'expires_at'         => gmdate( 'Y-m-d H:i:s', ( $this->clock )() + self::LIFETIME ),
				'created_at'         => $this->now(),
				'stop_announcements' => (int) $stop_announcements,
			)
		);
		if ( ! $id ) {
			return $this->not_sent( $address_key );
		}

		// The address isn't confirmed yet: the email greets the address.
		$recipient = (object) array(
			'name'  => '',
			'email' => $email,
			'grade' => '',
		);
		$sent      = $this->email->send( 'registration_link', $recipient, $competition, array( '{registration_link}' => add_query_arg( self::QUERY_ARG, $key, $page_url ) ) );
		if ( is_wp_error( $sent ) ) {
			// Nobody has this link, so don't keep the address with it.
			$this->registrations->delete( $id );
			return $this->not_sent( $address_key );
		}

		return true;
	}

	/**
	 * The answer when no link went out, letting the address ask again
	 * straight away. It's the same for any address, so it doesn't say who
	 * is a member.
	 *
	 * @param string $address_key Transient holding the address's wait.
	 * @return WP_Error
	 */
	private function not_sent( string $address_key ): WP_Error {
		delete_transient( $address_key );

		return new WP_Error( 'registration_not_sent', __( "The email couldn't be sent. Please try again.", 'photo-competition-manager' ) );
	}

	/**
	 * The registration a key belongs to, if it's waiting and hasn't expired
	 * and its competition still exists.
	 *
	 * @since 0.7.0 Attaches the member the address belongs to, if any, in `member`.
	 *
	 * @param string $key Key from the link.
	 * @return object|null Registration row, with its competition row in
	 *                     `competition` and its member row or null in
	 *                     `member`, or null. Only for the page the emailed
	 *                     link opens: the form must not say who is a member.
	 */
	public function pending( string $key ): ?object {
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $key ) ) {
			return null;
		}

		$registration = $this->registrations->find_live( hash( 'sha256', $key ), $this->now() );
		$competition  = $registration ? $this->competitions->find( (int) $registration->competition_id ) : null;
		if ( ! $competition ) {
			return null;
		}

		$registration->competition = $competition;
		$registration->member      = $this->members->find_by_email( (string) $registration->email );

		return $registration;
	}

	/**
	 * Finish signing up from the emailed link's page. A member's name is
	 * saved if they changed it; their grade and type stay as an admin set
	 * them, so the grade posted is only used for a new address. A link that
	 * enters someone works once; a refused one, or one with a mistake in
	 * the form, keeps working until it expires.
	 *
	 * @since 0.6.0
	 * @since 0.7.0 Takes the name and grade from the link's page.
	 *
	 * @param string $key   Key from the link.
	 * @param string $name  Name submitted.
	 * @param string $grade Grade submitted; ignored for a member.
	 * @return array{status: string, message: string} Status 'registered',
	 *         'already_entrant', 'refused' (the message says why),
	 *         'invalid_input' (a blank name or a grade the competition doesn't
	 *         use) or 'invalid' (expired, used or never issued).
	 */
	public function confirm( string $key, string $name, string $grade ): array {
		$registration = $this->pending( $key );
		$used_key     = 'photo_comp_registration_used_' . hash( 'sha256', $key );
		if ( ! $registration ) {
			return $this->used_or_invalid( $used_key );
		}

		// A refusal leaves the link working, so it can be used once an admin fixes the reason.
		$blocked = $this->wont_enter( $registration );
		if ( null !== $blocked ) {
			return $blocked;
		}

		$member = $registration->member;
		$name   = Members_Repository::clean_name( $name );
		if ( '' === $name ) {
			return self::outcome( 'invalid_input', __( 'Enter a name.', 'photo-competition-manager' ) );
		}

		if ( ! $member && ! isset( $this->grade_choices( $registration->competition )[ $grade ] ) ) {
			return self::outcome( 'invalid_input', __( 'Choose a grade.', 'photo-competition-manager' ) );
		}

		// Saved while the link still waits, so it works again if the name can't be saved.
		if ( $member ) {
			$member = $this->rename( $registration->competition, $member, $name );
			if ( is_wp_error( $member ) ) {
				return self::outcome( 'refused', $member->get_error_message() );
			}
		}

		// Deleted before entering them, so a second request with the same link finds nothing.
		if ( ! $this->registrations->delete( (int) $registration->id ) ) {
			return $this->used_or_invalid( $used_key );
		}

		$competition = $registration->competition;
		$title       = $this->labels->title_for_everyone( $competition );

		/* translators: %s: Competition title */
		$outcome = self::outcome( 'registered', sprintf( __( "Thanks, you're signed up for %s. We've emailed you the details.", 'photo-competition-manager' ), $title ) );
		$this->remember_use( $used_key, (int) $competition->id, 0, $outcome );

		$member = $member ?? $this->create_member( $competition, $registration->email, $name, $grade );
		if ( is_wp_error( $member ) ) {
			delete_transient( $used_key );
			return self::outcome( 'refused', $member->get_error_message() );
		}

		// Never turns them back on for a member who had stopped them. If it
		// can't be saved, the email below still has the link to stop them.
		if ( $registration->stop_announcements ) {
			$this->announcements->set( $member, false );
		}

		$this->enter( $competition, $member );
		$this->remember_use( $used_key, (int) $competition->id, (int) $member->id, $outcome );

		return $outcome;
	}

	/**
	 * Why confirming a registration wouldn't enter anyone, as confirm()
	 * would answer, or null when it would. Changes nothing, so the page an
	 * emailed link opens can show it in place of the form.
	 *
	 * @since 0.6.0
	 * @param object $registration Registration row from pending().
	 * @return array{status: string, message: string}|null Status 'already_entrant' or 'refused', or null.
	 */
	public function wont_enter( object $registration ): ?array {
		$competition = $registration->competition;
		$title       = $this->labels->title_for_everyone( $competition );
		$member      = $registration->member;

		// First, so an entrant an admin has since moved to another type isn't told they can't register.
		if ( $member && $this->entrants->has( (int) $competition->id, (int) $member->id ) ) {
			/* translators: %s: Competition title */
			return self::outcome( 'already_entrant', sprintf( __( "You're already entered in %s, so nothing has changed.", 'photo-competition-manager' ), $title ) );
		}

		$refusal = $this->refusal( $competition, $title, $member );

		return null === $refusal ? null : self::outcome( 'refused', $refusal );
	}

	/**
	 * The answer for a link that is no longer waiting. A double-click sends
	 * the link twice, and the second answer is the one shown: while the
	 * first is entering them, or once it has and they're still entered, it
	 * gets the same answer.
	 *
	 * @param string $used_key Transient key remember_use() kept the answer under.
	 * @return array{status: string, message: string}
	 */
	private function used_or_invalid( string $used_key ): array {
		$used = get_transient( $used_key );
		if ( is_array( $used ) && ( ! $used['member_id'] || $this->entrants->has( $used['competition_id'], $used['member_id'] ) ) ) {
			return $used['outcome'];
		}

		return self::outcome( 'invalid', __( 'This link has expired or has already been used. Sign up again to get a new one.', 'photo-competition-manager' ) );
	}

	/**
	 * Keep a used link's answer for a repeat of it.
	 *
	 * @param string                                 $used_key    Transient name.
	 * @param int                                    $competition Competition ID.
	 * @param int                                    $member_id   The member entered, or 0 while they're being entered.
	 * @param array{status: string, message: string} $outcome     The answer.
	 * @return void
	 */
	private function remember_use( string $used_key, int $competition, int $member_id, array $outcome ): void {
		set_transient(
			$used_key,
			array(
				'competition_id' => $competition,
				'member_id'      => $member_id,
				'outcome'        => $outcome,
			),
			self::REPEAT_WAIT
		);
	}

	/**
	 * Why a registration can't be confirmed, or null when it can.
	 *
	 * @param object      $competition Competition row.
	 * @param string      $title       Competition title.
	 * @param object|null $member      The member holding its address, if any.
	 * @return string|null
	 */
	private function refusal( object $competition, string $title, ?object $member ): ?string {
		if ( ! $this->is_open( $competition ) ) {
			/* translators: %s: Competition title */
			return sprintf( __( 'Registration for %s has closed, so you can\'t enter it now.', 'photo-competition-manager' ), $title );
		}

		// A new address chooses its grade on the link's page, from the grades the competition uses.
		if ( ! $member ) {
			return null;
		}

		$refusal = $this->entry->entry_refusal( $competition, $member );
		if ( Competition_Entry::INACTIVE === $refusal ) {
			return __( 'This email address belongs to a deactivated member. Ask the competition organiser to reactivate it.', 'photo-competition-manager' );
		}

		// Nothing says whether a member with no type is a person or a club, so registering mustn't decide it.
		if ( Competition_Entry::NO_TYPE === $refusal ) {
			/* translators: %s: Competition title */
			return sprintf( __( 'This email address belongs to a member with no type, so it can\'t sign up for %s. Ask the competition organiser to give it a type.', 'photo-competition-manager' ), $title );
		}

		// A member has one type, and only an admin changes it.
		if ( Competition_Entry::NOT_IN_TYPE === $refusal ) {
			$type      = $this->types->find( (int) $member->type_id );
			$is_a_club = $type && Competition_Settings::type_is_interclub( $type );
			$interclub = Competition_Settings::is_interclub( $competition );

			if ( $interclub !== $is_a_club ) {
				return $interclub
					/* translators: %s: Competition title */
					? sprintf( __( '%s is a competition between clubs, and this email address is a person\'s, not a club\'s. Sign up the club with an address only the club uses.', 'photo-competition-manager' ), $title )
					/* translators: %s: Competition title */
					: sprintf( __( 'This email address is a club\'s, and %s is for individual photographers. Sign up with your own address.', 'photo-competition-manager' ), $title );
			}

			/* translators: 1: Competition title, 2: Competition type name */
			return sprintf( __( 'This email address belongs to a member of %2$s, so it can\'t sign up for %1$s. Ask the competition organiser if you should be moved.', 'photo-competition-manager' ), $title, $type ? $type->name : '' );
		}

		if ( Competition_Entry::GRADE_NOT_USED === $refusal ) {
			/* translators: %s: Competition title */
			return sprintf( __( 'Your grade isn\'t one %s uses, so you can\'t enter it. Ask the competition organiser if you think your grade is wrong.', 'photo-competition-manager' ), $title );
		}

		return null;
	}

	/**
	 * Save the name a member signed up with, if they changed it, and log
	 * the old one, so the organiser can tell who it was.
	 *
	 * @param object $competition Competition row.
	 * @param object $member      Member row.
	 * @param string $name        Name submitted.
	 * @return object|WP_Error Member row, or why the name couldn't be saved.
	 */
	private function rename( object $competition, object $member, string $name ) {
		if ( $name === (string) $member->name ) {
			return $member;
		}

		$updated = $this->members->update( (int) $member->id, array( 'name' => $name ) );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		$renamed       = clone $member;
		$renamed->name = $name;

		$this->log(
			$competition,
			'member_renamed',
			/* translators: 1: Old member name, 2: New member name */
			sprintf( __( '%1$s changed their name to %2$s when signing up.', 'photo-competition-manager' ), $member->name, $name ),
			$renamed
		);

		return $renamed;
	}

	/**
	 * Create the member a new address signed up as.
	 *
	 * @param object $competition Competition row.
	 * @param string $email       Email address from the link.
	 * @param string $name        Name submitted.
	 * @param string $grade       Grade submitted.
	 * @return object|WP_Error Member row, or why it couldn't be created.
	 */
	private function create_member( object $competition, string $email, string $name, string $grade ) {
		$member_id = $this->members->create(
			array(
				'name'    => $name,
				'email'   => $email,
				'grade'   => $grade,
				'type_id' => (int) $competition->type_id,
			)
		);
		if ( is_wp_error( $member_id ) ) {
			return $member_id;
		}

		$member = $this->members->find( $member_id );

		$this->log(
			$competition,
			'member_registered',
			/* translators: 1: Member name, 2: Email address */
			sprintf( __( '%1$s (%2$s) registered and was added as a member.', 'photo-competition-manager' ), $member->name, $member->email ),
			$member
		);

		return $member;
	}

	/**
	 * Enter a member who registered, and email them and the organiser.
	 *
	 * @param object $competition Competition row.
	 * @param object $member      Member row.
	 * @return void
	 */
	private function enter( object $competition, object $member ): void {
		$this->entrants->add( (int) $competition->id, (int) $member->id, Entrants_Repository::SOURCE_REGISTRATION, false );
		$this->log(
			$competition,
			'entrant_registered',
			/* translators: %s: Member name */
			sprintf( __( '%s registered and was entered.', 'photo-competition-manager' ), $member->name ),
			$member
		);

		$upload_info = $this->upload_paragraph( $competition, (int) $member->id );
		$sent        = $this->email->send(
			'registration_confirmed',
			$member,
			$competition,
			array(
				'{fee_info}'          => Competition_Entry::fee_paragraph( $competition ),
				'{upload_info}'       => $upload_info,
				'{announcement_info}' => $this->announcement_paragraph( $member ),
			)
		);

		// So the links sent as uploads open don't send them another.
		if ( '' !== $upload_info && 'sent' === $sent ) {
			$this->upload_links()->record_sent( (int) $competition->id, (int) $member->id );
		}

		$has_fee = Competition_Entry::has_fee( $competition );
		$this->email->send(
			'registration_received',
			(object) array(
				'name'  => '',
				'email' => Email_Configuration::organiser_email(),
			),
			$competition,
			array(
				'{entrant_name}'  => (string) $member->name,
				'{entrant_email}' => (string) $member->email,
				'{entrant_grade}' => $this->labels->grade_label( $competition, (string) $member->grade ),
				/* translators: %s: Entry fee, such as "€20" */
				'{fee_status}'    => $has_fee ? sprintf( __( 'Entry fee %s: Unpaid.', 'photo-competition-manager' ), $competition->entry_fee ) : '',
			)
		);
	}

	/**
	 * The paragraph with the member's upload link, while uploads are open.
	 *
	 * @param object $competition Competition row.
	 * @param int    $member_id   Member ID.
	 * @return string HTML, or '' when uploads aren't open or there's no upload page.
	 */
	private function upload_paragraph( object $competition, int $member_id ): string {
		if ( ! $this->workflow->is_accepting_uploads( $competition ) ) {
			return '';
		}

		$url = $this->upload_links()->upload_url( $competition, $member_id );
		if ( is_wp_error( $url ) ) {
			return '';
		}

		return '<p>' . esc_html__( 'Uploads are open. Upload your images here:', 'photo-competition-manager' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a></p>';
	}

	/**
	 * The paragraph saying they may get announcements, with their link to stop them.
	 *
	 * @param object $member Member row.
	 * @return string HTML, or '' when they've stopped them.
	 */
	private function announcement_paragraph( object $member ): string {
		if ( $this->announcements->stopped( $member ) ) {
			return '';
		}

		$url = ( new Unsubscribe_Link( $this->members ) )->url( $member );

		return '<p>' . esc_html( Announcements::sign_up_notice() ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Stop emails about future competitions', 'photo-competition-manager' ) . '</a></p>';
	}

	/**
	 * The upload link service, on this registration's repositories and email.
	 *
	 * @return Upload_Link_Service
	 */
	private function upload_links(): Upload_Link_Service {
		return new Upload_Link_Service( null, $this->competitions, $this->members, $this->email );
	}

	/**
	 * Delete the registrations that have expired. Runs daily.
	 *
	 * @return int How many were deleted.
	 */
	public function delete_expired(): int {
		return $this->registrations->delete_expired( $this->now() );
	}

	/**
	 * Add the registrations exporter to WordPress's personal data exporters.
	 *
	 * @param array<string, array> $exporters Registered exporters.
	 * @return array<string, array>
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['photo-competition-manager-registrations'] = array(
			'exporter_friendly_name' => __( 'Photo Competition Manager registrations', 'photo-competition-manager' ),
			'callback'               => array( new self(), 'export' ),
		);

		return $exporters;
	}

	/**
	 * Add the registrations eraser to WordPress's personal data erasers.
	 *
	 * @param array<string, array> $erasers Registered erasers.
	 * @return array<string, array>
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers['photo-competition-manager-registrations'] = array(
			'eraser_friendly_name' => __( 'Photo Competition Manager registrations', 'photo-competition-manager' ),
			'callback'             => array( new self(), 'erase' ),
		);

		return $erasers;
	}

	/**
	 * WordPress's personal data exporter: the registrations waiting to be
	 * confirmed from an email address.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1; there is only one.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes the page; there is only one.
		$data = array();

		foreach ( $this->registrations->find_by_email( strtolower( $email ) ) as $registration ) {
			$competition = $this->competitions->find( (int) $registration->competition_id, true );
			$fields      = array(
				__( 'Competition', 'photo-competition-manager' ) => $competition ? $this->labels->title_for_everyone( $competition ) : '',
				__( 'Name', 'photo-competition-manager' )  => $registration->name,
				__( 'Email', 'photo-competition-manager' ) => $registration->email,
				__( 'Grade', 'photo-competition-manager' ) => $competition ? $this->labels->grade_label( $competition, (string) $registration->grade ) : $registration->grade,
				__( 'Registered', 'photo-competition-manager' ) => $registration->created_at,
				__( 'Opted out of emails about future competitions', 'photo-competition-manager' ) => $registration->stop_announcements ? __( 'Yes', 'photo-competition-manager' ) : __( 'No', 'photo-competition-manager' ),
			);

			$data[] = Member_Export::item(
				'photo-competition-registrations',
				__( 'Competition registrations waiting to be confirmed', 'photo-competition-manager' ),
				'photo-competition-registration-' . $registration->id,
				$fields
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * WordPress's personal data eraser: delete the registrations waiting to
	 * be confirmed from an email address.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1; there is only one.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( string $email, int $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes the page; there is only one.
		return array(
			'items_removed'  => $this->registrations->delete_by_email( strtolower( $email ) ) > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Log a change a registration made.
	 *
	 * @param object $competition Competition row.
	 * @param string $event_type  Event type.
	 * @param string $description What happened.
	 * @param object $member      Member row.
	 * @return void
	 */
	private function log( object $competition, string $event_type, string $description, object $member ): void {
		( new Event_Logger() )->log(
			(int) $competition->id,
			$event_type,
			'competition',
			$description,
			array(
				'member_id' => (int) $member->id,
				'email'     => (string) $member->email,
			)
		);
	}

	/**
	 * The clock's time as a UTC datetime.
	 *
	 * @return string
	 */
	private function now(): string {
		return gmdate( 'Y-m-d H:i:s', ( $this->clock )() );
	}

	/**
	 * A confirmation's outcome.
	 *
	 * @param string $status  Status.
	 * @param string $message What to tell the person.
	 * @return array{status: string, message: string}
	 */
	private static function outcome( string $status, string $message ): array {
		return array(
			'status'  => $status,
			'message' => $message,
		);
	}
}
