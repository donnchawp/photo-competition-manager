<?php
/**
 * Handle voting shortcode with token-based authentication.
 *
 * @package PhotoCompetitionManager\Frontend
 */

namespace PhotoCompetitionManager\Frontend;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\API\Draft_Ballot_API;
use PhotoCompetitionManager\API\Live_Judging_API;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Repository\Voting_Token_Repository;
use PhotoCompetitionManager\Service\Competition_Labels;
use PhotoCompetitionManager\Service\Ballots;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Email_Service;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Service\Judge_Voter;
use PhotoCompetitionManager\Service\Link_Voter;
use PhotoCompetitionManager\Service\Live_Judging;
use PhotoCompetitionManager\Service\Named_Voter;
use PhotoCompetitionManager\Service\Voter;
use PhotoCompetitionManager\Service\Voting_Link_Service;
use PhotoCompetitionManager\Service\Written_Critiques;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Support\Link_Request_Form;

/**
 * Shortcode renderer for competition voting (token- and password-based).
 *
 * Renders the voting page. Ballots are cast by handle_ballot() on
 * template_redirect, through the Ballots module.
 *
 * @since 0.1.0
 */
class Voting_Shortcode {

	/**
	 * The form asking for a voting link.
	 *
	 * @var Link_Request_Form|null
	 */
	private $link_form;

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions_repo;

	/**
	 * Images repository.
	 *
	 * @var Images_Repository
	 */
	private $images_repo;

	/**
	 * Votes repository.
	 *
	 * @var Votes_Repository
	 */
	private $votes_repo;

	/**
	 * Members repository.
	 *
	 * @var Members_Repository
	 */
	private $members_repo;

	/**
	 * Voting token repository.
	 *
	 * @var Voting_Token_Repository
	 */
	private $token_repo;

	/**
	 * Email service.
	 *
	 * @var Email_Service
	 */
	private $email_service;

	/**
	 * Entries module.
	 *
	 * @var Entries
	 */
	private $entries;

	/**
	 * Competition workflow.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Ballots module.
	 *
	 * @var Ballots
	 */
	private $ballots;

	/**
	 * Sends voting links.
	 *
	 * @var Voting_Link_Service
	 */
	private $voting_links;

	/**
	 * A ballot refused earlier in this request, for the page to show with the
	 * voter's form as they filled it in.
	 *
	 * @var array{error:\WP_Error,name:string,password:string,category:string,scores:array}|null
	 */
	private $refused = null;

	/**
	 * Constructor.
	 *
	 * @param Competitions_Repository|null $competitions_repo Competitions repository.
	 * @param Images_Repository|null       $images_repo       Images repository.
	 * @param Votes_Repository|null        $votes_repo        Votes repository.
	 * @param Members_Repository|null      $members_repo      Members repository.
	 * @param Voting_Token_Repository|null $token_repo        Token repository.
	 * @param Email_Service|null           $email_service     Email service.
	 * @param Entries|null                 $entries           Entries module.
	 * @param Ballots|null                 $ballots           Ballots module.
	 * @param Competition_Workflow|null    $workflow          Competition workflow.
	 */
	public function __construct(
		?Competitions_Repository $competitions_repo = null,
		?Images_Repository $images_repo = null,
		?Votes_Repository $votes_repo = null,
		?Members_Repository $members_repo = null,
		?Voting_Token_Repository $token_repo = null,
		?Email_Service $email_service = null,
		?Entries $entries = null,
		?Ballots $ballots = null,
		?Competition_Workflow $workflow = null
	) {
		$this->competitions_repo = $competitions_repo ? $competitions_repo : new Competitions_Repository();
		$this->workflow          = $workflow ? $workflow : new Competition_Workflow( $this->competitions_repo );
		$this->images_repo       = $images_repo ? $images_repo : new Images_Repository();
		$this->votes_repo        = $votes_repo ? $votes_repo : new Votes_Repository();
		$this->members_repo      = $members_repo ? $members_repo : new Members_Repository();
		$this->token_repo        = $token_repo ? $token_repo : new Voting_Token_Repository();
		$this->email_service     = $email_service ? $email_service : new Email_Service();
		$this->entries           = $entries ? $entries : new Entries( $this->competitions_repo, $this->images_repo, $this->members_repo );
		$this->ballots           = $ballots ? $ballots : new Ballots( $this->workflow, $this->votes_repo, $this->token_repo, $this->members_repo, $this->images_repo );
		$this->voting_links      = new Voting_Link_Service( $this->competitions_repo, $this->members_repo, $this->token_repo, $this->email_service );
	}

	/**
	 * Register shortcode.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( 'competition_voting', array( $this, 'render' ) );
		add_action( 'template_redirect', array( $this, 'handle_ballot' ) );
		add_filter( 'wp_headers', array( $this, 'keep_judge_page_out_of_caches' ) );
	}

	/**
	 * Stop browsers storing a page opened with a judge's link. Going back to a
	 * stored copy would show the draft as it was when the page first loaded,
	 * without the scores saved since.
	 *
	 * @since 0.8.0
	 *
	 * @param array<string,string|false> $headers Headers WordPress is about to send.
	 * @return array<string,string|false>
	 */
	public function keep_judge_page_out_of_caches( $headers ) {
		if ( '' === $this->judge_token_from_url() ) {
			return $headers;
		}

		$headers = array_merge( $headers, wp_get_nocache_headers() );
		// Before WordPress 6.8 no-store is left out for visitors who aren't logged in.
		$headers['Cache-Control'] = 'no-cache, must-revalidate, max-age=0, no-store, private';

		return $headers;
	}

	/**
	 * Cast a posted ballot, before the page renders. A cast ballot, or one
	 * already cast, redirects to the page with ?ballot=cast or
	 * ?ballot=already_cast; a refused one is kept for render() to show.
	 *
	 * @return void
	 */
	public function handle_ballot(): void {
		if ( ! isset( $_POST['photo_competition_vote'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below, once the competition says which form this is.
			return;
		}

		$competition = $this->competitions_repo->find_current_active();
		if ( ! $competition ) {
			return;
		}

		$voting   = Competition_Settings::get_voting_config( Competition_Settings::parse( $competition->settings ) );
		$name     = '';
		$password = '';

		$judge_token = '';

		if ( Ballots::is_judged( $competition ) ) {
			check_admin_referer( 'photo_competition_vote_as_judge', 'photo_competition_vote_nonce' );
			$judge_token = $this->judge_token_from_url();
			$voter       = $this->ballots->judge_voter( $competition, $judge_token );
			$category    = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
		} elseif ( 'token' === ( $voting['auth_mode'] ?? 'password' ) ) {
			check_admin_referer( 'photo_competition_vote_with_token', 'photo_competition_vote_nonce' );
			$token    = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
			$password = isset( $_POST['voting_password'] ) ? sanitize_text_field( wp_unslash( $_POST['voting_password'] ) ) : Link_Voter::remembered_password( (int) $competition->id );
			$voter    = $this->ballots->link_voter( $competition, $token, $password );
			$category = is_wp_error( $voter ) ? '' : $voter->category();

			// The password checked out, so it isn't asked again, even if the ballot itself is refused.
			if ( ! is_wp_error( $voter ) && '' !== $password ) {
				Link_Voter::remember_password( (int) $competition->id, $password );
			}
		} else {
			check_admin_referer( 'photo_competition_vote', 'photo_competition_vote_nonce' );
			$name     = isset( $_POST['voter_name'] ) ? sanitize_text_field( wp_unslash( $_POST['voter_name'] ) ) : '';
			$password = isset( $_POST['voting_password'] ) ? sanitize_text_field( wp_unslash( $_POST['voting_password'] ) ) : '';
			$category = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
			$voter    = $this->ballots->named_voter( $competition, $name, $password );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Ballots::cast() accepts only whole-number scores in the matrix.
		$scores = isset( $_POST['votes'] ) && is_array( $_POST['votes'] ) ? wp_unslash( $_POST['votes'] ) : array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Plain text, cleaned by Ballots::cast() and escaped wherever it's shown.
		$critiques = isset( $_POST['critiques'] ) && is_array( $_POST['critiques'] ) ? array_filter( wp_unslash( $_POST['critiques'] ), 'is_string' ) : array();
		$result    = is_wp_error( $voter ) ? $voter : $this->ballots->cast( $competition, $category, $voter, $scores, $this->posted_seen( 'draft_seen' ), $critiques, $this->posted_seen( 'critiques_seen' ) );

		if ( true === $result || 'already_cast' === $result->get_error_code() ) {
			if ( $voter instanceof Named_Voter ) {
				$voter->remember( $password );
			}

			$redirect = add_query_arg( 'ballot', true === $result ? 'cast' : 'already_cast', get_permalink() );
			if ( Ballots::takes_several_categories( $competition ) && ! ( $voter instanceof Link_Voter ) ) {
				$redirect = add_query_arg( 'voted_category', rawurlencode( $category ), $redirect );
			}
			wp_safe_redirect( $this->judge_page_url( $judge_token, $redirect ) );
			exit;
		}

		$this->refused = array(
			'error'     => $result,
			'name'      => $name,
			'password'  => $password,
			'category'  => $category,
			'scores'    => array_filter( $result->get_error_data()['scores'] ?? $scores, 'is_scalar' ),
			'critiques' => $result->get_error_data()['critiques'] ?? $critiques,
		);
	}

	/**
	 * The draft scores or critiques a judge's page posts as the ones it knows may be saved.
	 *
	 * @param string $field draft_seen or critiques_seen.
	 * @return array<int, string[]>|null Image ID => scores or critiques, '' for none. Null when the form has no such field.
	 */
	private function posted_seen( string $field ): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- handle_ballot() checks the nonce. Only compared with what's saved.
		$seen = isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ? json_decode( wp_unslash( $_POST[ $field ] ), true ) : null;

		return is_array( $seen ) ? array_filter( $seen, 'is_array' ) : null;
	}

	/**
	 * The judge token from the URL, as the link carries it.
	 *
	 * @return string
	 */
	private function judge_token_from_url(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads the link's token; Ballots checks it against the judge's assignment.
		return isset( $_GET['judge'] ) ? sanitize_text_field( wp_unslash( $_GET['judge'] ) ) : '';
	}

	/**
	 * A voting page URL carrying a judge's token, so the judge stays signed in.
	 *
	 * @param string      $token    The judge's token; '' leaves the URL as it is.
	 * @param string|null $page_url The URL to add it to; the voting page by default.
	 * @return string
	 */
	private function judge_page_url( string $token, ?string $page_url = null ): string {
		$page_url = $page_url ?? (string) get_permalink();

		return '' === $token ? $page_url : add_query_arg( 'judge', rawurlencode( $token ), $page_url );
	}

	/**
	 * Enqueue voting assets (CSS and JS).
	 *
	 * @return void
	 */
	private function enqueue_voting_assets(): void {
		// Enqueue main voting styles.
		$style = PHOTO_COMPETITION_MANAGER_DIR . '/assets/build/style-index.css';
		if ( file_exists( $style ) ) {
			// Not the version in index.asset.php: that only changes with the script, so browsers would keep old styles after an update.
			wp_enqueue_style(
				'photo-competition-manager-voting',
				PHOTO_COMPETITION_MANAGER_URL . 'assets/build/style-index.css',
				array(),
				md5_file( $style )
			);
		}

		$this->enqueue_script( 'voting-validation' );

		// Enqueue redirect button handler.
		wp_register_script( 'photo-comp-voting-redirect', '', array(), PHOTO_COMPETITION_MANAGER_VERSION, true );
		wp_enqueue_script( 'photo-comp-voting-redirect' );

		$inline_script = "
		document.addEventListener('DOMContentLoaded', function() {
			var redirectButtons = document.querySelectorAll('.photo-comp-redirect-btn');
			redirectButtons.forEach(function(button) {
				button.addEventListener('click', function() {
					var url = this.getAttribute('data-redirect-url');
					if (url) {
						window.location.href = url;
					}
				});
			});
		});
		";

		wp_add_inline_script( 'photo-comp-voting-redirect', $inline_script );
	}

	/**
	 * Enqueue one of the voting page's built scripts.
	 *
	 * @since 0.7.0
	 *
	 * @param string $script The script's file name, without its extension.
	 * @return void
	 */
	private function enqueue_script( string $script ): void {
		$handle       = 'photo-competition-manager-' . $script;
		$script_asset = PHOTO_COMPETITION_MANAGER_DIR . '/assets/build/' . $script . '.asset.php';
		if ( file_exists( $script_asset ) ) {
			$asset_data = require $script_asset;
			wp_enqueue_script(
				$handle,
				PHOTO_COMPETITION_MANAGER_URL . 'assets/build/' . $script . '.js',
				$asset_data['dependencies'] ?? array(),
				$asset_data['version'] ?? PHOTO_COMPETITION_MANAGER_VERSION,
				true
			);
		}

		// The script's messages come from the plugin's language pack, like the rest of the page.
		wp_set_script_translations( $handle, 'photo-competition-manager' );
	}

	/**
	 * Render voting shortcode.
	 *
	 * @return string
	 */
	public function render(): string {

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- DONOTCACHEPAGE is a WP Super Cache constant.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

		// Enqueue voting validation assets.
		$this->enqueue_voting_assets();

		// Find the most recent active competition.
		$competition = $this->competitions_repo->find_current_active();

		if ( ! $competition ) {
			return '<p class="error">' . esc_html__( 'No active competition found.', 'photo-competition-manager' ) . '</p>';
		}

		$settings      = Competition_Settings::parse( $competition->settings );
		$voting_config = Competition_Settings::get_voting_config( $settings );
		$auth_mode     = $voting_config['auth_mode'] ?? 'password';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which thank-you message to show.
		$outcome = isset( $_GET['ballot'] ) ? sanitize_key( wp_unslash( $_GET['ballot'] ) ) : '';
		if ( $this->refused || ! in_array( $outcome, array( 'cast', 'already_cast' ), true ) ) {
			$outcome = '';
		} elseif ( 'token' === $auth_mode || ! Ballots::takes_several_categories( $competition ) ) {
			return $this->render_outcome( $competition, $outcome, $auth_mode );
		}

		if ( $this->is_gallery( $competition ) ) {
			$this->enqueue_script( 'voting-gallery' );
		}

		// Branch based on authentication mode.
		if ( Ballots::is_judged( $competition ) ) {
			return $this->render_judged_voting( $competition, $settings, $outcome );
		} elseif ( 'token' === $auth_mode ) {
			return $this->render_token_based_voting( $competition, $settings );
		} else {
			return $this->render_password_based_voting( $competition, $settings, $outcome );
		}
	}

	/**
	 * The page after a ballot was cast, or turned out to be cast already.
	 *
	 * @param object $competition Competition object.
	 * @param string $outcome     cast or already_cast.
	 * @param string $auth_mode   token, password or judges.
	 * @return string
	 */
	private function render_outcome( object $competition, string $outcome, string $auth_mode ): string {
		$page_url = $this->judge_page_url( 'judges' === $auth_mode ? $this->judge_token_from_url() : '' );

		if ( 'already_cast' === $outcome ) {
			$message = $this->already_voted_notice( 'judges' === $auth_mode ? Judge_Voter::already_cast_message() : Link_Voter::already_cast_message() );
		} elseif ( 'judges' === $auth_mode ) {
			$message = '<p class="success">' . esc_html__( 'Thank you, your scores have been recorded.', 'photo-competition-manager' ) . '</p>';
		} elseif ( 'token' === $auth_mode ) {
			$message = '<p class="success">' . esc_html__( 'Thank you for voting! Your votes have been recorded.', 'photo-competition-manager' ) . '</p>';
		} else {
			$message = '<p class="success">' . esc_html__( 'Thank you for voting! Your votes have been recorded.', 'photo-competition-manager' ) . '</p>';
		}

		return '<div class="photo-comp-voting">'
			. '<h2>' . esc_html( ( new Competition_Labels() )->title_for_everyone( $competition ) ) . ' - ' . ( 'judges' === $auth_mode ? esc_html__( 'Judging', 'photo-competition-manager' ) : esc_html__( 'Voting', 'photo-competition-manager' ) ) . '</h2>'
			. wp_kses_post( $message )
			. '<p><button type="button" class="button photo-comp-redirect-btn" data-redirect-url="' . esc_url( $page_url ) . '">' . esc_html__( 'Check If Voting Is Open', 'photo-competition-manager' ) . '</button></p>'
			. '</div>';
	}

	/**
	 * Whether a category has anything to vote on. An admin can remove a
	 * category's last entry while it's open, and that leaves no ballot to cast.
	 *
	 * @param object $competition Competition object.
	 * @param string $category    Category slug.
	 * @return bool
	 */
	private function has_entries( object $competition, string $category ): bool {
		return array() !== $this->workflow->judged_entries( $competition, $category );
	}

	/**
	 * Name the completed category only when this voter has submitted it.
	 *
	 * @param object $competition Competition object.
	 * @param array  $settings    Competition settings.
	 * @param Voter  $voter       Current voter.
	 * @param string $outcome     cast or already_cast.
	 * @param string $next        Next category for a judge to score.
	 * @return string
	 */
	private function progress_notice( object $competition, array $settings, Voter $voter, string $outcome, string $next = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only, checked against the voter's ballots.
		$slug   = isset( $_GET['voted_category'] ) ? sanitize_text_field( wp_unslash( $_GET['voted_category'] ) ) : '';
		$labels = Competition_Settings::category_labels( $settings );
		if ( ! isset( $labels[ $slug ] ) || ! $this->ballots->has_cast( $competition, $slug, $voter ) ) {
			return '';
		}

		if ( $voter instanceof Judge_Voter ) {
			/* translators: %s: category just scored. */
			$text = 'cast' === $outcome ? __( 'Thank you, your scores for %s have been recorded.', 'photo-competition-manager' ) : __( 'Your scores for %s have already been recorded.', 'photo-competition-manager' );
			/* translators: %s: next category to score. */
			$message = sprintf( $text, $labels[ $slug ] ) . ' ' . sprintf( __( 'Now score %s.', 'photo-competition-manager' ), $labels[ $next ] ?? $next );
		} else {
			/* translators: %s: category just voted in. */
			$text    = 'cast' === $outcome ? __( 'Thank you, your votes for %s have been recorded.', 'photo-competition-manager' ) : __( 'Your votes for %s have already been recorded.', 'photo-competition-manager' );
			$message = sprintf( $text, $labels[ $slug ] );
		}

		return '<p class="success">' . esc_html( $message ) . '</p>';
	}

	/**
	 * Why the ballot posted in this request was refused, as a notice.
	 *
	 * @return string
	 */
	private function refused_notice(): string {
		return $this->refused ? '<p class="error">' . esc_html( $this->refused['error']->get_error_message() ) . '</p>' : '';
	}

	/**
	 * Render the page a judge scores on: their open category's images, or why
	 * there is nothing to score. Members' forms never show here.
	 *
	 * @since 0.4.0
	 *
	 * @param object $competition Competition object.
	 * @param array  $settings    Competition settings.
	 * @param string $outcome     cast or already_cast after a redirect, otherwise empty.
	 * @return string
	 */
	private function render_judged_voting( object $competition, array $settings, string $outcome ): string {
		$heading = '<h2>' . esc_html( ( new Competition_Labels() )->title_for_everyone( $competition ) ) . ' - ' . esc_html__( 'Judging', 'photo-competition-manager' ) . '</h2>';
		$token   = $this->judge_token_from_url();
		$voter   = $this->ballots->judge_voter( $competition, $token );

		if ( is_wp_error( $voter ) ) {
			return '<div class="photo-comp-voting">' . $heading . '<p class="notice">' . esc_html__( 'Judges are scoring this competition.', 'photo-competition-manager' ) . '</p></div>';
		}

		if ( Live_Judging::enabled( $competition ) ) {
			return '<div class="photo-comp-voting">' . $heading . $this->render_live_judging( $voter, $token, $settings ) . '</div>';
		}

		$check = '<p><button type="button" class="button photo-comp-redirect-btn" data-redirect-url="' . esc_url( $this->judge_page_url( $token ) ) . '">' . esc_html__( 'Check again', 'photo-competition-manager' ) . '</button></p>';

		// A refused ballot's category stays on screen with the scores as they were entered.
		$open_categories = $this->workflow->categories_accepting_votes( $competition );
		$unscored        = array_values( array_filter( $open_categories, fn( string $open ) => ! $this->ballots->has_cast( $competition, $open, $voter ) ) );
		if ( '' !== $outcome ) {
			$unscored = array_values( array_filter( $unscored, fn( string $open ) => $this->has_entries( $competition, $open ) ) );
		}
		$category = $this->refused['category'] ?? '';
		if ( '' === $category ) {
			$category = $unscored[0] ?? '';
		}

		$progress = '';
		if ( '' !== $outcome ) {
			$progress = $this->progress_notice( $competition, $settings, $voter, $outcome, $category );
			if ( '' === $category || '' === $progress ) {
				return $this->render_outcome( $competition, $outcome, 'judges' );
			}
		}

		if ( '' === $category ) {
			$notice = $open_categories ? $this->already_voted_notice( $voter::already_cast_message() ) : '<p class="notice">' . esc_html__( 'Scoring isn\'t open yet.', 'photo-competition-manager' ) . '</p>';
			return '<div class="photo-comp-voting">' . $heading . wp_kses_post( $notice ) . $check . '</div>';
		}

		$draft     = $this->ballots->draft( $competition, $category, $voter );
		$critiques = Written_Critiques::enabled( $competition );

		$view = array(
			'heading'              => __( 'Judging', 'photo-competition-manager' ),
			/* translators: %s: judge name */
			'identity'             => sprintf( __( 'Judge: %s', 'photo-competition-manager' ), $voter->name() ),
			'progress'             => $progress,
			'instructions_heading' => __( 'How to score', 'photo-competition-manager' ),
			'instructions_rule'    => __( 'You must score every image to submit your scores.', 'photo-competition-manager' ),
			'anonymity_notice'     => false,
			'nonce_action'         => 'photo_competition_vote_as_judge',
			'submit_label'         => __( 'Submit Scores', 'photo-competition-manager' ),
			'category'             => $category,
			'post_category'        => true,
			// A refused ballot stays on screen; Ballots::cast() holds the door.
			'check_open'           => false,
			'submit_note'          => $critiques
				? __( 'Once you submit your scores and critiques, you can\'t change them.', 'photo-competition-manager' )
				: __( 'Once you submit your scores, you can\'t change them.', 'photo-competition-manager' ),
			'draft'                => $draft,
		);
		if ( $critiques ) {
			$view['draft_critiques'] = $this->ballots->draft_critiques( $competition, $category, $voter );
			$view['critiques']       = $this->refused['critiques'] ?? $view['draft_critiques'];
		}

		ob_start();
		$this->render_voting_interface( $competition, $this->refused_notice() . $this->judge_next_notice( $settings, $unscored, $category ), $voter, $settings, $this->refused['scores'] ?? $draft, $token, $view );
		$output = ob_get_clean();
		return $output ? $output : '';
	}

	/**
	 * A judge's page when judging live: empty until live-judging.js fills it
	 * with the image the slideshow has on screen. It stays open all evening,
	 * so it's the same whatever category is open, or none.
	 *
	 * @since 0.8.0
	 *
	 * @param Judge_Voter $judge    The judge.
	 * @param string      $token    The token from their link.
	 * @param array       $settings Competition settings.
	 * @return string
	 */
	private function render_live_judging( Judge_Voter $judge, string $token, array $settings ): string {
		$this->enqueue_script( 'live-judging' );

		ob_start();
		?>
		<div class="photo-comp-live-judging"
			data-judge="<?php echo esc_attr( $token ); ?>"
			data-judge-url="<?php echo esc_url( Live_Judging_API::url( 'judge' ) ); ?>"
			data-draft-url="<?php echo esc_url( Draft_Ballot_API::url() ); ?>">
			<p class="member-info">
				<?php
				/* translators: %d: the judge's number in the competition */
				echo esc_html( sprintf( __( 'You\'re Judge %d', 'photo-competition-manager' ), $judge->number() ) );
				?>
			</p>
			<noscript><p class="notice"><?php esc_html_e( 'Turn on JavaScript in your browser to score here.', 'photo-competition-manager' ); ?></p></noscript>
			<p class="live-judging-waiting"><?php esc_html_e( 'Waiting for the slideshow', 'photo-competition-manager' ); ?></p>
			<div class="live-judging-image" hidden>
				<p class="live-judging-number"></p>
				<img alt="" />
				<?php $this->render_vote_selector_control( 'live_score', 'live_score', Competition_Settings::get_voting_config( $settings )['score_matrix'], Competition_Settings::get_voting_ui_type( $settings ), '' ); ?>
			</div>
			<p class="live-judging-status" role="status"></p>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Tell a judge which other open categories wait for their scores, so
	 * one shown at a time doesn't read as the only one open.
	 *
	 * @since 0.7.0
	 *
	 * @param array    $settings Competition settings.
	 * @param string[] $unscored Slugs of the categories taking votes that the judge hasn't scored.
	 * @param string   $category Slug of the category shown.
	 * @return string The notice, or '' when nothing else waits.
	 */
	private function judge_next_notice( array $settings, array $unscored, string $category ): string {
		$labels = Competition_Settings::category_labels( $settings );
		$next   = array();
		foreach ( array_diff( $unscored, array( $category ) ) as $open ) {
			$next[] = $labels[ $open ] ?? $open;
		}

		if ( ! $next ) {
			return '';
		}

		/* translators: 1: Category shown, 2: List of categories still to score */
		return '<p class="notice">' . esc_html( sprintf( __( 'After %1$s, you\'ll score %2$s on this same link.', 'photo-competition-manager' ), $labels[ $category ] ?? $category, wp_sprintf( '%l', $next ) ) ) . '</p>';
	}

	/**
	 * Links to the other categories a member can vote in, so nobody has to
	 * vote in the one shown to reach them.
	 *
	 * @since 0.7.0
	 *
	 * @param array<string, string> $others Labels of the other categories, keyed by slug.
	 * @return string The notice, or '' when there are none.
	 */
	private function other_categories_notice( array $others ): string {
		if ( ! $others ) {
			return '';
		}

		$links = array();
		foreach ( $others as $slug => $label ) {
			$links[] = '<a href="' . esc_url( add_query_arg( 'voting_category', rawurlencode( (string) $slug ), get_permalink() ) ) . '">' . esc_html( $label ) . '</a>';
		}

		/* translators: %s: list of links to the other categories */
		return '<p class="notice">' . sprintf( esc_html__( 'Also open for voting: %s', 'photo-competition-manager' ), wp_sprintf( '%l', $links ) ) . '</p>';
	}

	/**
	 * Render token-based voting flow.
	 *
	 * @param object $competition Competition object.
	 * @param array  $settings    Competition settings.
	 * @return string
	 */
	private function render_token_based_voting( object $competition, array $settings ): string {
		// Check for voting token in URL.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a read-only token from the URL for magic-link auth; sanitized and hashed by Ballots.
		$token_string = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		$voter        = $this->ballots->link_voter( $competition, $token_string );
		$voter        = is_wp_error( $voter ) ? null : $voter;

		// A closed category says so on the page itself.
		$message = $this->refused && 'voting_closed' !== $this->refused['error']->get_error_code() ? $this->refused_notice() : '';

		// Handle token request form submission.
		$requested = $this->link_form()->handle(
			function ( string $email ) use ( $competition ): string {
				return $this->handle_token_request( $competition, $email );
			}
		);
		$message   = $requested ?? $message;

		$view = array(
			'heading'              => __( 'Voting', 'photo-competition-manager' ),
			/* translators: %s: member name */
			'identity'             => $voter ? sprintf( __( 'Authenticated as: %s', 'photo-competition-manager' ), $voter->member()->name ) : '',
			'instructions_heading' => __( 'How to Vote', 'photo-competition-manager' ),
			'instructions_rule'    => __( 'You must vote for all images to submit your votes.', 'photo-competition-manager' ),
			'anonymity_notice'     => true,
			'nonce_action'         => 'photo_competition_vote_with_token',
			'submit_label'         => __( 'Vote', 'photo-competition-manager' ),
			'category'             => $voter ? $voter->category() : '',
			'post_category'        => false,
			'check_open'           => true,
			// Asked until this device has given the competition's voting password, if it has one.
			'ask_password'         => $voter && null !== Ballots::link_voting_password_error( $competition, Link_Voter::remembered_password( (int) $competition->id ) ),
		);

		ob_start();
		$this->render_voting_interface( $competition, $message, $voter, $settings, $this->refused['scores'] ?? array(), $token_string, $view );
		$output = ob_get_clean();
		return $output ? $output : '';
	}

	/**
	 * Render password-based voting flow.
	 *
	 * @param object $competition Competition object.
	 * @param array  $settings    Competition settings.
	 * @param string $outcome     cast or already_cast after a redirect, otherwise empty.
	 * @return string
	 */
	private function render_password_based_voting( object $competition, array $settings, string $outcome ): string {
		$form  = $this->refused ?? Named_Voter::remembered() + array(
			'category' => '',
			'scores'   => array(),
		);
		$voter = $this->ballots->named_voter( $competition, $form['name'], $form['password'] );
		$voter = is_wp_error( $voter ) ? null : $voter;

		$open    = $this->workflow->categories_accepting_votes( $competition );
		$open    = array_filter( $open, fn( string $slug ) => $this->has_entries( $competition, $slug ) );
		$labels  = array_intersect_key( Competition_Settings::category_labels( $settings ), array_flip( $open ) );
		$unvoted = array_filter( $labels, fn( $slug ) => ! $voter || ! $this->ballots->has_cast( $competition, (string) $slug, $voter ), ARRAY_FILTER_USE_KEY );
		$message = $this->refused_notice();

		if ( '' !== $outcome ) {
			$message = $voter ? $this->progress_notice( $competition, $settings, $voter, $outcome ) : '';
			if ( '' === $message || ! $unvoted ) {
				return $this->render_outcome( $competition, $outcome, 'password' );
			}
		}

		// One category at a time, so there's never a second ballot whose scores are lost when this one is submitted.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which open category to show.
		$category = $this->refused['category'] ?? ( isset( $_GET['voting_category'] ) ? sanitize_text_field( wp_unslash( $_GET['voting_category'] ) ) : '' );
		if ( ! isset( $unvoted[ $category ] ) ) {
			$category = (string) array_key_first( $unvoted );
		}

		if ( ! $labels ) {
			$message .= '<p class="notice">' . esc_html__( 'Voting is not currently open for any category. Please check back later.', 'photo-competition-manager' ) . '</p>';
		} elseif ( ! $unvoted ) {
			// A refused ballot was for another category, so "this category" would be the wrong one.
			$every    = $this->refused || Ballots::takes_several_categories( $competition );
			$message .= $this->already_voted_notice( $every ? __( 'Thank you! You\'ve voted in every open category.', 'photo-competition-manager' ) : $voter::already_cast_message() );
		} else {
			$message .= $this->other_categories_notice( array_diff_key( $unvoted, array( $category => '' ) ) );
		}

		ob_start();
		$this->render_password_voting_interface( $competition, $message, $settings, $form, $category );
		$output = ob_get_clean();
		return $output ? $output : '';
	}

	/**
	 * Handle token request form submission.
	 *
	 * A member who may not enter the competition gets the same generic
	 * message as anyone else, and no email.
	 *
	 * @since 0.4.0 Only a member who may enter gets a link.
	 *
	 * @param object $competition  Competition object.
	 * @param string $member_email Address posted with the form.
	 * @return string Message to display.
	 */
	private function handle_token_request( object $competition, string $member_email ): string {
		if ( empty( $member_email ) ) {
			return '<p class="error">' . esc_html__( 'Please enter your email address.', 'photo-competition-manager' ) . '</p>';
		}

		// Generic success message for security (prevents email enumeration).
		$generic_success = '<p class="success">' . esc_html__( 'If this email is registered, you will receive a voting link shortly. Please check your inbox.', 'photo-competition-manager' ) . '</p>';

		if ( empty( $this->workflow->categories_accepting_votes( $competition ) ) ) {
			return '<p class="error">' . esc_html__( 'Voting is not open for any category.', 'photo-competition-manager' ) . '</p>';
		}

		// Find member by email silently. Anyone who can't be sent a link sees the same message.
		$member = $this->members_repo->find_by_email( $member_email );
		$sent   = $member ? $this->voting_links->send_requested( $competition, $member, (string) get_permalink() ) : true;

		if ( is_wp_error( $sent ) && ! Voting_Link_Service::is_refusal( $sent ) ) {
			return '<p class="error">' . esc_html__( 'Failed to send email. Please contact the administrator.', 'photo-competition-manager' ) . '</p>';
		}

		return $generic_success;
	}

	/**
	 * Render voting interface for token-based voting.
	 *
	 * @param object           $competition     Competition object.
	 * @param string           $message         Message to display.
	 * @param Voter|null       $voter           The voter, if their link checks out.
	 * @param array            $settings        Competition settings.
	 * @param array<int,mixed> $filled_in       Image ID => score to fill the form in with: a refused ballot's, or a judge's draft.
	 * @param string           $token_string    Raw voting token from the URL, kept on the "Check If Voting Is Open" link.
	 * @param array            $view            What differs between a member's page and a judge's: heading,
	 *                                          identity, instructions_heading, instructions_rule, anonymity_notice,
	 *                                          nonce_action, submit_label, category (the one voted in),
	 *                                          post_category (send it with the form), check_open (refuse
	 *                                          when voting isn't open) and, optionally, ask_password (a link
	 *                                          voter must give the voting password), submit_note (what to
	 *                                          know before submitting), draft (a judge's draft, as saved:
	 *                                          the page saves each change to it) and, when judges write
	 *                                          critiques, critiques (to fill the form in with) and
	 *                                          draft_critiques (as saved).
	 * @return void
	 */
	private function render_voting_interface( object $competition, string $message, ?Voter $voter, array $settings, array $filled_in, string $token_string, array $view ): void {
		$voting_config = Competition_Settings::get_voting_config( $settings );
		$labels        = Competition_Settings::category_labels( $settings );
		$score_matrix  = $voting_config['score_matrix'];
		$message       = ( $view['progress'] ?? '' ) . $message;

		?>
		<div class="photo-comp-voting">
			<h2><?php echo esc_html( ( new Competition_Labels() )->title_for_everyone( $competition ) ); ?> - <?php echo esc_html( $view['heading'] ); ?></h2>

			<?php if ( $message ) : ?>
				<?php echo wp_kses_post( $message ); ?>
			<?php endif; ?>

			<?php if ( empty( $this->workflow->categories_accepting_votes( $competition ) ) && $view['check_open'] ) : ?>
				<p class="notice"><?php esc_html_e( 'Voting is not currently open for any category. Please check back later.', 'photo-competition-manager' ); ?></p>
				<p>
					<button type="button" class="button photo-comp-redirect-btn" data-redirect-url="<?php echo esc_url( $token_string ? add_query_arg( 'token', rawurlencode( $token_string ), get_permalink() ) : get_permalink() ); ?>">
						<?php esc_html_e( 'Check If Voting Is Open', 'photo-competition-manager' ); ?>
					</button>
				</p>
				<?php return; ?>
			<?php endif; ?>

			<?php if ( ! $voter ) : ?>
				<!-- Token request form -->
				<div class="token-request-section">
					<p><?php esc_html_e( 'To vote, please enter your registered email address. We will send you a secure voting link for each category open for voting.', 'photo-competition-manager' ); ?></p>

					<form method="post" class="photo-comp-form voting-token-request-form">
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
							<button type="submit" name="photo_competition_request_voting_token" class="button">
								<?php esc_html_e( 'Send Voting Links', 'photo-competition-manager' ); ?>
							</button>
						</p>
					</form>
				</div>
			<?php else : ?>
				<!-- Member is authenticated with valid token, show voting form -->
				<?php
				$category = $view['category'];

				// Verify voting is still open for this category.
				if ( $view['check_open'] && ! $this->workflow->is_accepting_votes( $competition, $category ) ) {
					// Another category is open, so drop the token: the bare page lets the voter request a link for it.
					echo '<p class="notice">' . esc_html__( 'Voting is no longer open for this category.', 'photo-competition-manager' ) . '</p>';
					echo '<p><button type="button" class="button photo-comp-redirect-btn" data-redirect-url="' . esc_url( get_permalink() ) . '">' . esc_html__( 'Check If Voting Is Open', 'photo-competition-manager' ) . '</button></p>';
					return;
				}

				if ( $this->ballots->has_cast( $competition, $category, $voter ) ) {
					echo wp_kses_post( $this->already_voted_notice( $voter::already_cast_message() ) );
					echo '<p><button type="button" class="button photo-comp-redirect-btn" data-redirect-url="' . esc_url( get_permalink() ) . '">' . esc_html__( 'Check If Voting Is Open', 'photo-competition-manager' ) . '</button></p>';
					return;
				}

				// Get category label.
				$category_label = $labels[ $category ] ?? $category;

				$images = $this->workflow->in_run( $competition, $category );

				if ( empty( $images ) ) {
					echo '<p class="notice">' . esc_html__( 'No images submitted in this category yet.', 'photo-competition-manager' ) . '</p>';
					return;
				}

				?>

				<div class="current-category">
					<h3><?php echo esc_html( $category_label ); ?></h3>
					<p class="member-info">
						<?php echo esc_html( $view['identity'] ); ?>
					</p>
				</div>

				<!-- Voting instructions -->
				<div class="voting-instructions">
					<h3><?php echo esc_html( $view['instructions_heading'] ); ?></h3>
					<p>
						<?php
							echo esc_html(
								sprintf(
									/* translators: %d: number of scoring options */
									_n(
										'Assign points to each image using the controls below. You have %d score option available.',
										'Assign points to each image using the controls below. You have %d score options available.',
										count( $score_matrix ),
										'photo-competition-manager'
									),
									count( $score_matrix )
								)
							);
						?>
					</p>
					<p>
				<?php
					$score_labels = array_map( 'number_format_i18n', $score_matrix );
					echo esc_html(
						sprintf(
							/* translators: %s: comma-separated score values */
							__( 'Points awarded: %s', 'photo-competition-manager' ),
							implode( ', ', $score_labels )
						)
					);
				?>
					</p>
					<?php $this->render_gallery_instructions( $competition ); ?>
					<?php if ( isset( $view['critiques'] ) ) : ?>
					<p><?php esc_html_e( 'You can also write a critique of any image. The person who entered it reads it with their results, and it may be shown to the club. Neither says who wrote it.', 'photo-competition-manager' ); ?></p>
					<?php endif; ?>
					<p><strong><?php echo esc_html( $view['instructions_rule'] ); ?></strong></p>
					<?php if ( $view['anonymity_notice'] ) : ?>
					<p class="anonymity-notice" style="color: #666; font-style: italic;">
						<?php esc_html_e( 'Other members won\'t see how you voted.', 'photo-competition-manager' ); ?>
					</p>
					<?php endif; ?>
				</div>

				<!-- Voting form -->
				<form method="post" class="voting-form<?php echo $this->is_gallery( $competition ) ? ' voting-gallery' : ''; ?>" id="voting-form"
					<?php if ( isset( $view['draft'] ) ) : ?>
						data-draft-url="<?php echo esc_url( Draft_Ballot_API::url() ); ?>"
						data-judge="<?php echo esc_attr( $token_string ); ?>"
						data-draft="<?php echo esc_attr( (string) wp_json_encode( (object) $view['draft'] ) ); ?>"
						<?php // Or a browser could put back scores from before a reload, over newer ones saved on another device. ?>
						autocomplete="off"
					<?php endif; ?>
				>
					<?php wp_nonce_field( $view['nonce_action'], 'photo_competition_vote_nonce' ); ?>
					<?php if ( $view['post_category'] ) : ?>
						<input type="hidden" name="category" value="<?php echo esc_attr( $category ); ?>" />
					<?php endif; ?>
					<?php if ( isset( $view['draft'] ) ) : ?>
						<?php // Image ID => the saved scores this page knows of, so a change on another device shows. draft-ballot.js keeps it up to date. ?>
						<input type="hidden" name="draft_seen" value="<?php echo esc_attr( (string) wp_json_encode( (object) array_map( fn( int $score ) => array( (string) $score ), $view['draft'] ) ) ); ?>" />
					<?php endif; ?>
					<?php if ( isset( $view['draft_critiques'] ) ) : ?>
						<input type="hidden" name="critiques_seen" value="<?php echo esc_attr( (string) wp_json_encode( (object) array_map( fn( string $critique ) => array( $critique ), $view['draft_critiques'] ) ) ); ?>" />
					<?php endif; ?>

					<?php $this->render_images_grid( $competition, $images, $filled_in, 'vote_', $settings, $view['critiques'] ?? null ); ?>

					<?php if ( ! empty( $view['ask_password'] ) ) : ?>
						<p class="voting-password">
							<label for="voting_password"><?php esc_html_e( 'Voting password', 'photo-competition-manager' ); ?></label><br />
							<input type="text" id="voting_password" name="voting_password" autocomplete="off" required />
							<span class="description"><?php esc_html_e( 'It\'s shown in the room.', 'photo-competition-manager' ); ?></span>
						</p>
					<?php endif; ?>

					<div class="voting-submit">
						<?php if ( ! empty( $view['submit_note'] ) ) : ?>
							<p><?php echo esc_html( $view['submit_note'] ); ?></p>
						<?php endif; ?>
						<button type="submit" name="photo_competition_vote" class="button button-primary button-large">
							<?php echo esc_html( $view['submit_label'] ); ?>
						</button>
					</div>
				</form>

			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Whether the ballot is a voting gallery, whose images open full screen:
	 * for voters who go through them at their own pace, not with the slideshow.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition object.
	 * @return bool
	 */
	private function is_gallery( object $competition ): bool {
		return ( Ballots::is_judged( $competition ) && ! Live_Judging::enabled( $competition ) ) || Ballots::takes_several_categories( $competition );
	}

	/**
	 * Tell the voter how to use the voting gallery, if the ballot is one.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition object.
	 * @return void
	 */
	private function render_gallery_instructions( object $competition ): void {
		if ( ! $this->is_gallery( $competition ) ) {
			return;
		}

		echo '<p>' . esc_html__( 'Select an image to see it full screen and score it there. Move between images with the arrow keys, a swipe or the buttons.', 'photo-competition-manager' ) . '</p>';
	}

	/**
	 * Render a ballot's images, each with its number and score picker.
	 *
	 * The voting gallery's script relies on this markup.
	 *
	 * @since 0.7.0
	 *
	 * @param object            $competition       Competition object.
	 * @param array             $images            The category's images.
	 * @param array<int,string> $scores            Image ID => score already picked.
	 * @param string            $control_id_prefix Start of each picker's ID, unique to the ballot.
	 * @param array             $settings          Competition settings.
	 * @param array|null        $critiques         Image ID => critique already written, or null when the voter isn't asked for any.
	 * @return void
	 */
	private function render_images_grid( object $competition, array $images, array $scores, string $control_id_prefix, array $settings, ?array $critiques = null ): void {
		$voting_config      = Competition_Settings::get_voting_config( $settings );
		$voting_ui_type     = Competition_Settings::get_voting_ui_type( $settings );
		$link_to_full_image = $this->is_gallery( $competition ) || ! empty( $voting_config['click_image_to_zoom'] );

		?>
		<div class="images-grid">
			<?php foreach ( $images as $image ) : ?>
				<?php
				$urls      = $this->entries->public_urls( $competition, $image );
				$image_url = $urls['full'];
				$thumb_url = $urls['thumb'] ? $urls['thumb'] : $urls['full'];
				?>
				<div class="voting-image-item" data-image-id="<?php echo esc_attr( $image->id ); ?>">
					<div class="image-wrapper">
						<?php if ( '' !== $image_url ) : ?>
							<?php
							// translators: %d: image random number.
							$alt = sprintf( __( 'Image %d', 'photo-competition-manager' ), $image->random_number );
							?>
							<?php if ( $link_to_full_image ) : ?>
								<a href="<?php echo esc_url( $image_url ); ?>" target="_blank" rel="noopener noreferrer" class="image-link">
									<img src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php echo esc_attr( $alt ); ?>" loading="lazy" />
								</a>
							<?php else : ?>
								<img src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php echo esc_attr( $alt ); ?>" loading="lazy" />
							<?php endif; ?>
						<?php else : ?>
							<div class="image-unavailable"><?php esc_html_e( 'Image unavailable', 'photo-competition-manager' ); ?></div>
						<?php endif; ?>
						<div class="image-number">#<?php echo esc_html( $image->random_number ); ?></div>
					</div>
					<?php
					$this->render_vote_selector_control(
						'votes[' . $image->id . ']',
						$control_id_prefix . $image->id,
						$voting_config['score_matrix'],
						$voting_ui_type,
						(string) ( $scores[ $image->id ] ?? '' )
					);
					if ( null !== $critiques ) {
						$this->render_critique_box( $image, $control_id_prefix . $image->id . '_critique', $critiques[ $image->id ] ?? '' );
					}
					?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render the box a judge writes an image's critique in. critiques.js counts
	 * the characters, as maxlength would cut a pasted critique short unnoticed.
	 *
	 * @since 0.8.0
	 *
	 * @param object $image    The image.
	 * @param string $id       The box's ID.
	 * @param string $critique What's written already.
	 * @return void
	 */
	private function render_critique_box( object $image, string $id, string $critique ): void {
		?>
		<div class="critique-box">
			<label for="<?php echo esc_attr( $id ); ?>">
				<?php
				/* translators: %s: image number */
				echo esc_html( sprintf( __( 'Critique of image %s (optional)', 'photo-competition-manager' ), $image->random_number ) );
				?>
			</label>
			<textarea name="critiques[<?php echo esc_attr( $image->id ); ?>]" id="<?php echo esc_attr( $id ); ?>" rows="4" data-max-length="<?php echo esc_attr( (string) Written_Critiques::MAX_LENGTH ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>_length"><?php echo esc_textarea( $critique ); ?></textarea>
			<p class="critique-length" id="<?php echo esc_attr( $id ); ?>_length">
				<?php
				/* translators: %s: most characters in a critique */
				echo esc_html( sprintf( __( 'Up to %s characters', 'photo-competition-manager' ), number_format_i18n( Written_Critiques::MAX_LENGTH ) ) );
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the vote selector control for a single image.
	 *
	 * @param string                $field_name       Name attribute for the input.
	 * @param string                $control_id_base  Base ID used for the control.
	 * @param array<int, int|float> $score_matrix     Allowed score values.
	 * @param string                $voting_ui_type   Resolved voting UI type.
	 * @param string                $selected_score   Currently selected score value.
	 * @return void
	 */
	private function render_vote_selector_control( string $field_name, string $control_id_base, array $score_matrix, string $voting_ui_type, string $selected_score ): void {
		$ui_type       = in_array( $voting_ui_type, array( 'buttons', 'dropdown' ), true ) ? $voting_ui_type : 'buttons';
		$wrapper_class = 'vote-selector-' . ( 'buttons' === $ui_type ? 'buttons' : 'dropdown' );
		$label_text    = __( 'Score:', 'photo-competition-manager' );

		echo '<div class="vote-selector ' . esc_attr( $wrapper_class ) . '">';

		if ( 'buttons' === $ui_type ) {
			$group_label_id = $control_id_base . '_legend';
			echo '<span class="vote-label" id="' . esc_attr( $group_label_id ) . '">' . esc_html( $label_text ) . '</span>';
			echo '<div class="vote-options" role="radiogroup" aria-labelledby="' . esc_attr( $group_label_id ) . '">';

			foreach ( $score_matrix as $index => $score_value ) {
				$score_label = number_format_i18n( $score_value );
				$input_id    = $control_id_base . '_' . $index;

				echo '<div class="vote-option">';
				echo '<input type="radio" name="' . esc_attr( $field_name ) . '" id="' . esc_attr( $input_id ) . '" value="' . esc_attr( (string) $score_value ) . '"' . checked( $selected_score, (string) $score_value, false ) . ' />';
				echo '<label for="' . esc_attr( $input_id ) . '"><span class="vote-value">' . esc_html( $score_label ) . '</span></label>';
				echo '</div>';
			}

			echo '</div>';
		} else {
			echo '<label for="' . esc_attr( $control_id_base ) . '" class="vote-label">' . esc_html( $label_text ) . '</label>';
			echo '<select name="' . esc_attr( $field_name ) . '" id="' . esc_attr( $control_id_base ) . '" class="vote-select">';
			echo '<option value=""' . selected( $selected_score, '', false ) . '>-</option>';

			foreach ( $score_matrix as $score_value ) {
				$score_label = number_format_i18n( $score_value );
				echo '<option value="' . esc_attr( (string) $score_value ) . '"' . selected( $selected_score, (string) $score_value, false ) . '>';
				echo esc_html(
					sprintf(
						/* translators: %s: score value */
						__( '%s pts', 'photo-competition-manager' ),
						$score_label
					)
				);
				echo '</option>';
			}

			echo '</select>';
		}

		echo '</div>';
	}

	/**
	 * Render voting interface for password-based voting.
	 *
	 * @param object $competition   Competition object.
	 * @param string $message       Message to display.
	 * @param array  $settings      Competition settings.
	 * @param array  $form          The form as the voter filled it in or this device remembers it: name, password, category and scores.
	 * @param string $category_slug The category to vote in, or '' when there's none left.
	 * @return void
	 */
	private function render_password_voting_interface( object $competition, string $message, array $settings, array $form, string $category_slug ): void {
		$voting_config = Competition_Settings::get_voting_config( $settings );

		$score_matrix     = $voting_config['score_matrix'];
		$voting_password  = $voting_config['password'] ?? '';
		$password_enabled = '' !== $voting_password;

		?>
		<div class="photo-comp-voting">
			<h2><?php echo esc_html( ( new Competition_Labels() )->title_for_everyone( $competition ) ); ?> - <?php esc_html_e( 'Voting', 'photo-competition-manager' ); ?></h2>

			<?php if ( $message ) : ?>
				<?php echo wp_kses_post( $message ); ?>
			<?php endif; ?>

			<?php if ( '' === $category_slug ) : ?>
				<p>
					<button type="button" class="button photo-comp-redirect-btn" data-redirect-url="<?php echo esc_url( get_permalink() ); ?>">
						<?php esc_html_e( 'Check If Voting Is Open', 'photo-competition-manager' ); ?>
					</button>
				</p>
		</div>
				<?php return; ?>
			<?php endif; ?>

			<?php
			$images         = $this->workflow->in_run( $competition, $category_slug );
			$category_votes = $form['category'] === $category_slug ? $form['scores'] : array();
			?>

			<h3><?php echo esc_html( Competition_Settings::category_labels( $settings )[ $category_slug ] ); ?></h3>

			<!-- Voting instructions -->
			<div class="voting-instructions">
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of scoring options */
							_n(
								'Assign points to each image using the controls below. You have %d score option available.',
								'Assign points to each image using the controls below. You have %d score options available.',
								count( $score_matrix ),
								'photo-competition-manager'
							),
							count( $score_matrix )
						)
					);
					?>
				</p>
				<p>
					<?php
					$score_labels = array_map( 'number_format_i18n', $score_matrix );
					echo esc_html(
						sprintf(
							/* translators: %s: comma-separated score values */
							__( 'Points awarded: %s', 'photo-competition-manager' ),
							implode( ', ', $score_labels )
						)
					);
					?>
				</p>
				<p>
					<?php esc_html_e( 'You can assign the same score to multiple images.', 'photo-competition-manager' ); ?>
				</p>
				<?php $this->render_gallery_instructions( $competition ); ?>
				<p><strong><?php esc_html_e( 'You must vote for all images to submit your votes.', 'photo-competition-manager' ); ?></strong></p>
			</div>

			<!-- Voting form -->
			<form method="post" class="voting-form<?php echo $this->is_gallery( $competition ) ? ' voting-gallery' : ''; ?>">
				<?php wp_nonce_field( 'photo_competition_vote', 'photo_competition_vote_nonce' ); ?>
				<input type="hidden" name="category" value="<?php echo esc_attr( $category_slug ); ?>" />

				<p>
					<label for="voter_name">
						<?php esc_html_e( 'Your Name:', 'photo-competition-manager' ); ?>
						<span class="required">*</span>
					</label>
					<input
						type="text"
						id="voter_name"
						name="voter_name"
						value="<?php echo esc_attr( $form['name'] ); ?>"
						required
					/>
				</p>

				<?php if ( $password_enabled ) : ?>
					<p>
						<label for="voting_password">
							<?php esc_html_e( 'Voting Password:', 'photo-competition-manager' ); ?>
							<span class="required">*</span>
						</label>
						<input
							type="text"
							id="voting_password"
							name="voting_password"
							value="<?php echo esc_attr( $form['password'] ); ?>"
							required
						/>
						<small><?php esc_html_e( 'Password is not case-sensitive', 'photo-competition-manager' ); ?></small>
					</p>
				<?php endif; ?>

				<?php $this->render_images_grid( $competition, $images, $category_votes, 'vote_', $settings ); ?>

				<div class="voting-submit">
					<button type="submit" name="photo_competition_vote" class="button button-primary button-large">
						<?php esc_html_e( 'Submit Votes', 'photo-competition-manager' ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * The notice shown to a voter whose ballot for the category is already saved.
	 *
	 * @since 0.4.0
	 *
	 * @param string $message The voter's already-cast message.
	 * @return string
	 */
	private function already_voted_notice( string $message ): string {
		return '<p class="notice notice-success">' . esc_html( $message ) . '</p>';
	}

	/**
	 * The form asking for a voting link, one per request.
	 *
	 * @return Link_Request_Form
	 */
	private function link_form(): Link_Request_Form {
		if ( ! $this->link_form ) {
			$this->link_form = new Link_Request_Form( 'photo_competition_request_voting_token', 'photo_competition_voting_nonce' );
		}

		return $this->link_form;
	}
}
