<?php
/**
 * Tests for Results_Shortcode table markup.
 *
 * @package PhotoCompetitionManager\Tests\Frontend
 */

namespace PhotoCompetitionManager\Tests\Frontend;

use PhotoCompetitionManager\Frontend\Results_Shortcode;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Service\Public_Results;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Actor;
use PhotoCompetitionManager\Service\Awards;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Tests\Entry_Files;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_UnitTestCase;

/**
 * Result cells carry the labels the stacked mobile layout shows in place of the table header.
 */
class Results_Shortcode_Test extends WP_UnitTestCase {

	use Entry_Files;

	/**
	 * The competition setUp() creates.
	 *
	 * @var int
	 */
	private $competition_id;

	/**
	 * Ann's entry, which setUp() creates.
	 *
	 * @var int
	 */
	private $entry_id;

	/**
	 * Create a competition with visible results and one graded entry.
	 */
	public function setUp(): void {
		parent::setUp();

		// These tests show published results without the share link.
		Public_Results::save( Public_Results::PUBLIC );

		$competitions         = new Competitions_Repository();
		$this->competition_id = (int) $competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'     => 'Results Comp',
				'slug'      => 'results-comp',
				'open_date' => '2020-01-01 00:00:00',
				'settings'  => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 1,
						),
					),
					'grades'     => array(
						array(
							'slug'  => 'beginner',
							'label' => 'Beginner',
						),
					),
				),
			)
		);
		Workflow_Fixtures::publish_results( $this->competition_id );

		$member_id = (int) ( new Members_Repository() )->create(
			array(
				'name'  => 'Ann Example',
				'email' => 'ann@example.com',
				'grade' => 'beginner',
			)
		);

		$this->entry_id = ( new Images_Repository() )->create(
			array(
				'competition_id' => $this->competition_id,
				'member_id'      => $member_id,
				'category'       => 'colour',
				'filename'       => 'ann-example-colour.jpg',
			)
		);
		$this->assertIsInt( $this->entry_id, 'The entry was not created.' );
	}

	/**
	 * Member and score cells expose data-label captions for the mobile card layout, and no votes column is shown.
	 */
	public function test_result_cells_have_data_labels_and_no_votes_column(): void {
		$html = ( new Results_Shortcode() )->render( array( 'competition' => 'results-comp' ) );

		$this->assertStringContainsString( '>Ann Example<', $html );
		$cells = array();
		$tags  = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( 'td' ) ) {
			$cells[ (string) $tags->get_attribute( 'class' ) ] = $tags->get_attribute( 'data-label' );
		}
		$this->assertSame( 'Member', $cells['member-name'] ?? null );
		$this->assertSame( 'Score', $cells['score'] ?? null );
		$this->assertStringNotContainsString( 'vote-count', $html );
	}

	/**
	 * With names hidden, the member's name isn't on the page.
	 */
	public function test_hidden_names_leave_out_the_members_name(): void {
		$html = ( new Results_Shortcode() )->render(
			array(
				'competition' => 'results-comp',
				'hide_names'  => 'true',
			)
		);

		$this->assertStringNotContainsString( 'Ann Example', $html );
		$this->assertStringContainsString( 'data-label="Score"', $html );
	}

	/**
	 * With names hidden, the thumbnail doesn't give the member away either: entry files
	 * are named after the member, so it goes through the name-free image permalink (#257).
	 */
	public function test_hidden_names_keep_the_member_out_of_the_image_url(): void {
		$this->write_entry_files( $this->entry_id );

		$html = ( new Results_Shortcode() )->render(
			array(
				'competition' => 'results-comp',
				'hide_names'  => 'true',
			)
		);

		$this->assertStringContainsString( 'class="result-thumbnail"', $html );
		$this->assertStringNotContainsString( 'ann-example', $html );
	}

	/**
	 * An awarded image's award is beside its score, and other images show none.
	 * The share link shows scores before results are published, but the judges
	 * may still be changing their picks, so it shows no awards until then.
	 */
	public function test_an_awarded_image_shows_its_award_beside_its_score(): void {
		$id      = (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Awards Night',
				'slug'       => 'awards-night',
				'open_date'  => '2019-03-01 00:00:00',
				'close_date' => '2019-04-01 00:00:00',
				'settings'   => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 1,
						),
					),
					'voting'     => array(
						'give_awards' => true,
						// Two with one name, and a name to escape.
						'awards'      => array(
							array( 'id' => 'gold', 'name' => '' ),
							array( 'id' => 'hc_1', 'name' => 'Highly Commended' ),
							array( 'id' => 'otter', 'name' => 'Otter & <i>Co</i>' ),
							array( 'id' => 'hc_2', 'name' => 'Highly Commended' ),
						),
					),
				),
			)
		);
		$entries = array();
		foreach ( array( 9, 8, 7, 6, 5, 4 ) as $score ) {
			$entries[ $score ] = Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Scored ' . $score, 'beginner', array( $score ) );
		}
		// The judges don't have to follow the scores.
		foreach ( array( 'gold' => 7, 'hc_1' => 9, 'otter' => 8, 'hc_2' => 6 ) as $award => $score ) {
			$this->assertTrue( ( new Awards() )->give( $id, 'colour', 'beginner', $award, $entries[ $score ] ) );
		}
		( new Competitions_Repository() )->update_share_hash( $id, 'share-hash' );
		$_GET['share'] = 'share-hash';
		$this->assertSame( array( '9', '8', '7', '6', '5', '4' ), $this->scores( 'awards-night' ), 'Results aren\'t published yet.' );
		unset( $_GET['share'] );

		Workflow_Fixtures::publish_results( $id );

		$this->assertSame( array( '9 Highly Commended', '8 Otter & <i>Co</i>', '7 Gold', '6 Highly Commended', '5', '4' ), $this->scores( 'awards-night' ) );

		$competitions = new Competitions_Repository();
		$settings     = json_decode( $competitions->find( $id )->settings, true );

		$settings['voting']['give_awards'] = false;
		$competitions->update( $id, array( 'settings' => $settings ) );
		$this->assertSame( array( '9', '8', '7', '6', '5', '4' ), $this->scores( 'awards-night' ), 'With Give awards off none show.' );
	}

	/**
	 * The text of each score cell on a competition's results page.
	 *
	 * @param string $slug Competition slug.
	 * @return string[]
	 */
	private function scores( string $slug ): array {
		$doc = new \DOMDocument();
		@$doc->loadHTML( '<?xml encoding="utf-8"?>' . ( new Results_Shortcode() )->render( array( 'competition' => $slug ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A fragment.
		$scores = array();
		foreach ( ( new \DOMXPath( $doc ) )->query( '//td[@class="score"]' ) as $cell ) {
			$scores[] = trim( (string) preg_replace( '/\s+/', ' ', $cell->textContent ) );
		}

		return $scores;
	}

	/**
	 * Create a closed interclub competition with published results: Lee's colour entry by Ann
	 * Murphy scores 9, and Bandon's by Bob Byrne scores 4.
	 */
	private function create_interclub_results(): void {
		$competition_id = (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Interclub',
				'slug'       => 'interclub',
				'open_date'  => '2019-01-01 00:00:00',
				'close_date' => '2019-02-01 00:00:00',
				'settings'   => array(
					'interclub'  => array(
						'enabled'            => true,
						'substitutes'        => 0,
						'photographer_limit' => 0,
					),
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
		foreach ( array( 'Lee Camera Club' => array( 'Ann Murphy', 9 ), 'Bandon Camera Club' => array( 'Bob Byrne', 4 ) ) as $club => list( $photographer, $score ) ) {
			$club_id  = (int) ( new Members_Repository() )->create(
				array(
					'name'  => $club,
					'email' => sanitize_title( $club ) . '@example.com',
					'grade' => 'beginner',
				)
			);
			$image_id = Entry_Fixtures::insert_entry( $competition_id, 'colour', $club_id, array( $score ) );
			( new Images_Repository() )->update_photographer( $image_id, $photographer );
		}
		Workflow_Fixtures::publish_results( $competition_id );
	}

	public function test_an_interclub_entry_shows_its_photographer_and_club(): void {
		$this->create_interclub_results();

		$html = ( new Results_Shortcode() )->render( array( 'competition' => 'interclub' ) );

		$this->assertStringContainsString( '>Ann Murphy — Lee Camera Club<', $html );
	}

	public function test_interclub_results_show_each_grades_club_standings(): void {
		$this->create_interclub_results();

		$html = ( new Results_Shortcode() )->render( array( 'competition' => 'interclub' ) );

		preg_match_all( '#<tr class="club-standing">\s*<td class="position">(\d+|—)</td>\s*<td class="club-name"[^>]*>([^<]+)</td>\s*<td class="panel-total"[^>]*>\s*(\d+) <span class="panel-position">\((\d+)\)</span>\s*</td>\s*<td class="club-total"[^>]*>(\d+|—)</td>\s*</tr>#u', $html, $rows, PREG_SET_ORDER );
		$this->assertSame(
			array( array( '1', 'Lee Camera Club', '9', '1', '9' ), array( '2', 'Bandon Camera Club', '4', '2', '4' ) ),
			array_map( static fn( array $row ): array => array_slice( $row, 1 ), $rows )
		);
	}

	public function test_hidden_names_leave_out_photographers_clubs_and_the_club_standings(): void {
		$this->create_interclub_results();

		$html = ( new Results_Shortcode() )->render(
			array(
				'competition' => 'interclub',
				'hide_names'  => 'true',
			)
		);

		$this->assertStringContainsString( 'data-label="Score">9</td>', $html );
		$this->assertStringNotContainsString( 'Ann Murphy', $html );
		$this->assertStringNotContainsString( 'Lee Camera Club', $html );
	}

	/**
	 * Results night when next month's competition was created early: with
	 * no competition named, the page shows the competition whose results
	 * are out, not the newest one.
	 */
	public function test_defaults_to_latest_competition_with_visible_results(): void {
		$this->create_next_month();

		$html = ( new Results_Shortcode() )->render( array() );

		$this->assertStringContainsString( '>Ann Example<', $html );
	}

	/**
	 * With no results out, the page still names the competition but shows
	 * no entries.
	 */
	public function test_default_without_visible_results_shows_none(): void {
		$this->hide_results();

		$html = ( new Results_Shortcode() )->render( array() );

		$this->assertStringContainsString( 'Results Comp - Results', $html );
		$this->assertStringNotContainsString( '>Ann Example<', $html );
	}

	/**
	 * A share link picks its competition and shows its results before
	 * they're out, even when another competition's results are out.
	 */
	public function test_share_link_shows_its_competitions_hidden_results(): void {
		$this->hide_results( 'share-hash' );
		Workflow_Fixtures::publish_results( $this->create_later( 'Other Comp', 'other-comp' ) );
		$_GET['share'] = 'share-hash';

		$html = ( new Results_Shortcode() )->render( array() );

		$this->assertStringContainsString( 'Results Comp - Results', $html );
		$this->assertStringContainsString( '>Ann Example<', $html );
	}

	/**
	 * An unknown share link falls back to the latest results that are out.
	 */
	public function test_unknown_share_link_falls_back_to_latest_visible_results(): void {
		$this->create_next_month();
		$_GET['share'] = 'unknown-hash';

		$html = ( new Results_Shortcode() )->render( array() );

		$this->assertStringContainsString( '>Ann Example<', $html );
	}

	/**
	 * An unknown share link falls back to the default competition, but
	 * doesn't show its hidden results.
	 */
	public function test_unknown_share_link_keeps_the_fallbacks_hidden_results_hidden(): void {
		$this->hide_results( 'share-hash' );
		$_GET['share'] = 'unknown-hash';

		$html = ( new Results_Shortcode() )->render( array() );

		$this->assertStringContainsString( 'Results Comp - Results', $html );
		$this->assertStringNotContainsString( '>Ann Example<', $html );
	}

	/**
	 * An archived competition's share link no longer picks it.
	 */
	public function test_share_link_of_an_archived_competition_falls_back_to_the_latest_results(): void {
		$archived = $this->create_later( 'Archived Comp', 'archived-comp' );
		$competitions = new Competitions_Repository();
		$competitions->update_share_hash( $archived, 'share-hash' );
		$competitions->archive( $archived );
		$_GET['share'] = 'share-hash';

		$html = ( new Results_Shortcode() )->render( array() );

		$this->assertStringNotContainsString( 'Archived Comp', $html );
		$this->assertStringContainsString( '>Ann Example<', $html );
	}

	public function test_competition_zero_falls_back_like_no_competition(): void {
		$html = ( new Results_Shortcode() )->render( array( 'competition' => '0' ) );

		$this->assertStringContainsString( '>Ann Example<', $html );
	}

	/**
	 * A competition named but not found is an error, not another
	 * competition's results.
	 */
	public function test_unknown_competition_name_shows_an_error(): void {
		$html = ( new Results_Shortcode() )->render( array( 'competition' => 'missing' ) );

		$this->assertStringContainsString( '<p class="error">', $html );
		$this->assertStringNotContainsString( 'Results Comp', $html );
	}

	public function test_no_competitions_shows_an_error(): void {
		( new Competitions_Repository() )->archive( $this->competition_id );

		$html = ( new Results_Shortcode() )->render( array() );

		$this->assertStringContainsString( '<p class="error">', $html );
	}

	/**
	 * While the club keeps results private, published results need the
	 * competition's share link too.
	 */
	public function test_published_results_need_the_share_link_while_the_clubs_results_are_private(): void {
		( new Competitions_Repository() )->update_share_hash( $this->competition_id, 'share-hash' );
		Public_Results::save( Public_Results::PRIVATE );

		$private = ( new Results_Shortcode() )->render( array( 'competition' => 'results-comp' ) );
		$_GET['share'] = 'share-hash';
		$shared        = ( new Results_Shortcode() )->render( array( 'competition' => 'results-comp' ) );

		$this->assertStringNotContainsString( '>Ann Example<', $private );
		$this->assertStringContainsString( '>Ann Example<', $shared );
	}

	/**
	 * Clear the share parameter set by the share link tests, and remove entry files.
	 */
	public function tearDown(): void {
		unset( $_GET['share'] );
		$this->remove_entry_files();

		parent::tearDown();
	}

	/**
	 * Close the published competition and create next month's after it,
	 * with its results hidden: newer by both open and creation date.
	 */
	private function create_next_month(): void {
		$competitions = new Competitions_Repository();
		$published    = $competitions->find_by_slug( 'results-comp' );
		$competitions->update( (int) $published->id, array( 'close_date' => '2020-02-01 00:00:00' ) );
		$GLOBALS['wpdb']->update( $competitions->table(), array( 'created_at' => '2020-01-01 00:00:00' ), array( 'id' => $published->id ) );
		$competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'     => 'Next Month',
				'slug'      => 'next-month',
				'open_date' => '2020-02-01 00:00:00',
			)
		);
	}

	/**
	 * Hide the setUp competition's results, and give it a share link.
	 *
	 * @param string $share_hash Share hash, or '' for none.
	 */
	private function hide_results( string $share_hash = '' ): void {
		( new Competition_Workflow() )->unpublish_results( $this->competition_id );
		if ( '' !== $share_hash ) {
			( new Competitions_Repository() )->update_share_hash( $this->competition_id, $share_hash );
		}
	}

	/**
	 * Create a competition opening a year after the setUp one.
	 *
	 * @param string $title Title.
	 * @param string $slug  Slug.
	 * @return int Competition ID.
	 */
	private function create_later( string $title, string $slug ): int {
		$competitions = new Competitions_Repository();
		$competitions->update( $this->competition_id, array( 'close_date' => '2020-02-01 00:00:00' ) );

		return (int) $competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => $title,
				'slug'       => $slug,
				'open_date'  => '2021-01-01 00:00:00',
				'close_date' => '2021-01-05 00:00:00',
			)
		);
	}

	/**
	 * Grades come from the club's list, not the list the competition has
	 * stored.
	 */
	public function test_uses_club_grade_labels(): void {
		update_option(
			'photo_comp_default_settings',
			Competition_Settings::encode(
				array(
					'grades' => array(
						array(
							'slug'  => 'beginner',
							'label' => 'Club Starters',
						),
					),
				)
			)
		);

		$html = ( new Results_Shortcode() )->render( array( 'competition' => 'results-comp' ) );

		$this->assertStringContainsString( 'Club Starters', $html );
	}

	/**
	 * A type that renames a grade shows its name on the public results.
	 */
	public function test_results_page_shows_type_grade_names(): void {
		$type_id = Type_Fixtures::create( 'Cups', array( 'beginner' => 'Novice Cup' ) );
		// The type is locked once a competition has entries, so set it directly.
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'photocomp_competitions', array( 'type_id' => $type_id ), array( 'id' => $this->competition_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$html = ( new Results_Shortcode() )->render( array( 'competition' => 'results-comp' ) );

		$this->assertStringContainsString( 'Novice Cup', $html );
		$this->assertStringNotContainsString( '>Beginner<', $html );
	}

	/**
	 * Share links that a named competition with hidden results is given.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function share_link_cases(): array {
		return array(
			'no share link'          => array( '', false ),
			'another share link'     => array( 'wrong-hash', false ),
			'share link in capitals' => array( 'SHARE-HASH', false ),
			'its own share link'     => array( 'share-hash', true ),
		);
	}

	/**
	 * A named competition with hidden results shows them only with its
	 * share link.
	 *
	 * @dataProvider share_link_cases
	 *
	 * @param string $share Share link hash in the request.
	 * @param bool   $shown Whether the results are shown.
	 */
	public function test_named_competition_shows_hidden_results_only_with_its_share_link( string $share, bool $shown ): void {
		$this->hide_results( 'share-hash' );
		$_GET['share'] = $share;

		$html = ( new Results_Shortcode() )->render( array( 'competition' => 'results-comp' ) );

		$this->assertSame( $shown, str_contains( $html, '>Ann Example<' ) );
	}

	/**
	 * Ungraded entries are for admins to fix and never appear on the page,
	 * and they don't move the graded entries' positions.
	 */
	public function test_ungraded_entry_is_left_out_and_graded_positions_are_kept(): void {
		Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Ben Example', 'beginner', array( 9 ) );
		Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'No Grade', '', array( 20 ) );
		Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Old Grade', 'retired', array( 15 ) );

		$html = ( new Results_Shortcode() )->render( array( 'competition' => 'results-comp' ) );

		$this->assertStringNotContainsString( 'No Grade', $html );
		$this->assertStringNotContainsString( 'Old Grade', $html );
		$this->assertStringNotContainsString( 'Ungraded', $html );
		$this->assertMatchesRegularExpression( '#<td class="position">1</td>.*?Ben Example.*?<td class="position">2</td>.*?Ann Example#s', $html );
	}

	/**
	 * A member deleted after results are published stays in their place,
	 * as a former member without an image, and nobody moves up.
	 */
	public function test_a_deleted_members_entry_keeps_its_place_as_a_former_member(): void {
		$winner    = Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Zed Winner', 'beginner', array( 9 ) );
		$member_id = (int) ( new Images_Repository() )->find( $winner )->member_id;
		( new Results_Shortcode() )->render( array( 'competition' => 'results-comp' ) );

		( new Entries() )->remove_member_entries( Actor::admin(), $member_id );
		( new Members_Repository() )->delete( $member_id );
		$html = ( new Results_Shortcode() )->render( array( 'competition' => 'results-comp' ) );

		$this->assertStringContainsString( '>Former member<', $html );
		$this->assertStringNotContainsString( 'Zed Winner', $html );
		$this->assertStringContainsString( 'Image unavailable', $html );
		$this->assertMatchesRegularExpression( '/Former member.*Ann Example/s', $html );
	}

	/**
	 * Recorded results stay on the page after every entry is removed, as
	 * they do on the Results screen.
	 */
	public function test_recorded_results_are_shown_after_every_entry_is_removed(): void {
		( new Results_Shortcode() )->render( array( 'competition' => 'results-comp' ) );
		$image = ( new Images_Repository() )->find_entered( $this->competition_id )[0];

		( new Entries() )->remove( Actor::admin(), $this->competition_id, (int) $image->id );
		$html = ( new Results_Shortcode() )->render( array( 'competition' => 'results-comp' ) );

		$this->assertStringNotContainsString( 'No images submitted', $html );
		$this->assertStringContainsString( '>Ann Example<', $html );
		$this->assertStringContainsString( 'Image unavailable', $html );
	}
}
