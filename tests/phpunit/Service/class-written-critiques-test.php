<?php
/**
 * Tests for the critiques judges write, from the draft ballot to their deletion.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Frontend\Archive_Shortcode;
use PhotoCompetitionManager\Frontend\Results_Shortcode;
use PhotoCompetitionManager\Frontend\Top3_Shortcode;
use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Draft_Scores_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Logs_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Actor;
use PhotoCompetitionManager\Service\Ballots;
use PhotoCompetitionManager\Service\Competition_Archive;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Service\Judge_Deletion;
use PhotoCompetitionManager\Service\Judge_Voter;
use PhotoCompetitionManager\Service\Member_Deletion;
use PhotoCompetitionManager\Service\Public_Results;
use PhotoCompetitionManager\Service\Written_Critiques;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Tests\Entry_Files;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_UnitTestCase;

/**
 * A judge writes them with their scores, and they last as long as the votes they came with.
 */
class Written_Critiques_Test extends WP_UnitTestCase {

	use Entry_Files;

	/**
	 * @var Ballots
	 */
	private $ballots;

	/**
	 * @var object
	 */
	private $competition;

	/**
	 * The category's two entries.
	 *
	 * @var int[]
	 */
	private $images = array();

	/**
	 * The entries' members, in the same order.
	 *
	 * @var int[]
	 */
	private $members = array();

	/**
	 * @var Judge_Voter
	 */
	private $judge;

	public function setUp(): void {
		parent::setUp();

		$id = (int) ( new Competitions_Repository() )->create(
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

		foreach ( array( 'Ann', 'Bob' ) as $name ) {
			$member_id       = Member_Fixtures::insert_with_grade( $name, strtolower( $name ) . '@example.com', 'beginner' );
			$this->members[] = $member_id;
			$this->images[]  = Entry_Fixtures::insert_entry( $id, 'colour', $member_id, array() );
		}
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_VOTING );

		$this->ballots     = new Ballots();
		$this->competition = ( new Competitions_Repository() )->find( $id );
		$this->judge       = $this->judge( 'jo@example.com' );
	}

	public function tearDown(): void {
		$this->remove_entry_files();

		parent::tearDown();
	}

	private function judge( string $email ): Judge_Voter {
		$judge_id = ( new Judges_Repository() )->create( 'Judge ' . $email, $email );

		return $this->ballots->judge_voter( $this->competition, ( new Competition_Judges_Repository() )->assign( (int) $this->competition->id, $judge_id ) );
	}

	/**
	 * Turn critiques off under the competition, as only an untouched one can be.
	 */
	private function turn_off(): void {
		$settings                                = Competition_Settings::parse( $this->competition->settings );
		$settings['voting']['written_critiques'] = false;
		$this->competition->settings             = Competition_Settings::encode( $settings );
	}

	private function write( int $image_id, string $critique ): void {
		$this->assertTrue( $this->ballots->save_draft_critique( $this->competition, 'colour', $this->judge, $image_id, $critique ) );
	}

	/**
	 * The critiques in the judge's draft.
	 *
	 * @return array<int, string> Image ID => critique.
	 */
	private function draft(): array {
		return $this->ballots->draft_critiques( $this->competition, 'colour', $this->judge );
	}

	/**
	 * Cast a ballot scoring both images.
	 *
	 * @param array<int, string>        $critiques Image ID => critique.
	 * @param array<int, string[]>|null $seen      Image ID => the critiques the page knows may be saved.
	 * @param Judge_Voter|null          $judge     Whose; the test's judge by default.
	 * @return true|\WP_Error
	 */
	private function cast( array $critiques, ?array $seen = null, ?Judge_Voter $judge = null ) {
		return $this->ballots->cast( $this->competition, 'colour', $judge ?? $this->judge, array_fill_keys( $this->images, '4' ), null, $critiques, $seen );
	}

	/**
	 * What was written about each image.
	 *
	 * @return array<int, string[]> Image ID => critiques.
	 */
	private function written(): array {
		return ( new Written_Critiques() )->for_images( $this->images );
	}

	public function test_a_draft_keeps_the_latest_critique_whether_or_not_its_image_has_a_score(): void {
		list( $one, $two ) = $this->images;

		$this->write( $one, 'First thoughts' );
		$this->write( $one, "  Lovely light.\r\n\r\nShot below f<2.8 & <b>sharp</b>  " );
		$this->write( $two, 'To be cleared' );
		$this->write( $two, '' );

		$expected = array( $one => "Lovely light.\n\nShot below f<2.8 & <b>sharp</b>" );
		$this->assertSame( $expected, $this->draft(), 'kept as typed, as plain text' );
		$this->assertSame( array(), $this->ballots->draft( $this->competition, 'colour', $this->judge ), 'no score' );

		$this->assertTrue( $this->ballots->save_draft( $this->competition, 'colour', $this->judge, $one, '5' ) );
		$this->assertSame( $expected, $this->draft(), 'scored' );
		$this->assertTrue( $this->ballots->save_draft( $this->competition, 'colour', $this->judge, $one, '' ) );
		$this->assertSame( $expected, $this->draft(), 'score cleared' );
	}

	public function test_a_critique_isnt_counted_as_a_scored_image(): void {
		$this->write( $this->images[0], 'Lovely light' );

		$this->assertSame( 0, array_sum( $this->ballots->draft_progress( $this->competition, 'colour' )['scored'] ) );
	}

	public function test_a_critique_can_be_up_to_1000_characters(): void {
		$one     = $this->images[0];
		$longest = str_repeat( 'é', 1000 );
		$this->write( $one, $longest );

		$refused = $this->ballots->save_draft_critique( $this->competition, 'colour', $this->judge, $one, $longest . 'é' );
		$this->assertWPError( $refused );
		$this->assertSame( 'critique_too_long', $refused->get_error_code() );
		$this->assertSame( array( $one => $longest ), $this->draft() );

		$refused = $this->cast( array( $one => $longest . 'é' ) );
		$this->assertWPError( $refused );
		$this->assertSame( 'critique_too_long', $refused->get_error_code() );
		$this->assertFalse( $this->ballots->has_cast( $this->competition, 'colour', $this->judge ) );
		$this->assertSame( array( $one => $longest ), $this->draft(), 'the draft is kept' );

		$this->assertTrue( $this->cast( array( $one => $longest ) ) );
	}

	/**
	 * A ballot's critiques are the ones the page posted, some or none.
	 */
	public function test_casting_keeps_the_critiques_posted_and_ends_the_draft(): void {
		list( $one, $two ) = $this->images;
		$this->write( $one, 'Draft' );

		$this->assertTrue(
			$this->cast(
				array(
					$one => 'Final',
					$two => '  ',
				)
			)
		);
		$this->assertTrue( $this->cast( array(), null, $this->judge( 'quiet@example.com' ) ) );

		$this->assertSame( array( $one => array( 'Final' ) ), $this->written() );
		$this->assertSame( array(), $this->draft() );
		$refused = $this->ballots->save_draft_critique( $this->competition, 'colour', $this->judge, $one, 'Changed my mind' );
		$this->assertWPError( $refused );
		$this->assertSame( 'already_cast', $refused->get_error_code() );
	}

	/**
	 * Critiques and scores are saved together or not at all.
	 */
	public function test_a_ballot_that_cant_be_saved_keeps_the_draft_and_no_critiques(): void {
		global $wpdb;
		$this->write( $this->images[0], 'Draft' );
		$break = fn( $query ) => preg_match( '/^INSERT INTO `\w+photocomp_votes`/', $query ) ? 'INSERT INTO no_such_table_pcm' : $query;
		add_filter( 'query', $break );
		$errors = $wpdb->suppress_errors();

		$result = $this->cast( array( $this->images[0] => 'Draft' ) );

		$wpdb->suppress_errors( $errors );
		remove_filter( 'query', $break );
		$this->assertWPError( $result );
		$this->assertSame( array(), $this->written() );
		$this->assertSame( array( $this->images[0] => 'Draft' ), $this->draft() );
	}

	public function test_critiques_are_refused_or_ignored_while_the_setting_is_off(): void {
		$one = $this->images[0];
		$this->turn_off();

		$refused = $this->ballots->save_draft_critique( $this->competition, 'colour', $this->judge, $one, 'Hello' );
		$this->assertWPError( $refused );
		$this->assertSame( 'critiques_off', $refused->get_error_code() );

		$this->assertTrue( $this->cast( array( $one => 'Hello' ) ) );
		$this->assertSame( array(), $this->written() );
	}

	/**
	 * A page left open on one device doesn't have what was written on another since.
	 *
	 * @dataProvider critiques_changed_on_another_device
	 *
	 * @param string   $saved  The first image's critique, saved on the other device.
	 * @param string   $posted Its critique on the page being submitted.
	 * @param string[] $seen   The critiques the page knows were saved for it.
	 * @param bool     $casts  Whether the ballot is cast.
	 */
	public function test_a_ballot_is_refused_when_another_device_saved_a_critique_the_page_never_had( string $saved, string $posted, array $seen, bool $casts ): void {
		list( $one, $two ) = $this->images;
		$this->write( $one, 'Old' );
		$this->write( $one, $saved );

		$result = $this->cast(
			array(
				$one => $posted,
				$two => 'Only here',
			),
			$seen ? array( $one => $seen ) : array()
		);

		if ( $casts ) {
			$this->assertTrue( $result );
			return;
		}
		$this->assertWPError( $result );
		$this->assertSame( 'draft_changed', $result->get_error_code() );
		$number = ( new Images_Repository() )->find( $one )->random_number;
		$this->assertStringContainsString( '#' . $number . '.', $result->get_error_message() );
		$this->assertSame(
			array(
				$one => $saved,
				$two => 'Only here',
			),
			$result->get_error_data()['critiques'],
			'the latest text, and what only this page has'
		);
		$this->assertFalse( $this->ballots->has_cast( $this->competition, 'colour', $this->judge ) );
	}

	/**
	 * @return array<string, array{string, string, string[], bool}>
	 */
	public function critiques_changed_on_another_device(): array {
		return array(
			'changed'                              => array( 'New', 'Old', array( 'Old' ), false ),
			'cleared'                              => array( '', 'Old', array( 'Old' ), false ),
			'written after the page was opened'    => array( 'New', '', array(), false ),
			'changed to the same text'             => array( 'New', 'New', array( 'Old' ), true ),
			'saved by this page, then edited more' => array( 'New', 'Newer', array( 'New' ), true ),
			'as a browser posts line breaks'       => array( "Two\nlines", "Two\r\nlines, and more", array( "Two\r\nlines" ), true ),
		);
	}

	/**
	 * A reset that keeps the votes keeps their critiques, as a deleted judge's votes keep theirs.
	 */
	public function test_critiques_stay_with_votes_that_are_kept(): void {
		$this->assertTrue( $this->cast( array( $this->images[0] => 'Lovely light' ) ) );

		$this->assertTrue( ( new Judge_Deletion() )->delete( $this->judge->judge_id() ) );
		$this->assertNotWPError( ( new Competition_Workflow() )->reset_category( (int) $this->competition->id, 'colour', false ) );

		$this->assertSame( array( $this->images[0] => array( 'Lovely light' ) ), $this->written() );
	}

	public function test_deleting_a_judge_deletes_their_draft_critiques(): void {
		$this->write( $this->images[0], 'Lovely light' );

		$this->assertTrue( ( new Judge_Deletion() )->delete( $this->judge->judge_id() ) );

		$this->assertSame( array(), $this->draft() );
	}

	/**
	 * Whatever deletes an image's votes deletes what was written about it, in ballots and in drafts.
	 *
	 * @dataProvider deletions
	 *
	 * @param callable $delete Takes the test; deletes what the first image belongs to.
	 */
	public function test_critiques_go_with_what_they_are_about( callable $delete ): void {
		$other = $this->judge( 'slow@example.com' );
		$this->assertTrue( $this->cast( array( $this->images[0] => 'Lovely light' ) ) );
		$this->assertTrue( $this->ballots->save_draft_critique( $this->competition, 'colour', $other, $this->images[0], 'Draft' ) );

		$this->assertNotWPError( $delete( (int) $this->competition->id, $this->images[0], $this->members[0] ) );

		$this->assertSame( array(), $this->written() );
		$this->assertSame( array(), ( new Draft_Scores_Repository() )->critiques( (int) $this->competition->id, 'colour', $other->judge_id() ) );
	}

	/**
	 * @return array<string, array{callable}>
	 */
	public function deletions(): array {
		return array(
			'the entry'                        => array( fn( $competition_id, $image_id ) => ( new Entries() )->remove( Actor::admin(), $competition_id, $image_id ) ),
			'the member'                       => array( fn( $competition_id, $image_id, $member_id ) => ( new Member_Deletion() )->delete( ( new Members_Repository() )->find( $member_id ) ) ),
			'the competition'                  => array( fn( $competition_id ) => ( new Entries() )->remove_competition_entries( Actor::admin(), $competition_id ) ),
			'the category\'s votes, by a reset' => array( fn( $competition_id ) => ( new Competition_Workflow() )->reset_category( $competition_id, 'colour', true ) ),
		);
	}

	/**
	 * The judge's vote on an image.
	 *
	 * @param int $image_id Image ID.
	 * @return object
	 */
	private function vote( int $image_id ): object {
		return ( new Votes_Repository() )->find_by_image( $image_id )[0];
	}

	/**
	 * @testWith ["Kinder words", ["Kinder words"], "critique_edited"]
	 *           ["  ", [], "critique_removed"]
	 *
	 * @param string   $text  What the admin saves.
	 * @param string[] $left  The image's critiques afterwards.
	 * @param string   $event What's logged.
	 */
	public function test_an_admin_can_edit_or_remove_a_critique_and_the_log_says_who_but_not_what( string $text, array $left, string $event ): void {
		$one   = $this->images[0];
		$admin = self::factory()->user->create( array( 'display_name' => 'Ada Admin' ) );
		wp_set_current_user( $admin );
		$this->assertTrue( $this->cast( array( $one => 'Harsh words' ) ) );

		$this->assertTrue( ( new Written_Critiques() )->edit( $this->competition, (int) $this->vote( $one )->id, $text ) );

		$this->assertSame( $left, $this->written()[ $one ] ?? array() );
		$this->assertSame( '4', $this->vote( $one )->score );
		$logs = ( new Logs_Repository() )->find_by_competition( (int) $this->competition->id, 50, 0, array( 'event_type' => $event ) );
		$this->assertCount( 1, $logs );
		$this->assertSame( 'Ada Admin', $logs[0]->actor_name );
		$this->assertStringContainsString( '#' . ( new Images_Repository() )->find( $one )->random_number, $logs[0]->description );
		$this->assertDoesNotMatchRegularExpression( '/words|jo@example/i', wp_json_encode( $logs[0] ) );
	}

	public function test_an_admin_cant_add_a_critique_change_another_competitions_or_make_one_too_long(): void {
		list( $one, $two ) = $this->images;
		$this->assertTrue( $this->cast( array( $one => 'Harsh words' ) ) );
		$critiques = new Written_Critiques();
		$other     = (object) array( 'id' => (string) ( (int) $this->competition->id + 1 ) );

		$this->assertSame( 'missing_critique', $critiques->edit( $this->competition, (int) $this->vote( $two )->id, 'Mine' )->get_error_code() );
		$this->assertSame( 'missing_critique', $critiques->edit( $other, (int) $this->vote( $one )->id, 'Mine' )->get_error_code() );
		$this->assertSame( 'critique_too_long', $critiques->edit( $this->competition, (int) $this->vote( $one )->id, str_repeat( 'a', 1001 ) )->get_error_code() );

		$this->assertSame( array( $one => array( 'Harsh words' ) ), $this->written() );
	}

	public function test_the_public_results_pages_never_include_them(): void {
		list( $one, $two ) = $this->images;
		$id                = (int) $this->competition->id;
		$this->assertNotWPError( $this->cast( array( $one => 'Lovely light', $two => 'Lovely light' ) ) );
		( new Competitions_Repository() )->update( $id, array( 'close_date' => '2020-01-06 00:00:00' ) );
		Workflow_Fixtures::publish_results( $id );
		Public_Results::save( Public_Results::WITH_ARCHIVE );
		Competition_Archive::save_settings( false );

		set_query_var( Archive_Shortcode::QUERY_VAR, 'judged-comp' );
		$this->write_entry_files( $one );
		$pages = array(
			'results'           => ( new Results_Shortcode() )->render( array( 'competition' => 'judged-comp' ) ),
			'top three'         => ( new Top3_Shortcode() )->render( array( 'competition' => 'judged-comp' ) ),
			'past competitions' => ( new Archive_Shortcode() )->render( array( 'show_names' => 'true' ) ),
		);

		foreach ( $pages as $page => $html ) {
			$this->assertStringContainsString( 'Ann', $html, $page );
			$this->assertStringNotContainsString( 'Lovely light', $html, $page );
		}
	}
}
