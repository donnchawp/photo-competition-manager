<?php
/**
 * Tests for exporting a judge's personal data.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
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
