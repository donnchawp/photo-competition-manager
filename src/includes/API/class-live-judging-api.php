<?php
/**
 * REST endpoints the live judging slideshow and judges' phones keep in step through.
 *
 * @package PhotoCompetitionManager\API
 */

namespace PhotoCompetitionManager\API;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Service\Ballots;
use PhotoCompetitionManager\Service\Live_Judging;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Under photo-comp/v1/live-judging: start, show and stop are the slideshow's,
 * for whoever can manage competitions. judge is the phones', authorised by
 * the token in the judge's link. Phones save scores through Draft_Ballot_API.
 *
 * Every route is a POST, so no cache keeps an answer. A refusal is a 409 with
 * a message to show; any other error is a request that failed.
 *
 * @since 0.8.0
 */
class Live_Judging_API {

	/**
	 * REST namespace.
	 */
	const REST_NAMESPACE = 'photo-comp/v1';

	/**
	 * The routes' base, under the namespace.
	 */
	const BASE = '/live-judging/';

	/**
	 * A route's URL.
	 *
	 * @since 0.8.0
	 *
	 * @param string $route start, show, stop or judge.
	 * @return string
	 */
	public static function url( string $route ): string {
		return rest_url( self::REST_NAMESPACE . self::BASE . $route );
	}

	/**
	 * Register the routes.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$text     = array(
			'type'     => 'string',
			'required' => true,
		);
		$id       = array(
			'type'     => 'integer',
			'required' => true,
		);
		$category = array(
			'competition' => $id,
			'category'    => $text,
		);

		$this->route( 'start', array( $this, 'can_lead' ), $category );
		$this->route(
			'show',
			array( $this, 'can_lead' ),
			$category + array(
				'run'     => $text,
				'image'   => $id,
				'closing' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			)
		);
		$this->route( 'stop', array( $this, 'can_lead' ), array( 'run' => $text ) );
		// Ballots checks the judge's link in judge().
		$this->route( 'judge', '__return_true', array( 'judge' => $text ) );
	}

	/**
	 * Whether the user may lead the judging with the slideshow.
	 *
	 * @since 0.8.0
	 *
	 * @return bool
	 */
	public function can_lead(): bool {
		return current_user_can( 'manage_photo_competitions' );
	}

	/**
	 * Start a category's slideshow.
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error See Live_Judging::start().
	 */
	public function start( WP_REST_Request $request ) {
		$competition = $this->competition( $request );

		return $this->answer( is_wp_error( $competition ) ? $competition : ( new Live_Judging() )->start( $competition, (string) $request->get_param( 'category' ) ) );
	}

	/**
	 * Report the image on screen, and get who has scored it.
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error See Live_Judging::show().
	 */
	public function show( WP_REST_Request $request ) {
		$competition = $this->competition( $request );

		return $this->answer(
			is_wp_error( $competition )
				? $competition
				: ( new Live_Judging() )->show( $competition, (string) $request->get_param( 'category' ), (string) $request->get_param( 'run' ), (int) $request->get_param( 'image' ), (bool) $request->get_param( 'closing' ) )
		);
	}

	/**
	 * Stop a slideshow.
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function stop( WP_REST_Request $request ): WP_REST_Response {
		( new Live_Judging() )->stop( (string) $request->get_param( 'run' ) );

		return new WP_REST_Response( array( 'stopped' => true ) );
	}

	/**
	 * What a judge's phone shows.
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error See Live_Judging::judge_view().
	 */
	public function judge( WP_REST_Request $request ) {
		$competition = ( new Competitions_Repository() )->find_current_active();
		$judge       = $competition
			? ( new Ballots() )->judge_voter( $competition, (string) $request->get_param( 'judge' ) )
			: Ballots::voting_closed_error();

		return $this->answer( is_wp_error( $judge ) ? $judge : ( new Live_Judging() )->judge_view( $competition, $judge ) );
	}

	/**
	 * Register one route.
	 *
	 * @param string   $route      The route, under the base, and this class's method that answers it.
	 * @param callable $permission Permission callback.
	 * @param array    $args       Arguments.
	 * @return void
	 */
	private function route( string $route, callable $permission, array $args ): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::BASE . $route,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, $route ),
				'permission_callback' => $permission,
				'args'                => $args,
			)
		);
	}

	/**
	 * The competition a slideshow's request names.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return object|WP_Error
	 */
	private function competition( WP_REST_Request $request ) {
		$competition = ( new Competitions_Repository() )->find( (int) $request->get_param( 'competition' ) );

		return $competition ? $competition : new WP_Error( 'competition_not_found', __( 'Competition not found.', 'photo-competition-manager' ) );
	}

	/**
	 * Send a result, or a refusal as a 409.
	 *
	 * @param array|WP_Error $result Result.
	 * @return WP_REST_Response|WP_Error
	 */
	private function answer( $result ) {
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 409 ) );
			return $result;
		}

		return new WP_REST_Response( $result );
	}
}
