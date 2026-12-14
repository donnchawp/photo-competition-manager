<?php
/**
 * REST endpoint the member page saves past competitions choices through.
 *
 * @package PhotoCompetitionManager\API
 */

namespace PhotoCompetitionManager\API;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Service\Competition_Archive;
use PhotoCompetitionManager\Service\Member_Visibility;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * POST photo-comp/v1/member-visibility saves one choice: all of a member's
 * images (entry 0) or one of them.
 *
 * @since 0.5.0
 */
class Member_Visibility_API extends Member_Choice_API {

	/**
	 * Route, under the namespace.
	 */
	const ROUTE = '/member-visibility';

	/**
	 * Which images, and whether they're shown.
	 *
	 * @since 0.7.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function choice_args(): array {
		return array(
			'entry' => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 0,
			),
			'shown' => array(
				'type'     => 'boolean',
				'required' => true,
			),
		);
	}

	/**
	 * Allow the request while past competitions are on and the key is a member's.
	 *
	 * @since 0.5.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_save( WP_REST_Request $request ) {
		return Competition_Archive::settings()['enabled'] ? parent::can_save( $request ) : $this->refusal();
	}

	/**
	 * Save the choice.
	 *
	 * @since 0.5.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save( WP_REST_Request $request ) {
		$member     = $request->get_param( '_member' );
		$visibility = new Member_Visibility();
		$entry_id   = (int) $request->get_param( 'entry' );
		$shown      = (bool) $request->get_param( 'shown' );

		$saved = 0 === $entry_id ? $visibility->set_all_shown( $member, $shown ) : $visibility->set_entry_shown( $member, $entry_id, $shown );
		if ( ! $saved ) {
			return new WP_Error( 'not_saved', __( "That choice couldn't be saved.", 'photo-competition-manager' ), array( 'status' => 400 ) );
		}

		return new WP_REST_Response( array( 'saved' => true ) );
	}
}
