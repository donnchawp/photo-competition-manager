<?php
/**
 * Admin interface orchestrator.
 *
 * @package PhotoCompetitionManager\Admin
 */

namespace PhotoCompetitionManager\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\API\Live_Judging_API;
use PhotoCompetitionManager\Admin\Traits\Current_Plugin_Page;
use PhotoCompetitionManager\Dependencies;

/**
 * Orchestrate admin menus and delegate to specialized controllers.
 *
 * @since 0.1.0
 */
class Admin_Screen {

	use Current_Plugin_Page;

	/**
	 * Competitions controller.
	 *
	 * @var Competitions_Controller
	 */
	private $competitions_controller;

	/**
	 * Members controller.
	 *
	 * @var Members_Controller
	 */
	private $members_controller;

	/**
	 * Judges controller.
	 *
	 * @var Judges_Controller
	 */
	private $judges_controller;

	/**
	 * Finalise entries controller.
	 *
	 * @var Finalise_Entries_Controller
	 */
	private $finalise_entries_controller;

	/**
	 * Submissions controller.
	 *
	 * @var Submissions_Controller
	 */
	private $submissions_controller;

	/**
	 * Voting controller.
	 *
	 * @var Voting_Controller
	 */
	private $voting_controller;

	/**
	 * Settings controller.
	 *
	 * @var Settings_Controller
	 */
	private $settings_controller;

	/**
	 * Competition types controller.
	 *
	 * @var Types_Controller
	 */
	private $types_controller;

	/**
	 * Export screen.
	 *
	 * @var Export_Screen
	 */
	private $export_screen;

	/**
	 * Results controller.
	 *
	 * @var Results_Controller
	 */
	private $results_controller;

	/**
	 * Awards controller.
	 *
	 * @var Awards_Controller
	 */
	private $awards_controller;

	/**
	 * Setup wizard controller.
	 *
	 * @var Setup_Wizard_Controller
	 */
	private $setup_wizard_controller;

	/**
	 * Email templates controller.
	 *
	 * @var Email_Templates_Controller
	 */
	private $email_templates_controller;

	/**
	 * Logs controller.
	 *
	 * @var Logs_Controller
	 */
	private $logs_controller;

	/**
	 * Send newsletter controller.
	 *
	 * @var Announcements_Controller
	 */
	private $announcements_controller;

	/**
	 * Email job controller.
	 *
	 * @var Email_Job_Controller
	 */
	private $email_job_controller;

	/**
	 * The competition progress guide.
	 *
	 * @var Progress_Guide
	 */
	private $progress_guide;

	/**
	 * The warning that a page members need is missing.
	 *
	 * @var Missing_Pages_Notice
	 */
	private $missing_pages_notice;

	/**
	 * Constructor.
	 *
	 * @param Dependencies|null $deps Optional dependencies container.
	 */
	public function __construct( ?Dependencies $deps = null ) {
		$deps = $deps ?? new Dependencies();

		// Initialize controllers with their dependencies.
		$this->competitions_controller     = new Competitions_Controller( $deps->competitions, $deps->email_job_manager );
		$this->members_controller          = new Members_Controller( $deps->competitions, $deps->members );
		$this->judges_controller           = new Judges_Controller( new \PhotoCompetitionManager\Repository\Judges_Repository() );
		$this->finalise_entries_controller = new Finalise_Entries_Controller( $deps->competitions );
		$this->submissions_controller      = new Submissions_Controller( $deps->competitions, $deps->members, $deps->images, $deps->votes );
		$this->voting_controller           = new Voting_Controller( $deps->competitions, $deps->images, $deps->members, $deps->email_job_manager );
		$this->settings_controller         = new Settings_Controller( $deps->members );
		$this->types_controller            = new Types_Controller( new \PhotoCompetitionManager\Repository\Competition_Types_Repository() );
		$this->export_screen               = new Export_Screen();
		$this->results_controller          = new Results_Controller(
			$deps->competitions,
			$deps->images,
			$deps->members,
			$deps->votes,
			$deps->analytics,
			$deps->results_ranking,
			$deps->email_job_manager
		);
		$this->awards_controller           = new Awards_Controller( $deps->competitions, $deps->results_ranking );
		$this->setup_wizard_controller     = new Setup_Wizard_Controller();
		$this->email_templates_controller  = new Email_Templates_Controller();
		$this->logs_controller             = new Logs_Controller( $deps->logs, $deps->competitions );
		$this->announcements_controller    = new Announcements_Controller( $deps->competitions, $deps->members, $deps->email_job_manager );
		$this->email_job_controller        = new Email_Job_Controller( $deps->email_job_manager, $deps->competitions );
		$this->progress_guide              = new Progress_Guide( $deps->competitions );
		$this->missing_pages_notice        = new Missing_Pages_Notice( $deps->competitions );
	}

	/**
	 * Attach admin hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		// Register all controllers.
		$this->competitions_controller->register();
		$this->members_controller->register();
		$this->judges_controller->register();
		$this->finalise_entries_controller->register();
		$this->submissions_controller->register();
		$this->voting_controller->register();
		$this->settings_controller->register();
		$this->types_controller->register();
		$this->export_screen->register();
		$this->results_controller->register();
		$this->awards_controller->register();
		$this->setup_wizard_controller->register();
		$this->email_templates_controller->register();
		$this->logs_controller->register();
		$this->announcements_controller->register();
		$this->email_job_controller->register();

		// The guide's line and the missing-pages warning show on every
		// plugin page, each from this one hook.
		$this->progress_guide->register();
		$this->missing_pages_notice->register();
	}

	/**
	 * Register primary plugin menu.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'Photo Competition Manager', 'photo-competition-manager' ),
			__( 'Competitions', 'photo-competition-manager' ),
			'manage_photo_competitions',
			'photo-competition-manager',
			array( $this->competitions_controller, 'render' ),
			'dashicons-camera'
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Setup Wizard', 'photo-competition-manager' ),
			__( 'Setup Wizard', 'photo-competition-manager' ),
			'manage_photo_competitions',
			Setup_Wizard_Controller::PAGE,
			array( $this->setup_wizard_controller, 'render' )
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Members', 'photo-competition-manager' ),
			__( 'Members', 'photo-competition-manager' ),
			'manage_photo_competitions',
			'photo-competition-manager-members',
			array( $this->members_controller, 'render' )
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Send newsletter', 'photo-competition-manager' ),
			__( 'Send newsletter', 'photo-competition-manager' ),
			'manage_photo_competitions',
			Announcements_Controller::PAGE,
			array( $this->announcements_controller, 'render' )
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Judges', 'photo-competition-manager' ),
			__( 'Judges', 'photo-competition-manager' ),
			'manage_photo_competitions',
			'photo-competition-manager-judges',
			array( $this->judges_controller, 'render' )
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Submissions', 'photo-competition-manager' ),
			__( 'Submissions', 'photo-competition-manager' ),
			'manage_photo_competitions',
			'photo-competition-manager-submissions',
			array( $this->submissions_controller, 'render' )
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Finalise entries', 'photo-competition-manager' ),
			__( 'Finalise Entries', 'photo-competition-manager' ),
			'manage_photo_competitions',
			Finalise_Entries_Controller::PAGE,
			array( $this->finalise_entries_controller, 'render' )
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Voting Controls', 'photo-competition-manager' ),
			__( 'Voting Controls', 'photo-competition-manager' ),
			'manage_photo_competitions',
			Voting_Controller::PAGE,
			array( $this->voting_controller, 'render' )
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Results', 'photo-competition-manager' ),
			__( 'Results', 'photo-competition-manager' ),
			'manage_photo_competitions',
			'photo-competition-manager-results',
			array( $this->results_controller, 'render' )
		);

		// Clubs that don't give awards don't see the page. The menu is built
		// for every user in the admin, so others aren't made to look.
		if ( current_user_can( 'manage_photo_competitions' ) && $this->awards_controller->competitions() ) {
			add_submenu_page(
				'photo-competition-manager',
				__( 'Awards', 'photo-competition-manager' ),
				__( 'Awards', 'photo-competition-manager' ),
				'manage_photo_competitions',
				Awards_Controller::PAGE,
				array( $this->awards_controller, 'render' )
			);
		}

		add_submenu_page(
			'photo-competition-manager',
			__( 'Logs', 'photo-competition-manager' ),
			__( 'Logs', 'photo-competition-manager' ),
			'manage_photo_competitions',
			'photo-competition-manager-logs',
			array( $this->logs_controller, 'render' )
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Settings', 'photo-competition-manager' ),
			__( 'Settings', 'photo-competition-manager' ),
			'manage_photo_competitions',
			'photo-competition-manager-settings',
			array( $this->settings_controller, 'render' )
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Competition Types', 'photo-competition-manager' ),
			__( 'Competition Types', 'photo-competition-manager' ),
			'manage_photo_competitions',
			'photo-competition-manager-types',
			array( $this->types_controller, 'render' )
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Export', 'photo-competition-manager' ),
			__( 'Export', 'photo-competition-manager' ),
			'manage_photo_competitions',
			'photo-competition-manager-export',
			array( $this->export_screen, 'render' )
		);

		add_submenu_page(
			'photo-competition-manager',
			__( 'Email Templates', 'photo-competition-manager' ),
			__( 'Email Templates', 'photo-competition-manager' ),
			'manage_photo_competitions',
			'photo-competition-manager-email-templates',
			array( $this->email_templates_controller, 'render' )
		);
	}

	/**
	 * Enqueue admin assets for slideshow.
	 *
	 * @param  string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook ): void {
		// Registered on every admin page so other screens can enqueue the badges by handle.
		wp_register_style(
			'photo-competition-manager-admin-badges',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/css/admin-badges.css',
			array(),
			PHOTO_COMPETITION_MANAGER_VERSION
		);

		// Only load the slideshow on voting controls page.
		if ( ! self::is_page_hook( $hook, Voting_Controller::PAGE ) ) {
			return;
		}

		wp_enqueue_style(
			'photo-competition-manager-admin-slideshow',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/css/admin-slideshow.css',
			array( 'photo-competition-manager-admin-badges' ),
			PHOTO_COMPETITION_MANAGER_VERSION
		);

		wp_enqueue_script(
			'photo-competition-manager-admin-slideshow',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/js/admin-slideshow.js',
			array( 'jquery' ),
			PHOTO_COMPETITION_MANAGER_VERSION,
			true
		);

		wp_enqueue_script(
			'photo-competition-manager-qrcode',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/js/qrcode.js',
			array(),
			PHOTO_COMPETITION_MANAGER_VERSION,
			true
		);

		wp_enqueue_script(
			'photo-competition-manager-admin-qr',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/js/admin-qr.js',
			array( 'photo-competition-manager-qrcode' ),
			PHOTO_COMPETITION_MANAGER_VERSION,
			true
		);

		// Pass AJAX URL and nonce to JavaScript.
		wp_localize_script(
			'photo-competition-manager-admin-slideshow',
			'photoCompetitionManagerSlideshow',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'photo_comp_admin_slideshow' ),
				'stepNonce' => wp_create_nonce( 'photo_comp_voting_step' ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'liveUrls'  => array(
					'start' => Live_Judging_API::url( 'start' ),
					'show'  => Live_Judging_API::url( 'show' ),
					'stop'  => Live_Judging_API::url( 'stop' ),
				),
				'strings'   => array(
					/* translators: %d: the judge's number in the competition */
					'judge'        => __( 'Judge %d', 'photo-competition-manager' ),
					'reconnecting' => __( 'No connection. Trying again…', 'photo-competition-manager' ),
				),
			)
		);
	}
}
