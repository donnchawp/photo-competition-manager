<?php
/**
 * Tests for the results email's {results_table}.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Install\Activator;
use PhotoCompetitionManager\Tests\Entry_Files;
use PhotoCompetitionManager\Tests\Vote_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Email_Job_Manager;
use PhotoCompetitionManager\Service\Email_Service;
use PhotoCompetitionManager\Service\Results_Analytics;
use PhotoCompetitionManager\Service\Results_Ranking;
use WP_UnitTestCase;

/**
 * @covers \PhotoCompetitionManager\Service\Email_Job_Manager
 */
class Results_Table_Render_Test extends WP_UnitTestCase {

	use Entry_Files;

	const SLUG = 'autumn-open';

	/**
	 * @var Email_Job_Manager
	 */
	private $manager;

	/**
	 * @var Images_Repository
	 */
	private $images;

	/**
	 * @var Members_Repository
	 */
	private $members;

	/**
	 * @var Votes_Repository
	 */
	private $votes;

	/**
	 * Email service that records the merge tags each send was given.
	 *
	 * @var Email_Service
	 */
	private $email;

	/**
	 * @var int
	 */
	private $competition_id;

	public function set_up(): void {
		parent::set_up();
		Activator::activate();

		$competitions  = new Competitions_Repository();
		$this->images  = new Images_Repository();
		$this->members = new Members_Repository();
		$this->votes   = new Votes_Repository();

		$this->email = new class() extends Email_Service {
			/**
			 * Merge tags given to send(), in order.
			 *
			 * @var array<int, array<string, string>>
			 */
			public $sent_tags = array();

			public function send( string $kind, object $member, ?object $competition, array $tags, array $headers = array() ) {
				$this->sent_tags[] = $tags;
				return 'sent';
			}
		};

		$this->manager = new Email_Job_Manager(
			$competitions,
			$this->images,
			$this->members,
			$this->votes,
			new Results_Analytics( $competitions, $this->images, $this->members, $this->votes ),
			new Results_Ranking( $this->images, $this->votes, $this->members ),
			$this->email
		);

		$this->competition_id = (int) $competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Autumn Open',
				'slug'       => self::SLUG,
				'open_date'  => null,
				'close_date' => null,
				'settings'   => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
						array(
							'slug'  => 'mono',
							'label' => 'Black & White',
						),
					),
				),
			)
		);
	}

	public function tear_down(): void {
		$this->remove_entry_files();
		parent::tear_down();
	}

	public function test_results_table_for_a_member_with_entries_in_several_categories(): void {
		$member = $this->seed_member( 'Ada', 'ada@example.com' );
		$rival  = $this->seed_member( 'Grace', 'grace@example.com' );

		$colour = $this->seed_image( $member, 'colour', 'ada-colour.jpg', 3 );
		$this->write_entry_files( $colour );
		$mono       = $this->seed_image( $member, 'mono', 'ada-mono.jpg', 7 );
		$rival_shot = $this->seed_image( $rival, 'colour', 'grace-colour.jpg', 4 );

		Vote_Fixtures::cast( $this->competition_id, 'colour', array( $colour => 9 ), 'Judge A', '2026-01-01 10:00:00' );
		Vote_Fixtures::cast( $this->competition_id, 'colour', array( $colour => 7 ), 'Judge B', '2026-01-01 10:01:00' );
		Vote_Fixtures::cast( $this->competition_id, 'colour', array( $colour => 6 ), 'Judge C', '2026-01-01 10:02:00' );
		Vote_Fixtures::cast( $this->competition_id, 'colour', array( $rival_shot => 8 ), 'Judge A', '2026-01-01 10:03:00' );
		Vote_Fixtures::cast( $this->competition_id, 'colour', array( $rival_shot => 8 ), 'Judge B', '2026-01-01 10:04:00' );
		Vote_Fixtures::cast( $this->competition_id, 'colour', array( $rival_shot => 8 ), 'Judge C', '2026-01-01 10:05:00' );
		Vote_Fixtures::cast( $this->competition_id, 'mono', array( $mono => 5 ), 'Judge A', '2026-01-01 10:06:00' );
		Vote_Fixtures::cast( $this->competition_id, 'mono', array( $mono => 4 ), 'Judge B', '2026-01-01 10:07:00' );

		$html = $this->results_table_for( $member );
		$text = preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $html ) ) );

		$this->assertStringContainsString( 'Colour - Image #3 Rank: 2 of 2 (Beginner) Final Score: 22', $text );
		$this->assertStringContainsString( 'Black & White - Image #7 Rank: 1 of 1 (Beginner) Final Score: 9', $text );
		// Only the colour entry has a thumbnail on disk.
		$this->assertSame( 1, preg_match_all( '/<img /', $html ) );
		$this->assertStringContainsString( '/colour/ada-colour-thumb.jpg', $html );
	}

	public function test_results_table_for_an_ungraded_member_leaves_out_the_rank(): void {
		// A grade the club no longer lists puts the entry in the ungraded group.
		$member = Member_Fixtures::insert_with_grade( 'Ada', 'ada@example.com', 'retired' );
		$colour = $this->seed_image( $member, 'colour', 'ada-colour.jpg', 3 );
		Vote_Fixtures::cast( $this->competition_id, 'colour', array( $colour => 9 ), 'Judge A', '2026-01-01 10:00:00' );
		Vote_Fixtures::cast( $this->competition_id, 'colour', array( $colour => 6 ), 'Judge B', '2026-01-01 10:01:00' );

		$text = wp_strip_all_tags( $this->results_table_for( $member ) );

		$this->assertStringContainsString( 'Final Score: 15', preg_replace( '/\s+/', ' ', $text ) );
		$this->assertStringNotContainsString( 'Rank:', $text );
	}

	public function test_detailed_results_in_judged_competition_show_total_only(): void {
		( new Competitions_Repository() )->update(
			$this->competition_id,
			array(
				'settings' => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
					'voting'     => array(
						'auth_mode'    => 'judges',
						'score_matrix' => array( 5, 4, 3 ),
					),
				),
			)
		);
		$member = $this->seed_member( 'Ada', 'ada@example.com' );
		$colour = $this->seed_image( $member, 'colour', 'ada-colour.jpg', 3 );
		// Judges' votes carry the judge, not a voter name.
		$judges = new Judges_Repository();
		foreach ( array( 'a' => 5, 'b' => 4 ) as $judge => $score ) {
			Vote_Fixtures::cast_by_judge( $this->competition_id, 'colour', $judges->create( 'Judge ' . $judge, $judge . '@example.com' ), array( $colour => $score ) );
		}

		$html = $this->results_table_for( $member );

		$this->assertStringContainsString( 'Final Score:', $html );
		$this->assertStringContainsString( '<strong>9</strong>', $html );
		$this->assertStringNotContainsString( 'Vote #', $html );
		$this->assertStringNotContainsString( 'Median', $html );
		$this->assertStringNotContainsString( 'Total Votes', $html );
	}

	/**
	 * The email can go out with the results still hidden, once the competition has closed.
	 *
	 * @testWith [true]
	 *           [false]
	 *
	 * @param bool $published Whether results are published.
	 */
	public function test_a_member_reads_what_judges_wrote_about_their_own_images_once_results_are_published( bool $published ): void {
		$ada    = $this->seed_member( 'Ada', 'ada@example.com' );
		$bob    = $this->seed_member( 'Bob', 'bob@example.com' );
		$colour = $this->seed_image( $ada, 'colour', 'ada-colour.jpg', 3 );
		$bobs   = $this->seed_image( $bob, 'colour', 'bob-colour.jpg', 4 );
		Vote_Fixtures::cast_by_judge(
			$this->competition_id,
			'colour',
			( new Judges_Repository() )->create( 'Judy', 'judy@example.com' ),
			array(
				$colour => 5,
				$bobs   => 4,
			),
			'',
			array(
				$colour => "<b>Lovely</b>\nlight",
				$bobs   => 'For Bob',
			)
		);
		if ( $published ) {
			Workflow_Fixtures::publish_results( $this->competition_id );
		}

		$html = $this->results_table_for( $ada );

		$this->assertSame( $published ? 1 : 0, preg_match( '#&lt;b&gt;Lovely&lt;/b&gt;<br />\s*light</p>#', $html ) );
		$this->assertDoesNotMatchRegularExpression( '/judy|for bob/i', $html );
	}

	public function test_a_clubs_results_show_its_photographers_and_its_panels_and_place(): void {
		( new Competitions_Repository() )->update(
			$this->competition_id,
			array(
				'settings' => array(
					'interclub'  => array(
						'enabled'            => true,
						'substitutes'        => 0,
						'photographer_limit' => 0,
					),
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
						array(
							'slug'  => 'mono',
							'label' => 'Black & White',
						),
					),
				),
			)
		);
		$lee    = $this->seed_member( 'Lee Camera Club', 'lee@example.com' );
		$bandon = $this->seed_member( 'Bandon Camera Club', 'bandon@example.com' );
		$entry  = $this->seed_image( $lee, 'colour', 'lee-colour.jpg', 1 );
		$this->images->update_photographer( $entry, 'Ann Murphy' );
		Vote_Fixtures::cast( $this->competition_id, 'colour', array( $entry => 9 ), 'Judge A', '2026-01-01 10:00:00' );
		Vote_Fixtures::cast( $this->competition_id, 'colour', array( $this->seed_image( $bandon, 'colour', 'bandon-colour.jpg', 2 ) => 4 ), 'Judge A', '2026-01-01 10:01:00' );
		Vote_Fixtures::cast( $this->competition_id, 'mono', array( $this->seed_image( $bandon, 'mono', 'bandon-mono.jpg', 2 ) => 5 ), 'Judge A', '2026-01-01 10:02:00' );

		$html = $this->results_table_for( $lee );

		$this->assertMatchesRegularExpression( '#Photographer:</td>\s*<td[^>]*>Ann Murphy</td>#', $html );
		$this->assertMatchesRegularExpression( '#Colour:</td>\s*<td[^>]*>9, place 1 of 2</td>#', $html );
		$this->assertMatchesRegularExpression( '#Black &amp; White:</td>\s*<td[^>]*>No panel</td>#', $html );
		$this->assertMatchesRegularExpression( '#Total:</td>\s*<td[^>]*>No overall place: a panel is missing</td>#', $html );
	}

	public function test_a_member_with_no_entries_gets_a_note_and_no_table(): void {
		$member = $this->seed_member( 'Ada', 'ada@example.com' );

		$html = $this->results_table_for( $member );

		$this->assertStringNotContainsString( '<table', $html );
		$this->assertMatchesRegularExpression( '#<p><em>[^<]+</em></p>#', $html );
	}

	/**
	 * Send a member the detailed results email and return its {results_table}.
	 *
	 * @param int $member_id Member ID.
	 * @return string HTML.
	 */
	private function results_table_for( int $member_id ): string {
		$this->manager->process_batch( $this->manager->queue( 'results_detailed', $this->competition_id, array( $member_id ) ) );

		$this->assertCount( 1, $this->email->sent_tags );

		return $this->email->sent_tags[0]['{results_table}'];
	}

	/**
	 * Seed a member and return their ID.
	 *
	 * @param string $name  Name.
	 * @param string $email Email.
	 * @return int
	 */
	private function seed_member( string $name, string $email ): int {
		return (int) $this->members->create(
			array(
				'name'  => $name,
				'email' => $email,
				'grade' => 'beginner',
			)
		);
	}

	/**
	 * Seed an entry and return its ID.
	 *
	 * @param int    $member_id     Member ID.
	 * @param string $category      Category slug.
	 * @param string $filename      Filename.
	 * @param int    $random_number Entry number.
	 * @return int
	 */
	private function seed_image( int $member_id, string $category, string $filename, int $random_number ): int {
		return (int) $this->images->create(
			array(
				'competition_id' => $this->competition_id,
				'member_id'      => $member_id,
				'category'       => $category,
				'filename'       => $filename,
				'random_number'  => $random_number,
			)
		);
	}
}
