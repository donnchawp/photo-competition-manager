<?php
/**
 * REST endpoint a judge's page saves their draft ballot through.
 *
 * @package PhotoCompetitionManager\API
 */

namespace PhotoCompetitionManager\API;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Service\Ballots;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * POST photo-comp/v1/draft-ballot saves one image's score or critique. The token from the
 * judge's link authorises it, as it does their ballot; there's no login.
 *
 * @since 0.8.0
 */
class Draft_Ballot_API {

	/**
	 * REST namespace.
	 */
	const REST_NAMESPACE = 'photo-comp/v1';

	/**
	 * Route, under the namespace.
	 */
	const ROUTE = '/draft-ballot';

	/**
	 * The route's URL, for the judge's page.
	 *
	 * @since 0.8.0
	 *
	 * @return string
	 */
	public static function url(): string {
		return rest_url( self::REST_NAMESPACE . self::ROUTE );
	}

	/**
	 * Register the route.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$text = array(
			'type'     => 'string',
			'required' => true,
		);

		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save' ),
				// Ballots checks the judge's link in save().
				'permission_callback' => '__return_true',
				'args'                => array(
					'judge'    => $text,
					'category' => $text,
					'image'    => array(
						'type'     => 'integer',
						'required' => true,
					),
					// One of these two. '' clears it.
					'score'    => array( 'type' => 'string' ),
					'critique' => array( 'type' => 'string' ),
				),
			)
		);
	}

	/**
	 * Save the score, or the critique when there's one.
	 *
	 * A refusal is a 409, which draft-ballot.js shows and doesn't retry. Any
	 * other error, such as a security plugin's 403, reads as a failed save.
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save( WP_REST_Request $request ) {
		$category = (string) $request->get_param( 'category' );
		$image_id = (int) $request->get_param( 'image' );
		$score    = $request->get_param( 'score' );
		$critique = $request->get_param( 'critique' );
		if ( null === $score && null === $critique ) {
			return new WP_Error( 'rest_missing_callback_param', __( 'There\'s no score or critique to save.', 'photo-competition-manager' ), array( 'status' => 400 ) );
		}

		$ballots     = new Ballots();
		$competition = ( new Competitions_Repository() )->find_current_active();
		$judge       = $competition
			? $ballots->judge_voter( $competition, (string) $request->get_param( 'judge' ) )
			: Ballots::voting_closed_error();

		if ( is_wp_error( $judge ) ) {
			$saved = $judge;
		} elseif ( null !== $critique ) {
			$saved = $ballots->save_draft_critique( $competition, $category, $judge, $image_id, (string) $critique );
		} else {
			$saved = $ballots->save_draft( $competition, $category, $judge, $image_id, (string) $score );
		}

		if ( is_wp_error( $saved ) ) {
			$saved->add_data( array( 'status' => 'save_failed' === $saved->get_error_code() ? 500 : 409 ) );
			return $saved;
		}

		return new WP_REST_Response( array( 'saved' => true ) );
	}
}
