<?php
/**
 * Telling members about a competition before it opens.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Frontend\Registration_Shortcode;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;
use WP_Error;

use function PhotoCompetitionManager\Support\format_site_date;

/**
 * An announcement of one competition that hasn't opened yet, to the members
 * of its type who get announcements (see Announcements) and haven't entered
 * it.
 *
 * @since 0.7.0
 */
class Competition_Announcement {

	/**
	 * The kind of email, and the type of the job that sends it.
	 */
	const KIND = 'announcement';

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
	 * Who gets announcements.
	 *
	 * @var Announcements
	 */
	private $announcements;

	/**
	 * Competition workflow.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Email service.
	 *
	 * @var Email_Service
	 */
	private $email;

	/**
	 * Members' unsubscribe links.
	 *
	 * @var Unsubscribe_Link
	 */
	private $unsubscribe;

	/**
	 * Constructor.
	 *
	 * @param Competitions_Repository|null $competitions Competitions repository.
	 * @param Members_Repository|null      $members      Members repository.
	 * @param Email_Service|null           $email        Email service.
	 */
	public function __construct( ?Competitions_Repository $competitions = null, ?Members_Repository $members = null, ?Email_Service $email = null ) {
		$this->competitions  = $competitions ?? new Competitions_Repository();
		$this->members       = $members ?? new Members_Repository();
		$this->email         = $email ?? new Email_Service();
		$this->entrants      = new Entrants_Repository();
		$this->announcements = new Announcements();
		$this->unsubscribe   = new Unsubscribe_Link( $this->members );
		$this->workflow      = new Competition_Workflow( $this->competitions );
	}

	/**
	 * The competitions that can be announced: those that haven't opened yet,
	 * the soonest to open first.
	 *
	 * @since 0.7.0
	 *
	 * @return object[] Competition rows.
	 */
	public function competitions(): array {
		return array_values( array_filter( $this->competitions->all_unclosed_by_open_date(), array( $this, 'can_announce' ) ) );
	}

	/**
	 * Whether a competition can be announced: it hasn't opened yet and isn't archived.
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	private function can_announce( object $competition ): bool {
		return Competition_Workflow::PHASE_SCHEDULED === $this->workflow->phase( $competition );
	}

	/**
	 * Who an announcement goes to: the active members of the competition's
	 * type with an email address, who haven't stopped announcements and
	 * aren't entrants already.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return object[] Member rows, by name.
	 */
	public function recipients( object $competition ): array {
		$members = $this->members->find_by_type( (int) $competition->type_id );
		$this->announcements->prime( $members );

		// Only a competition for selected entrants uses its list of them.
		$entrants = Competition_Entry::is_selected( $competition ) ? array_flip( $this->entrants->member_ids( (int) $competition->id ) ) : array();

		return array_values(
			array_filter(
				$members,
				fn( $member ) => $this->may_send_to( $member, isset( $entrants[ (int) $member->id ] ) )
			)
		);
	}

	/**
	 * Whether a member of the competition's type gets its announcement: they
	 * have an email address, aren't an entrant already and haven't stopped
	 * announcements.
	 *
	 * @param object $member  Member row.
	 * @param bool   $entered Whether they're an entrant of the competition.
	 * @return bool
	 */
	private function may_send_to( object $member, bool $entered ): bool {
		return ! empty( $member->email ) && ! $entered && $this->announcements->may_send( $member );
	}

	/**
	 * Where the email sends members to enter: the registration page while
	 * the competition takes registrations, or the upload page when it's open
	 * to everyone in its type.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return string|WP_Error The page's URL, '' when members can't enter by themselves, or
	 *                         'no_registration_page' or 'no_upload_page' when there's no such page.
	 */
	public function entry_url( object $competition ) {
		if ( ! Competition_Entry::is_selected( $competition ) ) {
			$url = Competition_Settings::page_url( 'upload_page', $competition );

			return '' !== $url ? $url : new WP_Error( 'no_upload_page', Competition_Settings::no_page_reason( 'upload_page', $competition, __( 'No upload page is set, so the email would have no link. Set the upload page in Settings, or publish a page with the [competition_upload] shortcode.', 'photo-competition-manager' ) ) );
		}

		if ( ! ( new Registration() )->is_open( $competition ) ) {
			return '';
		}

		$url = Competition_Settings::find_page_url_with_shortcode( Registration_Shortcode::SHORTCODE );

		return '' !== $url ? $url : new WP_Error( 'no_registration_page', __( 'There is no registration page, so the email would have no link. Publish a page with the [competition_registration] shortcode.', 'photo-competition-manager' ) );
	}

	/**
	 * Queue a competition's announcement to its recipients.
	 *
	 * The page showing the job's progress sends it. In case that page is
	 * closed, what's left is sent in the background a few minutes later.
	 *
	 * @since 0.7.0
	 *
	 * @param int               $competition_id Competition ID.
	 * @param Email_Job_Manager $email_jobs     Email job queue.
	 * @param bool              $again          Whether to send it though it was sent before.
	 * @return string|WP_Error Job ID, that of the last send if it hasn't finished, or why nothing was queued.
	 */
	public function queue( int $competition_id, Email_Job_Manager $email_jobs, bool $again = false ) {
		$competition = $this->competitions->find( $competition_id );
		if ( ! $competition || ! $this->can_announce( $competition ) ) {
			return new WP_Error( 'competition_not_upcoming', __( 'Only a competition that hasn\'t opened yet can be announced.', 'photo-competition-manager' ) );
		}

		$last    = $this->last_sent( $competition, $email_jobs );
		$earlier = array();
		if ( $last ) {
			if ( '' !== $last['job_id'] ) {
				return $last['job_id'];
			}

			if ( ! $again ) {
				return new WP_Error( 'already_announced', __( 'This newsletter was already sent. Tick the box to send it again.', 'photo-competition-manager' ) );
			}

			// Kept, so a send that fails doesn't hide one that reached people.
			$earlier = $last['earlier'];
			if ( $last['count'] ) {
				$earlier[] = array(
					'at'    => $last['at'],
					'count' => $last['count'],
				);
			}
		}

		$entry_url = $this->entry_url( $competition );
		if ( is_wp_error( $entry_url ) ) {
			return $entry_url;
		}

		$member_ids = wp_list_pluck( $this->recipients( $competition ), 'id' );
		$job_id     = $email_jobs->queue( self::KIND, $competition_id, $member_ids );
		if ( ! $job_id ) {
			return new WP_Error( 'no_recipients', __( 'There is no one to send this to.', 'photo-competition-manager' ) );
		}

		// Unrecorded, it could be sent to everyone again without confirming.
		$recorded = $this->workflow->record_announced( $competition_id, $job_id, count( $member_ids ), $earlier );
		if ( is_wp_error( $recorded ) ) {
			$email_jobs->discard_job( $job_id, $recorded->get_error_message() );
			return $recorded;
		}

		$email_jobs->finish_in_background( $job_id );

		return $job_id;
	}

	/**
	 * The last time a competition was announced.
	 *
	 * @since 0.7.0
	 *
	 * @param object            $competition Competition row.
	 * @param Email_Job_Manager $email_jobs  Email job queue.
	 * @return array{at: string, count: int, job_id: string, earlier: array<int, array{at: string, count: int}>}|null
	 *         When (UTC), to how many members, while it's still being sent the email job, else '', and the sends
	 *         before it that reached anyone, oldest first. Null when it hasn't been.
	 */
	public function last_sent( object $competition, Email_Job_Manager $email_jobs ): ?array {
		$last = $this->workflow->announced( $competition );
		if ( ! $last ) {
			return null;
		}

		// How many it was for, until it finishes. Finished jobs are deleted after a while, and then that's all there is.
		$job     = $email_jobs->get_job( $last['job_id'] );
		$sending = $job && Email_Job_Manager::is_unfinished( $job );

		return array(
			'at'      => $last['at'],
			'count'   => $job && ! $sending ? $job['sent_count'] : $last['count'],
			'job_id'  => $sending ? $last['job_id'] : '',
			'earlier' => $last['earlier'],
		);
	}

	/**
	 * The email as one member would get it.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @param object $member      Member row.
	 * @return array{subject: string, message: string}|WP_Error
	 */
	public function preview( object $competition, object $member ) {
		return $this->email->compose( self::KIND, $member, $competition, $this->tags( $competition, $member ) );
	}

	/**
	 * Send one member the announcement, for an email job. They're checked
	 * again here, since they may have unsubscribed or entered, or the
	 * competition opened, after the job was queued.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @param object $member      Member row.
	 * @return string|WP_Error 'sent', 'skipped', or why it wasn't sent.
	 */
	public function send( object $competition, object $member ) {
		$entered = Competition_Entry::is_selected( $competition ) && $this->entrants->has( (int) $competition->id, (int) $member->id );
		if ( ! $this->can_announce( $competition ) || ! $this->may_send_to( $member, $entered ) ) {
			return 'skipped';
		}

		return $this->email->send( self::KIND, $member, $competition, $this->tags( $competition, $member ), $this->unsubscribe->headers( $member ) );
	}

	/**
	 * The values of the email's own merge tags for a member.
	 *
	 * @param object $competition Competition row.
	 * @param object $member      Member row.
	 * @return array<string, string>
	 */
	private function tags( object $competition, object $member ): array {
		$opens  = format_site_date( $competition->open_date );
		$closes = format_site_date( $competition->close_date );

		return array(
			'{dates_info}'       => '' === $closes
				/* translators: %s: date the competition opens */
				? sprintf( __( 'It opens on %s.', 'photo-competition-manager' ), $opens )
				/* translators: 1: date the competition opens, 2: date it closes */
				: sprintf( __( 'It opens on %1$s and closes on %2$s.', 'photo-competition-manager' ), $opens, $closes ),
			'{open_date}'        => $opens,
			'{close_date}'       => $closes,
			'{fee_info}'         => Competition_Entry::fee_amount_paragraph( $competition ),
			'{entry_info}'       => $this->entry_paragraphs( $competition ),
			'{unsubscribe_link}' => $this->unsubscribe->url( $member ),
		);
	}

	/**
	 * The paragraphs telling members how to enter.
	 *
	 * @param object $competition Competition row.
	 * @return string HTML, or '' when there's no page to send them to.
	 */
	private function entry_paragraphs( object $competition ): string {
		$url = $this->entry_url( $competition );
		if ( is_wp_error( $url ) || '' === $url ) {
			return '';
		}

		$selected = Competition_Entry::is_selected( $competition );
		$text     = $selected ? __( 'To enter, sign up first:', 'photo-competition-manager' ) : __( 'Once it opens, upload your images here:', 'photo-competition-manager' );
		$label    = $selected ? __( 'Sign up', 'photo-competition-manager' ) : __( 'Go to the upload page', 'photo-competition-manager' );

		return '<p>' . esc_html( $text ) . '</p><p>' . Email_Kinds::button( esc_url( $url ), $label ) . '</p>';
	}
}
