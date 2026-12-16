<?php
/**
 * Voting controller for admin interface.
 *
 * @package PhotoCompetitionManager\Admin
 */

namespace PhotoCompetitionManager\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Admin\Traits\Admin_Action_Dispatcher;
use PhotoCompetitionManager\Admin\Traits\Date_Formatting;
use PhotoCompetitionManager\Admin\Traits\Email_Job_Notice;
use PhotoCompetitionManager\Admin\Traits\Form_Rendering;
use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Public_Results;
use PhotoCompetitionManager\Service\Competition_Entry;
use PhotoCompetitionManager\Service\Competition_Labels;
use PhotoCompetitionManager\Service\Ballots;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Email_Job_Manager;
use PhotoCompetitionManager\Service\Email_Service;
use PhotoCompetitionManager\Service\Live_Judging;
use PhotoCompetitionManager\Service\Voting_Link_Service;
use PhotoCompetitionManager\Support\Competition_Settings;
use function PhotoCompetitionManager\Support\format_site_date;

/**
 * Manage voting controls page.
 *
 * @since 0.1.0
 */
class Voting_Controller {

	use Admin_Action_Dispatcher;
	use Date_Formatting;
	use Email_Job_Notice;
	use Form_Rendering;

	/**
	 * The number the workflow steps know each voting stage by. The page counts
	 * only the steps it lists, so it can show a lower one.
	 */
	const STEP_STAGES = array(
		1 => Competition_Workflow::STAGE_NOT_STARTED,
		2 => Competition_Workflow::STAGE_PREVIEWED,
		3 => Competition_Workflow::STAGE_VOTING,
		4 => Competition_Workflow::STAGE_SLIDESHOW_SHOWN,
		5 => Competition_Workflow::STAGE_CRITIQUE,
		6 => Competition_Workflow::STAGE_DONE,
	);

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Images repository.
	 *
	 * @var Images_Repository
	 */
	private $images;

	/**
	 * Members repository.
	 *
	 * @var Members_Repository
	 */
	private $members;

	/**
	 * Email job queue.
	 *
	 * @var Email_Job_Manager
	 */
	private $email_jobs;

	/**
	 * Competition workflow.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Votes repository.
	 *
	 * @var Votes_Repository
	 */
	private $votes;

	/**
	 * Constructor.
	 *
	 * @param Competitions_Repository $competitions Competitions repository.
	 * @param Images_Repository       $images       Images repository.
	 * @param Members_Repository|null $members      Members repository.
	 * @param Email_Job_Manager|null  $email_jobs   Email job queue.
	 */
	public function __construct(
		Competitions_Repository $competitions,
		Images_Repository $images,
		?Members_Repository $members = null,
		?Email_Job_Manager $email_jobs = null
	) {
		$this->competitions = $competitions;
		$this->workflow     = new Competition_Workflow( $this->competitions );
		$this->images       = $images;
		$this->members      = $members ?? new Members_Repository();
		$this->email_jobs   = $email_jobs ?? ( new \PhotoCompetitionManager\Dependencies() )->email_job_manager;
		$this->votes        = new Votes_Repository();
	}

	/**
	 * Register hooks for this controller.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'wp_ajax_photo_comp_advance_voting_step', array( $this, 'handle_advance_step' ) );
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

		$focus = $this->query_text( 'focus' );

		$this->dispatch_action(
			array(
				'open_category_voting'  => array(
					'nonce'  => fn() => 'photo_competition_open_voting_' . $this->query_int( 'competition' ) . '_' . $this->query_text( 'category' ),
					'handle' => fn() => $this->handle_open_category_voting( $focus ),
				),
				'close_category_voting' => array(
					'nonce'  => fn() => 'photo_competition_close_voting_' . $this->query_int( 'competition' ) . '_' . $this->query_text( 'category' ),
					'handle' => fn() => $this->handle_close_category_voting( $focus ),
				),
				'reset_category'        => array(
					'nonce'  => fn() => 'photo_competition_reset_category_' . $this->query_int( 'competition' ) . '_' . $this->query_text( 'category' ),
					'handle' => fn() => $this->handle_reset_category( $focus ),
				),
				'show_results'          => array(
					'nonce'  => fn() => 'photo_competition_show_results_' . $this->query_int( 'competition' ),
					'handle' => fn() => $this->handle_show_results( $focus ),
				),
				'hide_results'          => array(
					'nonce'  => fn() => 'photo_competition_hide_results_' . $this->query_int( 'competition' ),
					'handle' => fn() => $this->handle_hide_results( $focus ),
				),
				'open_all_voting'       => array(
					'nonce'  => fn() => 'photo_competition_open_all_voting_' . $this->query_int( 'competition' ),
					'handle' => fn() => $this->handle_open_all_voting( $focus ),
				),
				'close_all_voting'      => array(
					'nonce'  => fn() => 'photo_competition_close_all_voting_' . $this->query_int( 'competition' ),
					'handle' => fn() => $this->handle_close_all_voting( $focus ),
				),
				'reset_all_voting'      => array(
					'nonce'  => fn() => 'photo_competition_reset_all_voting_' . $this->query_int( 'competition' ),
					'handle' => fn() => $this->handle_reset_all_voting( $focus ),
				),
				'email_voting_links'    => array(
					'nonce'  => fn() => 'photo_competition_email_voting_links_' . $this->query_int( 'competition' ),
					'handle' => fn() => $this->handle_email_voting_links( $focus ),
				),
				'send_voting_link'      => array(
					'nonce'  => fn() => 'photo_competition_send_voting_link_' . $this->query_int( 'competition' ),
					'handle' => fn() => $this->handle_send_voting_link( $focus ),
				),
			)
		);
	}

	/**
	 * Open voting for a single category and notify members.
	 *
	 * @param string $focus Focus-panel key to preserve across the redirect.
	 * @return void
	 */
	private function handle_open_category_voting( string $focus ): void {
		$competition_id = $this->query_int( 'competition' );
		$category_slug  = $this->query_text( 'category' );
		$competition    = $this->load_competition_or_fail( $competition_id );

		$this->finish_voting_update(
			$this->workflow->open_voting( $competition_id, $category_slug ),
			'voting_opened',
			__( 'Voting opened successfully.', 'photo-competition-manager' ),
			$focus,
			$this->voting_opened_notifier( $competition )
		);
	}

	/**
	 * Open voting in every category of a competition taking several at once,
	 * and notify members.
	 *
	 * @since 0.7.0
	 *
	 * @param string $focus Focus-panel key to preserve across the redirect.
	 * @return void
	 */
	private function handle_open_all_voting( string $focus ): void {
		$competition_id = $this->query_int( 'competition' );
		$competition    = $this->load_competition_or_fail( $competition_id );

		$this->finish_voting_update(
			$this->workflow->open_all_voting( $competition_id ),
			'voting_opened',
			__( 'Voting opened in every category.', 'photo-competition-manager' ),
			$focus,
			$this->voting_opened_notifier( $competition )
		);
	}

	/**
	 * What to do once voting opens: tell members, but only when none of the
	 * competition's categories was taking votes. The voting page lists every
	 * open category, so one opened alongside needs no second email.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row, as it was before voting opened.
	 * @return callable|null
	 */
	private function voting_opened_notifier( object $competition ): ?callable {
		if ( ! empty( $this->workflow->categories_accepting_votes( $competition ) ) ) {
			return null;
		}

		return function () use ( $competition ) {
			return $this->queue_voting_opened_notifications( $competition );
		};
	}

	/**
	 * Email every member who may enter, and so vote, their links for the
	 * open categories whose links haven't been emailed yet: one email each.
	 * Only once per category: a second send would replace the links of
	 * members part-way through voting.
	 *
	 * @since 0.5.0
	 * @since 0.7.0 Covers every open category.
	 *
	 * @param string $focus Focus-panel key to preserve across the redirect.
	 * @return void
	 */
	private function handle_email_voting_links( string $focus ): void {
		$competition_id = $this->query_int( 'competition' );
		$competition    = $this->load_competition_or_fail( $competition_id );

		if ( '' === Competition_Settings::page_url( 'voting_page', $competition ) ) {
			$this->fail_voting( 'no_voting_page', __( 'No voting page is set, so there is no link to send.', 'photo-competition-manager' ) );
		}

		$categories = $this->workflow->categories_awaiting_links( $competition );
		if ( empty( $categories ) ) {
			$this->fail_voting( 'voting_links_already_sent', __( 'Voting links for the open categories have already been sent. Send a link to one member instead.', 'photo-competition-manager' ) );
		}

		$member_ids = array_map( 'intval', wp_list_pluck( ( new Voting_Link_Service( $this->competitions, $this->members ) )->members_to_send( $competition, $categories ), 'id' ) );

		// With nobody to email, the button stays for when there is.
		if ( empty( $member_ids ) ) {
			$this->fail_voting( 'no_voters', __( 'No member who may vote is waiting for a link, so none were sent.', 'photo-competition-manager' ) );
		}

		$this->finish_voting_update(
			$this->workflow->record_voting_links_sent( $competition_id, $categories ),
			'voting_links_queued',
			__( 'Voting links are being emailed to members who may vote.', 'photo-competition-manager' ),
			$focus,
			function () use ( $competition, $categories, $member_ids ) {
				$job_id = $this->email_jobs->queue( 'voting_link', (int) $competition->id, $member_ids, array( 'categories' => $categories ) );

				return $job_id ? $job_id : null;
			}
		);
	}

	/**
	 * Email one member new links for the categories taking votes, when
	 * theirs never arrived.
	 *
	 * @since 0.5.0
	 * @since 0.7.0 Covers every open category.
	 *
	 * @param string $focus Focus-panel key to preserve across the redirect.
	 * @return void
	 */
	private function handle_send_voting_link( string $focus ): void {
		$competition_id = $this->query_int( 'competition' );
		$competition    = $this->load_competition_or_fail( $competition_id );
		$member         = $this->members->find( $this->query_int( 'member' ) );

		$result = $member
			? ( new Voting_Link_Service( $this->competitions, $this->members ) )->send_from_admin( $competition, $member, $this->workflow->categories_accepting_votes( $competition ) )
			: new \WP_Error( 'member_not_found', __( 'Member not found.', 'photo-competition-manager' ) );

		$this->finish_voting_update(
			$result,
			'voting_link_sent',
			/* translators: %s: member name */
			sprintf( __( 'Voting link sent to %s.', 'photo-competition-manager' ), $member ? $member->name : '' ),
			$focus
		);
	}

	/**
	 * Close voting for a single category.
	 *
	 * @param string $focus Focus-panel key to preserve across the redirect.
	 * @return void
	 */
	private function handle_close_category_voting( string $focus ): void {
		$competition_id = $this->query_int( 'competition' );
		$category_slug  = $this->query_text( 'category' );
		$this->load_competition_or_fail( $competition_id );

		$this->finish_voting_update(
			$this->workflow->close_voting( $competition_id, $category_slug ),
			'voting_closed',
			__( 'Voting closed successfully.', 'photo-competition-manager' ),
			$focus
		);
	}

	/**
	 * Close voting in every category of the competition taking votes.
	 *
	 * @since 0.7.0
	 *
	 * @param string $focus Focus-panel key to preserve across the redirect.
	 * @return void
	 */
	private function handle_close_all_voting( string $focus ): void {
		$competition_id = $this->query_int( 'competition' );
		$this->load_competition_or_fail( $competition_id );

		$this->finish_voting_update(
			$this->workflow->close_all_voting( $competition_id ),
			'voting_closed',
			__( 'Voting closed in every category.', 'photo-competition-manager' ),
			$focus
		);
	}

	/**
	 * Reset every category of the competition back to the first step,
	 * optionally clearing all its votes and tokens.
	 *
	 * @since 0.7.0
	 *
	 * @param string $focus Focus-panel key to preserve across the redirect.
	 * @return void
	 */
	private function handle_reset_all_voting( string $focus ): void {
		$competition_id = $this->query_int( 'competition' );
		$clear_votes    = 1 === $this->query_int( 'clear_votes' );
		$this->load_competition_or_fail( $competition_id );

		$message = $clear_votes
			? __( 'Every category reset to step 1 and all votes cleared.', 'photo-competition-manager' )
			: __( 'Every category reset to step 1. Existing votes were kept.', 'photo-competition-manager' );

		$this->finish_voting_update(
			$this->workflow->reset_competition( $competition_id, $clear_votes ),
			'category_reset',
			$message,
			$focus
		);
	}

	/**
	 * Reset a category back to step 1, optionally clearing its votes and tokens.
	 *
	 * @param string $focus Focus-panel key to preserve across the redirect.
	 * @return void
	 */
	private function handle_reset_category( string $focus ): void {
		$competition_id = $this->query_int( 'competition' );
		$category_slug  = $this->query_text( 'category' );
		$clear_votes    = 1 === $this->query_int( 'clear_votes' );
		$this->load_competition_or_fail( $competition_id );

		$message = $clear_votes
			? __( 'Category reset to step 1 and all votes cleared.', 'photo-competition-manager' )
			: __( 'Category reset to step 1. Existing votes were kept.', 'photo-competition-manager' );

		$this->finish_voting_update(
			$this->workflow->reset_category( $competition_id, $category_slug, $clear_votes ),
			'category_reset',
			$message,
			$focus
		);
	}

	/**
	 * Publish a competition's results: to everyone, or to those with its
	 * share link while the club's results are private.
	 *
	 * @param string $focus Focus-panel key to preserve across the redirect.
	 * @return void
	 */
	private function handle_show_results( string $focus ): void {
		$competition_id = $this->query_int( 'competition' );
		$this->load_competition_or_fail( $competition_id );

		$this->finish_voting_update(
			$this->workflow->publish_results( $competition_id ),
			'results_shown',
			Public_Results::enabled()
				? __( 'Results are now visible to the public.', 'photo-competition-manager' )
				: __( 'Results are published. Members can see them with the results share link.', 'photo-competition-manager' ),
			$focus
		);
	}

	/**
	 * Hide competition results from the public.
	 *
	 * @param string $focus Focus-panel key to preserve across the redirect.
	 * @return void
	 */
	private function handle_hide_results( string $focus ): void {
		$competition_id = $this->query_int( 'competition' );
		$this->load_competition_or_fail( $competition_id );

		$this->finish_voting_update(
			$this->workflow->unpublish_results( $competition_id ),
			'results_hidden',
			__( 'Results are now hidden from the public.', 'photo-competition-manager' ),
			$focus
		);
	}

	/**
	 * Load a competition or add an error and redirect to the voting page.
	 *
	 * The redirect terminates the request, so callers can treat the return value
	 * as a guaranteed competition object.
	 *
	 * @param int $competition_id Competition ID.
	 * @return object Competition object.
	 */
	private function load_competition_or_fail( int $competition_id ): object {
		$competition = $this->find_actionable_competition( $competition_id );

		if ( is_wp_error( $competition ) ) {
			$this->fail_voting( $competition->get_error_code(), $competition->get_error_message() );
		}

		return $competition;
	}

	/**
	 * Find the competition a voting action may act on.
	 *
	 * Voting Controls only shows the current competition, so an action for
	 * any other comes from a stale tab or link. When no competition is
	 * current, the last one shown can still be finished off: it may have
	 * reached its close date while the page was open.
	 *
	 * @since 0.3.0
	 *
	 * @param int $competition_id Competition ID from the request.
	 * @return object|\WP_Error The competition, or 'competition_not_found' or 'competition_not_current'.
	 */
	private function find_actionable_competition( int $competition_id ) {
		$competition = $this->competitions->find( $competition_id );

		if ( ! $competition ) {
			return new \WP_Error( 'competition_not_found', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		$current = $this->competitions->find_current_active();

		if ( $current && (int) $current->id !== (int) $competition->id ) {
			return new \WP_Error(
				'competition_not_current',
				__( 'This isn\'t the current competition. Reload Voting Controls.', 'photo-competition-manager' )
			);
		}

		return $competition;
	}

	/**
	 * Register an error and redirect to the plain voting page (no focus/anchor).
	 *
	 * @param string $code    Settings-error code.
	 * @param string $message Human-readable error message.
	 * @return void
	 */
	private function fail_voting( string $code, string $message ): void {
		add_settings_error( 'photo_competition_voting', $code, $message, 'error' );

		$this->redirect_with_settings_errors(
			add_query_arg(
				array( 'page' => 'photo-competition-manager-voting' ),
				admin_url( 'admin.php' )
			)
		);
	}

	/**
	 * Register a workflow change's outcome, and redirect back to the category.
	 *
	 * A refusal's message is surfaced; on success the given success message
	 * is registered, the optional side-effect runs, and the request
	 * redirects to the voting page focused on the active category.
	 *
	 * @param true|\WP_Error $result          The workflow's answer.
	 * @param string         $success_code    Settings-error code for the success notice.
	 * @param string         $success_message Human-readable success message.
	 * @param string         $focus           Focus-panel key to preserve across the redirect.
	 * @param callable|null  $on_success      Optional side-effect to run only on success. If it
	 *                                        returns an email job ID, the page shows the job's progress.
	 * @return void
	 */
	private function finish_voting_update( $result, string $success_code, string $success_message, string $focus, ?callable $on_success = null ): void {
		$job_id = null;

		if ( is_wp_error( $result ) ) {
			add_settings_error(
				'photo_competition_voting',
				$result->get_error_code(),
				$result->get_error_message(),
				'error'
			);
		} else {
			add_settings_error(
				'photo_competition_voting',
				$success_code,
				$success_message,
				'updated'
			);

			$job_id = $on_success ? $on_success() : null;
		}

		$redirect_args = array( 'page' => 'photo-competition-manager-voting' );
		if ( ! empty( $job_id ) ) {
			$redirect_args['job_id'] = $job_id;
		}
		if ( ! empty( $focus ) ) {
			$redirect_args['focus'] = $focus;
		}

		$this->redirect_with_settings_errors(
			add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) . '#focus-panel'
		);
	}

	/**
	 * Render voting controls page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'photo-competition-manager' ) );
		}

		settings_errors( 'photo_competition_voting' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo $this->render_email_job_notice( $this->email_jobs );

		echo '<div class="wrap photo-comp-voting-controls">';
		echo '<h1>' . esc_html__( 'Voting Controls', 'photo-competition-manager' ) . '</h1>';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo $this->render_judges_needed_notice();

		// Act on the same competition as the public voting and upload pages.
		$active_competition = $this->competitions->find_current_active();

		if ( ! $active_competition ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_template( 'admin/voting/notice-no-open-competitions.php' );
			return;
		}

		// Competitions saved before only one could be open may still overlap.
		$open_competitions = $this->competitions->all_open();

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo $this->render_multiple_open_notice( $open_competitions, true );

		// PROTOTYPE (throwaway): the competition progress bar, shown only with ?variant=.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && isset( $_GET['variant'] ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_template( 'admin/voting/prototype-progress-bar.php', $this->prototype_progress_data( $active_competition ) );
		}

		$images = $this->workflow->judged_entries( $active_competition );

		// Check every entrant has a grade from the club's list.
		$members_without_grades = $this->check_ungraded_entrants( $images );
		if ( ! empty( $members_without_grades ) ) {
			$notice_data = array( 'members_without_grades' => $members_without_grades );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_template( 'admin/voting/notice-members-without-grades.php', $notice_data );
			return; // Stop rendering the rest of the page.
		}

		$active_settings = Competition_Settings::parse( $active_competition->settings );

		// Check that required pages are configured.
		$voting_page  = Competition_Settings::page_url( 'voting_page', $active_competition );
		$results_page = Competition_Settings::page_url( 'results_page', $active_competition );
		$top3_page    = Competition_Settings::page_url( 'top3_page', $active_competition );
		if ( empty( $voting_page ) || empty( $results_page ) ) {
			$missing = array();
			if ( empty( $voting_page ) ) {
				$missing[] = __( 'Voting', 'photo-competition-manager' );
			}
			if ( empty( $results_page ) ) {
				$missing[] = __( 'Results', 'photo-competition-manager' );
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_template( 'admin/voting/notice-missing-pages.php', array( 'missing' => $missing ) );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo $this->render_unpaid_notice( $active_competition, $images );

		$finalise_link = $this->render_template(
			'admin/voting/finalise-link.php',
			array(
				'url'       => Finalise_Entries_Controller::url( (int) $active_competition->id ),
				'finalised' => $this->workflow->is_finalised( $active_competition ),
			)
		);
		echo $finalise_link; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.

		// The Results and Top 3 buttons carry the share link, so they work
		// while the club's results are private. It shows results before
		// they're published too, so the admin can check them first.
		if ( '' !== (string) ( $active_competition->share_hash ?? '' ) ) {
			$results_page = Competition_Settings::share_url( $active_competition );
			$top3_page    = Competition_Settings::share_url( $active_competition, 'top3_page' );
		}

		// Find the competition taking votes, checking the current one first,
		// since that's the voting members can reach. Only one competition
		// takes votes, but competitions saved before that rule may still overlap.
		$open_here          = $this->workflow->categories_accepting_votes( $active_competition );
		$voting_competition = ! empty( $open_here ) ? $active_competition : $this->workflow->competition_accepting_votes();

		if ( $voting_competition && (int) $voting_competition->id !== (int) $active_competition->id ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_template( 'admin/voting/notice-voting-open-elsewhere.php', array( 'title' => ( new Competition_Labels() )->title_for_everyone( $voting_competition ) ) );
		}

		$voting_open_globally = null !== $voting_competition;

		// Build list of the competition's categories with images.
		$image_counts   = array_count_values( wp_list_pluck( $images, 'category' ) );
		$all_categories = array();
		foreach ( Competition_Settings::get_categories( $active_settings ) as $cat ) {
			$cat_slug    = $cat['slug'] ?? '';
			$image_count = $image_counts[ $cat_slug ] ?? 0;

			if ( $image_count > 0 ) {
				$all_categories[] = array(
					'competition' => $active_competition,
					'settings'    => $active_settings,
					'category'    => $cat,
					'image_count' => $image_count,
					'key'         => $active_competition->id . '_' . $cat_slug,
				);
			}
		}

		if ( empty( $all_categories ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_template( 'admin/voting/notice-no-images.php' );
			return;
		}

		$step_of = array_flip( self::STEP_STAGES );
		foreach ( $all_categories as &$cat_data ) {
			$cat_data['current_step'] = $step_of[ $this->workflow->stage( $active_competition, $cat_data['category']['slug'] ?? '' ) ];
		}
		unset( $cat_data );

		// Determine which category is active.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display parameter.
		$selected_key = isset( $_GET['focus'] ) ? sanitize_text_field( wp_unslash( $_GET['focus'] ) ) : '';

		$active_category_data = null;

		// Try URL parameter first.
		if ( ! empty( $selected_key ) ) {
			foreach ( $all_categories as $cat_data ) {
				if ( $cat_data['key'] === $selected_key ) {
					$active_category_data = $cat_data;
					break;
				}
			}
		}

		// Try the first category taking votes.
		if ( ! $active_category_data && ! empty( $open_here ) ) {
			foreach ( $all_categories as $cat_data ) {
				if ( ( $cat_data['category']['slug'] ?? '' ) === $open_here[0] ) {
					$active_category_data = $cat_data;
					break;
				}
			}
		}

		// Fall back to first category.
		if ( ! $active_category_data ) {
			$active_category_data = $all_categories[0];
		}

		$current_key = $active_category_data['key'];

		// Render Competition Status Bar.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo $this->render_competition_status_bar( $active_competition );

		// A competition taking several categories at once runs as one list of
		// steps for all of them, so it has no tabs.
		$as_one = Ballots::takes_several_categories( $active_competition );

		if ( ! $as_one ) {
			// Render category tabs (attached to the workflow card postbox).
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_category_tabs( $all_categories, $current_key, $open_here );
		}

		// Check completion: all categories must have completed critique (step 6).
		$all_complete = true;
		foreach ( $all_categories as $cat_data ) {
			$step = $cat_data['current_step'] ?? 1;
			if ( $step < 6 ) {
				$all_complete = false;
				break;
			}
		}

		if ( $all_complete && ! $voting_open_globally ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_competition_complete( $active_competition, $all_categories, $active_settings, $results_page, $top3_page );
		} elseif ( $as_one ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_competition_steps( $active_competition, $all_categories, $active_settings, $open_here );
		} else {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_workflow_steps( $active_category_data, $active_settings, count( $all_categories ) );
		}

		// Not when several categories take votes at once: there would be a panel for each.
		if ( ! $as_one ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_judges_progress( $active_competition, $open_here[0] ?? '' );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo $this->render_voting_links( $active_competition, $open_here, $current_key );

		// Render Quick Actions.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo $this->render_quick_actions( $voting_page, $results_page, $top3_page, $active_settings );

		// Hidden meter type setting for slideshow.
		$meter_type = $active_settings['slideshow']['progress_meter_type'] ?? 'bar';
		echo '<input type="hidden" id="slideshow-meter-type" value="' . esc_attr( $meter_type ) . '" />';

		// Slideshow container (hidden by default).
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo $this->render_slideshow_container();

		echo '</div>';
	}

	/**
	 * Render which judges have scored the category open for voting, and how
	 * many images the others have scored so far.
	 *
	 * Only a judged competition with a category accepting votes shows it,
	 * and it never shows scores.
	 *
	 * @since 0.4.0
	 *
	 * @param object $competition   Competition row.
	 * @param string $category_slug Slug of the category accepting votes, or ''.
	 * @return string
	 */
	private function render_judges_progress( object $competition, string $category_slug ): string {
		if ( '' === $category_slug || ! Ballots::is_judged( $competition ) ) {
			return '';
		}

		$submitted = $this->votes->judges_with_ballot( (int) $competition->id, $category_slug );
		$drafts    = ( new Ballots( $this->workflow ) )->draft_progress( $competition, $category_slug );
		$live      = Live_Judging::enabled( $competition );
		$assigned  = ( new Competition_Judges_Repository() )->judges_for( (int) $competition->id );
		$judges    = array();
		foreach ( $live ? wp_list_sort( $assigned, 'judge_number' ) : $assigned as $judge ) {
			$judges[] = array(
				'name'      => $live
					/* translators: 1: the judge's number in the competition, 2: judge name */
					? sprintf( __( 'Judge %1$d: %2$s', 'photo-competition-manager' ), (int) $judge->judge_number, $judge->name )
					: (string) $judge->name,
				'submitted' => in_array( (int) $judge->id, $submitted, true ),
				'scored'    => $drafts['scored'][ (int) $judge->id ] ?? 0,
			);
		}

		if ( empty( $judges ) ) {
			return '';
		}

		return $this->render_template(
			'admin/voting/judges-progress.php',
			array(
				'judges' => $judges,
				'total'  => $drafts['total'],
				'live'   => $live,
			)
		);
	}

	/**
	 * Render the voting links card: email every voter their links for the
	 * categories taking votes, once per category, and send one member new links.
	 *
	 * Only a competition whose members vote with emailed links, with a
	 * category accepting votes, shows it.
	 *
	 * @since 0.5.0
	 * @since 0.7.0 Covers every category taking votes.
	 *
	 * @param object             $competition Competition row.
	 * @param array<int, string> $open        Slugs of the categories accepting votes.
	 * @param string             $focus       Focus-panel key to come back to.
	 * @return string
	 */
	private function render_voting_links( object $competition, array $open, string $focus ): string {
		if ( empty( $open ) || ! Ballots::votes_by_link( $competition ) ) {
			return '';
		}

		$labels         = Competition_Settings::category_labels( Competition_Settings::parse( $competition->settings ) );
		$competition_id = (int) $competition->id;
		$unsent         = $this->workflow->categories_awaiting_links( $competition );
		$email_all_url  = empty( $unsent )
			? ''
			: wp_nonce_url(
				add_query_arg(
					array(
						'page'        => 'photo-competition-manager-voting',
						'action'      => 'email_voting_links',
						'competition' => $competition_id,
						'focus'       => $focus,
					),
					admin_url( 'admin.php' )
				),
				'photo_competition_email_voting_links_' . $competition_id
			);

		$sent = array();
		foreach ( array_diff( $open, $unsent ) as $slug ) {
			$sent[] = array(
				'label'   => (string) ( $labels[ $slug ] ?? $slug ),
				'sent_at' => $this->format_datetime( $this->workflow->voting_links_sent_at( $competition, $slug ) ),
			);
		}

		$members = array();
		foreach ( ( new Voting_Link_Service( $this->competitions, $this->members ) )->members_to_send( $competition, $open ) as $member ) {
			$members[] = array(
				'id'   => (int) $member->id,
				'name' => (string) $member->name,
			);
		}

		return $this->render_template(
			'admin/voting/voting-links.php',
			array(
				'unsent_labels' => array_map( fn( $slug ) => (string) ( $labels[ $slug ] ?? $slug ), $unsent ),
				'email_all_url' => $email_all_url,
				'sent'          => $sent,
				'members'       => $members,
				'form_args'     => array(
					'page'        => 'photo-competition-manager-voting',
					'action'      => 'send_voting_link',
					'competition' => $competition_id,
					'focus'       => $focus,
				),
				'nonce_action'  => 'photo_competition_send_voting_link_' . $competition_id,
			)
		);
	}

	/**
	 * Render slideshow container for admin voting controls page.
	 *
	 * @return string
	 */
	private function render_slideshow_container(): string {
		return $this->render_template( 'admin/voting/slideshow-container.php', array() );
	}



	/**
	 * Queue voting opened notifications to the active members carrying the competition's type.
	 *
	 * With emailed voting links the recipients are those who may enter, as only they can
	 * ask for a link. With the voting password it isn't narrowed to a selected competition's
	 * entrants: anyone of the type may vote with the password.
	 *
	 * When members would be told but there's no voting page to link, nothing
	 * is queued and the page warns that they weren't emailed.
	 *
	 * @param object $competition Competition object.
	 * @return string|null Job ID, or null if nothing was queued.
	 */
	private function queue_voting_opened_notifications( object $competition ): ?string {
		// Judges score a judged competition; members aren't invited to vote.
		if ( Ballots::is_judged( $competition ) ) {
			return null;
		}

		// With emailed links, members are sent their own links instead (Email voting links).
		if ( Ballots::votes_by_link( $competition ) ) {
			return null;
		}

		if ( ! ( new Email_Service() )->is_template_enabled( 'voting_opened' ) ) {
			return null;
		}

		if ( '' === Competition_Settings::page_url( 'voting_page', $competition ) ) {
			add_settings_error(
				'photo_competition_voting',
				'no_voting_page',
				sprintf(
					/* translators: %s: URL of the plugin's Settings screen */
					__( 'Members weren\'t emailed that voting is open, because no voting page is set. <a href="%s">Set the voting page in Settings</a>, or publish a page with the [competition_voting] shortcode.', 'photo-competition-manager' ),
					esc_url( $this->settings_url() )
				),
				'warning'
			);
			return null;
		}

		// With a password anyone of the type can vote.
		$recipients = $this->members->find_by_type( (int) $competition->type_id );

		$member_ids = array();
		foreach ( $recipients as $member ) {
			if ( ! empty( $member->email ) ) {
				$member_ids[] = (int) $member->id;
			}
		}

		$job_id = $this->email_jobs->queue(
			'voting_opened',
			(int) $competition->id,
			$member_ids,
			array( 'close_date' => format_site_date( $competition->close_date ) )
		);

		return $job_id ? $job_id : null;
	}

	/**
	 * Render the competition status bar with competition-wide controls.
	 *
	 * @param object $competition The active competition object.
	 * @return string
	 */
	private function render_competition_status_bar( object $competition ): string {
		$uploads_closed  = $this->workflow->uploads_closed( $competition );
		$results_visible = $this->workflow->results_published( $competition );
		$reopen_check    = $uploads_closed ? $this->workflow->can_reopen_uploads( $competition ) : true;

		// Build action URLs.
		$toggle_uploads_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'        => 'photo-competition-manager',
					'action'      => 'toggle_uploads',
					'competition' => (int) $competition->id,
					'ref_page'    => 'voting',
				),
				admin_url( 'admin.php' )
			),
			'photo_competition_toggle_uploads_' . (int) $competition->id
		);

		$show_results_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'        => 'photo-competition-manager-voting',
					'action'      => 'show_results',
					'competition' => (int) $competition->id,
				),
				admin_url( 'admin.php' )
			),
			'photo_competition_show_results_' . (int) $competition->id
		);

		$hide_results_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'        => 'photo-competition-manager-voting',
					'action'      => 'hide_results',
					'competition' => (int) $competition->id,
				),
				admin_url( 'admin.php' )
			),
			'photo_competition_hide_results_' . (int) $competition->id
		);

		return $this->render_template(
			'admin/voting/competition-status-bar.php',
			array(
				'competition'        => $competition,
				'uploads_closed'     => $uploads_closed,
				'reopen_refusal'     => is_wp_error( $reopen_check ) ? $reopen_check->get_error_message() : '',
				'results_visible'    => $results_visible,
				'toggle_uploads_url' => $toggle_uploads_url,
				'show_results_url'   => $show_results_url,
				'hide_results_url'   => $hide_results_url,
			)
		);
	}

	/**
	 * PROTOTYPE (throwaway): the steps of a competition's life, and which one it's at.
	 * ?step=N pretends the competition is at step N, so every state can be seen without changing anything.
	 *
	 * @param object $competition Competition row.
	 * @return array
	 */
	private function prototype_progress_data( object $competition ): array {
		$id       = (int) $competition->id;
		$wf       = $this->workflow;
		$entries  = $wf->judged_entries( $competition );
		$cats     = Competition_Settings::get_categories( Competition_Settings::parse( $competition->settings ) );
		$with     = array_count_values( wp_list_pluck( $entries, 'category' ) );
		$cat_done = 0;
		$cat_all  = 0;
		foreach ( $cats as $cat ) {
			if ( empty( $with[ $cat['slug'] ?? '' ] ) ) {
				continue;
			}
			++$cat_all;
			if ( Competition_Workflow::STAGE_DONE === $wf->stage( $competition, $cat['slug'] ) ) {
				++$cat_done;
			}
		}
		$members   = count( array_unique( wp_list_pluck( $entries, 'member_id' ) ) );
		$sent_at   = $wf->upload_links_sent_on_open_at( $competition );
		$closed    = $wf->uploads_closed( $competition );
		$published = $wf->results_published( $competition );
		$nonce_url = static fn( array $args, string $nonce ) => wp_nonce_url( add_query_arg( $args, admin_url( 'admin.php' ) ), $nonce );

		$steps = array(
			1 => array(
				'label'  => __( 'Create the competition' ),
				'short'  => __( 'Create' ),
				'hint'   => __( 'Its title, type and dates.' ),
				'detail' => sprintf( 'Opened %s · closes %s', \PhotoCompetitionManager\Support\format_site_date( $competition->open_date ), \PhotoCompetitionManager\Support\format_site_date( $competition->close_date ) ),
				'done'   => true,
				'action' => array( __( 'Edit' ), add_query_arg( array( 'page' => 'photo-competition-manager', 'action' => 'edit', 'competition' => $id ), admin_url( 'admin.php' ) ) ),
			),
			2 => array(
				'label'  => __( 'Send upload emails' ),
				'short'  => __( 'Upload emails' ),
				'hint'   => __( 'Email each member their private upload link. Send it again nearer the deadline as a reminder.' ),
				'detail' => $sent_at ? 'Sent ' . \PhotoCompetitionManager\Support\format_site_date( $sent_at ) : 'Not sent from here yet',
				'done'   => null !== $sent_at || $closed,
				'action' => array( __( 'Send Upload Emails' ), $nonce_url( array( 'page' => 'photo-competition-manager', 'action' => 'send_emails', 'competition' => $id ), 'photo_competition_send_emails_' . $id ) ),
			),
			3 => array(
				'label'  => __( 'Close uploads' ),
				'short'  => __( 'Close uploads' ),
				'hint'   => __( 'When the upload deadline passes. Nobody can add or change images after this, and voting can start.' ),
				'detail' => sprintf( '%d entries from %d members so far', count( $entries ), $members ),
				'done'   => $closed,
				'action' => array( __( 'Close Uploads' ), $nonce_url( array( 'page' => 'photo-competition-manager-voting', 'action' => 'toggle_uploads', 'competition' => $id, 'ref_page' => 'voting' ), 'photo_competition_toggle_uploads_' . $id ) ),
			),
			4 => array(
				'label'    => __( 'Finalise entries' ),
				'short'    => __( 'Finalise' ),
				'hint'     => __( 'Optional. Fixes the running order, for example to sort prints before the night. Skip it for digital-only competitions.' ),
				'detail'   => $wf->is_finalised( $competition ) ? 'Finalised' : 'Not finalised',
				'done'     => $wf->is_finalised( $competition ),
				'optional' => true,
				'action'   => array( __( 'Finalise Entries' ), Finalise_Entries_Controller::url( $id ) ),
			),
			5 => array(
				'label'  => __( 'Vote, one category at a time' ),
				'short'  => __( 'Voting' ),
				'hint'   => __( 'In each category below: open voting, show the slideshow, close voting, then the critique.' ),
				'detail' => sprintf( '%d of %d categories done', $cat_done, $cat_all ),
				'done'   => $cat_all > 0 && $cat_done === $cat_all,
				'action' => array( __( 'Go to the categories' ), '#focus-panel' ),
			),
			6 => array(
				'label'  => __( 'Publish results' ),
				'short'  => __( 'Results' ),
				'hint'   => __( 'Once every category is done. Members see the results on the results page and their own page.' ),
				'detail' => $published ? 'Published' : 'Hidden',
				'done'   => $published,
				'action' => array( __( 'Go to Publish Results' ), '#focus-panel' ),
			),
			7 => array(
				'label'  => __( 'Close the competition' ),
				'short'  => __( 'Close' ),
				'hint'   => __( 'Happens by itself on the close date. Closing ends voting too, so it should be after competition night.' ),
				'detail' => 'Closes ' . \PhotoCompetitionManager\Support\format_site_date( $competition->close_date ),
				'done'   => false,
				'action' => array( __( 'Close Competition' ), $nonce_url( array( 'page' => 'photo-competition-manager', 'action' => 'close_competition', 'competition' => $id ), 'photo_competition_close_' . $id ) ),
			),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$forced = isset( $_GET['step'] ) ? max( 1, min( 7, absint( $_GET['step'] ) ) ) : 0;
		if ( $forced ) {
			foreach ( $steps as $n => &$s ) {
				if ( empty( $s['optional'] ) ) {
					$s['done'] = $n < $forced;
				}
			}
			unset( $s );
		}

		$current = 7;
		foreach ( $steps as $n => $s ) {
			if ( ! $s['done'] && empty( $s['optional'] ) ) {
				$current = $n;
				break;
			}
		}
		foreach ( $steps as $n => &$s ) {
			if ( $s['done'] ) {
				$s['state'] = 'done';
			} elseif ( $n === $current ) {
				$s['state'] = 'current';
			} elseif ( ! empty( $s['optional'] ) && 5 === $current && 0 === $cat_done ) {
				$s['state'] = 'available';
			} elseif ( ! empty( $s['optional'] ) && $n < $current ) {
				$s['state'] = 'skipped';
			} else {
				$s['state'] = 'todo';
			}
		}
		unset( $s );

		return array(
			'variant' => strtoupper( sanitize_key( wp_unslash( $_GET['variant'] ?? 'a' ) ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
			'steps'   => $steps,
			'current' => $current,
			'forced'  => $forced,
		);
	}

	/**
	 * The Reset link and its confirmation panel.
	 *
	 * @since 0.7.0
	 *
	 * @param string $reset_url   Reset action URL, without clear_votes.
	 * @param string $question    Escaped HTML confirmation question.
	 * @param string $clear_label Label of the checkbox that also clears votes.
	 * @return string
	 */
	private function render_reset_panel( string $reset_url, string $question, string $clear_label ): string {
		return $this->render_template(
			'admin/voting/reset-panel.php',
			array(
				'reset_url'   => $reset_url,
				'question'    => $question,
				'clear_label' => $clear_label,
			)
		);
	}

	/**
	 * Render category tabs for switching between categories.
	 *
	 * Uses WordPress nav-tab-wrapper styling. Skips rendering if only 1 category.
	 *
	 * @since 0.7.0 Marks every category taking votes.
	 *
	 * @param array              $all_categories Array of category data with competition info.
	 * @param string             $current_key    Currently active category key.
	 * @param array<int, string> $open           Slugs of the competition's categories taking votes.
	 * @return string
	 */
	private function render_category_tabs( array $all_categories, string $current_key, array $open ): string {
		if ( count( $all_categories ) < 2 ) {
			return ''; // Single category: no tabs.
		}
		return $this->render_template(
			'admin/voting/category-tabs.php',
			array(
				'all_categories' => $all_categories,
				'current_key'    => $current_key,
				'open'           => $open,
			)
		);
	}

	/**
	 * Render the workflow steps for a category inside a postbox.
	 *
	 * @since 0.7.0 A competition that skips the preview starts at Open Voting.
	 *
	 * @param array $category_data    Category data array with competition, settings, etc.
	 * @param array $settings         The competition's settings.
	 * @param int   $total_categories Total number of categories (for single-category heading).
	 * @return string
	 */
	private function render_workflow_steps( array $category_data, array $settings, int $total_categories = 1 ): string {
		$competition    = $category_data['competition'];
		$category       = $category_data['category'];
		$image_count    = $category_data['image_count'];
		$category_slug  = $category['slug'] ?? '';
		$category_label = $category['label'] ?? '';
		$current_step   = $category_data['current_step'] ?? 1;
		$comp_id        = (int) $competition->id;

		// Without a preview step, a category starts at Open Voting.
		$skips_preview = $this->workflow->skips_stage( $competition, Competition_Workflow::STAGE_PREVIEWED );
		if ( $skips_preview ) {
			$current_step = max( 2, $current_step );
		}

		// Duration defaults from the competition's settings.
		$preview_duration  = $settings['slideshow']['preview_duration'] ?? 10;
		$voting_duration   = $settings['slideshow']['voting_duration'] ?? 15;
		$critique_duration = $settings['slideshow']['critique_duration'] ?? 0;

		// Why the workflow can't start, and why Open Voting is disabled.
		// Only the Open Voting step shows the button.
		$ready_check      = $this->workflow->can_start_voting( $competition );
		$prereq_refusal   = is_wp_error( $ready_check ) ? $ready_check->get_error_message() : '';
		$open_check       = '' === $prereq_refusal && Competition_Workflow::STAGE_PREVIEWED === self::STEP_STAGES[ $current_step ]
			? $this->workflow->can_open_voting( $competition, $category_slug )
			: true;
		$open_voting_hint = is_wp_error( $open_check ) ? $open_check->get_error_message() : '';

		// Build action URLs for Open/Close voting.
		$focus_args = array(
			'page'  => 'photo-competition-manager-voting',
			'focus' => $comp_id . '_' . $category_slug,
		);

		$open_voting_url = wp_nonce_url(
			add_query_arg(
				array_merge(
					$focus_args,
					array(
						'action'      => 'open_category_voting',
						'competition' => $comp_id,
						'category'    => $category_slug,
					)
				),
				admin_url( 'admin.php' )
			),
			'photo_competition_open_voting_' . $comp_id . '_' . $category_slug
		);

		$close_voting_url = wp_nonce_url(
			add_query_arg(
				array_merge(
					$focus_args,
					array(
						'action'      => 'close_category_voting',
						'competition' => $comp_id,
						'category'    => $category_slug,
					)
				),
				admin_url( 'admin.php' )
			),
			'photo_competition_close_voting_' . $comp_id . '_' . $category_slug
		);

		$reset_url = wp_nonce_url(
			add_query_arg(
				array_merge(
					$focus_args,
					array(
						'action'      => 'reset_category',
						'competition' => $comp_id,
						'category'    => $category_slug,
					)
				),
				admin_url( 'admin.php' )
			),
			'photo_competition_reset_category_' . $comp_id . '_' . $category_slug
		);

		$voting_open_here = $this->workflow->is_accepting_votes( $competition, $category_slug );

		// Judges score on their own links, so members aren't voting in the room.
		$judged = Ballots::is_judged( $competition );

		$steps = array(
			1 => array(
				'label'       => __( 'Preview Slideshow', 'photo-competition-manager' ),
				'description' => __( 'Show images to the room before opening voting', 'photo-competition-manager' ),
				'type'        => 'slideshow',
				'duration'    => $preview_duration,
				'start_label' => __( 'Start Preview', 'photo-competition-manager' ),
				'optional'    => true,
			),
			2 => array(
				'label'       => __( 'Open Voting', 'photo-competition-manager' ),
				'description' => $judged
					? __( 'Judges score on their private links', 'photo-competition-manager' )
					: __( 'Members vote on their devices', 'photo-competition-manager' ),
				'type'        => 'voting_open',
				'optional'    => false,
			),
			3 => array(
				'label'       => __( 'Show Slideshow', 'photo-competition-manager' ),
				'description' => $judged
					? __( 'Show the images to the room while the judges score', 'photo-competition-manager' )
					: __( 'Display images on projector while members vote on their phones', 'photo-competition-manager' ),
				'type'        => 'slideshow',
				'duration'    => $voting_duration,
				'start_label' => __( 'Start Slideshow', 'photo-competition-manager' ),
				'optional'    => true,
			),
			4 => array(
				'label'       => __( 'Close Voting', 'photo-competition-manager' ),
				'description' => __( 'Lock in votes for this category', 'photo-competition-manager' ),
				'type'        => 'voting_close',
				'optional'    => false,
			),
			5 => array(
				'label'       => __( 'Critique', 'photo-competition-manager' ),
				'description' => __( 'Manual slideshow for discussion', 'photo-competition-manager' ),
				'type'        => 'slideshow',
				'duration'    => $critique_duration,
				'start_label' => __( 'Start Critique', 'photo-competition-manager' ),
				'critiques'   => true,
				'optional'    => true,
			),
		);

		// The slideshow leads the judges, and voting closes once it has been through every image.
		if ( Live_Judging::enabled( $competition ) ) {
			unset( $steps[4] );
			$steps[3] = array(
				'label'       => __( 'Judge Live', 'photo-competition-manager' ),
				'description' => __( 'The slideshow waits for every judge to score each image, then shows its total score for the time below. At 0 seconds, press Space to move on. Close voting once every image has its scores.', 'photo-competition-manager' ),
				'type'        => 'live',
				'duration'    => $voting_duration,
				'start_label' => __( 'Start Slideshow', 'photo-competition-manager' ),
				'optional'    => false,
			);
		}

		// The preview moves beside Open Voting.
		if ( $skips_preview ) {
			unset( $steps[1] );
			$steps[2]['duration']    = $preview_duration;
			$steps[2]['start_label'] = __( 'Play Preview (optional)', 'photo-competition-manager' );
		}

		return $this->render_template(
			'admin/voting/workflow-steps.php',
			array(
				'category_slug'    => $category_slug,
				'category_label'   => $category_label,
				'image_count'      => $image_count,
				'current_step'     => $current_step,
				'comp_id'          => $comp_id,
				'prereq_refusal'   => $prereq_refusal,
				'total_categories' => $total_categories,
				'open_voting_hint' => $open_voting_hint,
				'voting_open_here' => $voting_open_here,
				'open_voting_url'  => $open_voting_url,
				'close_voting_url' => $close_voting_url,
				// Reset is offered once the category has moved on, read from its stage, since a
				// category taking votes with others starts past step 1. A reset that kept its
				// votes leaves it Not started with votes, and its voted entries can't move out,
				// nor any entry move in, until they're cleared, so Reset stays on offer then too.
				'reset_panel'      => Competition_Workflow::STAGE_NOT_STARTED !== $this->workflow->stage( $competition, $category_slug )
					|| $this->votes->has_votes_in_category( $comp_id, $category_slug )
					? $this->render_reset_panel(
						$reset_url,
						/* translators: %s: Category name */
						sprintf( esc_html__( 'Reset %s back to step 1?', 'photo-competition-manager' ), '<strong>' . esc_html( $category_label ) . '</strong>' ),
						__( 'Also clear all votes for this category', 'photo-competition-manager' )
					)
					: '',
				'steps'            => $steps,
			)
		);
	}

	/**
	 * Render the one list of steps a competition taking several categories at
	 * once runs through: open voting in every category, close it in every
	 * category, then critique each one, in any order.
	 *
	 * @since 0.7.0
	 *
	 * @param object             $competition    Competition row.
	 * @param array              $all_categories The categories with entries, as render() builds them.
	 * @param array              $settings       The competition's settings.
	 * @param array<int, string> $open           Slugs of the categories taking votes.
	 * @return string
	 */
	private function render_competition_steps( object $competition, array $all_categories, array $settings, array $open ): string {
		$comp_id    = (int) $competition->id;
		$categories = array();
		$stages     = array();

		foreach ( $all_categories as $cat_data ) {
			$slug         = (string) ( $cat_data['category']['slug'] ?? '' );
			$stage        = $this->workflow->stage( $competition, $slug );
			$stages[]     = $stage;
			$categories[] = array(
				'slug'         => $slug,
				'label'        => (string) ( $cat_data['category']['label'] ?? '' ),
				'image_count'  => (int) $cat_data['image_count'],
				'taking_votes' => in_array( $slug, $open, true ),
				'critiqued'    => Competition_Workflow::STAGE_DONE === $stage,
			);
		}

		// The step is the furthest every category has reached: any still to
		// open keeps it at Open voting, and any still taking votes at Close voting.
		$current_step = 3;
		if ( array_intersect( $stages, array( Competition_Workflow::STAGE_NOT_STARTED, Competition_Workflow::STAGE_PREVIEWED ) ) ) {
			$current_step = 1;
		} elseif ( ! empty( $open ) ) {
			$current_step = 2;
		}

		$ready_check    = $this->workflow->can_start_voting( $competition );
		$prereq_refusal = is_wp_error( $ready_check ) ? $ready_check->get_error_message() : '';
		$open_check     = '' === $prereq_refusal && 1 === $current_step ? $this->workflow->can_open_all_voting( $competition ) : true;

		$with_entries = array_column( $categories, 'slug' );
		$left_out     = array();
		foreach ( Competition_Settings::get_categories( $settings ) as $cat ) {
			if ( ! in_array( (string) ( $cat['slug'] ?? '' ), $with_entries, true ) ) {
				$left_out[] = (string) ( $cat['label'] ?? '' );
			}
		}

		$action_url = function ( string $action ) use ( $comp_id ): string {
			return wp_nonce_url(
				add_query_arg(
					array(
						'page'        => 'photo-competition-manager-voting',
						'action'      => $action,
						'competition' => $comp_id,
					),
					admin_url( 'admin.php' )
				),
				'photo_competition_' . $action . '_' . $comp_id
			);
		};

		return $this->render_template(
			'admin/voting/competition-steps.php',
			array(
				'comp_id'           => $comp_id,
				'judged'            => Ballots::is_judged( $competition ),
				'current_step'      => $current_step,
				'prereq_refusal'    => $prereq_refusal,
				'open_refusal'      => is_wp_error( $open_check ) ? $open_check->get_error_message() : '',
				'open_all_url'      => $action_url( 'open_all_voting' ),
				'close_all_url'     => $action_url( 'close_all_voting' ),
				'reset_panel'       => ! empty( array_diff( $stages, array( Competition_Workflow::STAGE_NOT_STARTED ) ) )
					|| $this->votes->has_votes( $comp_id )
					? $this->render_reset_panel(
						$action_url( 'reset_all_voting' ),
						esc_html__( 'Reset every category back to step 1?', 'photo-competition-manager' ),
						__( 'Also clear all votes', 'photo-competition-manager' )
					)
					: '',
				'categories'        => $categories,
				'left_out'          => $left_out,
				'critique_duration' => $settings['slideshow']['critique_duration'] ?? 0,
			)
		);
	}

	/**
	 * Render collapsible quick actions bar.
	 *
	 * @param string $voting_page_url      The voting page URL for QR code.
	 * @param string $results_url          The results page URL.
	 * @param string $top3_url             The top 3 page URL.
	 * @param array  $competition_settings Active competition settings.
	 * @return string
	 */
	private function render_quick_actions( string $voting_page_url, string $results_url, string $top3_url, array $competition_settings ): string {
		// The voting password, when members need it and it's stored as plaintext (not a legacy hash).
		// Members vote with it, or give it with their emailed links to show they're in the room.
		// Judges never need it, so a password left from before the competition switched to them isn't shown.
		$voting_password = '';
		$raw_password    = $competition_settings['voting']['password'] ?? '';
		$members_need_it = 'judges' !== ( $competition_settings['voting']['auth_mode'] ?? 'password' );
		if ( $members_need_it && '' !== $raw_password && ! Competition_Settings::is_legacy_password_hash( $raw_password ) ) {
			$voting_password = $raw_password;
		}
		return $this->render_template(
			'admin/voting/quick-actions.php',
			array(
				'voting_page_url' => $voting_page_url,
				'results_url'     => $results_url,
				'top3_url'        => $top3_url,
				'voting_password' => $voting_password,
			)
		);
	}

	/**
	 * Render competition complete panel when all categories have been voted.
	 *
	 * Uses WP postbox styling with two duration text inputs replacing the 7-button presets.
	 *
	 * @param object $competition       Competition object.
	 * @param array  $all_categories    All category data.
	 * @param array  $settings          The competition's settings.
	 * @param string $results_url       The results page URL.
	 * @param string $top3_url          The top 3 page URL.
	 * @return string
	 */
	private function render_competition_complete( object $competition, array $all_categories, array $settings, string $results_url, string $top3_url ): string {
		$results_visible = $this->workflow->results_published( $competition );

		// Duration defaults for replay.
		$slideshow_replay_duration = $settings['slideshow']['voting_duration'] ?? 15;
		$critique_replay_duration  = $settings['slideshow']['critique_duration'] ?? 0;

		$show_results_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'        => 'photo-competition-manager-voting',
					'action'      => 'show_results',
					'competition' => (int) $competition->id,
				),
				admin_url( 'admin.php' )
			),
			'photo_competition_show_results_' . (int) $competition->id
		);

		return $this->render_template(
			'admin/voting/competition-complete.php',
			array(
				'competition'               => $competition,
				'all_categories'            => $all_categories,
				'results_visible'           => $results_visible,
				'results_url'               => $results_url,
				'top3_url'                  => $top3_url,
				'slideshow_replay_duration' => $slideshow_replay_duration,
				'critique_replay_duration'  => $critique_replay_duration,
				'show_results_url'          => $show_results_url,
			)
		);
	}

	/**
	 * The warning that some entrants with entries on the ballot haven't paid
	 * the entry fee, or '' when they all have or there's no fee.
	 *
	 * @since 0.6.0
	 *
	 * @param object             $competition Competition row.
	 * @param array<int, object> $images      The competition's entered images.
	 * @return string
	 */
	private function render_unpaid_notice( object $competition, array $images ): string {
		$unpaid = array_intersect(
			( new Competition_Entry( $this->competitions, $this->members ) )->unpaid_member_ids( $competition ),
			array_map( 'intval', wp_list_pluck( $images, 'member_id' ) )
		);

		if ( array() === $unpaid ) {
			return '';
		}

		$names = wp_list_pluck( $this->members->find_many( $unpaid ), 'name' );
		natcasesort( $names );

		return $this->render_template(
			'admin/voting/notice-unpaid-entrants.php',
			array(
				'names'        => array_values( $names ),
				'entrants_url' => add_query_arg( 'tab', 'entrants', $this->edit_url( (int) $competition->id ) ),
			)
		);
	}

	/**
	 * Check for entrants without a grade from the club's list.
	 *
	 * @param array<int, object> $images The competition's images.
	 * @return array Member info keyed by member ID: name, email, grade (as
	 *               stored, '' for none) and image_count.
	 */
	private function check_ungraded_entrants( array $images ): array {
		$members_without_grades = array();

		if ( empty( $images ) ) {
			return $members_without_grades;
		}

		// Get unique member IDs from images.
		$member_ids = array_unique( array_map( fn( $img ) => (int) $img->member_id, $images ) );

		foreach ( $this->members->find_many( $member_ids ) as $member_id => $member ) {
			if ( ! Competition_Settings::is_club_grade( (string) $member->grade ) ) {
				// Count images for this member.
				$image_count = count( array_filter( $images, fn( $img ) => (int) $img->member_id === $member_id ) );

				$members_without_grades[ $member_id ] = array(
					'name'        => $member->name,
					'email'       => $member->email,
					'grade'       => (string) $member->grade,
					'image_count' => $image_count,
				);
			}
		}

		return $members_without_grades;
	}

	/**
	 * AJAX handler for advancing the voting workflow step.
	 *
	 * @return void
	 */
	public function handle_advance_step(): void {
		check_ajax_referer( 'photo_comp_voting_step', '_wpnonce' );

		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'photo-competition-manager' ) ), 403 );
		}

		$competition_id = isset( $_POST['competition_id'] ) ? absint( wp_unslash( $_POST['competition_id'] ) ) : 0;
		$category_slug  = isset( $_POST['category_slug'] ) ? sanitize_text_field( wp_unslash( $_POST['category_slug'] ) ) : '';
		$step           = isset( $_POST['step'] ) ? absint( wp_unslash( $_POST['step'] ) ) : 0;

		if ( ! $competition_id || '' === $category_slug || $step < 1 || $step > 6 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid parameters.', 'photo-competition-manager' ) ) );
		}

		$competition = $this->find_actionable_competition( $competition_id );
		if ( is_wp_error( $competition ) ) {
			wp_send_json_error( array( 'message' => $competition->get_error_message() ) );
		}

		$result = $this->workflow->advance( $competition_id, $category_slug, self::STEP_STAGES[ $step ] );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'step' => $step ) );
	}
}
