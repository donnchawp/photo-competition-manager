<?php
/**
 * Tests for Draft_Ballot_API: the judge's page saving a score in the background.
 *
 * @package PhotoCompetitionManager\Tests\API
 */

namespace PhotoCompetitionManager\Tests\API;

use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Service\Ballots;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * The judge's link authorises the save. What else a save needs is tested on Ballots.
 */
class Draft_Ballot_API_Test extends WP_UnitTestCase {

	/**
	 * @var object
	 */
	private $competition;

	/**
	 * The competition's one entry.
	 *
	 * @var int
	 */
	private $image;

	/**
	 * The judge's link token.
	 *
	 * @var string
	 */
	private $token;

	/**
	 * A judged competition with voting open on its one entry.
	 */
	public function setUp(): void {
		parent::setUp();
		do_action( 'rest_api_init' );

		$competitions = new Competitions_Repository();
		$id           = (int) $competitions->create(
			array(
				'type_id'   => Type_Fixtures::id(),
				'title'     => 'Judged Comp',
				'slug'      => 'judged-comp',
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
						'auth_mode'         => 'judges',
						'score_matrix'      => array( 5, 4, 3 ),
						'written_critiques' => true,
					),
				),
			)
		);
		$this->image  = Entry_Fixtures::insert_entry( $id, 'colour', Member_Fixtures::insert_with_grade( 'Ann', 'ann@example.com', 'beginner' ), array() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_VOTING );
		$this->competition = $competitions->find( $id );
		$this->token       = ( new Competition_Judges_Repository() )->assign( $id, ( new Judges_Repository() )->create( 'Jo', 'jo@example.com' ) );
	}

	/**
	 * Post a score, as the page does.
	 *
	 * @param array<string, mixed> $params Body to change.
	 * @return \WP_REST_Response
	 */
	private function post( array $params ) {
		$request = new WP_REST_Request( 'POST', '/photo-comp/v1/draft-ballot' );
		$request->set_body_params(
			$params + array(
				'judge'    => $this->token,
				'category' => 'colour',
				'image'    => (string) $this->image,
			) + ( array_key_exists( 'critique', $params ) ? array() : array( 'score' => '4' ) )
		);

		return rest_do_request( $request );
	}

	private function draft_critiques(): array {
		$ballots = new Ballots();
		return $ballots->draft_critiques( $this->competition, 'colour', $ballots->judge_voter( $this->competition, $this->token ) );
	}

	private function draft(): array {
		$ballots = new Ballots();
		return $ballots->draft( $this->competition, 'colour', $ballots->judge_voter( $this->competition, $this->token ) );
	}

	public function test_a_judges_link_saves_and_clears_a_score(): void {
		$this->assertSame( 200, $this->post( array() )->get_status() );
		$this->assertSame( array( $this->image => 4 ), $this->draft() );

		$this->assertSame( 200, $this->post( array( 'score' => '' ) )->get_status() );
		$this->assertSame( array(), $this->draft() );
	}

	public function test_a_judges_link_saves_a_critique_without_touching_the_score(): void {
		$this->post( array() );

		$this->assertSame( 200, $this->post( array( 'critique' => "Lovely light\n& <b>sharp</b>" ) )->get_status() );

		$this->assertSame( array( $this->image => "Lovely light\n& <b>sharp</b>" ), $this->draft_critiques() );
		$this->assertSame( array( $this->image => 4 ), $this->draft() );

		$too_long = $this->post( array( 'critique' => str_repeat( 'a', 1001 ) ) );
		$this->assertSame( 409, $too_long->get_status() );
		$this->assertSame( 'critique_too_long', $too_long->get_data()['code'], 'the page tells this refusal from one of the whole ballot' );
	}

	/**
	 * The page stops retrying on a 409 and shows the message; anything else is
	 * a save that failed.
	 */
	public function test_a_refused_save_is_a_409_that_says_why(): void {
		$bad_link = $this->post( array( 'judge' => str_repeat( 'a', 64 ) ) );
		$this->assertSame( 409, $bad_link->get_status() );
		$this->assertSame( 'This judging link isn\'t valid.', $bad_link->get_data()['message'] );

		$this->assertTrue( ( new Competition_Workflow() )->close_voting( (int) $this->competition->id, 'colour' ) );
		$closed = $this->post( array() );
		$this->assertSame( 409, $closed->get_status() );
		$this->assertSame( 'Voting is not open for this category.', $closed->get_data()['message'] );

		$this->assertSame( array(), $this->draft() );
	}

	public function test_a_score_that_cant_be_stored_is_a_500(): void {
		global $wpdb;
		$break = fn( $query ) => preg_match( '/^INSERT INTO `\w+photocomp_draft_scores`/', $query ) ? 'INSERT INTO no_such_table_pcm' : $query;
		add_filter( 'query', $break );
		$errors = $wpdb->suppress_errors();

		$status = $this->post( array() )->get_status();

		$wpdb->suppress_errors( $errors );
		remove_filter( 'query', $break );
		$this->assertSame( 500, $status );
	}
}
