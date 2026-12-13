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
 * POST photo-comp/v1/draft-ballot saves one image's score. The token from the
 * judge's link authorises it, as it does their ballot; there's no login.
 *
 * @since 0.7.0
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
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public static function url(): string {
		return rest_url( self::REST_NAMESPACE . self::ROUTE );
	}

	/**
	 * Register the route.
	 *
	 * @since 0.7.0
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
					// '' clears the score.
					'score'    => $text,
				),
			)
		);
	}

	/**
	 * Save the score.
	 *
	 * A refusal is a 409, which draft-ballot.js shows and doesn't retry. Any
	 * other error, such as a security plugin's 403, reads as a failed save.
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save( WP_REST_Request $request ) {
		$ballots     = new Ballots();
		$competition = ( new Competitions_Repository() )->find_current_active();
		$judge       = $competition
			? $ballots->judge_voter( $competition, (string) $request->get_param( 'judge' ) )
			: new WP_Error( 'voting_closed', __( 'Voting is not open for this category.', 'photo-competition-manager' ) );

		$saved = is_wp_error( $judge )
			? $judge
			: $ballots->save_draft( $competition, (string) $request->get_param( 'category' ), $judge, (int) $request->get_param( 'image' ), (string) $request->get_param( 'score' ) );

		if ( is_wp_error( $saved ) ) {
			$saved->add_data( array( 'status' => 'save_failed' === $saved->get_error_code() ? 500 : 409 ) );
			return $saved;
		}

		return new WP_REST_Response( array( 'saved' => true ) );
	}
}
