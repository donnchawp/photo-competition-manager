<?php
/**
 * Golden-master snapshot tests for Finalise_Entries_Controller::render().
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Finalise_Entries_Controller;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;

/**
 * @covers \PhotoCompetitionManager\Admin\Finalise_Entries_Controller
 */
class Finalise_Entries_Controller_Render_Test extends Admin_Controller_Test_Case {

	use \PhotoCompetitionManager\Tests\Matches_Snapshot;

	/** @var Competitions_Repository */
	private $competitions;

	/** @var Competition_Workflow */
	private $workflow;

	/** @var int */
	private $competition_id;

	/** @var int */
	private $member_id;

	public function set_up(): void {
		parent::set_up();

		$this->competitions   = new Competitions_Repository();
		$this->workflow       = new Competition_Workflow( $this->competitions );
		$this->competition_id = (int) $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Print Night',
				'slug'       => 'print-night',
				'open_date'  => '2020-01-01 00:00:00',
				'entry_mode' => 'selected',
				'entry_fee'  => '€10',
				'settings'   => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour Print',
							'quota' => 2,
						),
						array(
							'slug'  => 'mono',
							'label' => 'Mono Print',
							'quota' => 2,
						),
					),
				),
			)
		);
		$this->member_id      = Member_Fixtures::insert_with_grade( 'Ann Printer', 'ann@example.com', 'beginner' );
		( new Entrants_Repository() )->add( $this->competition_id, $this->member_id, Entrants_Repository::SOURCE_ADMIN, false );
		Entry_Fixtures::insert_entry( $this->competition_id, 'colour', $this->member_id, array() );
		Entry_Fixtures::insert_entry( $this->competition_id, 'colour', $this->member_id, array() );
		$this->set_request( array( 'competition' => $this->competition_id ) );
	}

	public function test_render_while_uploads_are_open(): void {
		$this->assert_matches_snapshot( 'uploads-open' );
	}

	public function test_render_before_finalising(): void {
		$this->workflow->close_uploads( $this->competition_id );

		$this->assert_matches_snapshot( 'before-finalising' );
	}

	public function test_render_finalised_with_a_disqualified_gap(): void {
		$this->workflow->close_uploads( $this->competition_id );
		$this->workflow->finalise_entries( $this->competition_id );
		$first = $this->workflow->in_run( $this->competitions->find( $this->competition_id ), 'colour' )[0];
		( new Images_Repository() )->update_entry_status( (int) $first->id, 'disqualified' );

		$this->assert_matches_snapshot( 'finalised-with-gap' );
	}

	public function test_the_printed_run_order_shows_the_image_number_voters_see(): void {
		$this->workflow->close_uploads( $this->competition_id );
		$this->workflow->finalise_entries( $this->competition_id );
		$first = $this->workflow->in_run( $this->competitions->find( $this->competition_id ), 'colour' )[0];

		ob_start();
		( new Finalise_Entries_Controller( $this->competitions ) )->render();
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '#<td><strong>1</strong></td><td>\#' . (int) $first->random_number . '</td>#', $html );
	}

	public function test_opened_from_the_menu_it_shows_the_latest_opened_competition(): void {
		unset( $_GET['competition'] );

		ob_start();
		( new Finalise_Entries_Controller( $this->competitions ) )->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Print Night', $html );
		$this->assertStringNotContainsString( 'Competition not found.', $html );
	}

	/**
	 * Assert the rendered page, with per-run values normalised, equals its golden file.
	 *
	 * @param string $scenario Snapshot scenario name.
	 */
	private function assert_matches_snapshot( string $scenario ): void {
		ob_start();
		( new Finalise_Entries_Controller( $this->competitions ) )->render();
		$html = (string) ob_get_clean();

		$html = preg_replace( '/(name="photo_comp_finalise_nonce" value=")[a-f0-9]{10}(")/', '$1NONCE$2', $html );
		$html = preg_replace( '/(name="_wp_http_referer" value=")[^"]*(")/', '$1REFERER$2', $html );
		$html = preg_replace( '/competition(=|_id" value=")' . $this->competition_id . '(?!\d)/', 'competition$1ID', $html );
		$html = preg_replace( '/(name="competition" value=")' . $this->competition_id . '(")/', '$1ID$2', $html );
		$html = preg_replace( '/(name="member_id" value=")' . $this->member_id . '(")/', '$1MEMBER$2', $html );
		$html = (string) preg_replace( '/&#0*38;/', '&amp;', $html );

		$this->assert_snapshot( __DIR__ . '/../fixtures/finalise-render', $scenario, $html );
	}
}
