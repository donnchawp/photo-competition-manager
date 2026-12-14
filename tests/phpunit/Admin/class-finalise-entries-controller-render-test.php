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
use PhotoCompetitionManager\Service\Competition_Entry;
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
		$this->set_query( array( 'competition' => $this->competition_id ) );
	}

	public function test_while_uploads_are_open_there_is_nothing_to_finalise(): void {
		$html = $this->render_page();

		$this->assertSame( 1, $this->count_matching( $html, '//h1[contains(., "Print Night")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "photo-comp-finalise")]/p' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//form' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//table' ) );
	}

	public function test_render_before_finalising(): void {
		$this->workflow->close_uploads( $this->competition_id );

		$this->assert_matches_snapshot( 'before-finalising' );
	}

	/**
	 * A disqualified entry leaves its position empty, so the prints after it
	 * keep the numbers written on them.
	 */
	public function test_a_disqualified_entry_leaves_a_gap_in_the_final_run(): void {
		$this->workflow->close_uploads( $this->competition_id );
		$this->workflow->finalise_entries( $this->competition_id );
		$first = $this->workflow->in_run( $this->competitions->find( $this->competition_id ), 'colour' )[0];
		( new Images_Repository() )->update_entry_status( (int) $first->id, 'disqualified' );

		$html = $this->render_page();
		$rows = '//table[contains(@class, "photo-comp-run")]/tbody/tr';

		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="photo_competition_action"][@value="undo_finalise"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $rows . '[1][@class="photo-comp-run-gap"][td[1]/s="1"]' ) );
		// The next print keeps the number written on it.
		$this->assertSame( 1, $this->count_matching( $html, $rows . '[2]/td[1]/strong[.="2"]' ) );
	}

	public function test_the_printed_run_order_shows_the_image_number_voters_see(): void {
		// A second member, so with three entries the image numbers (1, 1, 2)
		// can't all match the run positions (1, 2, 3).
		$bob = Member_Fixtures::insert_with_grade( 'Bob Printer', 'bob@example.com', 'beginner' );
		( new Entrants_Repository() )->add( $this->competition_id, $bob, Entrants_Repository::SOURCE_ADMIN, false );
		Entry_Fixtures::insert_entry( $this->competition_id, 'colour', $bob, array() );
		$this->workflow->close_uploads( $this->competition_id );
		$this->workflow->finalise_entries( $this->competition_id );
		$run = $this->workflow->in_run( $this->competitions->find( $this->competition_id ), 'colour' );

		$html = $this->render_page();

		foreach ( array_values( $run ) as $index => $entry ) {
			$this->assertStringContainsString( '<td><strong>' . ( $index + 1 ) . '</strong></td><td>#' . (int) $entry->random_number . '</td>', $html );
		}
	}

	public function test_opened_from_the_menu_it_shows_the_latest_opened_competition(): void {
		unset( $_GET['competition'] );

		$html = $this->render_page();

		$this->assertStringContainsString( 'Print Night', $html );
		$this->assertStringNotContainsString( 'Competition not found.', $html );
	}

	public function test_render_says_which_unpaid_entrants_are_left_out_before_finalising(): void {
		$this->leave_out_unpaid_with_a_paid_entrant();
		$this->workflow->close_uploads( $this->competition_id );

		$html = $this->render_page();

		$this->assertMatchesRegularExpression( '#<td>Ann Printer</td>.*?Left out: unpaid.*?</tr>#s', $html );
		$this->assertDoesNotMatchRegularExpression( '#<td>Bob Paid</td>(?:(?!</tr>).)*Left out#s', $html );
		$this->assertStringContainsString( '1 entrant (2 entries) left out as unpaid: Ann Printer.', $html );
		$this->assertStringContainsString( '1 entry from 1 entrant will be finalised.', $html );
	}

	public function test_render_says_to_undo_finalising_to_include_an_entrant_who_paid_after(): void {
		$this->leave_out_unpaid_with_a_paid_entrant();
		$this->workflow->close_uploads( $this->competition_id );
		$this->workflow->finalise_entries( $this->competition_id );
		( new Entrants_Repository() )->set_paid( $this->competition_id, $this->member_id, true );

		$html = $this->render_page();

		$this->assertMatchesRegularExpression( '#<td>Ann Printer</td>.*?Paid after finalising, so left out. Undo finalising to include them.*?</tr>#s', $html );
	}

	/**
	 * Turn on leaving unpaid entrants out, and add Bob, who has paid, with a Mono entry.
	 */
	private function leave_out_unpaid_with_a_paid_entrant(): void {
		$this->assertTrue( ( new Competition_Entry() )->set_leave_out_unpaid( $this->competitions->find( $this->competition_id ), true ) );
		$bob = Member_Fixtures::insert_with_grade( 'Bob Paid', 'bob@example.com', 'beginner' );
		( new Entrants_Repository() )->add( $this->competition_id, $bob );
		Entry_Fixtures::insert_entry( $this->competition_id, 'mono', $bob, array() );
	}

	/**
	 * The rendered page.
	 *
	 * @return string
	 */
	private function render_page(): string {
		ob_start();
		( new Finalise_Entries_Controller( $this->competitions ) )->render();

		return (string) ob_get_clean();
	}

	/**
	 * Assert the rendered page, with per-run values normalised, equals its golden file.
	 *
	 * @param string $scenario Snapshot scenario name.
	 */
	private function assert_matches_snapshot( string $scenario ): void {
		$html = $this->render_page();

		$html = preg_replace( '/(name="photo_comp_finalise_nonce" value=")[a-f0-9]{10}(")/', '$1NONCE$2', $html );
		$html = preg_replace( '/(name="_wp_http_referer" value=")[^"]*(")/', '$1REFERER$2', $html );
		$html = preg_replace( '/competition(=|_id" value=")' . $this->competition_id . '(?!\d)/', 'competition$1ID', $html );
		$html = preg_replace( '/(name="competition" value=")' . $this->competition_id . '(")/', '$1ID$2', $html );
		$html = preg_replace( '/(name="member_id" value=")\d+(")/', '$1MEMBER$2', $html );
		$html = (string) preg_replace( '/&#0*38;/', '&amp;', $html );

		$this->assert_snapshot( __DIR__ . '/../fixtures/finalise-render', $scenario, $html );
	}
}
