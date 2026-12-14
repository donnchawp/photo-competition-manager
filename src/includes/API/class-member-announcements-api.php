<?php
/**
 * REST endpoint the member page saves the announcements toggle through.
 *
 * @package PhotoCompetitionManager\API
 */

namespace PhotoCompetitionManager\API;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Service\Announcements;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * POST photo-comp/v1/member-announcements turns announcements on or off for a
 * member.
 *
 * @since 0.7.0
 */
class Member_Announcements_API extends Member_Choice_API {

	/**
	 * Route, under the namespace.
	 */
	const ROUTE = '/member-announcements';

	/**
	 * Whether announcements are on.
	 *
	 * @since 0.7.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function choice_args(): array {
		return array(
			'on' => array(
				'type'     => 'boolean',
				'required' => true,
			),
		);
	}

	/**
	 * Save the choice.
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save( WP_REST_Request $request ) {
		if ( ! ( new Announcements() )->set( $request->get_param( '_member' ), (bool) $request->get_param( 'on' ) ) ) {
			return new WP_Error( 'not_saved', __( "That choice couldn't be saved.", 'photo-competition-manager' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response( array( 'saved' => true ) );
	}
}
