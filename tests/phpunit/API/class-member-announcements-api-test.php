<?php
/**
 * Tests for Member_Announcements_API: the member page saving the announcements toggle in the background.
 *
 * @package PhotoCompetitionManager\Tests\API
 */

namespace PhotoCompetitionManager\Tests\API;

use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Service\Member_Page_Link;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * A member's page key authorises the change, whether or not past competitions are on.
 */
class Member_Announcements_API_Test extends WP_UnitTestCase {

	/**
	 * A member.
	 *
	 * @var object
	 */
	private $ann;

	/**
	 * Register the routes and create the member.
	 */
	public function setUp(): void {
		parent::setUp();

		do_action( 'rest_api_init' );
		$this->ann = ( new Members_Repository() )->find( Member_Fixtures::insert_with_grade( 'Ann', 'ann@example.com', 'beginner' ) );
	}

	/**
	 * Post a choice.
	 *
	 * @param string $key Member page key.
	 * @param string $on  'true' or 'false'.
	 * @return int Response status.
	 */
	private function post( string $key, string $on ): int {
		$request = new WP_REST_Request( 'POST', '/photo-comp/v1/member-announcements' );
		$request->set_body_params( array( 'key' => $key, 'on' => $on ) );

		return rest_do_request( $request )->get_status();
	}

	public function test_a_members_key_turns_their_announcements_off_and_on(): void {
		parse_str( (string) wp_parse_url( ( new Member_Page_Link() )->url( $this->ann, home_url( '/' ) ), PHP_URL_QUERY ), $args );
		$key = (string) $args[ Member_Page_Link::QUERY_ARG ];

		$this->assertSame( 200, $this->post( $key, 'false' ) );
		$this->assertFalse( ( new Announcements() )->may_send( $this->ann ) );

		$this->assertSame( 200, $this->post( $key, 'true' ) );
		$this->assertTrue( ( new Announcements() )->may_send( $this->ann ) );
	}

	public function test_without_a_valid_key_nothing_is_saved(): void {
		$this->assertSame( 403, $this->post( $this->ann->id . '.2.' . str_repeat( 'a', 64 ), 'false' ) );
		$this->assertTrue( ( new Announcements() )->may_send( $this->ann ) );
	}
}
