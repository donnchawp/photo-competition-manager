<?php
/**
 * Tests for Awards_Controller.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Admin_Screen;
use PhotoCompetitionManager\Admin\Awards_Controller;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Awards;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Results_Ranking;
use PhotoCompetitionManager\Tests\Entry_Files;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;

/**
 * @covers \PhotoCompetitionManager\Admin\Awards_Controller
 */
class Awards_Controller_Test extends Admin_Controller_Test_Case {

	use Entry_Files;

	/**
	 * XPaths of the shortlisted images, the award slots, and the buttons that change awards.
	 */
	private const CARD       = '//li[@data-entry]';
	private const SLOT       = '//li[@data-slot]';
	private const CAN_CHANGE = '//button[@data-award or @data-remove or @data-undo][not(@disabled)]';

	/**
	 * A competition that gives awards.
	 *
	 * @var int
	 */
	private $competition_id;

	/**
	 * Two beginners' entries, the higher score first.
	 *
	 * @var int[]
	 */
	private $entries;

	/**
	 * The only advanced entry.
	 *
	 * @var int
	 */
	private $advanced_entry;

	public function set_up(): void {
		parent::set_up();

		$this->competition_id = $this->create_competition( 'Awards Night', true );
		$this->entries        = array(
			Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Ann Winner', 'beginner', array( 9 ) ),
			Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Bob Second', 'beginner', array( 6 ) ),
		);
		$this->advanced_entry = Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Cat Advanced', 'advanced', array( 7 ) );
	}

	public function tear_down(): void {
		$this->remove_entry_files();

		parent::tear_down();
	}

	public function test_the_page_shows_a_grades_shortlist_best_first_without_names(): void {
		$this->write_entry_files( $this->entries[0] );

		$html = $this->render_page();

		$this->assertSame( 2, $this->count_matching( $html, self::CARD ) );
		$this->assertSame( 1, $this->count_matching( $html, '(' . self::CARD . ')[1][@data-entry="' . $this->entries[0] . '"]' ) );
		$this->assertSame( 5, $this->count_matching( $html, $this->card( $this->entries[0] ) . '//button[@data-award]' ) );
		$this->assertSame( 5, $this->count_matching( $html, self::SLOT ) );
		$this->assertSame( 1, $this->count_matching( $html, '//a[contains(., "Colour: Beginner (0/2)")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//a[contains(., "Colour: Advanced (0/1)")]' ) );
		$this->assertDoesNotMatchRegularExpression( '/Ann Winner|Bob Second|entry-\d+/', $html, 'The judges mustn\'t learn whose an image is.' );
	}

	public function test_an_award_given_from_the_page_is_saved_and_shown(): void {
		$state = $this->change( 'give', $this->entries[1], array( 'award' => 'gold' ) )['data'];

		$this->assertSame( array( $this->entries[1] => 'gold' ), $state['awards'] );
		$this->assertSame( 'Colour: Beginner (1/2)', $state['progress'] );
		$this->assertSame( 1, $this->count_matching( $state['summary'], $this->slot( 'gold', $this->entries[1] ) ) );

		$html = $this->render_page();
		$this->assertSame( 1, $this->count_matching( $html, '//a[contains(., "Colour: Beginner (1/2)")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $this->slot( 'gold', $this->entries[1] ) ) );
		$this->assertSame( 1, $this->count_matching( $html, $this->card( $this->entries[1] ) . '//button[@data-award="gold"][@aria-pressed="true"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, self::CARD . '//button[@aria-pressed="true"]' ) );
	}

	/**
	 * Each image has a button and each award a slot, in the club's order and
	 * told apart by ID, as two awards can share a name. The number keys press
	 * the buttons, the tenth with 0.
	 */
	public function test_the_page_gives_the_awards_on_the_competitions_own_list(): void {
		$settings = $this->settings( true );
		for ( $n = 1; $n <= 10; $n++ ) {
			$settings['voting']['awards'][] = array(
				'id'   => 'award_' . $n,
				'name' => $n > 8 ? 'Highly <i>Commended</i>' : 'Bird ' . $n,
			);
		}
		( new Competitions_Repository() )->update( $this->competition_id, array( 'settings' => $settings ) );

		$state = $this->change( 'give', $this->entries[0], array( 'award' => 'award_10' ) )['data'];
		$this->assertSame( array( $this->entries[0] => 'award_10' ), $state['awards'] );
		$this->assertSame( 'Highly <i>Commended</i>: image ' . $this->image_number( $this->entries[0] ), $state['status'] );

		$html = $this->render_page();
		$this->assertSame( 10, $this->count_matching( $html, self::SLOT ) );
		$this->assertSame( 1, $this->count_matching( $html, $this->slot( 'award_10', $this->entries[0] ) . '[contains(., "Highly <i>Commended</i>")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $this->card( $this->entries[0] ) . '//button[@data-award="award_10"][@aria-pressed="true"][@aria-keyshortcuts="0"][.="Highly <i>Commended</i>"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $this->card( $this->entries[0] ) . '//button[@data-award="award_9"][@aria-pressed="false"][@aria-keyshortcuts="9"]' ) );
	}

	public function test_an_award_is_removed_and_the_removal_undone_from_the_page(): void {
		$this->assertSame( 0, $this->count_matching( $this->render_page(), '//button[@data-undo][not(@disabled)]' ) );
		$this->change( 'give', $this->entries[1], array( 'award' => 'gold' ) );

		$removed = $this->change( 'remove', $this->entries[1], array( 'award' => 'gold' ) )['data'];
		$this->assertSame( array(), $removed['awards'] );
		$this->assertSame( 1, $this->count_matching( $removed['summary'], '//button[@data-undo][not(@disabled)]' ) );

		$undone = $this->change( 'undo' )['data'];
		$this->assertSame( array( $this->entries[1] => 'gold' ), $undone['awards'] );
		$this->assertSame( 0, $this->count_matching( $undone['summary'], '//button[@data-undo][not(@disabled)]' ) );
	}

	/**
	 * Two images can have only two awards, so two are all the grade needs.
	 */
	public function test_a_grade_shows_it_is_ready_once_it_has_every_award_it_can_give(): void {
		$ready = '//a[contains(@class, "is-ready")][contains(., "Beginner")]';

		$state = $this->change( 'give', $this->entries[0], array( 'award' => 'gold' ) )['data'];
		$this->assertFalse( $state['ready'] );
		$this->assertStringContainsString( '1 of 2 awards given', $state['summary'] );
		$this->assertSame( 0, $this->count_matching( $this->render_page(), $ready ) );

		$state = $this->change( 'give', $this->entries[1], array( 'award' => 'silver' ) )['data'];
		$this->assertTrue( $state['ready'] );
		$this->assertStringContainsString( 'All awards given', $state['summary'] );
		$this->assertSame( 1, $this->count_matching( $this->render_page(), $ready ) );
	}

	public function test_a_refused_change_says_why_and_returns_the_awards_as_they_are(): void {
		$this->change( 'give', $this->entries[0], array( 'award' => 'gold' ) );

		$refused = $this->change( 'give', $this->advanced_entry, array( 'award' => 'gold' ) );

		$this->assertFalse( $refused['success'] );
		$this->assertNotEmpty( $refused['data']['message'] );
		$this->assertSame( array( $this->entries[0] => 'gold' ), $refused['data']['awards'] );
	}

	/**
	 * Scores can change after awards are given, as when a category is voted on again.
	 */
	public function test_an_awarded_image_that_has_left_the_shortlist_keeps_its_slot_until_removed(): void {
		$this->change( 'give', $this->entries[1], array( 'award' => 'gold' ) );
		for ( $n = 1; $n <= 4; $n++ ) {
			Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Late Scorer ' . $n, 'beginner', array( 9 ) );
		}

		$html = $this->render_page();
		$this->assertSame( 0, $this->count_matching( $html, $this->card( $this->entries[1] ) ), 'It is off the shortlist.' );
		$this->assertSame( 1, $this->count_matching( $html, $this->slot( 'gold', $this->entries[1] ) . '//button[@data-remove="gold"]' ) );

		$this->change( 'remove', $this->entries[1], array( 'award' => 'gold' ) );
		$this->assertSame( 0, $this->count_matching( $this->render_page(), self::SLOT . '[@data-holder]' ) );
	}

	public function test_an_award_without_a_valid_nonce_isnt_given(): void {
		try {
			$this->change( 'give', $this->entries[0], array( 'award' => 'gold' ), 'another-action' );
			$this->fail( 'It was accepted.' );
		} catch ( \TypeError $e ) { // The response isn't JSON, so the harness can't decode it.
			unset( $e );
		}

		$this->assertSame( array(), $this->awards_given() );
	}

	public function test_someone_who_cant_manage_competitions_cant_give_awards(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$refused = $this->change( 'give', $this->entries[0], array( 'award' => 'gold' ) );

		$this->assertFalse( $refused['success'] );
		$this->assertArrayNotHasKey( 'awards', $refused['data'] );
		$this->assertSame( array(), $this->awards_given() );
	}

	public function test_once_results_are_published_the_page_is_read_only(): void {
		$this->give_every_award();
		Workflow_Fixtures::publish_results( $this->competition_id );

		$html = $this->render_page();

		$this->assertSame( 2, $this->count_matching( $html, self::SLOT . '[@data-holder]' ) );
		$this->assertSame( 0, $this->count_matching( $html, self::CAN_CHANGE ) );
		$this->assertStringContainsString( 'Results have been published', $html );

		$refused = $this->change( 'remove', $this->entries[0], array( 'award' => 'gold' ) );
		$this->assertFalse( $refused['success'] );
		$this->assertTrue( $refused['data']['locked'] );
	}

	public function test_a_grade_corrected_after_publishing_can_have_its_awards_fixed_on_the_page(): void {
		$this->give_every_award();
		Workflow_Fixtures::publish_results( $this->competition_id );
		( new Competitions_Repository() )->update( $this->competition_id, array( 'close_date' => '2020-02-01 00:00:00' ) );
		$winner = (int) ( new Images_Repository() )->find( $this->entries[0] )->member_id;
		( new Results_Ranking( new Images_Repository(), new Votes_Repository(), new Members_Repository() ) )->correct_grades( ( new Competitions_Repository() )->find( $this->competition_id ), array( $winner => 'advanced' ) );

		$this->assertGreaterThan( 0, $this->count_matching( $this->render_page(), self::CAN_CHANGE ) );

		$state = $this->change( 'give', $this->entries[1], array( 'award' => 'gold' ) )['data'];
		$this->assertSame( array( $this->entries[1] => 'gold' ), $state['awards'] );
	}

	public function test_the_page_offers_only_competitions_that_give_awards(): void {
		$this->create_competition( 'Plain Night', false );

		$html = $this->render_page( array() );

		$this->assertStringContainsString( 'Awards Night', $html );
		$this->assertStringNotContainsString( 'Plain Night', $html );
	}

	public function test_the_awards_menu_item_follows_results_only_while_a_competition_gives_awards(): void {
		$titles = $this->menu_titles();
		$this->assertSame( 'Awards', $titles[ array_search( 'Results', $titles, true ) + 1 ] );

		( new Competitions_Repository() )->update( $this->competition_id, array( 'settings' => $this->settings( false ) ) );
		$this->assertNotContains( 'Awards', $this->menu_titles() );
	}

	/**
	 * The titles in the plugin's submenu.
	 *
	 * @return string[]
	 */
	private function menu_titles(): array {
		global $submenu;

		( new Admin_Screen() )->register_menu();
		$titles = array_column( $submenu['photo-competition-manager'], 0 );
		// The menu is a global other tests read too.
		unset( $submenu['photo-competition-manager'] );

		return $titles;
	}

	/**
	 * Create a competition with a Colour category.
	 *
	 * @param string $title Title.
	 * @param bool   $give  Whether it gives awards.
	 * @return int
	 */
	private function create_competition( string $title, bool $give ): int {
		return (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => $title,
				'slug'       => sanitize_title( $title ),
				'open_date'  => $give ? '2020-01-01 00:00:00' : '2019-01-01 00:00:00',
				'close_date' => $give ? null : '2019-02-01 00:00:00',
				'settings'   => $this->settings( $give ),
			)
		);
	}

	/**
	 * Competition settings.
	 *
	 * @param bool $give Whether it gives awards.
	 * @return array<string, mixed>
	 */
	private function settings( bool $give ): array {
		return array(
			'categories' => array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 1,
				),
			),
			'voting'     => array( 'give_awards' => $give ),
		);
	}

	/**
	 * Give every award the competition needs before its results can be published.
	 */
	private function give_every_award(): void {
		( new Awards() )->give( $this->competition_id, 'colour', 'beginner', 'gold', $this->entries[0] );
		( new Awards() )->give( $this->competition_id, 'colour', 'beginner', 'silver', $this->entries[1] );
		( new Awards() )->give( $this->competition_id, 'colour', 'advanced', 'gold', $this->advanced_entry );
	}

	/**
	 * Every award stored for the competition.
	 *
	 * @return array<int, string>
	 */
	private function awards_given(): array {
		return ( new Competition_Workflow() )->awards( ( new Competitions_Repository() )->find( $this->competition_id ) );
	}

	/**
	 * The number an image is shown with.
	 *
	 * @param int $entry_id Entry ID.
	 * @return int
	 */
	private function image_number( int $entry_id ): int {
		return (int) ( new Images_Repository() )->find( $entry_id )->random_number;
	}

	/**
	 * Change the Beginner awards as the page's script does.
	 *
	 * @param string                $change   'give', 'remove' or 'undo'.
	 * @param int                   $entry_id Entry ID, if it's about one.
	 * @param array<string, string> $fields   Any other fields.
	 * @param string|null           $nonce    Nonce action, or null for the right one.
	 * @return array<string, mixed> Decoded response.
	 */
	private function change( string $change, int $entry_id = 0, array $fields = array(), ?string $nonce = null ): array {
		$this->reset_request();
		$this->set_post(
			$fields + array(
				'change'         => $change,
				'competition_id' => (string) $this->competition_id,
				'category'       => 'colour',
				'grade'          => 'beginner',
				'entry_id'       => (string) $entry_id,
			)
		);
		$this->set_post_nonce( $nonce ?? 'photo_comp_awards_' . $this->competition_id, 'nonce' );

		return $this->capture_json( array( new Awards_Controller( new Competitions_Repository() ), 'handle_change' ) );
	}

	/**
	 * XPath of an image on the shortlist.
	 *
	 * @param int $entry_id Entry ID.
	 * @return string
	 */
	private function card( int $entry_id ): string {
		return self::CARD . '[@data-entry="' . $entry_id . '"]';
	}

	/**
	 * XPath of an award in the summary, held by an image.
	 *
	 * @param string $award    Award.
	 * @param int    $entry_id Entry ID.
	 * @return string
	 */
	private function slot( string $award, int $entry_id ): string {
		return self::SLOT . '[@data-slot="' . $award . '"][@data-holder="' . $entry_id . '"]';
	}

	/**
	 * The rendered page, by default for the Beginner grade.
	 *
	 * @param array<string, mixed>|null $query Query arguments.
	 * @return string
	 */
	private function render_page( ?array $query = null ): string {
		$this->reset_request();
		$this->set_query(
			$query ?? array(
				'competition' => $this->competition_id,
				'category'    => 'colour',
				'grade'       => 'beginner',
			)
		);

		ob_start();
		( new Awards_Controller( new Competitions_Repository() ) )->render();

		return (string) ob_get_clean();
	}
}
