<?php
/**
 * The competition progress guide on the admin screens.
 *
 * @package PhotoCompetitionManager\Admin
 */

namespace PhotoCompetitionManager\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Service\Awards;
use PhotoCompetitionManager\Service\Ballots;
use PhotoCompetitionManager\Service\Competition_Labels;
use PhotoCompetitionManager\Service\Competition_Progress;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Live_Judging;

use function PhotoCompetitionManager\Support\format_site_date;
use function PhotoCompetitionManager\Support\render_template;

/**
 * Show the open competition's steps, and what to do next: as a row of steps
 * at the top of Voting Controls, and as one line on the plugin's other pages.
 *
 * @since 0.8.0
 */
class Progress_Guide {

	/**
	 * The admin-post action, and its nonce, that hides or shows the guide.
	 */
	const ACTION = 'photo_comp_progress_guide';

	/**
	 * User meta saying the admin hid the guide.
	 */
	const HIDDEN_META = 'photo_comp_progress_guide_hidden';

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Competition workflow.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Constructor.
	 *
	 * @param Competitions_Repository   $competitions Competitions repository.
	 * @param Competition_Workflow|null $workflow     Competition workflow, to share the caller's.
	 */
	public function __construct( Competitions_Repository $competitions, ?Competition_Workflow $workflow = null ) {
		$this->competitions = $competitions;
		$this->workflow     = $workflow ?? new Competition_Workflow( $competitions );
	}

	/**
	 * Attach hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_toggle' ) );
	}

	/**
	 * Load the guide's styles on the plugin's pages, where it shows.
	 *
	 * @return void
	 */
	public function enqueue_styles(): void {
		if ( ! str_starts_with( self::page(), 'photo-competition-manager' ) ) {
			return;
		}

		wp_enqueue_style(
			'photo-competition-manager-admin-progress',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/css/admin-progress.css',
			array(),
			PHOTO_COMPETITION_MANAGER_VERSION
		);
	}

	/**
	 * The plugin page showing, from the request.
	 *
	 * @return string The page's slug, or '' when there's none.
	 */
	private static function page(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which page is showing.
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	}

	/**
	 * Print the guide's line on the plugin's pages other than Voting Controls.
	 *
	 * @return void
	 */
	public function render_notice(): void {
		$page = self::page();

		if ( ! str_starts_with( $page, 'photo-competition-manager' ) || Voting_Controller::PAGE === $page ) {
			return;
		}

		if ( ! current_user_can( 'manage_photo_competitions' ) || $this->is_hidden() ) {
			return;
		}

		$open = $this->competitions->all_open();

		if ( ! $open ) {
			echo $this->render_next_scheduled(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			return;
		}

		// The multiple-open notice says what to do then.
		if ( count( $open ) > 1 ) {
			return;
		}

		$competition = $open[0];
		$progress    = $this->progress( $competition );
		$current     = $progress['current'];

		$line = $this->step_label( $current, ( new Competition_Labels() )->title_for_everyone( $competition ) );

		$button = $this->button( $current, $competition, false, $progress['facts'] );
		// No button to the page the admin is already on.
		if ( $button && $page === $this->page_of( $button['url'] ) ) {
			$button = null;
		}

		echo $this->render_line( $line, $button ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
	}

	/**
	 * The guide at the top of Voting Controls: the row of steps, or the one
	 * line it folds into once the admin hides it.
	 *
	 * @param object                  $competition The open competition.
	 * @param array<int, object>|null $entries     Its entries, from Competition_Workflow::judged_entries(),
	 *                                             when the caller has them already.
	 * @return string
	 */
	public function render_for_voting_controls( object $competition, ?array $entries = null ): string {
		$progress = $this->progress( $competition, $entries );
		$current  = $progress['current'];
		$names    = $this->names();
		$button   = $this->button( $current, $competition, true, $progress['facts'] );
		// Finalising is worth offering beside the voting step, until voting starts.
		$finalise = 'voting' === $current && Competition_Progress::OPTIONAL === $progress['states']['finalise']
			? array(
				'label' => __( 'Finalise Entries', 'photo-competition-manager' ),
				'url'   => Finalise_Entries_Controller::url( (int) $competition->id ),
			)
			: null;

		if ( $this->is_hidden() ) {
			return $this->render_line( $this->step_label( $current ), $button, true, $finalise );
		}

		$steps = array();
		foreach ( $progress['states'] as $step => $state ) {
			$steps[] = array(
				'number' => Competition_Progress::number( $step ),
				'name'   => $names[ $step ],
				'state'  => $state,
				'detail' => $this->detail( $step, $state, $competition, $progress['facts'] ),
			);
		}

		return render_template(
			'admin/progress/guide.php',
			array(
				'steps'    => $steps,
				'next'     => $this->next( $current, $competition, $progress['facts'] ),
				'button'   => $button,
				'finalise' => $finalise,
				'hide_url' => $this->toggle_url( false ),
			)
		);
	}

	/**
	 * What Voting Controls shows of the guide when no competition is open: a
	 * Show link for an admin who hid it, since the plugin's other pages then
	 * show nothing, or nothing.
	 *
	 * @return string
	 */
	public function render_without_open_competition(): string {
		if ( ! $this->is_hidden() ) {
			return '';
		}

		return $this->render_line( __( 'The competition steps are hidden.', 'photo-competition-manager' ), null, true );
	}

	/**
	 * Hide or show the guide for the current admin, then go back.
	 *
	 * @return void
	 */
	public function handle_toggle(): void {
		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'photo-competition-manager' ) );
		}

		check_admin_referer( self::ACTION );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked above.
		$show = isset( $_GET['show'] ) && '1' === sanitize_key( wp_unslash( $_GET['show'] ) );

		if ( $show ) {
			delete_user_meta( get_current_user_id(), self::HIDDEN_META );
		} else {
			update_user_meta( get_current_user_id(), self::HIDDEN_META, 1 );
		}

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . Voting_Controller::PAGE ) );
		exit;
	}

	/**
	 * Whether the current admin hid the guide.
	 *
	 * @return bool
	 */
	private function is_hidden(): bool {
		return (bool) get_user_meta( get_current_user_id(), self::HIDDEN_META, true );
	}

	/**
	 * The link that hides or shows the guide.
	 *
	 * @param bool $show Whether it shows the guide.
	 * @return string
	 */
	private function toggle_url( bool $show ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'show'   => $show ? '1' : '0',
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
	}

	/**
	 * The plugin page a link goes to.
	 *
	 * @param string $url Link.
	 * @return string The page's slug, or '' for none.
	 */
	private function page_of( string $url ): string {
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );

		return isset( $args['page'] ) ? (string) $args['page'] : '';
	}

	/**
	 * The line naming the next competition to open, when none is open.
	 *
	 * @return string Rendered HTML, or '' when none is scheduled.
	 */
	private function render_next_scheduled(): string {
		foreach ( $this->competitions->all_unclosed_by_open_date() as $competition ) {
			if ( Competition_Workflow::PHASE_SCHEDULED !== $this->workflow->phase( $competition ) ) {
				continue;
			}

			return $this->render_line(
				sprintf(
					/* translators: 1: competition title, 2: date uploads open */
					__( 'Next competition: %1$s. Uploads open %2$s.', 'photo-competition-manager' ),
					( new Competition_Labels() )->title_for_everyone( $competition ),
					format_site_date( $competition->open_date )
				),
				null
			);
		}

		return '';
	}

	/**
	 * The guide as one line, with a link that hides it, or shows the row of
	 * steps again.
	 *
	 * @param string                                 $line        The line.
	 * @param array{label: string, url: string}|null $button      Its button.
	 * @param bool                                   $show_toggle Whether the link shows the guide rather than hides it.
	 * @param array{label: string, url: string}|null $finalise    A Finalise Entries button beside it, while that's optional.
	 * @return string
	 */
	private function render_line( string $line, ?array $button, bool $show_toggle = false, ?array $finalise = null ): string {
		return render_template(
			'admin/progress/line.php',
			array(
				'line'        => $line,
				'button'      => $button,
				'finalise'    => $finalise,
				'toggle_url'  => $this->toggle_url( $show_toggle ),
				'toggle_text' => $show_toggle ? __( 'Show', 'photo-competition-manager' ) : __( 'Hide', 'photo-competition-manager' ),
			)
		);
	}

	/**
	 * What has happened to a competition, each step's state, and the current step.
	 *
	 * @param object                  $competition The open competition.
	 * @param array<int, object>|null $entries     Its judged entries, when the caller has them.
	 * @return array{facts: array<string, mixed>, states: array<string, string>, current: string}
	 */
	private function progress( object $competition, ?array $entries = null ): array {
		$facts  = ( new Competition_Progress( $this->workflow ) )->facts( $competition, $entries );
		$states = Competition_Progress::states( $facts );

		return array(
			'facts'   => $facts,
			'states'  => $states,
			'current' => Competition_Progress::current( $states ),
		);
	}

	/**
	 * Where the competition is, as one line: "Step 3 of 7: Close uploads",
	 * after the competition's title when there is one.
	 *
	 * @param string      $step  The current step.
	 * @param string|null $title The competition's title, or null to leave it out.
	 * @return string
	 */
	private function step_label( string $step, ?string $title = null ): string {
		$number = Competition_Progress::number( $step );
		$count  = count( Competition_Progress::STEPS );
		$name   = $this->names()[ $step ];

		return null === $title
			/* translators: 1: step number, 2: number of steps, 3: step name */
			? sprintf( __( 'Step %1$d of %2$d: %3$s', 'photo-competition-manager' ), $number, $count, $name )
			/* translators: 1: competition title, 2: step number, 3: number of steps, 4: step name */
			: sprintf( __( '%1$s, step %2$d of %3$d: %4$s', 'photo-competition-manager' ), $title, $number, $count, $name );
	}

	/**
	 * Each step's short name.
	 *
	 * @return array<string, string>
	 */
	private function names(): array {
		return array(
			'create'        => __( 'Create', 'photo-competition-manager' ),
			'upload_emails' => __( 'Send upload emails', 'photo-competition-manager' ),
			'close_uploads' => __( 'Close uploads', 'photo-competition-manager' ),
			'finalise'      => __( 'Finalise', 'photo-competition-manager' ),
			'voting'        => __( 'Voting', 'photo-competition-manager' ),
			'results'       => __( 'Publish results', 'photo-competition-manager' ),
			'close'         => __( 'Close', 'photo-competition-manager' ),
		);
	}

	/**
	 * The grey line under a step's name.
	 *
	 * @param string               $step        Step.
	 * @param string               $state       Its state.
	 * @param object               $competition Competition row.
	 * @param array<string, mixed> $facts       From Competition_Progress::facts().
	 * @return string
	 */
	private function detail( string $step, string $state, object $competition, array $facts ): string {
		switch ( $step ) {
			case 'create':
				return $competition->open_date
					/* translators: %s: date */
					? sprintf( __( 'Opened %s', 'photo-competition-manager' ), format_site_date( $competition->open_date ) )
					: __( 'Open', 'photo-competition-manager' );

			case 'upload_emails':
				$sent_at = $facts['upload_emails_sent_at'];
				if ( $sent_at ) {
					/* translators: %s: date */
					return sprintf( __( 'Sent %s', 'photo-competition-manager' ), format_site_date( $sent_at ) );
				}
				// Done without sending them: uploads closed first.
				return Competition_Progress::DONE === $state
					? __( 'Uploads closed', 'photo-competition-manager' )
					: __( 'Not sent yet', 'photo-competition-manager' );

			case 'close_uploads':
				return sprintf(
					/* translators: 1: number of entries, as in 3 entries, 2: number of members, as in 2 members */
					__( '%1$s from %2$s', 'photo-competition-manager' ),
					/* translators: %d: number of entries */
					sprintf( _n( '%d entry', '%d entries', $facts['entries'], 'photo-competition-manager' ), $facts['entries'] ),
					/* translators: %d: number of members */
					sprintf( _n( '%d member', '%d members', $facts['entrants'], 'photo-competition-manager' ), $facts['entrants'] )
				);

			case 'finalise':
				if ( Competition_Progress::DONE === $state ) {
					return __( 'Finalised', 'photo-competition-manager' );
				}
				if ( $facts['finalise_required'] ) {
					return __( 'Needed: this competition leaves unpaid entrants out of judging.', 'photo-competition-manager' );
				}
				return Competition_Progress::SKIPPED === $state
					? __( 'Skipped', 'photo-competition-manager' )
					: __( 'Only needed if you print entries or want fixed image numbers.', 'photo-competition-manager' );

			case 'voting':
				return sprintf(
					/* translators: 1: categories done, 2: categories with entries */
					_n( '%1$d of %2$d category done', '%1$d of %2$d categories done', $facts['categories'], 'photo-competition-manager' ),
					$facts['categories_done'],
					$facts['categories']
				);

			case 'results':
				return $facts['results_published']
					? __( 'Published', 'photo-competition-manager' )
					: __( 'Not published yet', 'photo-competition-manager' );

			default:
				return $competition->close_date
					/* translators: %s: date */
					? sprintf( __( 'Closes %s', 'photo-competition-manager' ), format_site_date( $competition->close_date ) )
					: __( 'No close date', 'photo-competition-manager' );
		}
	}

	/**
	 * The "Next:" sentence for the current step.
	 *
	 * @param string               $step        The current step.
	 * @param object               $competition Competition row.
	 * @param array<string, mixed> $facts       From Competition_Progress::facts().
	 * @return string
	 */
	private function next( string $step, object $competition, array $facts ): string {
		switch ( $step ) {
			case 'upload_emails':
				return __( 'Send upload emails. Each entrant gets their private upload link. Send them again nearer the deadline as a reminder.', 'photo-competition-manager' );

			case 'close_uploads':
				return __( 'Close uploads when the upload deadline passes. Nobody can add or change images after that, and voting can start.', 'photo-competition-manager' );

			case 'finalise':
				return __( 'Finalise entries. This competition leaves unpaid entrants out of judging, so voting can\'t start until its entries are finalised.', 'photo-competition-manager' );

			case 'voting':
				if ( 0 === $facts['categories'] ) {
					return __( 'Nothing to vote on: no category has entries. Close the competition from the Competitions page when you are done.', 'photo-competition-manager' );
				}
				if ( Live_Judging::enabled( $competition ) ) {
					return __( 'Live judging. In the steps below, open voting and show each image while the judges score it. Close Voting ends it.', 'photo-competition-manager' );
				}
				if ( Ballots::is_judged( $competition ) ) {
					return __( 'Judging. In the steps below, open voting so the judges can score on their links, then use Close Voting once they have all submitted.', 'photo-competition-manager' );
				}
				return __( 'Voting. In the steps below, open voting for members, then use Close Voting when they have voted.', 'photo-competition-manager' );

			case 'results':
				return Awards::enabled( $competition )
					? __( 'Publish results. Every category is done; once every award is given on the Awards page, the results are ready for members to see.', 'photo-competition-manager' )
					: __( 'Publish results. Every category is done, so the results are ready for members to see.', 'photo-competition-manager' );

			default:
				return $competition->close_date
					/* translators: %s: date */
					? sprintf( __( 'Close. The competition closes by itself on %s.', 'photo-competition-manager' ), format_site_date( $competition->close_date ) )
					: __( 'Close. The competition has no close date, so close it from the Competitions page when you are done.', 'photo-competition-manager' );
		}
	}

	/**
	 * The current step's button.
	 *
	 * On Voting Controls it does the step, or goes to the page that does it.
	 * Elsewhere it goes to the page that does it: a button on every page
	 * mustn't email every entrant in one click.
	 *
	 * @param string               $step            The current step.
	 * @param object               $competition     Competition row.
	 * @param bool                 $voting_controls Whether it's for Voting Controls.
	 * @param array<string, mixed> $facts           From Competition_Progress::facts().
	 * @return array{label: string, url: string}|null Null when the step has none.
	 */
	private function button( string $step, object $competition, bool $voting_controls, array $facts ): ?array {
		$id          = (int) $competition->id;
		$voting_page = admin_url( 'admin.php?page=' . Voting_Controller::PAGE );

		switch ( $step ) {
			case 'upload_emails':
				return $voting_controls
					? array(
						'label' => __( 'Send Upload Emails', 'photo-competition-manager' ),
						'url'   => $this->action_url( 'photo-competition-manager', 'send_emails', $id ),
					)
					: array(
						'label' => __( 'Go to Competitions', 'photo-competition-manager' ),
						'url'   => admin_url( 'admin.php?page=photo-competition-manager' ),
					);

			case 'finalise':
				return array(
					'label' => __( 'Finalise Entries', 'photo-competition-manager' ),
					'url'   => Finalise_Entries_Controller::url( $id ),
				);

			case 'close_uploads':
				return $voting_controls
					? array(
						'label' => __( 'Close Uploads', 'photo-competition-manager' ),
						'url'   => $this->action_url(
							'photo-competition-manager',
							'toggle_uploads',
							$id,
							array(
								'uploads'  => 'close',
								'ref_page' => 'voting',
							)
						),
					)
					: array(
						'label' => __( 'Go to Voting Controls', 'photo-competition-manager' ),
						'url'   => $voting_page,
					);

			case 'voting':
				// On Voting Controls the steps card is right under the guide.
				// Without entries, Voting Controls has nothing to vote on.
				if ( $voting_controls || 0 === $facts['categories'] ) {
					return null;
				}
				return array(
					'label' => __( 'Go to Voting Controls', 'photo-competition-manager' ),
					'url'   => $voting_page,
				);

			case 'results':
				// The Results page only publishes competitions that have closed.
				return $voting_controls
					? array(
						'label' => __( 'Publish Results', 'photo-competition-manager' ),
						'url'   => $this->action_url( Voting_Controller::PAGE, 'show_results', $id ),
					)
					: array(
						'label' => __( 'Go to Voting Controls', 'photo-competition-manager' ),
						'url'   => $voting_page,
					);

			default:
				return null;
		}
	}

	/**
	 * A nonced link to a competition action on one of the plugin's pages.
	 *
	 * @param string                $page   The page's slug.
	 * @param string                $action The action, which its nonce is named after.
	 * @param int                   $id     Competition ID.
	 * @param array<string, string> $extra  More query args.
	 * @return string
	 */
	private function action_url( string $page, string $action, int $id, array $extra = array() ): string {
		return wp_nonce_url(
			add_query_arg(
				array_merge(
					array(
						'page'        => $page,
						'action'      => $action,
						'competition' => $id,
					),
					$extra
				),
				admin_url( 'admin.php' )
			),
			'photo_competition_' . $action . '_' . $id
		);
	}
}
