<?php
/**
 * Tests for the Export screen's originals ZIP.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Export_Screen;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Actor;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Tests\Photo_Uploads;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use ZipArchive;

/**
 * @covers \PhotoCompetitionManager\Admin\Export_Screen
 */
class Export_Screen_Test extends Admin_Controller_Test_Case {

	use Photo_Uploads;

	/**
	 * Competition whose entries are removed in tearDown.
	 *
	 * @var int
	 */
	private $competition_id = 0;

	public function set_up(): void {
		parent::set_up();

		$this->accept_temp_files_as_uploads();
	}

	public function tear_down(): void {
		if ( $this->competition_id ) {
			( new Entries() )->remove_competition_entries( Actor::admin(), $this->competition_id );
		}

		$this->remove_tmp_files();

		parent::tear_down();
	}

	/**
	 * A vote row as the votes repository returns it.
	 *
	 * @param int         $image_id Entry ID.
	 * @param int         $score    Score.
	 * @param string|null $name     Voter name, for a password vote.
	 * @param int|null    $token_id Voting token ID, for a voting-link vote.
	 * @return object
	 */
	private function vote( int $image_id, int $score, ?string $name, ?int $token_id = null ): object {
		return (object) array(
			'image_id'        => $image_id,
			'category'        => 'colour',
			'voter_name'      => $name,
			'voting_token_id' => $token_id,
			'score'           => $score,
		);
	}

	public function test_each_voter_gets_their_own_row_in_the_votes_csv(): void {
		$images = array();
		foreach ( array( 11 => 1, 12 => 2 ) as $id => $random_number ) {
			$images[] = (object) array(
				'id'            => $id,
				'random_number' => $random_number,
				'category'      => 'colour',
				'member_id'     => 0,
			);
		}
		$votes = array(
			$this->vote( 11, 3, 'Ann' ),
			$this->vote( 12, 5, 'Ann' ),
			$this->vote( 11, 4, null, 5 ),
			$this->vote( 12, 2, null, 5 ),
			$this->vote( 11, 1, null, 9 ),
			$this->vote( 12, 6, null, 9 ),
		);

		$this->assertSame(
			array(
				array( 'Category: colour' ),
				array( 'Voter', 'Image #1', 'Image #2' ),
				array( 'Ann', 3, 5 ),
				array( 'Token #5', 4, 2 ),
				array( 'Token #9', 1, 6 ),
				array( '' ),
			),
			( new Export_Screen() )->votes_csv_rows( $votes, $images )
		);
	}

	public function test_each_of_a_members_images_in_a_category_gets_its_own_votes_csv_column(): void {
		// Jane's images 22 and 21 share number 7, so their headers name the file; number 3 has one image.
		$jane   = $this->create_member();
		$images = array();
		foreach ( array( 22 => 7, 23 => 3, 21 => 7 ) as $id => $random_number ) {
			$images[] = (object) array(
				'id'            => $id,
				'random_number' => $random_number,
				'category'      => 'colour',
				'member_id'     => $jane,
				'filename'      => 'neutral-' . $id . '.jpg',
			);
		}
		$votes = array(
			$this->vote( 21, 5, 'Ann' ),
			$this->vote( 22, 7, 'Ann' ),
			$this->vote( 23, 9, 'Ann' ),
			$this->vote( 22, 6, 'Bob' ),
		);

		$this->assertSame(
			array(
				array( 'Category: colour' ),
				array( 'Voter', 'Image #3', 'Image #7a (jane-doe-colour-21.jpg)', 'Image #7b (jane-doe-colour-22.jpg)' ),
				array( 'Ann', 9, 5, 7 ),
				array( 'Bob', '', '', 6 ),
				array( '' ),
			),
			( new Export_Screen() )->votes_csv_rows( $votes, $images )
		);
	}

	public function test_a_number_split_in_one_category_has_the_same_columns_in_every_category(): void {
		// Jane has two colour images and one mono image.
		$jane   = $this->create_member();
		$images = array();
		foreach ( array( 21 => 'colour', 22 => 'colour', 23 => 'mono' ) as $id => $category ) {
			$images[] = (object) array(
				'id'            => $id,
				'random_number' => 7,
				'category'      => $category,
				'member_id'     => $jane,
				'filename'      => 'neutral-' . $id . '.jpg',
			);
		}
		$mono = $this->vote( 23, 8, 'Ann' );

		$mono->category = 'mono';

		$this->assertSame(
			array(
				array( 'Category: colour' ),
				array( 'Voter', 'Image #7a (jane-doe-colour-21.jpg)', 'Image #7b (jane-doe-colour-22.jpg)' ),
				array( 'Ann', 5, 6 ),
				array( '' ),
				array( 'Category: mono' ),
				array( 'Voter', 'Image #7a (jane-doe-mono-23.jpg)', 'Image #7b' ),
				array( 'Ann', 8, 0 ),
				array( '' ),
			),
			( new Export_Screen() )->votes_csv_rows( array( $this->vote( 21, 5, 'Ann' ), $this->vote( 22, 6, 'Ann' ), $mono ), $images )
		);
	}

	public function test_every_judge_gets_their_own_row_in_the_votes_csv(): void {
		$judges = new \PhotoCompetitionManager\Repository\Judges_Repository();
		$ann    = $judges->create( 'Ann', 'ann@example.com' );
		$bob    = $judges->create( 'Bob', 'bob@example.com' );
		$gone   = $judges->create( 'Cat', 'cat@example.com' );
		$judges->delete( $gone );

		$image  = (object) array(
			'id'            => 11,
			'random_number' => 1,
			'category'      => 'colour',
			'member_id'     => 0,
		);
		$judged = function ( int $judge_id, int $score ): object {
			$vote           = $this->vote( 11, $score, null );
			$vote->judge_id = $judge_id;
			return $vote;
		};

		// Judge rows sort by ID as text, so compare without caring about order.
		$this->assertEqualsCanonicalizing(
			array(
				array( 'Category: colour' ),
				array( 'Voter', 'Image #1' ),
				array( 'Judge: Ann', 7 ),
				array( 'Judge: Bob', 8 ),
				array( 'Former judge #' . $gone, 9 ),
				array( '' ),
			),
			( new Export_Screen() )->votes_csv_rows( array( $judged( $bob, 8 ), $judged( $ann, 7 ), $judged( $gone, 9 ) ), array( $image ) )
		);
	}

	public function test_an_archived_competitions_votes_export_as_before_it_was_archived(): void {
		$this->competition_id = $this->create_competition();
		$entry_id             = ( new Entries() )->add( Actor::admin(), $this->competition_id, $this->create_member(), 'colour', $this->photo( array( 200, 0, 0 ) ) );
		$this->assertIsInt( $entry_id );
		$votes = new Votes_Repository();
		$votes->create_ballot( $this->competition_id, 'colour', 'Ann', array( $entry_id => 7 ) );
		$votes->create_ballot( $this->competition_id, 'colour', 'Bob', array( $entry_id => 4 ) );
		$random_number = (int) ( new Images_Repository() )->find( $entry_id )->random_number;

		$this->assertNotWPError( ( new Competitions_Repository() )->archive( $this->competition_id ) );
		$export = ( new Export_Screen() )->votes_export( $this->competition_id );

		$this->assertSame( 'votes-export-comp.csv', $export['filename'] );
		$this->assertSame(
			array(
				array( 'Category: colour' ),
				array( 'Voter', 'Image #' . $random_number ),
				array( 'Ann', 7 ),
				array( 'Bob', 4 ),
				array( '' ),
			),
			$export['rows']
		);
	}

	public function test_exporting_a_competition_without_votes_says_there_are_none(): void {
		$this->competition_id = $this->create_competition();
		$this->set_post(
			array(
				'action'         => 'export_votes',
				'competition_id' => $this->competition_id,
			)
		);
		$this->set_post_nonce( 'photo_competition_export_votes', 'photo_competition_export_nonce' );

		$screen = new Export_Screen();
		$screen->handle_actions();
		ob_start();
		$screen->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'setting-error-no_votes', $html );
	}

	public function test_a_competition_whose_only_votes_are_on_a_disqualified_entry_has_none_to_export(): void {
		$this->competition_id = $this->create_competition();
		$entries              = new Entries();
		$entry_id             = $entries->add( Actor::admin(), $this->competition_id, $this->create_member(), 'colour', $this->photo( array( 200, 0, 0 ) ) );
		$this->assertIsInt( $entry_id );
		( new Votes_Repository() )->create_ballot( $this->competition_id, 'colour', 'Ann', array( $entry_id => 7 ) );
		$this->assertTrue( $entries->set_entry_status( Actor::admin(), $this->competition_id, $entry_id, 'disqualified' ) );

		$this->assertNull( ( new Export_Screen() )->votes_export( $this->competition_id ) );
	}

	public function test_exporting_a_large_original_puts_the_full_size_file_in_the_zip(): void {
		$this->competition_id = $this->create_competition();
		$entries              = new Entries();

		// Wider than WordPress's 2560px threshold, so the attachment's file is a -scaled copy.
		$entry_id = $entries->add( Actor::admin(), $this->competition_id, $this->create_member(), 'colour', $this->photo( array( 200, 0, 0 ), 2600, 20 ) );
		$this->assertIsInt( $entry_id );
		$full_size = wp_get_original_image_path( (int) ( new Images_Repository() )->find( $entry_id )->original_attachment_id );

		$zip_path          = ( new Export_Screen() )->build_originals_zip( $this->competition_id, $entries->originals( $this->competition_id ) );
		$this->tmp_files[] = $zip_path;

		$zip = new ZipArchive();
		$this->assertTrue( $zip->open( $zip_path ) );
		$this->assertSame( 1, $zip->numFiles );
		$this->assertSame( filesize( $full_size ), $zip->statIndex( 0 )['size'] );
		$zip->close();
	}

	public function test_the_originals_zip_names_each_file_after_its_entrant_category_and_entry(): void {
		$this->competition_id = $this->create_competition( 2 );
		$member_id            = $this->create_member();
		$entries              = new Entries();
		$first                = $entries->add( Actor::admin(), $this->competition_id, $member_id, 'colour', $this->photo( array( 200, 0, 0 ) ) );
		$second               = $entries->add( Actor::admin(), $this->competition_id, $member_id, 'colour', $this->photo( array( 0, 0, 200 ) ) );

		$zip_path          = ( new Export_Screen() )->build_originals_zip( $this->competition_id, $entries->originals( $this->competition_id ) );
		$this->tmp_files[] = $zip_path;

		$zip = new ZipArchive();
		$this->assertTrue( $zip->open( $zip_path ) );
		$this->assertEqualsCanonicalizing(
			array( "jane-doe-colour-{$first}.jpg", "jane-doe-colour-{$second}.jpg" ),
			array( $zip->getNameIndex( 0 ), $zip->getNameIndex( 1 ) )
		);
		$zip->close();
	}

	public function test_each_originals_zip_is_a_new_file_outside_uploads_where_the_site_cant_serve_it(): void {
		$this->competition_id = $this->create_competition();
		$originals            = array( 11 => $this->original( 'original.jpg' ) );
		$screen               = new Export_Screen();

		$first             = $screen->build_originals_zip( $this->competition_id, $originals );
		$this->tmp_files[] = $first;
		$second            = $screen->build_originals_zip( $this->competition_id, $originals );
		$this->tmp_files[] = $second;

		$this->assertIsString( $first );
		$this->assertFileExists( $first );
		$this->assertStringStartsNotWith( wp_upload_dir()['basedir'], $first );
		$this->assertNotSame( $first, $second );
	}

	public function test_the_originals_zip_is_deleted_when_the_request_ends_even_if_the_download_never_finished(): void {
		$this->competition_id = $this->create_competition();
		// Only this test's cleanup runs at the simulated end of the request; the test case restores the hooks.
		remove_all_actions( 'shutdown' );

		$zip_path          = ( new Export_Screen() )->build_originals_zip( $this->competition_id, array( 11 => $this->original( 'original.jpg' ) ) );
		$this->tmp_files[] = $zip_path;
		$this->assertFileExists( $zip_path );

		// A cancelled download, a timeout or a fatal error all end the request here, as does exit after streaming.
		do_action( 'shutdown' );

		$this->assertFileDoesNotExist( $zip_path );
	}

	public function test_an_original_that_cant_be_added_fails_the_zip(): void {
		$this->competition_id = $this->create_competition();
		$missing              = wp_upload_dir()['basedir'] . '/2026/09/gone-original.jpg';

		$result = ( new Export_Screen() )->build_originals_zip( $this->competition_id, array( 11 => array( 'path' => $missing, 'name' => 'gone.jpg' ) ) );

		$this->assertWPError( $result );
		$this->assertSame( 'zip_failed', $result->get_error_code() );
	}

	public function test_an_original_that_cant_be_read_fails_the_zip(): void {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Root can read a file with no permissions.' );
		}

		$this->competition_id = $this->create_competition();
		$locked               = $this->original( 'locked.jpg' );
		chmod( $locked['path'], 0 );

		try {
			if ( is_readable( $locked['path'] ) ) {
				// Docker Desktop's shared folders on macOS let the owner read a mode-0 file.
				$this->markTestSkipped( 'This file system ignores file permissions.' );
			}
			$result = ( new Export_Screen() )->build_originals_zip( $this->competition_id, array( 11 => $locked ) );
		} finally {
			chmod( $locked['path'], 0644 );
		}

		$this->assertWPError( $result );
		$this->assertSame( 'zip_failed', $result->get_error_code() );
	}

	public function test_a_competition_without_originals_has_nothing_to_export(): void {
		$this->competition_id = $this->create_competition();
		$this->set_post(
			array(
				'action'         => 'export_originals',
				'competition_id' => $this->competition_id,
			)
		);
		$this->set_post_nonce( 'photo_competition_export_originals', 'photo_competition_export_nonce' );

		$this->expectException( \WPDieException::class );
		$this->expectExceptionMessage( 'No original images found for this competition.' );
		( new Export_Screen() )->handle_actions();
	}

	public function test_export_and_delete_is_refused_before_the_zip_while_a_category_is_accepting_votes(): void {
		$this->competition_id = $this->create_competition();
		$entry_id             = ( new Entries() )->add( Actor::admin(), $this->competition_id, $this->create_member(), 'colour', $this->photo( array( 200, 0, 0 ) ) );
		$this->assertIsInt( $entry_id );
		$original = get_attached_file( (int) ( new Images_Repository() )->find( $entry_id )->original_attachment_id );
		Workflow_Fixtures::set_stage( $this->competition_id, 'colour', Competition_Workflow::STAGE_VOTING );

		// Building the ZIP is too late: the download would start and the refusal couldn't be shown.
		$temp_files = scandir( get_temp_dir() );

		$this->set_post(
			array(
				'action'              => 'export_originals',
				'competition_id'      => $this->competition_id,
				'delete_after_export' => '1',
			)
		);
		$this->set_post_nonce( 'photo_competition_export_originals', 'photo_competition_export_nonce' );

		try {
			( new Export_Screen() )->handle_actions();
			$this->fail( 'Expected the export to be refused.' );
		} catch ( \WPDieException $e ) {
			$this->assertStringContainsString( 'accepting votes', $e->getMessage() );
		}

		$this->assertSame( $temp_files, scandir( get_temp_dir() ), 'The ZIP was built before the refusal.' );
		$this->assertFileExists( $original );
	}

	/**
	 * A JPEG in a month folder under uploads, removed in tear_down.
	 *
	 * @param string $filename File name.
	 * @return array{path: string, name: string} As Entries::originals() gives each original.
	 */
	private function original( string $filename ): array {
		$directory = wp_upload_dir()['basedir'] . '/2026/09';
		wp_mkdir_p( $directory );

		$path              = $directory . '/' . $filename;
		$this->tmp_files[] = $path;
		copy( $this->photo( array( 200, 0, 0 ) )['tmp_name'], $path );

		return array(
			'path' => $path,
			'name' => $filename,
		);
	}

	/**
	 * Create a competition with a colour category.
	 *
	 * @param int $quota Images each member may enter.
	 * @return int Competition ID.
	 */
	private function create_competition( int $quota = 1 ): int {
		return (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'     => 'Export Comp',
				'slug'      => 'export-comp',
				'open_date' => '2020-01-01 00:00:00',
				'settings'  => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => $quota,
						),
					),
				),
			)
		);
	}

	/**
	 * @return int Member ID.
	 */
	private function create_member(): int {
		return (int) ( new Members_Repository() )->create(
			array(
				'name'  => 'Jane Doe',
				'email' => 'jane@example.com',
				'grade' => 'beginner',
			)
		);
	}
}
