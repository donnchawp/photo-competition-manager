<?php
/**
 * Email a member their voting link.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Repository\Voting_Token_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;
use WP_Error;
use function PhotoCompetitionManager\Support\format_site_date;
use function PhotoCompetitionManager\Support\utc_time;

/**
 * Sends voting links for a competition whose members vote with emailed
 * links: one email to a member who may vote, with a link for each category
 * it covers. A new link replaces the member's earlier one for that category.
 *
 * @since 0.5.0
 * @since 0.7.0 One email covers every category asked for.
 */
class Voting_Link_Service {

	/**
	 * Voting token repository.
	 *
	 * @var Voting_Token_Repository
	 */
	private $tokens;

	/**
	 * Votes repository.
	 *
	 * @var Votes_Repository
	 */
	private $votes;

	/**
	 * Email service.
	 *
	 * @var Email_Service
	 */
	private $email_service;

	/**
	 * Competition workflow.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Who may enter, and so vote.
	 *
	 * @var Competition_Entry
	 */
	private $entry;

	/**
	 * Constructor.
	 *
	 * @since 0.5.0
	 *
	 * @param Competitions_Repository|null $competitions  Competitions repository.
	 * @param Members_Repository|null      $members       Members repository.
	 * @param Voting_Token_Repository|null $tokens        Voting token repository.
	 * @param Email_Service|null           $email_service Email service.
	 */
	public function __construct(
		?Competitions_Repository $competitions = null,
		?Members_Repository $members = null,
		?Voting_Token_Repository $tokens = null,
		?Email_Service $email_service = null
	) {
		$competitions        = $competitions ?? new Competitions_Repository();
		$members             = $members ?? new Members_Repository();
		$this->tokens        = $tokens ?? new Voting_Token_Repository();
		$this->votes         = new Votes_Repository();
		$this->email_service = $email_service ?? new Email_Service();
		$this->workflow      = new Competition_Workflow( $competitions );
		$this->entry         = new Competition_Entry( $competitions, $members );
	}

	/**
	 * Email a member the links they asked for on the voting page: one for
	 * each open category they haven't voted in.
	 *
	 * A category whose link went to the member within the last 5 minutes is
	 * left out, so anyone who knows their email can't flood them. A member who has voted
	 * in every open category is still sent links: they tell them their
	 * ballots are in.
	 *
	 * @since 0.5.0
	 * @since 0.7.0 Covers every open category, so takes no category.
	 *
	 * @param object $competition Competition row.
	 * @param object $member      Member row.
	 * @param string $page_url    The voting page the member asked on.
	 * @return true|WP_Error A refusal (see is_refusal()), 'rate_limited' when every category's link went out too recently, or why sending failed.
	 */
	public function send_requested( object $competition, object $member, string $page_url ) {
		$open    = $this->workflow->categories_accepting_votes( $competition );
		$refused = $this->refusal( $competition, $member, $open );
		if ( $refused ) {
			return $refused;
		}

		$waiting = $this->not_voted_in( $competition, $member, $open );

		// A category whose link went out in the last few minutes is left out.
		$categories = array_values(
			array_filter(
				empty( $waiting ) ? $open : $waiting,
				fn( $category ) => ! $this->tokens->has_recent_token( (int) $member->id, (int) $competition->id, $category )
			)
		);

		if ( empty( $categories ) ) {
			return self::refused( 'rate_limited', __( 'A voting link was sent to this member a few minutes ago.', 'photo-competition-manager' ) );
		}

		return $this->send( $competition, $member, $categories, $page_url );
	}

	/**
	 * Email a member links from the admin screens, to the competition's
	 * voting page: one for each of the categories that is taking votes and
	 * that they haven't voted in.
	 *
	 * @since 0.5.0
	 * @since 0.7.0 Takes a list of categories.
	 *
	 * @param object             $competition Competition row.
	 * @param object             $member      Member row.
	 * @param array<int, string> $categories  Category slugs.
	 * @return true|WP_Error A refusal (see is_refusal()), such as 'already_voted'; 'no_voting_page'; or why sending failed.
	 */
	public function send_from_admin( object $competition, object $member, array $categories ) {
		$categories = $this->taking_votes( $competition, $categories );
		$refused    = $this->refusal( $competition, $member, $categories );
		if ( $refused ) {
			return $refused;
		}

		$categories = $this->not_voted_in( $competition, $member, $categories );
		if ( empty( $categories ) ) {
			return self::refused( 'already_voted', __( 'This member has already voted in every category taking votes.', 'photo-competition-manager' ) );
		}

		$page_url = Competition_Settings::page_url( 'voting_page', $competition );
		if ( '' === $page_url ) {
			return new WP_Error( 'no_voting_page', __( 'No voting page is set, so there is no link to send.', 'photo-competition-manager' ) );
		}

		return $this->send( $competition, $member, $categories, $page_url );
	}

	/**
	 * The members who can be sent links from the admin screens now: those
	 * who may enter, with an email address, and haven't voted in at least one
	 * of the categories. None while no category is taking votes by emailed links.
	 *
	 * @since 0.5.0
	 * @since 0.7.0 Takes a list of categories.
	 *
	 * @param object             $competition Competition row.
	 * @param array<int, string> $categories  Category slugs.
	 * @return object[] Member rows, by name.
	 */
	public function members_to_send( object $competition, array $categories ): array {
		$categories = $this->taking_votes( $competition, $categories );
		if ( $this->competition_refusal( $competition, $categories ) ) {
			return array();
		}

		// Members who have voted in every one of the categories.
		$voted_all = array_flip(
			array_map(
				'intval',
				array_intersect( ...array_map( fn( $category ) => $this->tokens->voted_member_ids( (int) $competition->id, $category ), $categories ) )
			)
		);

		return array_values(
			array_filter(
				$this->entry->eligible_members( $competition ),
				fn( $member ) => ! isset( $voted_all[ (int) $member->id ] )
			)
		);
	}

	/**
	 * Whether an error means the member wasn't sent a link because they
	 * shouldn't be, rather than because sending failed.
	 *
	 * @since 0.5.0
	 *
	 * @param WP_Error $error An error from a send.
	 * @return bool
	 */
	public static function is_refusal( WP_Error $error ): bool {
		return ! empty( $error->get_error_data()['refused'] );
	}

	/**
	 * A refusal: no link, because the member shouldn't get one.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function refused( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, array( 'refused' => true ) );
	}

	/**
	 * The categories, of those given, taking votes now.
	 *
	 * @param object             $competition Competition row.
	 * @param array<int, string> $categories  Category slugs.
	 * @return array<int, string>
	 */
	private function taking_votes( object $competition, array $categories ): array {
		return array_values( array_intersect( $categories, $this->workflow->categories_accepting_votes( $competition ) ) );
	}

	/**
	 * Why nobody can be sent a link for the categories, if nobody can.
	 *
	 * @since 0.7.0 Takes a list of categories.
	 *
	 * @param object             $competition Competition row.
	 * @param array<int, string> $categories  Slugs of categories taking votes.
	 * @return WP_Error|null
	 */
	private function competition_refusal( object $competition, array $categories ): ?WP_Error {
		if ( ! Ballots::votes_by_link( $competition ) ) {
			return self::refused( 'not_link_voting', __( 'Members don\'t vote with emailed links in this competition.', 'photo-competition-manager' ) );
		}

		if ( empty( $categories ) ) {
			return self::refused( 'not_accepting_votes', __( 'Voting is not open for this category.', 'photo-competition-manager' ) );
		}

		return null;
	}

	/**
	 * Why a member can't be sent links for the categories, if they can't.
	 *
	 * @since 0.7.0 Takes a list of categories.
	 *
	 * @param object             $competition Competition row.
	 * @param object             $member      Member row.
	 * @param array<int, string> $categories  Slugs of categories taking votes.
	 * @return WP_Error|null
	 */
	private function refusal( object $competition, object $member, array $categories ): ?WP_Error {
		$refused = $this->competition_refusal( $competition, $categories );
		if ( $refused ) {
			return $refused;
		}

		if ( empty( $member->email ) ) {
			return self::refused( 'missing_email', __( 'Member does not have an email address.', 'photo-competition-manager' ) );
		}

		if ( ! $this->entry->may_enter( $competition, $member ) ) {
			return self::refused( 'not_a_voter', __( 'This member may not vote in this competition.', 'photo-competition-manager' ) );
		}

		return null;
	}

	/**
	 * The categories, of those given, the member hasn't cast a ballot in.
	 *
	 * @param object             $competition Competition row.
	 * @param object             $member      Member row.
	 * @param array<int, string> $categories  Category slugs.
	 * @return array<int, string>
	 */
	private function not_voted_in( object $competition, object $member, array $categories ): array {
		return array_values(
			array_filter(
				$categories,
				function ( string $category ) use ( $competition, $member ): bool {
					$token_id = $this->tokens->member_token_id( (int) $member->id, (int) $competition->id, $category );

					return ! ( $token_id > 0 && $this->votes->has_voted_with_token( $token_id ) );
				}
			)
		);
	}

	/**
	 * When a link sent now stops working: when the competition closes, since
	 * members may vote days after the email arrives, or in a week when it has
	 * no close date. No link is sent once the close date has passed.
	 *
	 * @since 0.7.0 Was an hour after sending.
	 *
	 * @param object $competition Competition row.
	 * @return string UTC datetime.
	 */
	private static function expires_at( object $competition ): string {
		return empty( $competition->close_date ) ? utc_time( WEEK_IN_SECONDS ) : (string) $competition->close_date;
	}

	/**
	 * Give the member a new link for each category and email them all at once.
	 *
	 * @since 0.7.0 Takes a list of categories.
	 *
	 * @param object             $competition Competition row.
	 * @param object             $member      Member row.
	 * @param array<int, string> $categories  Category slugs.
	 * @param string             $page_url    Voting page URL.
	 * @return true|WP_Error An error when a link couldn't be renewed, after the others are sent.
	 */
	private function send( object $competition, object $member, array $categories, string $page_url ) {
		$labels     = array_column( Competition_Settings::get_categories( Competition_Settings::parse( $competition->settings ) ), 'label', 'slug' );
		$first_link = '';
		$buttons    = '';
		$failed     = null;

		foreach ( $categories as $category ) {
			$token = bin2hex( random_bytes( 32 ) );

			// Renew the member's one token for the category, so an earlier link stops working.
			// One that fails keeps its earlier link, and the renewed ones are still sent,
			// so the member isn't left without a working link for any category.
			$token_id = $this->tokens->renew( (int) $member->id, (int) $competition->id, $category, hash( 'sha256', $token ), self::expires_at( $competition ) );
			if ( is_wp_error( $token_id ) ) {
				$failed = $token_id;
				continue;
			}

			$link = add_query_arg(
				array(
					'token'       => $token,
					'competition' => $competition->slug,
				),
				$page_url
			);

			$first_link = '' === $first_link ? $link : $first_link;
			/* translators: %s: category label */
			$buttons .= '<p>' . Email_Kinds::button( esc_url( $link ), sprintf( __( 'Vote in %s', 'photo-competition-manager' ), (string) ( $labels[ $category ] ?? $category ) ) ) . '</p>';
		}

		if ( '' === $first_link ) {
			return $failed;
		}

		$sent = $this->email_service->send(
			'voting_link',
			$member,
			$competition,
			array(
				'{voting_link}'  => $first_link,
				'{voting_links}' => $buttons,
				'{close_date}'   => format_site_date( $competition->close_date ),
			)
		);

		if ( is_wp_error( $sent ) ) {
			return $sent;
		}

		return $failed ?? true;
	}
}
