<?php
/**
 * Tests for Live_Judging_API: what the slideshow and judges' phones ask.
 *
 * @package PhotoCompetitionManager\Tests\API
 */

namespace PhotoCompetitionManager\Tests\API;

use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Who may ask. The rules of live judging are tested on Live_Judging.
 */
class Live_Judging_API_Test extends WP_UnitTestCase {

	/**
	 * @var int
	 */
	private $competition_id;

	/**
	 * The judge's link token.
	 *
	 * @var string
	 */
	private $token;

	public function setUp(): void {
		parent::setUp();
		do_action( 'rest_api_init' );

		$this->competition_id = (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'   => Type_Fixtures::id(),
				'title'     => 'Live Comp',
				'slug'      => 'live-comp',
				'open_date' => '2020-01-01 00:00:00',
				'settings'  => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 1,
						),
					),
					'voting'     => array(
						'auth_mode'    => 'judges',
						'score_matrix' => array( 5, 4, 3 ),
						'live_judging' => true,
					),
				),
			)
		);
		Entry_Fixtures::insert_entry( $this->competition_id, 'colour', Member_Fixtures::insert_with_grade( 'Ann', 'ann@example.com', 'beginner' ), array() );
		$this->token = ( new Competition_Judges_Repository() )->assign( $this->competition_id, ( new Judges_Repository() )->create( 'Jo', 'jo@example.com' ) );
		Workflow_Fixtures::set_stage( $this->competition_id, 'colour', Competition_Workflow::STAGE_VOTING );
	}

	private function post( string $route, array $params ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/photo-comp/v1/live-judging/' . $route );
		$request->set_body_params( $params );

		return rest_do_request( $request );
	}

	private function log_in_as( string $role ): void {
		$user = self::factory()->user->create_and_get( array( 'role' => $role ) );
		if ( 'administrator' === $role ) {
			$user->add_cap( 'manage_photo_competitions' );
		}
		wp_set_current_user( $user->ID );
	}

	private function category(): array {
		return array(
			'competition' => $this->competition_id,
			'category'    => 'colour',
		);
	}

	public function test_an_organisers_slideshow_leads_and_the_judges_phone_follows_until_it_stops(): void {
		$this->log_in_as( 'administrator' );
		$started = $this->post( 'start', $this->category() )->get_data();
		$on      = array(
			'run'   => $started['run'],
			'image' => $started['slides'][0]['id'],
		);
		$shown   = $this->post( 'show', $this->category() + $on );
		$this->assertSame( 200, $shown->get_status() );
		$this->assertNull( $shown->get_data()['total'] );

		wp_set_current_user( 0 );
		$phone = $this->post( 'judge', array( 'judge' => $this->token ) );
		$this->assertSame( $on['image'], $phone->get_data()['image']['id'] );
		$this->assertStringNotContainsString( 'Ann', (string) wp_json_encode( $phone->get_data() ) );

		$this->log_in_as( 'administrator' );
		$this->assertSame( 200, $this->post( 'stop', array( 'run' => $started['run'] ) )->get_status() );
		$this->assertNull( $this->post( 'judge', array( 'judge' => $this->token ) )->get_data()['image'] );
	}

	public function test_only_someone_who_can_manage_competitions_can_lead(): void {
		foreach ( array( 'start', 'show', 'stop' ) as $route ) {
			$params = $this->category() + array(
				'run'   => 'x',
				'image' => 1,
			);

			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->post( $route, $params )->get_status(), $route );
			$this->log_in_as( 'subscriber' );
			$this->assertSame( 403, $this->post( $route, $params )->get_status(), $route );
		}
	}

	public function test_a_phone_needs_a_judges_link(): void {
		$refused = $this->post( 'judge', array( 'judge' => 'not-a-link' ) );

		$this->assertSame( 409, $refused->get_status() );
		$this->assertSame( 'invalid_link', $refused->get_data()['code'] );
	}
}
