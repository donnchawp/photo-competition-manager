<?php
/**
 * Sends upload links when uploads open.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Dependencies;
use PhotoCompetitionManager\Repository\Competitions_Repository;

/**
 * Emails their upload links, when uploads open, to the entrants of a
 * competition that takes registrations, since those who registered or were
 * added before then were sent none. Fired by a WP-Cron event at the open
 * date, so it runs on the first visit after it.
 *
 * The links go through the email job queue, like Send Upload Emails, and are
 * sent in the background as no admin page is open.
 *
 * @since 0.6.0
 */
class Upload_Links_On_Open {

	/**
	 * Cron event fired at a competition's open date, with its ID.
	 */
	const HOOK = 'photo_comp_send_upload_links_on_open';

	/**
	 * Event log type of the send.
	 */
	const EVENT = 'upload_links_sent_on_open';

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Email job queue.
	 *
	 * @var Email_Job_Manager
	 */
	private $email_jobs;

	/**
	 * Constructor.
	 *
	 * @param Competitions_Repository|null $competitions Competitions repository.
	 * @param Email_Job_Manager|null       $email_jobs   Email job queue.
	 */
	public function __construct( ?Competitions_Repository $competitions = null, ?Email_Job_Manager $email_jobs = null ) {
		$this->competitions = $competitions ?? new Competitions_Repository();
		$this->email_jobs   = $email_jobs ?? ( new Dependencies() )->email_job_manager;
	}

	/**
	 * Hook the cron event.
	 *
	 * @since 0.6.0
	 * @return void
	 */
	public static function register(): void {
		add_action( self::HOOK, static fn( $competition_id ) => ( new self() )->send( (int) $competition_id ) );
	}

	/**
	 * Schedule the send for the competition's open date, replacing any
	 * scheduled before. A competition whose uploads are already open, as
	 * when an admin moves the open date to today, sends on the next run.
	 * Nothing is scheduled once it has sent. For an open date to come, whether
	 * the competition takes registrations is checked when it fires, as that
	 * can change until then.
	 *
	 * @since 0.6.0
	 * @param object $competition Competition row.
	 * @return void
	 */
	public function schedule( object $competition ): void {
		$this->unschedule( (int) $competition->id );

		$workflow = new Competition_Workflow( $this->competitions );
		if ( null !== $workflow->upload_links_sent_on_open_at( $competition ) ) {
			return;
		}

		$opens = empty( $competition->open_date ) ? 0 : (int) strtotime( $competition->open_date . ' UTC' );
		if ( $opens <= time() && ! ( Registration::takes_registrations( $competition ) && $workflow->is_accepting_uploads( $competition ) ) ) {
			return;
		}

		wp_schedule_single_event( max( $opens, time() ), self::HOOK, array( (int) $competition->id ) );
	}

	/**
	 * Clear the competition's scheduled send.
	 *
	 * @since 0.6.0
	 * @param int $competition_id Competition ID.
	 * @return void
	 */
	public function unschedule( int $competition_id ): void {
		wp_clear_scheduled_hook( self::HOOK, array( $competition_id ) );
	}

	/**
	 * Send upload links to the entrants who haven't had one, once, if the
	 * competition takes registrations and is accepting uploads.
	 *
	 * @since 0.6.0
	 * @param int $competition_id Competition ID.
	 * @return void
	 */
	public function send( int $competition_id ): void {
		$competition = $this->competitions->find( $competition_id );
		if ( ! $competition || ! Registration::takes_registrations( $competition ) ) {
			return;
		}

		$workflow = new Competition_Workflow( $this->competitions );
		if ( ! $workflow->is_accepting_uploads( $competition ) || null !== $workflow->upload_links_sent_on_open_at( $competition ) ) {
			return;
		}

		$job_id = ( new Upload_Link_Service( null, $this->competitions ) )->queue_unsent( $competition_id, $this->email_jobs );
		$logger = new Event_Logger();

		// Recorded only once the links are on their way, or everyone has one,
		// so a send that couldn't go, such as with no upload page, goes on the
		// next save.
		if ( ! is_wp_error( $job_id ) || 'no_members' === $job_id->get_error_code() ) {
			$workflow->record_upload_links_sent_on_open( $competition_id );
		}

		if ( is_wp_error( $job_id ) ) {
			// Everyone already having a link isn't worth an entry.
			if ( 'no_members' !== $job_id->get_error_code() ) {
				$logger->log(
					$competition_id,
					self::EVENT,
					'email',
					/* translators: %s: Reason */
					sprintf( __( 'Uploads opened, but upload links couldn\'t be sent: %s Saving the competition tries again.', 'photo-competition-manager' ), $job_id->get_error_message() )
				);
			}
			return;
		}

		$count = (int) ( $this->email_jobs->get_job( $job_id )['total_count'] ?? 0 );
		$logger->log(
			$competition_id,
			self::EVENT,
			'email',
			sprintf(
				/* translators: %d: Number of entrants */
				_n(
					'Uploads opened, so the upload link is being sent to %d entrant who hadn\'t had one.',
					'Uploads opened, so upload links are being sent to the %d entrants who hadn\'t had one.',
					$count,
					'photo-competition-manager'
				),
				$count
			)
		);

		$this->email_jobs->run_in_background( $job_id );
	}
}
