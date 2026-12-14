<?php
/**
 * What the REST endpoints behind the member page's choices share.
 *
 * @package PhotoCompetitionManager\API
 */

namespace PhotoCompetitionManager\API;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Service\Member_Page_Link;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * A POST route that saves one choice a member makes on their page. The
 * member's page key authorises it, as it does the page; there's no login.
 * member-visibility.js looks for the error code a bad key gets.
 *
 * @since 0.7.0
 */
abstract class Member_Choice_API {

	/**
	 * REST namespace.
	 */
	const REST_NAMESPACE = 'photo-comp/v1';

	/**
	 * Route, under the namespace. Each endpoint sets its own.
	 */
	const ROUTE = '';

	/**
	 * The arguments a choice is sent in, besides the member's key.
	 *
	 * @since 0.7.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	abstract protected function choice_args(): array;

	/**
	 * Save the choice.
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request Request, with the member can_save() found as '_member'.
	 * @return WP_REST_Response|WP_Error
	 */
	abstract public function save( WP_REST_Request $request );

	/**
	 * The route's URL, for the member page.
	 *
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public static function url(): string {
		return rest_url( self::REST_NAMESPACE . static::ROUTE );
	}

	/**
	 * Register the route.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			static::ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save' ),
				'permission_callback' => array( $this, 'can_save' ),
				'args'                => array(
					'key' => array(
						'type'     => 'string',
						'required' => true,
					),
				) + $this->choice_args(),
			)
		);
	}

	/**
	 * Allow the request while the key is a member's.
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_save( WP_REST_Request $request ) {
		$member = ( new Member_Page_Link() )->member( (string) $request->get_param( 'key' ) );
		if ( ! $member ) {
			return $this->refusal();
		}

		// Passed on to save(), as the upload API passes its token record.
		$request->set_param( '_member', $member );
		return true;
	}

	/**
	 * The error for a key that doesn't authorise the request.
	 *
	 * @since 0.7.0
	 *
	 * @return WP_Error
	 */
	protected function refusal(): WP_Error {
		return new WP_Error( 'invalid_member_key', __( "This link has expired or isn't valid.", 'photo-competition-manager' ), array( 'status' => 403 ) );
	}
}
