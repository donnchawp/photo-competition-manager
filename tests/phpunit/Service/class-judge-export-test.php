<?php
/**
 * Tests for exporting a judge's personal data.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Draft_Scores_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Written_Critiques;
use PhotoCompetitionManager\Tests\Vote_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use WP_UnitTestCase;

/**
 * WordPress's personal data export covers what the club holds about a judge,
 * and nothing about the entrants or the other judges.
 *
 * @covers \PhotoCompetitionManager\Service\Judge_Export
 */
class Judge_Export_Test extends WP_UnitTestCase {

	/**
	 * @var Judges_Repository
	 */
	private $judges;

	public function setUp(): void {
		parent::setUp();

		$this->judges = new Judges_Repository();
	}

	public function test_exporting_a_judge_gives_each_of_their_records(): void {
		$judy  = (int) $this->judges->create( 'Judy Kelly', 'judy@example.com' );
		$other = (int) $this->judges->create( 'Judith Kelly', 'judy@example.com' );
		$this->judges->create( 'Punch', 'punch@example.com' );

		$this->assertEqualSets(
			array(
				array(
					'Name'  => 'Judy Kelly',
					'Email' => 'judy@example.com',
					'Added' => $this->judges->find( $judy )->created_at,
				),
				array(
					'Name'  => 'Judith Kelly',
					'Email' => 'judy@example.com',
					'Added' => $this->judges->find( $other )->created_at,
				),
			),
			$this->only( $this->export( 'judy@example.com' ), 'photo-competition-judge' )
		);
	}

	public function test_exporting_a_judge_gives_the_competitions_they_judge_without_their_link(): void {
		$judy        = (int) $this->judges->create( 'Judy Kelly', 'judy@example.com' );
		$spring      = $this->create_competition( 'judge-export-spring', 'Spring Open', '2026-03-01 00:00:00', '2026-03-06 00:00:00' );
		$autumn      = $this->create_competition( 'judge-export-autumn', 'Autumn Open', '2026-09-01 00:00:00', null );
		$assignments = new Competition_Judges_Repository();
		$tokens      = array( $assignments->assign( $spring, $judy ), $assignments->assign( $autumn, $judy ) );
		$assignments->mark_sent( $spring, $judy );
		$assignments->assign( $spring, (int) $this->judges->create( 'Punch', 'punch@example.com' ) );

		$items    = $this->export( 'judy@example.com' );
		$exported = array_column( $this->only( $items, 'photo-competition-judging' ), null, 'Competition' );

		$this->assertEqualSets( array( 'Autumn Open', 'Spring Open' ), array_keys( $exported ) );
		$this->assertSame( '2026-03-01 00:00:00', $exported['Spring Open']['Opens'] );
		$this->assertSame( '2026-03-06 00:00:00', $exported['Spring Open']['Closes'] );
		$this->assertSame( 'Yes', $exported['Spring Open']['Judge link sent'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $exported['Spring Open']['Sent'] );
		$this->assertSame( '', $exported['Autumn Open']['Closes'] );
		$this->assertSame( 'No', $exported['Autumn Open']['Judge link sent'] );
		$this->assertArrayNotHasKey( 'Sent', $exported['Autumn Open'] );
		foreach ( $tokens as $token ) {
			$this->assertStringNotContainsString( $token, (string) wp_json_encode( $items ) );
		}
	}

	public function test_exporting_a_judge_gives_their_scores_and_critiques_without_entrants_or_other_judges(): void {
		$competition_id = $this->create_competition( 'judge-export-votes', 'Spring Open' );
		$janes          = $this->create_entry( $competition_id, 'colour', 'Jane Doe', 'Sunset Over Kinsale' );
		$johns          = $this->create_entry( $competition_id, 'mono', 'John Murphy', 'Old Head Lighthouse' );
		$judy           = (int) $this->judges->create( 'Judy Kelly', 'judy@example.com' );
		$punch          = (int) $this->judges->create( 'Punch', 'punch@example.com' );
		Vote_Fixtures::cast_by_judge( $competition_id, 'colour', $judy, array( $janes => 8 ), '', array( $janes => "<b>Lovely</b>\nlight" ) );
		Vote_Fixtures::cast_by_judge( $competition_id, 'mono', $judy, array( $johns => 6 ) );
		Vote_Fixtures::cast_by_judge( $competition_id, 'colour', $punch, array( $janes => 3 ), '', array( $janes => 'Too dark for Punch' ) );

		$items    = $this->export( 'judy@example.com' );
		$exported = array_column( $this->only( $items, 'photo-competition-judge-scores' ), null, 'Category' );

		$this->assertEqualSets( array( 'Colour', 'Mono' ), array_keys( $exported ) );
		$this->assertSame(
			array(
				'Competition'  => 'Spring Open',
				'Category'     => 'Colour',
				'Image number' => (string) ( new Images_Repository() )->find( $janes )->random_number,
				'Score'        => '8',
				'Critique'     => "&lt;b&gt;Lovely&lt;/b&gt;<br />\nlight",
			),
			$exported['Colour']
		);
		$this->assertSame( '6', $exported['Mono']['Score'] );
		$this->assertSame( '', $exported['Mono']['Critique'] );
		$this->assertDoesNotMatchRegularExpression( '/jane|john|sunset|lighthouse|punch/i', (string) wp_json_encode( $items ) );

		// As the judge reads it, in the page WordPress makes of the export.
		require_once ABSPATH . 'wp-admin/includes/privacy-tools.php';
		$page = wp_privacy_generate_personal_data_export_group_html(
			array(
				'group_label' => 'Scores',
				'items'       => array_column( array_filter( $items, fn( $item ) => 'photo-competition-judge-scores' === $item['group_id'] ), 'data' ),
			)
		);
		$this->assertMatchesRegularExpression( '#<td>&lt;b&gt;Lovely&lt;/b&gt;<br ?/?>\s*light</td>#', $page );
	}

	public function test_exporting_a_judge_says_when_an_admin_edited_their_critique(): void {
		$competition_id = $this->create_competition( 'judge-export-edited', 'Spring Open' );
		$janes          = $this->create_entry( $competition_id, 'colour', 'Jane Doe', 'Sunset Over Kinsale' );
		$judy           = (int) $this->judges->create( 'Judy Kelly', 'judy@example.com' );
		Vote_Fixtures::cast_by_judge( $competition_id, 'colour', $judy, array( $janes => 8 ), '', array( $janes => 'Lovely light' ) );
		$vote = ( new Votes_Repository() )->find_by_image( $janes )[0];
		$this->assertTrue( ( new Written_Critiques() )->edit( ( new Competitions_Repository() )->find( $competition_id ), (int) $vote->id, 'Lovely' ) );

		$exported = $this->only( $this->export( 'judy@example.com' ), 'photo-competition-judge-scores' )[0];

		$this->assertSame( 'Lovely', $exported['Critique'] );
		$this->assertSame( ( new Votes_Repository() )->find_by_image( $janes )[0]->critique_edited_at, $exported['Critique edited by the club'] );
	}

	public function test_exporting_a_judge_gives_the_scores_and_critiques_they_havent_submitted(): void {
		$competition_id = $this->create_competition( 'judge-export-drafts', 'Spring Open' );
		$janes          = $this->create_entry( $competition_id, 'colour', 'Jane Doe', 'Sunset Over Kinsale' );
		$marys          = $this->create_entry( $competition_id, 'colour', 'Mary Byrne', 'Fastnet Rock' );
		$judy           = (int) $this->judges->create( 'Judy Kelly', 'judy@example.com' );
		$drafts         = new Draft_Scores_Repository();
		$drafts->save( $competition_id, 'colour', $judy, $janes, 7 );
		$drafts->save_critique( $competition_id, 'colour', $judy, $janes, "Nice\nsky" );
		$drafts->save_critique( $competition_id, 'colour', $judy, $marys, 'Crop tighter' );
		$drafts->save( $competition_id, 'colour', (int) $this->judges->create( 'Punch', 'punch@example.com' ), $janes, 2 );

		$items    = $this->export( 'judy@example.com' );
		$exported = array_column( $this->only( $items, 'photo-competition-judge-drafts' ), null, 'Image number' );
		$images   = new Images_Repository();

		$this->assertSame(
			array(
				'Competition'  => 'Spring Open',
				'Category'     => 'Colour',
				'Image number' => (string) $images->find( $janes )->random_number,
				'Score'        => '7',
				'Critique'     => "Nice<br />\nsky",
			),
			$exported[ $images->find( $janes )->random_number ]
		);
		$this->assertSame( '', $exported[ $images->find( $marys )->random_number ]['Score'] );
		$this->assertSame( 'Crop tighter', $exported[ $images->find( $marys )->random_number ]['Critique'] );
		$this->assertCount( 2, $exported );
		$this->assertSame( array(), $this->only( $items, 'photo-competition-judge-scores' ) );
		$this->assertDoesNotMatchRegularExpression( '/jane|mary|sunset|fastnet|punch/i', (string) wp_json_encode( $items ) );
	}

	public function test_exporting_a_judge_gives_the_judging_of_each_of_their_records(): void {
		$spring = $this->create_competition( 'judge-export-both-spring', 'Spring Open', '2026-03-01 00:00:00', '2026-03-06 00:00:00' );
		$autumn = $this->create_competition( 'judge-export-both-autumn', 'Autumn Open', '2026-09-01 00:00:00', null );
		$janes  = $this->create_entry( $spring, 'colour', 'Jane Doe', 'Sunset Over Kinsale' );
		$johns  = $this->create_entry( $autumn, 'mono', 'John Murphy', 'Old Head Lighthouse' );
		$judy   = (int) $this->judges->create( 'Judy Kelly', 'judy@example.com' );
		$judith = (int) $this->judges->create( 'Judith Kelly', 'judy@example.com' );

		$assignments = new Competition_Judges_Repository();
		$assignments->assign( $spring, $judy );
		$assignments->assign( $autumn, $judith );
		Vote_Fixtures::cast_by_judge( $spring, 'colour', $judy, array( $janes => 8 ) );
		Vote_Fixtures::cast_by_judge( $autumn, 'mono', $judith, array( $johns => 5 ) );
		( new Draft_Scores_Repository() )->save( $spring, 'colour', $judith, $janes, 4 );

		$items = $this->export( 'judy@example.com' );

		$this->assertEqualSets( array( 'Spring Open', 'Autumn Open' ), array_column( $this->only( $items, 'photo-competition-judging' ), 'Competition' ) );
		$this->assertEqualSets( array( '8', '5' ), array_column( $this->only( $items, 'photo-competition-judge-scores' ), 'Score' ) );
		$this->assertSame( array( '4' ), array_column( $this->only( $items, 'photo-competition-judge-drafts' ), 'Score' ) );
	}

	public function test_exporting_an_address_with_no_judge_gives_nothing(): void {
		$this->judges->create( 'Judy Kelly', 'judy@example.com' );

		$this->assertSame(
			array(
				'data' => array(),
				'done' => true,
			),
			$this->exporter()( 'nobody@example.com', 1 )
		);
	}

	/**
	 * Create a competition with Colour and Mono categories.
	 *
	 * @param string      $slug       Slug.
	 * @param string      $title      Title.
	 * @param string      $open_date  Opening date.
	 * @param string|null $close_date Closing date.
	 * @return int Competition ID.
	 */
	private function create_competition( string $slug, string $title, string $open_date = '2020-01-01 00:00:00', ?string $close_date = null ): int {
		return (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => $title,
				'slug'       => $slug,
				'open_date'  => $open_date,
				'close_date' => $close_date,
				'settings'   => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 2,
						),
						array(
							'slug'  => 'mono',
							'label' => 'Mono',
							'quota' => 2,
						),
					),
				),
			)
		);
	}

	/**
	 * Create a member's entry.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param string $member_name    The entrant's name.
	 * @param string $title          The image's title, as its file name.
	 * @return int Entry ID.
	 */
	private function create_entry( int $competition_id, string $category, string $member_name, string $title ): int {
		$member_id = (int) ( new Members_Repository() )->create(
			array(
				'name'  => $member_name,
				'email' => sanitize_title( $member_name ) . '@example.com',
				'grade' => 'beginner',
			)
		);

		return (int) ( new Images_Repository() )->create(
			array(
				'competition_id' => $competition_id,
				'member_id'      => $member_id,
				'category'       => $category,
				'filename'       => sanitize_title( $title ) . '.jpg',
				'photographer'   => $member_name,
			)
		);
	}

	/**
	 * The judges exporter callback, as WordPress registers it.
	 *
	 * @return callable
	 */
	private function exporter(): callable {
		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );

		$this->assertArrayHasKey( 'photo-competition-manager-judges', $exporters );
		$this->assertSame( 'Photo Competition Manager judges', $exporters['photo-competition-manager-judges']['exporter_friendly_name'] );

		return $exporters['photo-competition-manager-judges']['callback'];
	}

	/**
	 * Run the judges exporter through every page, as Tools > Export Personal Data does.
	 *
	 * @param string $email Email address.
	 * @return array<int, array<string, mixed>> Every item exported.
	 */
	private function export( string $email ): array {
		$exporter = $this->exporter();
		$items    = array();

		for ( $page = 1; $page <= 50; $page++ ) {
			$response = $exporter( $email, $page );
			$items    = array_merge( $items, $response['data'] );
			if ( $response['done'] ) {
				return $items;
			}
		}

		$this->fail( 'The export never finished.' );
	}

	/**
	 * Each item in a group, as its fields' names and values.
	 *
	 * @param array<int, array<string, mixed>> $items    Exported items.
	 * @param string                           $group_id Group ID.
	 * @return array<int, array<string, string>>
	 */
	private function only( array $items, string $group_id ): array {
		$rows = array();
		foreach ( $items as $item ) {
			if ( $group_id !== $item['group_id'] ) {
				continue;
			}
			$this->assertNotEmpty( $item['group_label'] );
			$rows[] = array_column( $item['data'], 'value', 'name' );
		}

		return $rows;
	}
}
