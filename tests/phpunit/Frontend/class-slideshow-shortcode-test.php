<?php
/**
 * Tests for the slideshow shortcode and its image fetch.
 *
 * @package PhotoCompetitionManager\Tests\Frontend
 */

namespace PhotoCompetitionManager\Tests\Frontend;

use PhotoCompetitionManager\Frontend\Slideshow_Shortcode;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Tests\Entry_Files;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use WP_UnitTestCase;
use WPDieException;

class Slideshow_Shortcode_Test extends WP_UnitTestCase {

	use Entry_Files;

	/**
	 * @var Slideshow_Shortcode
	 */
	private $shortcode;

	/**
	 * @var int
	 */
	private $competition_id;

	/**
	 * Member the entry belongs to.
	 *
	 * @var int
	 */
	private $member_id = 0;

	/**
	 * Entry added by add_entry().
	 *
	 * @var int
	 */
	private $entry_id = 0;

	/**
	 * Entry files written by a test.
	 *
	 * @var string[]
	 */
	private $written_files = array();

	public function setUp(): void {
		parent::setUp();

		$this->shortcode      = new Slideshow_Shortcode();
		$this->competition_id = (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'     => 'Slideshow Comp',
				'slug'      => 'slideshow-comp',
				'open_date' => '2020-01-01 00:00:00',
				'settings'  => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 1,
						),
					),
				),
			)
		);

		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( 'manage_photo_competitions' );
		wp_set_current_user( $user->ID );
	}

	public function tearDown(): void {
		$_POST    = array();
		$_REQUEST = array();
		parent::tearDown();

		$this->remove_entry_files();
		foreach ( $this->written_files as $file ) {
			wp_delete_file( $file );
		}
		$this->delete_folders( wp_upload_dir()['basedir'] . '/competitions/slideshow-comp' );
	}

	public function test_a_category_whose_images_are_all_missing_has_no_slideshow(): void {
		$this->add_entry();

		$output = $this->shortcode->render(
			array(
				'competition' => 'slideshow-comp',
				'category'    => 'colour',
			)
		);

		$this->assertStringContainsString( 'No images submitted in this category yet.', $output );
	}

	public function test_fetching_a_category_whose_images_are_all_missing_fails(): void {
		$this->add_entry();

		$response = $this->fetch_images( 'slideshow-comp' );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'No images found for this category.', $response['data']['message'] );
	}

	public function test_fetched_images_are_found_under_the_competitions_own_slug(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$entry_id = $this->add_entry();
		$folder   = wp_upload_dir()['basedir'] . '/competitions/slideshow-comp/colour';
		wp_mkdir_p( $folder );
		$this->written_files[] = $folder . '/entry-' . $this->member_id . '.jpg';
		file_put_contents( end( $this->written_files ), 'full' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$response = $this->fetch_images( 'another-comp' );

		$this->assertTrue( $response['success'] );
		$this->assertSame( $entry_id, (int) $response['data']['images'][0]['id'] );
		$this->assertStringContainsString( '/photocomp-image/' . $entry_id . '/?v=', $response['data']['images'][0]['url'] );
	}

	public function test_slideshow_payload_has_no_member_slug(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$this->add_entry();
		( new Images_Repository() )->create(
			array(
				'competition_id' => $this->competition_id,
				'member_id'      => $this->member_id,
				'category'       => 'colour',
				'filename'       => 'jane-murphy-colour.jpg',
			)
		);
		$folder = wp_upload_dir()['basedir'] . '/competitions/slideshow-comp/colour';
		wp_mkdir_p( $folder );
		$this->written_files[] = $folder . '/jane-murphy-colour.jpg';
		file_put_contents( end( $this->written_files ), 'full' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$response = $this->fetch_images( 'slideshow-comp' );
		$html     = $this->shortcode->render(
			array(
				'competition' => 'slideshow-comp',
				'category'    => 'colour',
			)
		);

		$this->assertTrue( $response['success'] );
		$this->assertStringNotContainsString( 'jane-murphy', wp_json_encode( $response ) );
		$this->assertStringNotContainsString( 'jane-murphy', $html );
		$this->assertStringContainsString( 'photocomp-image', $html );
	}

	/**
	 * WordPress loads its icon font only for people who are logged in, so other
	 * visitors saw an empty circle for the X button (#479).
	 */
	public function test_a_visitors_page_loads_the_icon_on_the_exit_button(): void {
		$this->write_entry_files( $this->add_entry() );
		wp_set_current_user( 0 );
		$GLOBALS['wp_styles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Start with nothing loaded.

		$html   = $this->shortcode->render(
			array(
				'competition' => 'slideshow-comp',
				'category'    => 'colour',
			)
		);
		$styles = get_echo( array( wp_styles(), 'do_items' ) );

		$GLOBALS['wp_styles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Drop what this test loaded.
		$this->assertStringContainsString( 'dashicons-no-alt', $html );
		$this->assertMatchesRegularExpression( '#/dashicons(\.min)?\.css#', $styles );
	}

	public function test_a_finalised_slideshow_counts_by_run_position_gaps_included(): void {
		$images = new Images_Repository();
		$folder = wp_upload_dir()['basedir'] . '/competitions/slideshow-comp/colour';
		wp_mkdir_p( $folder );
		foreach ( array( 1, 2 ) as $n ) {
			$this->add_entry( $n );
			$this->written_files[] = $folder . '/entry-' . $this->member_id . '.jpg';
			file_put_contents( end( $this->written_files ), 'full' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		$workflow = new Competition_Workflow();
		$workflow->close_uploads( $this->competition_id );
		$workflow->finalise_entries( $this->competition_id );
		$competition = ( new Competitions_Repository() )->find( $this->competition_id );
		$images->update_entry_status( (int) $workflow->in_run( $competition, 'colour' )[0]->id, 'disqualified' );

		$html = $this->shortcode->render(
			array(
				'competition' => 'slideshow-comp',
				'category'    => 'colour',
			)
		);

		preg_match( '/data-images="([^"]*)"/', $html, $match );
		$slides = json_decode( html_entity_decode( $match[1] ), true );
		$this->assertSame( array( 2 ), array_column( $slides, 'position' ) );
		$this->assertStringContainsString( '<span class="total-images">2</span>', $html );
	}

	public function test_score_slides_follow_the_run_order_grade_by_grade_in_each_category(): void {
		$low      = $this->add_scored_entry( 'colour', 'Low', 'beginner', array( 5 ) );
		$high     = $this->add_scored_entry( 'colour', 'High', 'beginner', array( 9, 8 ) );
		$advanced = $this->add_scored_entry( 'colour', 'Pro', 'advanced', array( 9, 8 ) );
		$unscored = $this->add_scored_entry( 'mono', 'Unscored', 'beginner', array() );
		$this->finish_voting(
			array(
				'colour' => array( $advanced => 1, $low => 2, $high => 3 ),
				'mono'   => array( $unscored => 1 ),
			)
		);

		$response = $this->fetch_score_slides();

		$this->assertTrue( $response['success'] );
		$this->assertSame(
			array(
				array( $low, 5, 'Colour', 'Beginner' ),
				array( $high, 17, 'Colour', 'Beginner' ),
				array( $advanced, 17, 'Colour', 'Advanced' ),
				array( $unscored, 0, 'Mono', 'Beginner' ),
			),
			array_map(
				fn( $slide ) => array( (int) $slide['id'], $slide['score'], $slide['category'], $slide['grade'] ),
				$response['data']['images']
			)
		);
	}

	public function test_score_slides_never_name_the_member_outside_an_interclub_competition(): void {
		$entry = $this->add_scored_entry( 'colour', 'Jane Murphy', 'beginner', array( 9 ) );
		$this->finish_voting( array( 'colour' => array( $entry => 1 ) ) );

		$response = $this->fetch_score_slides();

		$this->assertSame( 9, $response['data']['images'][0]['score'] );
		$this->assertStringNotContainsString( 'Jane Murphy', wp_json_encode( $response ) );
	}

	public function test_score_slides_name_an_interclub_entrys_club_and_never_its_photographer(): void {
		$entry = $this->add_scored_entry( 'colour', 'Lee Camera Club', 'beginner', array( 9 ) );
		( new Images_Repository() )->update_photographer( $entry, 'Jane Murphy' );
		$this->finish_voting( array( 'colour' => array( $entry => 1 ) ), array( 'interclub' => array( 'enabled' => true ) ) );

		$response = $this->fetch_score_slides();

		$this->assertSame( 'Lee Camera Club', $response['data']['images'][0]['author'] );
		$this->assertStringNotContainsString( 'Jane Murphy', wp_json_encode( $response ) );
	}

	public function test_score_slides_are_refused_while_a_category_takes_votes(): void {
		$done   = $this->add_scored_entry( 'colour', 'Jane', 'beginner', array( 9 ) );
		$voting = $this->add_scored_entry( 'mono', 'John', 'beginner', array( 8 ) );
		$this->finish_voting(
			array(
				'colour' => array( $done => 1 ),
				'mono'   => array( $voting => 1 ),
			),
			array(),
			array( 'mono' => Competition_Workflow::STAGE_VOTING )
		);

		$response = $this->fetch_score_slides();

		$this->assertFalse( $response['success'] );
		$this->assertArrayNotHasKey( 'images', $response['data'] );
	}

	public function test_score_slides_are_refused_to_someone_who_cannot_manage_competitions(): void {
		$entry = $this->add_scored_entry( 'colour', 'Jane', 'beginner', array( 9 ) );
		$this->finish_voting( array( 'colour' => array( $entry => 1 ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$response = $this->fetch_score_slides();

		$this->assertFalse( $response['success'] );
		$this->assertArrayNotHasKey( 'images', $response['data'] );
	}

	/**
	 * The Critique slideshow before and after results are published, with one image a judge wrote about and one nobody did.
	 *
	 * @testWith ["critique"]
	 *           ["done"]
	 *
	 * @param string $stage The category's stage.
	 */
	public function test_the_critique_slideshow_shows_what_judges_wrote_without_saying_who( string $stage ): void {
		list( $written, $bare ) = $this->write_critique( $stage );

		$response = $this->fetch_images( 'slideshow-comp', array( 'critiques' => '1' ) );

		$this->assertTrue( $response['success'] );
		$critiques = array_column( $response['data']['images'], 'critiques', 'id' );
		$this->assertSame( array( '<b>Lovely</b> light' ), $critiques[ $written ] );
		$this->assertSame( array(), $critiques[ $bare ] );
		$this->assertStringNotContainsString( 'Judy', wp_json_encode( $response ) );
		$this->assertSame( array( 'id', 'url', 'random_number', 'position', 'critiques' ), array_keys( $response['data']['images'][0] ), 'and nothing else' );
	}

	/**
	 * @testWith ["not_started"]
	 *           ["voting"]
	 *           ["slideshow_shown"]
	 *
	 * @param string $stage The category's stage.
	 */
	public function test_critiques_are_refused_until_voting_has_closed_in_the_category( string $stage ): void {
		$this->write_critique( $stage );

		$response = $this->fetch_images( 'slideshow-comp', array( 'critiques' => '1' ) );

		$this->assertFalse( $response['success'] );
		$this->assertStringNotContainsString( 'Lovely', wp_json_encode( $response ) );
	}

	public function test_no_other_slideshow_has_critiques(): void {
		$this->write_critique( Competition_Workflow::STAGE_DONE );

		$this->assertStringNotContainsString( 'Lovely', wp_json_encode( $this->fetch_images( 'slideshow-comp' ) ) );
		$this->assertStringNotContainsString( 'Lovely', wp_json_encode( $this->fetch_score_slides() ) );
	}

	public function test_the_critique_slideshow_is_as_before_when_judges_dont_write_critiques(): void {
		$this->write_critique( Competition_Workflow::STAGE_VOTING, false );

		$this->assertSame( $this->fetch_images( 'slideshow-comp' ), $this->fetch_images( 'slideshow-comp', array( 'critiques' => '1' ) ) );
	}

	/**
	 * Two colour entries in a judged competition, the first with a critique from a judge called Judy.
	 *
	 * @param string $stage   The category's stage.
	 * @param bool   $setting Whether judges write critiques.
	 * @return int[] The entries' IDs.
	 */
	private function write_critique( string $stage, bool $setting = true ): array {
		$ids = array( $this->add_entry( 1 ), $this->add_entry( 2 ) );
		array_map( array( $this, 'write_entry_files' ), $ids );

		$this->finish_voting(
			array( 'colour' => array_combine( $ids, array( 1, 2 ) ) ),
			array(
				'voting' => array(
					'auth_mode'         => 'judges',
					'written_critiques' => $setting,
				),
			),
			array( 'colour' => $stage )
		);
		$judge = ( new Judges_Repository() )->create( 'Judy', 'judy@example.com' );
		( new Votes_Repository() )->create_judge_ballot( $this->competition_id, 'colour', $judge, array_fill_keys( $ids, 4 ), array( $ids[0] => '<b>Lovely</b> light' ) );

		return $ids;
	}

	/**
	 * Add an entry with a file and votes.
	 *
	 * @param string $category Category slug.
	 * @param string $name     Member or club name.
	 * @param string $grade    Grade slug.
	 * @param int[]  $scores   Votes.
	 * @return int Entry ID.
	 */
	private function add_scored_entry( string $category, string $name, string $grade, array $scores ): int {
		$entry_id = Entry_Fixtures::insert_scored_entry( $this->competition_id, $category, $name, $grade, $scores );
		$this->write_entry_files( $entry_id );

		return $entry_id;
	}

	/**
	 * Finalise the entries in a chosen order and finish every category.
	 *
	 * @param array<string, array<int, int>> $run      Category slug => entry ID => run position.
	 * @param array<string, mixed>           $settings Competition settings besides its categories.
	 * @param array<string, string>          $stages   Category slug => stage, for any that isn't done.
	 */
	private function finish_voting( array $run, array $settings = array(), array $stages = array() ): void {
		$competitions = new Competitions_Repository();
		$competitions->update(
			$this->competition_id,
			array(
				'settings' => $settings + array(
					'categories' => array(
						array( 'slug' => 'colour', 'label' => 'Colour', 'quota' => 1 ),
						array( 'slug' => 'mono', 'label' => 'Mono', 'quota' => 1 ),
					),
				),
			)
		);
		$competitions->save_workflow(
			$this->competition_id,
			array(
				'uploads_closed' => true,
				'finalised'      => true,
				'run'            => $run,
				'stages'         => $stages + array_fill_keys( array_keys( $run ), Competition_Workflow::STAGE_DONE ),
			)
		);
	}

	/**
	 * Ask for the score slideshow's slides as Voting Controls does.
	 *
	 * @return array<string, mixed>
	 */
	private function fetch_score_slides(): array {
		return $this->call_ajax(
			'handle_get_score_slides',
			array(
				'nonce'          => wp_create_nonce( 'photo_comp_admin_slideshow' ),
				'competition_id' => (string) $this->competition_id,
			)
		);
	}

	/**
	 * Add a colour entry with no files.
	 *
	 * @param int $n Which entrant, for a test with several.
	 * @return int Entry ID.
	 */
	private function add_entry( int $n = 1 ): int {
		$this->member_id = (int) ( new Members_Repository() )->create(
			array(
				'name'   => 'Slide Entrant ' . $n,
				'email'  => 'slide' . $n . '@example.com',
				'grade'  => 'beginner',
				'active' => 1,
			)
		);

		$this->entry_id = Entry_Fixtures::insert_entry( $this->competition_id, 'colour', $this->member_id, array() );

		return $this->entry_id;
	}

	/**
	 * Call the slideshow's image fetch as the admin screen does, and decode its JSON.
	 *
	 * @param string                $posted_slug Competition slug the browser sends.
	 * @param array<string, string> $extra       Anything else it sends.
	 * @return array<string, mixed>
	 */
	private function fetch_images( string $posted_slug, array $extra = array() ): array {
		return $this->call_ajax(
			'handle_get_images',
			$extra + array(
				'nonce'            => wp_create_nonce( 'photo_comp_admin_slideshow' ),
				'competition_id'   => (string) $this->competition_id,
				'competition_slug' => $posted_slug,
				'category'         => 'colour',
			)
		);
	}

	/**
	 * Post to one of the slideshow's AJAX handlers and decode its JSON.
	 *
	 * @param string                $handler Method name.
	 * @param array<string, string> $posted  Posted values.
	 * @return array<string, mixed>
	 */
	private function call_ajax( string $handler, array $posted ): array {
		$_POST    = $posted;
		$_REQUEST = $_POST;

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'get_wp_die_handler' ) );

		ob_start();
		try {
			$this->shortcode->$handler();
		} catch ( WPDieException $e ) {
			unset( $e );
		}

		return json_decode( (string) ob_get_clean(), true );
	}
}
