<?php
/**
 * Tests for Finalise_Entries_Controller's actions.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Competitions_Controller;
use PhotoCompetitionManager\Admin\Finalise_Entries_Controller;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;

/**
 * @covers \PhotoCompetitionManager\Admin\Finalise_Entries_Controller
 */
class Finalise_Entries_Controller_Test extends Admin_Controller_Test_Case {

	private const GROUP = 'photo_competition_finalise';

	/**
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * @var Finalise_Entries_Controller
	 */
	private $controller;

	public function set_up(): void {
		parent::set_up();

		$this->competitions = new Competitions_Repository();
		$this->workflow     = new Competition_Workflow( $this->competitions );
		$this->controller   = new Finalise_Entries_Controller( $this->competitions );
	}

	public function test_finalising_entries_saves_the_run_and_returns_to_the_page(): void {
		$id = $this->competition_with_an_entry();
		$this->workflow->close_uploads( $id );

		$location = $this->post( 'finalise_entries', $id );

		$this->assertStringContainsString( 'page=photo-competition-manager-finalise', $location );
		$this->assertStringContainsString( 'competition=' . $id, $location );
		$this->assertContains( 'entries_finalised', $this->settings_error_codes( self::GROUP ) );
		$this->assertTrue( $this->workflow->is_finalised( $this->competitions->find( $id ) ) );
	}

	public function test_a_refused_finalise_says_why(): void {
		$id = $this->competition_with_an_entry();

		$this->post( 'finalise_entries', $id );

		$this->assertContains( 'uploads_open', $this->settings_error_codes( self::GROUP ) );
		$this->assertFalse( $this->workflow->is_finalised( $this->competitions->find( $id ) ) );
	}

	public function test_finalising_needs_the_competitions_own_nonce(): void {
		$id = $this->competition_with_an_entry();
		$this->workflow->close_uploads( $id );
		$this->set_post(
			array(
				'photo_competition_action' => 'finalise_entries',
				'competition_id'           => $id,
			)
		);
		$this->set_post_nonce( 'photo_comp_finalise_' . ( $id + 1 ), 'photo_comp_finalise_nonce' );

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	public function test_undoing_finalising_unlocks_the_entries(): void {
		$id = $this->competition_with_an_entry();
		$this->workflow->close_uploads( $id );
		$this->workflow->finalise_entries( $id );

		$this->post( 'undo_finalise', $id );

		$this->assertContains( 'finalise_undone', $this->settings_error_codes( self::GROUP ) );
		$this->assertFalse( $this->workflow->is_finalised( $this->competitions->find( $id ) ) );
	}

	public function test_marking_an_entrant_paid_on_the_page_saves_it_for_the_entrants_tab(): void {
		$id        = $this->competition_with_an_entry( array( 'entry_fee' => '€10' ) );
		$member_id = Member_Fixtures::insert_with_grade( 'Late Payer', 'late@example.com', 'beginner' );
		$entrants  = new Entrants_Repository();
		$entrants->add( $id, $member_id, Entrants_Repository::SOURCE_ADMIN, false );

		$this->post(
			'finalise_set_paid',
			$id,
			array(
				'member_id' => $member_id,
				'paid'      => '1',
			)
		);

		$this->assertContains( 'entrant_paid_updated', $this->settings_error_codes( self::GROUP ) );
		$this->assertSame( array(), $entrants->unpaid_member_ids( $id ) );
	}

	public function test_the_paid_switch_isnt_taken_by_the_entrants_tab(): void {
		$id        = $this->competition_with_an_entry( array( 'entry_fee' => '€10' ) );
		$member_id = Member_Fixtures::insert_with_grade( 'Late Payer', 'late@example.com', 'beginner' );
		( new Entrants_Repository() )->add( $id, $member_id, Entrants_Repository::SOURCE_ADMIN, false );
		Entry_Fixtures::insert_entry( $id, 'colour', $member_id, array() );
		$this->workflow->close_uploads( $id );
		$action = $this->paid_switch_action( $id );
		$this->set_post(
			array(
				'photo_competition_action' => $action,
				'competition_id'           => $id,
				'member_id'                => $member_id,
				'paid'                     => '1',
			)
		);
		$this->set_post_nonce( 'photo_comp_finalise_' . $id, 'photo_comp_finalise_nonce' );

		// Both controllers handle admin_init, and the Competitions one runs first.
		( new Competitions_Controller( $this->competitions ) )->handle_actions();

		$this->assertContains( 'entrant_paid_updated', $this->capture_notices( array( $this->controller, 'handle_actions' ) ) );
	}

	public function test_without_capability_nothing_happens(): void {
		$id = $this->competition_with_an_entry();
		$this->workflow->close_uploads( $id );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->set_post(
			array(
				'photo_competition_action' => 'finalise_entries',
				'competition_id'           => $id,
			)
		);

		$this->controller->handle_actions();

		$this->assertFalse( $this->workflow->is_finalised( $this->competitions->find( $id ) ) );
	}

	/**
	 * The action the page's Paid/Unpaid switch posts, read from the rendered page.
	 *
	 * @param int $id Competition ID; its page must show the switch.
	 * @return string
	 */
	private function paid_switch_action( int $id ): string {
		$_GET['competition'] = $id;

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();
		unset( $_GET['competition'] );

		preg_match( '/name="photo_competition_action" value="([a-z_]+)" \/>\s*<input type="hidden" name="competition_id"[^>]*>\s*<input type="hidden" name="member_id"/', $html, $match );
		$this->assertNotEmpty( $match, 'The page has a Paid/Unpaid switch.' );

		return $match[1];
	}

	/**
	 * Run a handler and return the notice codes it queues before redirecting.
	 *
	 * @param callable $callback Handler expected to redirect.
	 * @return string[]
	 */
	private function capture_notices( callable $callback ): array {
		$this->capture_redirect( $callback );

		return $this->settings_error_codes( self::GROUP );
	}

	/**
	 * Post one of the page's actions with its nonce, and return where it redirects.
	 *
	 * @param string               $action         Action name.
	 * @param int                  $competition_id Competition ID.
	 * @param array<string, mixed> $fields         Other posted fields.
	 * @return string Redirect location.
	 */
	private function post( string $action, int $competition_id, array $fields = array() ): string {
		$this->set_post(
			array(
				'photo_competition_action' => $action,
				'competition_id'           => $competition_id,
			) + $fields
		);
		$this->set_post_nonce( 'photo_comp_finalise_' . $competition_id, 'photo_comp_finalise_nonce' );

		return $this->capture_redirect( array( $this->controller, 'handle_actions' ) );
	}

	/**
	 * A competition open now, with one Colour entry.
	 *
	 * @param array<string, mixed> $data Overrides for the competition row.
	 * @return int Competition ID.
	 */
	private function competition_with_an_entry( array $data = array() ): int {
		static $n = 0;
		++$n;

		$id = (int) $this->competitions->create(
			array_merge(
				array(
					'type_id'    => Type_Fixtures::id(),
					'title'      => 'Finalise ' . $n,
					'slug'       => 'finalise-' . $n,
					'open_date'  => '2020-01-01 00:00:00',
					'entry_mode' => 'selected',
					'settings'   => array(
						'categories' => array(
							array(
								'slug'  => 'colour',
								'label' => 'Colour',
								'quota' => 2,
							),
						),
					),
				),
				$data
			)
		);
		Entry_Fixtures::insert_entry( $id, 'colour', Member_Fixtures::insert_with_grade( 'Entrant ' . $n, 'entrant-' . $n . '@example.com', 'beginner' ), array() );

		return $id;
	}
}
