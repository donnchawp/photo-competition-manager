<?php
/**
 * Tests for exporting a judge's personal data.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Judges_Repository;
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
