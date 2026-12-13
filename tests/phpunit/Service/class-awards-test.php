<?php
/**
 * Tests for Awards.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Awards;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Results_Ranking;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_UnitTestCase;

/**
 * @covers \PhotoCompetitionManager\Service\Awards
 */
class Awards_Test extends WP_UnitTestCase {

	/**
	 * The default awards.
	 */
	private const FIVE = array( 'gold', 'silver', 'bronze', 'honourable_1', 'honourable_2' );

	/**
	 * The competition, which gives awards.
	 *
	 * @var int
	 */
	private $competition_id;

	public function set_up(): void {
		parent::set_up();

		$this->competition_id = (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'   => Type_Fixtures::id(),
				'title'     => 'Awards Night',
				'slug'      => 'awards-night',
				'open_date' => '2020-01-01 00:00:00',
				'settings'  => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 1,
						),
					),
					'voting'     => array( 'give_awards' => true ),
				),
			)
		);
	}

	/**
	 * @dataProvider scores_and_shortlists
	 *
	 * @param int[] $scores      Each image's total score.
	 * @param int[] $shortlisted The shortlist's scores, in its order.
	 */
	public function test_the_shortlist_takes_every_image_at_each_score_until_there_are_five( array $scores, array $shortlisted ): void {
		$this->enter( $scores );

		$this->assertSame( $shortlisted, array_column( $this->group()['shortlist'], 'total_score' ) );
	}

	/**
	 * @return array<string, array{0: int[], 1: int[]}>
	 */
	public function scores_and_shortlists(): array {
		return array(
			'five tied on top'                    => array( array( 9, 9, 9, 9, 9, 8 ), array( 9, 9, 9, 9, 9 ) ),
			'four on top and three on the second' => array( array( 8, 9, 9, 8, 9, 9, 8, 7 ), array( 9, 9, 9, 9, 8, 8, 8 ) ),
			'six tied on top'                     => array( array( 9, 9, 9, 9, 9, 9, 8 ), array( 9, 9, 9, 9, 9, 9 ) ),
			'fewer than five images'              => array( array( 5, 9, 7 ), array( 9, 7, 5 ) ),
		);
	}

	/**
	 * Two of them share a name, and each is still its own award.
	 */
	public function test_a_competition_gives_the_awards_on_its_own_list(): void {
		$this->set_awards( array( 'otter' => 'Otter', 'hc_1' => 'Highly Commended', 'hc_2' => 'Highly Commended' ) );
		list( $first, $second, $third, $fourth ) = $this->enter( array( 9, 8, 7, 6 ) );

		$this->assertSame( array( 9, 8, 7 ), array_column( $this->group()['shortlist'], 'total_score' ), 'One for each award.' );
		$this->assertWPError( $this->give( 'gold', $first ) );

		$this->give( 'hc_1', $first );
		$this->give( 'hc_2', $second );
		Workflow_Fixtures::close_uploads( $this->competition_id );
		$refused = $this->workflow()->publish_results( $this->competition_id );
		$this->assertWPError( $refused );
		$this->assertStringContainsString( 'Colour: Beginner (2/3)', $refused->get_error_message() );

		$this->give( 'otter', $third );
		$this->assertSame( array( 'otter' => $third, 'hc_1' => $first, 'hc_2' => $second ), $this->held() );
		$this->assertTrue( $this->workflow()->publish_results( $this->competition_id ) );
	}

	public function test_a_list_longer_than_five_shortlists_and_needs_as_many_images(): void {
		$this->set_awards( array( 'a' => 'One', 'b' => 'Two', 'c' => 'Three', 'd' => 'Four', 'e' => 'Five', 'f' => 'Six' ) );
		$this->enter( array( 9, 8, 7, 6, 5, 4, 3 ) );

		$this->assertSame( array( 9, 8, 7, 6, 5, 4 ), array_column( $this->group()['shortlist'], 'total_score' ) );
		$this->assertSame( 6, $this->group()['needed'] );
	}

	/**
	 * Nothing is given any more, so the list could change.
	 */
	public function test_undo_cant_bring_back_an_award_taken_off_the_list_since(): void {
		list( $image ) = $this->enter( array( 9 ) );
		$this->give( 'gold', $image );
		$this->awards()->remove( $this->competition_id, 'colour', 'beginner', 'gold', $image );
		$this->set_awards( array( 'otter' => 'Otter' ) );

		$this->assertNull( $this->awards()->undoable( $this->competition(), $this->group() ) );
		$this->assertWPError( $this->undo() );
	}

	public function test_an_award_given_is_kept(): void {
		list( $first, $second ) = $this->enter( array( 9, 8 ) );

		$this->assertTrue( $this->give( 'silver', $first ) );
		$this->assertTrue( $this->give( 'honourable_1', $second ) );

		$this->assertSame(
			array(
				'gold'         => null,
				'silver'       => $first,
				'bronze'       => null,
				'honourable_1' => $second,
				'honourable_2' => null,
			),
			$this->held()
		);
	}

	public function test_giving_an_image_an_unused_award_replaces_the_one_it_has(): void {
		list( $image ) = $this->enter( array( 9, 8 ) );
		$this->give( 'gold', $image );

		$this->give( 'bronze', $image );

		$this->assertSame( array( 'bronze' => $image ), array_filter( $this->held() ) );
	}

	public function test_an_award_given_to_an_image_without_one_leaves_its_holder_without_any(): void {
		list( $first, $second ) = $this->enter( array( 9, 8 ) );
		$this->give( 'gold', $first );

		$this->give( 'gold', $second );

		$this->assertSame( array( 'gold' => $second ), array_filter( $this->held() ) );
	}

	public function test_giving_an_image_another_images_award_swaps_the_two(): void {
		list( $first, $second ) = $this->enter( array( 9, 8 ) );
		$this->give( 'gold', $first );
		$this->give( 'silver', $second );

		$this->assertTrue( $this->give( 'gold', $second ) );

		$this->assertSame(
			array(
				'gold'   => $second,
				'silver' => $first,
			),
			array_filter( $this->held() )
		);
	}

	/**
	 * Only shortlisted images can be given an award, and a swap would give it one.
	 */
	public function test_an_image_that_has_left_the_shortlist_gets_nothing_in_a_swap(): void {
		list( $left )  = $this->enter( array( 5 ) );
		list( $image ) = $this->enter( array( 9 ) );
		$this->give( 'gold', $left );
		$this->give( 'silver', $image );
		$this->enter( array( 9, 9, 9, 9 ) );

		$this->assertTrue( $this->give( 'gold', $image ) );

		$this->assertSame( array( 'gold' => $image ), array_filter( $this->held() ) );
	}

	public function test_an_award_can_be_removed_even_from_an_image_that_has_left_the_shortlist(): void {
		list( $left, $other ) = $this->enter( array( 5, 5 ) );
		$this->give( 'gold', $left );
		$this->give( 'silver', $other );
		$this->enter( array( 9, 9, 9, 9, 9 ) );

		$this->assertTrue( $this->awards()->remove( $this->competition_id, 'colour', 'beginner', 'gold', $left ) );

		$this->assertSame( array( 'silver' => $other ), array_filter( $this->held() ) );
	}

	/**
	 * The page it was asked from can be out of date: the two have swapped since.
	 */
	public function test_removing_an_award_the_image_no_longer_has_leaves_it_the_one_it_has_now(): void {
		list( $first, $second ) = $this->enter( array( 9, 8 ) );
		$this->give( 'gold', $first );
		$this->give( 'silver', $second );
		$this->give( 'gold', $second );
		$swapped = $this->held();

		$this->assertWPError( $this->awards()->remove( $this->competition_id, 'colour', 'beginner', 'gold', $first ) );

		$this->assertSame( $swapped, $this->held() );
	}

	/**
	 * @dataProvider changes
	 *
	 * @param callable $change Makes one change, given the awards and the images: the Gold's, the Silver's and one without an award.
	 */
	public function test_undo_puts_back_every_award_the_last_change_touched( callable $change ): void {
		$images = $this->enter( array( 9, 8, 7 ) );
		$this->give( 'gold', $images[0] );
		$this->give( 'silver', $images[1] );
		$before = $this->held();

		$this->assertTrue( $change( fn( string $award, int $entry_id ) => $this->give( $award, $entry_id ), fn( string $award, int $entry_id ) => $this->awards()->remove( $this->competition_id, 'colour', 'beginner', $award, $entry_id ), $images ) );
		$this->assertNotSame( $before, $this->held() );

		$this->assertTrue( $this->undo() );
		$this->assertSame( $before, $this->held() );
		$this->assertWPError( $this->undo(), 'There is one level of undo.' );
	}

	/**
	 * @return array<string, array{0: callable}>
	 */
	public function changes(): array {
		return array(
			'assignment'  => array( fn( $give, $remove, $images ) => $give( 'bronze', $images[2] ) ),
			'replacement' => array( fn( $give, $remove, $images ) => $give( 'bronze', $images[0] ) ),
			'transfer'    => array( fn( $give, $remove, $images ) => $give( 'gold', $images[2] ) ),
			'swap'        => array( fn( $give, $remove, $images ) => $give( 'gold', $images[1] ) ),
			'removal'     => array( fn( $give, $remove, $images ) => $remove( 'gold', $images[0] ) ),
		);
	}

	public function test_undo_only_works_in_the_grade_changed_last(): void {
		list( $beginner ) = $this->enter( array( 9 ) );
		list( $advanced ) = $this->enter( array( 9 ), 'advanced' );
		$this->give( 'gold', $beginner );
		$this->give( 'gold', $advanced, 'advanced' );

		$this->assertWPError( $this->undo() );
		$this->assertSame( $beginner, $this->held()['gold'] );
		$this->assertSame( $advanced, $this->held( 'advanced' )['gold'] );
	}

	public function test_undo_cant_give_an_award_to_an_image_that_has_changed_grade_since(): void {
		list( $moved, $other ) = $this->enter( array( 9, 8 ) );
		$this->give( 'gold', $moved );
		$this->give( 'gold', $other );
		( new Members_Repository() )->update( $this->member_of( $moved ), array( 'grade' => 'advanced' ) );

		$this->assertWPError( $this->undo() );
		$this->assertSame( $other, $this->held()['gold'] );
	}

	public function test_giving_an_award_its_holder_already_has_leaves_the_last_change_to_undo(): void {
		list( $image ) = $this->enter( array( 9, 8 ) );
		$this->give( 'honourable_1', $image );

		$this->assertTrue( $this->give( 'honourable_1', $image ) );
		$this->assertSame( array( $image ), array_values( array_filter( $this->held() ) ) );

		$this->undo();
		$this->assertSame( array(), array_filter( $this->held() ) );
	}

	public function test_undo_cant_bring_back_awards_cleared_with_the_votes(): void {
		list( $first, $second ) = $this->enter( array( 9, 8 ) );
		$this->give( 'gold', $first );
		$this->give( 'gold', $second );

		$this->workflow()->reset_category( $this->competition_id, 'colour', true );

		$this->assertWPError( $this->undo() );
		$this->assertSame( array(), $this->workflow()->awards( $this->competition() ) );
	}

	/**
	 * Two windows can ask for the same award at once. The second has worked
	 * out its change from awards that are no longer right.
	 */
	public function test_a_change_worked_out_from_awards_changed_since_is_refused(): void {
		list( $first, $second ) = $this->enter( array( 9, 8 ) );
		$before                 = $this->workflow()->awards( $this->competition() );
		$this->give( 'gold', $first );

		$this->assertWPError( $this->workflow()->change_awards( $this->competition_id, array( $second => 'gold' ), $before ) );
		$this->assertSame( $first, $this->held()['gold'] );
	}

	public function test_each_grade_has_its_own_awards(): void {
		list( $beginner ) = $this->enter( array( 9 ) );
		list( $advanced ) = $this->enter( array( 5 ), 'advanced' );

		$this->give( 'gold', $beginner );
		$this->give( 'gold', $advanced, 'advanced' );

		$this->assertSame( $beginner, $this->held()['gold'] );
		$this->assertSame( $advanced, $this->held( 'advanced' )['gold'] );
	}

	public function test_only_an_image_on_the_shortlist_can_be_given_an_award(): void {
		list( , , , , , $sixth ) = $this->enter( array( 9, 9, 9, 9, 8, 7 ) );
		list( $advanced )        = $this->enter( array( 9 ), 'advanced' );

		$this->assertWPError( $this->give( 'gold', $sixth ) );
		$this->assertWPError( $this->give( 'gold', $advanced ), 'It is in another grade.' );
		$this->assertSame( array(), array_filter( $this->held() ) );
	}

	public function test_a_competition_that_doesnt_give_awards_refuses_them(): void {
		list( $image ) = $this->enter( array( 9 ) );
		$this->set_giving_awards( false );

		$this->assertWPError( $this->give( 'gold', $image ) );
	}

	public function test_results_cant_be_published_until_every_grade_has_its_awards(): void {
		$beginners = $this->enter( array( 9, 8, 7, 6, 5, 4 ) );
		$advanced  = $this->enter( array( 9, 8 ), 'advanced' );
		Workflow_Fixtures::close_uploads( $this->competition_id );

		foreach ( self::FIVE as $index => $award ) {
			$this->give( $award, $beginners[ $index ] );
		}
		$this->give( 'gold', $advanced[0], 'advanced' );

		$refused = $this->workflow()->publish_results( $this->competition_id );
		$this->assertWPError( $refused );
		$this->assertStringContainsString( 'Colour: Advanced (1/2)', $refused->get_error_message() );
		$this->assertStringNotContainsString( 'Beginner', $refused->get_error_message() );
		$this->assertFalse( $this->workflow()->results_published( $this->competition() ) );

		// With two images, two awards are all it can give, whichever they are.
		$this->give( 'honourable_2', $advanced[1], 'advanced' );
		$this->assertTrue( $this->workflow()->publish_results( $this->competition_id ) );
	}

	/**
	 * Until results are recorded an entry is judged in its member's current
	 * grade, so correcting a wrong one can bring an award that grade has given.
	 */
	public function test_a_corrected_grade_that_brings_a_second_gold_has_to_be_settled_before_publishing(): void {
		list( $moved )          = $this->enter( array( 9 ) );
		list( $first, $second ) = $this->enter( array( 8, 7 ), 'advanced' );
		$this->give( 'gold', $moved );
		$this->give( 'gold', $first, 'advanced' );
		$this->give( 'silver', $second, 'advanced' );
		Workflow_Fixtures::close_uploads( $this->competition_id );

		( new Members_Repository() )->update( $this->member_of( $moved ), array( 'grade' => 'advanced' ) );

		$refused = $this->workflow()->publish_results( $this->competition_id );
		$this->assertWPError( $refused );
		$this->assertStringContainsString( 'Colour: Advanced (1/3)', $refused->get_error_message() );
		$this->assertNull( $this->held( 'advanced' )['gold'], 'Neither image has it until it is given again.' );

		$this->assertTrue( $this->give( 'gold', $first, 'advanced' ) );
		$this->assertSame( $first, $this->held( 'advanced' )['gold'] );
		$this->assertArrayNotHasKey( $moved, $this->workflow()->awards( $this->competition() ), 'The other image has lost it.' );

		$this->give( 'bronze', $moved, 'advanced' );
		$this->assertTrue( $this->workflow()->publish_results( $this->competition_id ) );
	}

	public function test_without_awards_results_publish_as_before(): void {
		$this->enter( array( 9 ) );
		$this->set_giving_awards( false );
		Workflow_Fixtures::close_uploads( $this->competition_id );

		$this->assertTrue( $this->workflow()->publish_results( $this->competition_id ) );
	}

	public function test_awards_are_locked_once_results_have_been_published_even_if_hidden_again(): void {
		list( $first, $second ) = $this->enter( array( 9, 8 ) );
		$this->give( 'gold', $first );
		$this->give( 'silver', $second );
		Workflow_Fixtures::publish_results( $this->competition_id );

		$this->assertWPError( $this->give( 'gold', $second ) );
		$this->assertWPError( $this->awards()->remove( $this->competition_id, 'colour', 'beginner', 'gold', $first ) );
		$this->assertWPError( $this->undo() );

		$this->assertTrue( $this->workflow()->unpublish_results( $this->competition_id ) );
		$this->assertWPError( $this->give( 'gold', $second ) );
		$this->assertWPError( $this->undo() );
		$this->assertSame( $first, $this->held()['gold'] );
	}

	/**
	 * The grade left behind still has an award for every image, so only the
	 * move itself shows that it lost its Gold.
	 */
	public function test_a_grade_corrected_after_publishing_opens_the_awards_of_both_grades_and_no_others(): void {
		list( $moved, $stayed ) = $this->enter( array( 9, 8 ) );
		list( $first, $second ) = $this->enter( array( 8, 7 ), 'advanced' );
		list( $other )          = $this->enter( array( 6 ), 'intermediate' );
		$this->give( 'gold', $moved );
		$this->give( 'silver', $stayed );
		$this->give( 'gold', $first, 'advanced' );
		$this->give( 'silver', $second, 'advanced' );
		$this->give( 'gold', $other, 'intermediate' );
		Workflow_Fixtures::publish_results( $this->competition_id );
		( new Competitions_Repository() )->update( $this->competition_id, array( 'close_date' => '2020-02-01 00:00:00' ) );
		$this->assertWPError( $this->give( 'gold', $stayed ), 'Nothing has been corrected yet.' );

		$ranking = new Results_Ranking( new Images_Repository(), new Votes_Repository(), new Members_Repository() );
		$ranking->correct_grades( $this->competition(), array( $this->member_of( $moved ) => 'advanced' ) );

		$this->assertTrue( $this->give( 'gold', $moved, 'advanced' ) );
		$this->assertTrue( $this->give( 'silver', $first, 'advanced' ) );
		$this->assertTrue( $this->give( 'bronze', $second, 'advanced' ) );
		$this->assertTrue( $this->give( 'gold', $stayed ) );
		$this->assertWPError( $this->give( 'silver', $other, 'intermediate' ) );
		$this->assertSame( array( 'gold' => $stayed ), array_filter( $this->held() ) );
		$this->assertSame(
			array(
				'gold'   => $moved,
				'silver' => $first,
				'bronze' => $second,
			),
			array_filter( $this->held( 'advanced' ) )
		);
	}

	/**
	 * Turning Give awards off is a way past the awards publishing asks for.
	 */
	public function test_a_grade_corrected_after_publishing_with_give_awards_off_opens_once_its_back_on(): void {
		list( $moved, $stayed ) = $this->enter( array( 9, 8 ) );
		list( $first )          = $this->enter( array( 8 ), 'advanced' );
		$this->give( 'gold', $moved );
		$this->give( 'gold', $first, 'advanced' );
		$this->set_giving_awards( false );
		Workflow_Fixtures::publish_results( $this->competition_id );
		$this->set_giving_awards( true );
		( new Competitions_Repository() )->update( $this->competition_id, array( 'close_date' => '2020-02-01 00:00:00' ) );
		$this->assertWPError( $this->give( 'gold', $stayed ), 'Nothing has been corrected yet.' );

		$ranking = new Results_Ranking( new Images_Repository(), new Votes_Repository(), new Members_Repository() );
		$ranking->correct_grades( $this->competition(), array( $this->member_of( $moved ) => 'advanced' ) );

		$this->assertTrue( $this->give( 'gold', $first, 'advanced' ) );
		$this->assertTrue( $this->give( 'gold', $stayed ) );
	}

	public function test_a_grade_corrected_while_results_are_hidden_has_to_be_settled_before_publishing_again(): void {
		list( $moved ) = $this->enter( array( 9 ) );
		list( $first ) = $this->enter( array( 8 ), 'advanced' );
		$this->give( 'gold', $moved );
		$this->give( 'gold', $first, 'advanced' );
		Workflow_Fixtures::publish_results( $this->competition_id );
		$this->workflow()->unpublish_results( $this->competition_id );
		( new Members_Repository() )->update( $this->member_of( $moved ), array( 'grade' => 'advanced' ) );

		$refused = $this->workflow()->publish_results( $this->competition_id );
		$this->assertWPError( $refused );
		$this->assertStringContainsString( 'Colour: Advanced (0/2)', $refused->get_error_message() );

		$this->assertTrue( $this->give( 'gold', $moved, 'advanced' ) );
		$this->assertTrue( $this->give( 'silver', $first, 'advanced' ) );
		$this->assertTrue( $this->workflow()->publish_results( $this->competition_id ) );
		$this->assertTrue( $this->give( 'bronze', $first, 'advanced' ), 'A slip can still be put right after publishing.' );
	}

	/**
	 * An award whose image has since been disqualified can't be given to
	 * another, so it mustn't keep results from being published again.
	 */
	public function test_results_hidden_after_publishing_can_be_published_again_though_an_awarded_image_is_gone(): void {
		list( $first, $second ) = $this->enter( array( 9, 8, 7, 6, 5, 4 ) );
		foreach ( array_column( array_column( $this->group()['shortlist'], 'image' ), 'id' ) as $index => $id ) {
			$this->give( self::FIVE[ $index ], (int) $id );
		}
		Workflow_Fixtures::publish_results( $this->competition_id );
		$this->workflow()->unpublish_results( $this->competition_id );
		( new Images_Repository() )->update_entry_status( $first, 'disqualified' );

		$this->assertTrue( $this->workflow()->publish_results( $this->competition_id ) );
		$this->assertSame( $second, $this->held()['silver'] );
	}

	public function test_clearing_a_categorys_votes_clears_its_awards(): void {
		list( $image ) = $this->enter( array( 9, 8 ) );
		$this->give( 'gold', $image );

		$this->workflow()->reset_category( $this->competition_id, 'colour', false );
		$this->assertSame( $image, $this->held()['gold'], 'Its votes are kept, and so are its awards.' );

		$this->workflow()->reset_category( $this->competition_id, 'colour', true );
		$this->assertNull( $this->held()['gold'] );
	}

	public function test_clearing_the_competitions_votes_clears_its_awards(): void {
		list( $image ) = $this->enter( array( 9, 8 ) );
		$this->give( 'gold', $image );

		$this->workflow()->reset_competition( $this->competition_id );

		$this->assertNull( $this->held()['gold'] );
	}

	/**
	 * Turn the competition's Give awards on or off.
	 *
	 * @param bool $give Whether it gives awards.
	 */
	private function set_giving_awards( bool $give ): void {
		$settings = json_decode( $this->competition()->settings, true );

		$settings['voting']['give_awards'] = $give;
		( new Competitions_Repository() )->update( $this->competition_id, array( 'settings' => $settings ) );
	}

	/**
	 * Give the competition its own list of awards.
	 *
	 * @param array<string, string> $names Award ID => name.
	 */
	private function set_awards( array $names ): void {
		$settings = json_decode( $this->competition()->settings, true );

		$settings['voting']['awards'] = array();
		foreach ( $names as $id => $name ) {
			$settings['voting']['awards'][] = array( 'id' => $id, 'name' => $name );
		}
		( new Competitions_Repository() )->update( $this->competition_id, array( 'settings' => $settings ) );
	}

	/**
	 * The competition, fresh from the database.
	 *
	 * @return object
	 */
	private function competition(): object {
		return ( new Competitions_Repository() )->find( $this->competition_id );
	}

	/**
	 * The member whose entry it is.
	 *
	 * @param int $entry_id Entry ID.
	 * @return int Member ID.
	 */
	private function member_of( int $entry_id ): int {
		return (int) ( new Images_Repository() )->find( $entry_id )->member_id;
	}

	/**
	 * The workflow that stores the awards.
	 *
	 * @return Competition_Workflow
	 */
	private function workflow(): Competition_Workflow {
		return new Competition_Workflow();
	}

	/**
	 * The awards.
	 *
	 * @return Awards
	 */
	private function awards(): Awards {
		return new Awards();
	}

	/**
	 * Give an award.
	 *
	 * @param string $award    Award ID.
	 * @param int    $entry_id Entry to give it to.
	 * @param string $grade    Grade slug.
	 * @return true|\WP_Error
	 */
	private function give( string $award, int $entry_id, string $grade = 'beginner' ) {
		return $this->awards()->give( $this->competition_id, 'colour', $grade, $award, $entry_id );
	}

	/**
	 * Undo the last change to the Beginner awards.
	 *
	 * @return true|\WP_Error
	 */
	private function undo() {
		return $this->awards()->undo( $this->competition_id, 'colour', 'beginner' );
	}

	/**
	 * Who holds each of a grade's awards.
	 *
	 * @param string $grade Grade slug.
	 * @return array<string, int|null> Award => entry ID.
	 */
	private function held( string $grade = 'beginner' ): array {
		return array_map( static fn( ?array $entry ) => $entry ? (int) $entry['image']->id : null, $this->group( $grade )['awards'] );
	}

	/**
	 * Enter an image by a new Beginner for each score.
	 *
	 * @param int[]  $scores Each image's total score.
	 * @param string $grade  Their grade.
	 * @return int[] Entry IDs, in the same order.
	 */
	private function enter( array $scores, string $grade = 'beginner' ): array {
		static $n = 0;

		$ids = array();
		foreach ( $scores as $score ) {
			++$n;
			$ids[] = Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Entrant ' . $n, $grade, array( $score ) );
		}

		return $ids;
	}

	/**
	 * The competition's awards groups, or the one for a grade.
	 *
	 * @param string $grade Grade slug.
	 * @return array<string, mixed>
	 */
	private function group( string $grade = 'beginner' ): array {
		foreach ( ( new Awards() )->groups( $this->competition() ) as $group ) {
			if ( $grade === $group['grade'] ) {
				return $group;
			}
		}

		$this->fail( 'No awards for that grade.' );
	}
}
