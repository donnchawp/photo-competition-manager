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
 * The links go through the email job queue, like Send Upload Emails. Admin
 * pages send a job's batches as they show it, but no page is open here, so
 * the event sends them itself for a while and leaves the rest to an event a
 * minute later.
 *
 * @since 0.6.0
 */
class Upload_Links_On_Open {

	/**
	 * Cron event fired at a competition's open date, with its ID.
	 */
	const HOOK = 'photo_comp_send_upload_links_on_open';

	/**
	 * Cron event that carries on sending a job, with its ID.
	 */
	const CONTINUE_HOOK = 'photo_comp_continue_upload_links';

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
	 * Seconds one event spends sending before leaving the rest to the next.
	 *
	 * @var int
	 */
	private $time_budget;

	/**
	 * Constructor.
	 *
	 * @param Competitions_Repository|null $competitions Competitions repository.
	 * @param Email_Job_Manager|null       $email_jobs   Email job queue.
	 * @param int                          $time_budget  Seconds one event spends sending, well inside PHP's time limit.
	 */
	public function __construct( ?Competitions_Repository $competitions = null, ?Email_Job_Manager $email_jobs = null, int $time_budget = 20 ) {
		$this->competitions = $competitions ?? new Competitions_Repository();
		$this->email_jobs   = $email_jobs ?? ( new Dependencies() )->email_job_manager;
		$this->time_budget  = $time_budget;
	}

	/**
	 * Hook the cron events.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::HOOK, static fn( $competition_id ) => ( new self() )->send( (int) $competition_id ) );
		add_action( self::CONTINUE_HOOK, static fn( $job_id ) => ( new self() )->drive( (string) $job_id ) );
	}

	/**
	 * Schedule the send for the competition's open date, replacing any
	 * scheduled before. A competition whose uploads are already open, as
	 * when an admin moves the open date to today, sends on the next run.
	 * Nothing is scheduled once it has sent. Whether the competition takes
	 * registrations is checked when it fires, as that can change until then.
	 *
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
		if ( $opens > time() ) {
			wp_schedule_single_event( $opens, self::HOOK, array( (int) $competition->id ) );
		} elseif ( $workflow->is_accepting_uploads( $competition ) ) {
			wp_schedule_single_event( time(), self::HOOK, array( (int) $competition->id ) );
		}
	}

	/**
	 * Clear the competition's scheduled send.
	 *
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
	 * @param int $competition_id Competition ID.
	 * @return void
	 */
	public function send( int $competition_id ): void {
		$competition = $this->competitions->find( $competition_id );
		if ( ! $competition || ! Competition_Entry::is_selected( $competition ) || empty( $competition->registration_open ) ) {
			return;
		}

		$workflow = new Competition_Workflow( $this->competitions );
		if ( ! $workflow->is_accepting_uploads( $competition ) || true !== $workflow->record_upload_links_sent_on_open( $competition_id ) ) {
			return;
		}

		$job_id = ( new Upload_Link_Service( null, $this->competitions ) )->queue_unsent( $competition_id, $this->email_jobs );
		$logger = new Event_Logger();

		if ( is_wp_error( $job_id ) ) {
			// Everyone already having a link isn't worth an entry.
			if ( 'no_members' !== $job_id->get_error_code() ) {
				$logger->log(
					$competition_id,
					self::EVENT,
					'email',
					/* translators: %s: Reason */
					sprintf( __( 'Uploads opened, but upload links couldn\'t be sent: %s', 'photo-competition-manager' ), $job_id->get_error_message() )
				);
			}
			return;
		}

		$job = $this->email_jobs->get_job( $job_id );
		$logger->log(
			$competition_id,
			self::EVENT,
			'email',
			sprintf(
				/* translators: %d: Number of entrants */
				_n(
					'Uploads opened, so the upload link is being sent to %d entrant who hadn\'t had one.',
					'Uploads opened, so upload links are being sent to the %d entrants who hadn\'t had one.',
					(int) ( $job['total_count'] ?? 0 ),
					'photo-competition-manager'
				),
				(int) ( $job['total_count'] ?? 0 )
			)
		);

		$this->drive( $job_id );
	}

	/**
	 * Send a job's batches until it's done or the time budget runs out, then
	 * leave what's left to an event a minute later. A batch an admin page is
	 * sending meanwhile isn't sent twice: the job's lock stops it.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	public function drive( string $job_id ): void {
		$started = microtime( true );

		do {
			$before = $this->email_jobs->get_job( $job_id );
			$job    = $this->email_jobs->process_batch( $job_id );

			if ( ! $job || ! Email_Job_Manager::is_unfinished( $job ) ) {
				return;
			}

			// Another request holds the batch, so wait for the next event.
			$moved = count( $job['processed_ids'] ) > count( $before['processed_ids'] ?? array() );
		} while ( $moved && microtime( true ) - $started < $this->time_budget );

		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CONTINUE_HOOK, array( $job_id ) );
	}
}
