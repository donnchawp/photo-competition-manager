<?php
/**
 * Send newsletter controller: announce a competition that hasn't opened yet.
 *
 * @package PhotoCompetitionManager\Admin
 */

namespace PhotoCompetitionManager\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Admin\Traits\Date_Formatting;
use PhotoCompetitionManager\Admin\Traits\Email_Job_Notice;
use PhotoCompetitionManager\Admin\Traits\Form_Rendering;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Competition_Announcement;
use PhotoCompetitionManager\Service\Competition_Labels;
use PhotoCompetitionManager\Service\Email_Job_Manager;

/**
 * The Send newsletter page: pick a competition that hasn't opened yet, see
 * who would be emailed and what they'd get, and send it. Organisers know
 * announcements as newsletters; the code calls them announcements.
 *
 * @since 0.7.0
 */
class Announcements_Controller {

	use Date_Formatting;
	use Email_Job_Notice;
	use Form_Rendering;

	/**
	 * The admin page's slug.
	 */
	const PAGE = 'photo-competition-manager-announcements';

	private const GROUP = 'photo_competition_announcements';

	private const SEND_ACTION = 'send_announcement';

	private const NONCE_ACTION = 'photo_comp_announce_';

	private const NONCE_FIELD = 'photo_comp_announce_nonce';

	/**
	 * Email job queue.
	 *
	 * @var Email_Job_Manager
	 */
	private $email_jobs;

	/**
	 * Announcements of competitions.
	 *
	 * @var Competition_Announcement
	 */
	private $announcement;

	/**
	 * Constructor.
	 *
	 * @param Competitions_Repository $competitions Competitions repository.
	 * @param Members_Repository      $members      Members repository.
	 * @param Email_Job_Manager       $email_jobs   Email job queue.
	 */
	public function __construct( Competitions_Repository $competitions, Members_Repository $members, Email_Job_Manager $email_jobs ) {
		$this->email_jobs   = $email_jobs;
		$this->announcement = new Competition_Announcement( $competitions, $members );
	}

	/**
	 * Register hooks for this controller.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
	}

	/**
	 * The page's address.
	 *
	 * @since 0.7.0
	 *
	 * @param array<string, string|int> $args Extra query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * The page's address with a send's progress on it.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $job_id         Email job ID.
	 * @return string
	 */
	private static function progress_url( int $competition_id, string $job_id ): string {
		return self::url(
			array(
				'competition' => $competition_id,
				'job_id'      => $job_id,
			)
		);
	}

	/**
	 * Handle the Send button: queue the emails and show their progress.
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_photo_competitions' ) || self::SEND_ACTION !== $this->get_post_string( 'photo_competition_action' ) ) {
			return;
		}

		$competition_id = absint( $this->get_post_string( 'competition_id' ) );
		check_admin_referer( self::NONCE_ACTION . $competition_id, self::NONCE_FIELD );

		$job_id = $this->announcement->queue( $competition_id, $this->email_jobs, '1' === $this->get_post_string( 'again' ) );

		if ( is_wp_error( $job_id ) ) {
			add_settings_error( self::GROUP, $job_id->get_error_code(), $job_id->get_error_message(), 'error' );
			$this->redirect_with_settings_errors( self::url( array( 'competition' => $competition_id ) ) );
		}

		wp_safe_redirect( self::progress_url( $competition_id, $job_id ) );
		exit;
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'photo-competition-manager' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a query var to render the page.
		$competition_id = isset( $_GET['competition'] ) ? absint( wp_unslash( $_GET['competition'] ) ) : 0;
		$competitions   = array_column( $this->announcement->competitions(), null, 'id' );
		// Opened from the menu, it shows the soonest to open.
		$competition = $competitions[ $competition_id ? $competition_id : (int) array_key_first( $competitions ) ] ?? null;
		$labels      = new Competition_Labels();

		settings_errors( self::GROUP );

		$html = $this->render_template(
			'admin/announcements/announcements-screen.php',
			array(
				'page'          => self::PAGE,
				'progress'      => $this->render_email_job_notice( $this->email_jobs ),
				'titles'        => array_map( array( $labels, 'title_for_everyone' ), $competitions ),
				'selected'      => $competition ? (int) $competition->id : 0,
				'not_available' => $competition_id && ! $competition,
				'send'          => $competition ? $this->send_data( $competition ) : null,
				'templates_url' => admin_url( 'admin.php?page=photo-competition-manager-email-templates' ),
			)
		);

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
	}

	/**
	 * What the page shows about sending one competition's announcement.
	 *
	 * @param object $competition Competition row.
	 * @return array<string, mixed>
	 */
	private function send_data( object $competition ): array {
		$recipients = $this->announcement->recipients( $competition );
		$last_sent  = $this->announcement->last_sent( $competition, $this->email_jobs );
		$entry_url  = $this->announcement->entry_url( $competition );
		$preview    = $recipients ? $this->announcement->preview( $competition, $recipients[0] ) : null;

		return array(
			'count'          => count( $recipients ),
			'sends'          => array_map(
				fn( array $sent ) => array(
					'at'    => $this->format_datetime( $sent['at'] ),
					'count' => $sent['count'],
				),
				$last_sent ? array_merge( $last_sent['earlier'], array( $last_sent ) ) : array()
			),
			'progress_url'   => $last_sent && '' !== $last_sent['job_id'] ? self::progress_url( (int) $competition->id, $last_sent['job_id'] ) : '',
			'problem'        => is_wp_error( $entry_url ) ? $entry_url->get_error_message() : '',
			'has_entry_link' => '' !== $entry_url,
			'preview'        => $preview && ! is_wp_error( $preview ) ? array( 'name' => (string) $recipients[0]->name ) + $preview : null,
			'action'         => self::SEND_ACTION,
			'action_url'     => self::url(),
			'nonce_action'   => self::NONCE_ACTION . (int) $competition->id,
			'nonce_field'    => self::NONCE_FIELD,
		);
	}
}
