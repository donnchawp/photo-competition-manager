<?php
/**
 * Tests that admin notices survive the redirect after an action.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Competitions_Controller;
use PhotoCompetitionManager\Admin\Judges_Controller;
use PhotoCompetitionManager\Admin\Members_Controller;
use PhotoCompetitionManager\Admin\Voting_Controller;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;

/**
 * Controllers queue a notice, then redirect; the notice must show on the page
 * the browser lands on, which is a new request. The judges screen stands in for
 * every controller that redirects through the form-rendering trait.
 */
class Redirect_Notices_Test extends Admin_Controller_Test_Case {

	public function test_a_notice_queued_before_a_redirect_shows_on_the_page_it_lands_on(): void {
		$this->set_post(
			array(
				'photo_competition_action' => 'create_judge',
				'judge_name'               => 'Jo Judge',
				'judge_email'              => 'jo@example.com',
			)
		);
		$this->set_post_nonce( 'photo_competition_judge_create', 'photo_competition_judge_nonce' );

		$location = $this->capture_redirect( array( new Judges_Controller( new Judges_Repository() ), 'handle_actions' ) );

		$this->land_on( $location );

		$this->assertContains( 'judge_created', $this->settings_error_codes( 'photo_competition_judges' ) );
	}

	/**
	 * The competitions screen handles these links, then goes back to the page they were on.
	 */
	public function test_members_shows_what_a_close_uploads_link_did(): void {
		$competitions = new Competitions_Repository();
		$this->close_uploads_when_already_closed( $competitions, 'members' );

		$html = $this->render( new Members_Controller( $competitions, new Members_Repository() ) );

		$this->assertStringContainsString( 'Uploads are already closed.', $html );
	}

	public function test_voting_controls_shows_what_a_close_uploads_link_did(): void {
		$competitions = new Competitions_Repository();
		$this->close_uploads_when_already_closed( $competitions, 'voting' );

		$html = $this->render( new Voting_Controller( $competitions, new Images_Repository(), new Members_Repository() ) );

		$this->assertStringContainsString( 'Uploads are already closed.', $html );
	}

	/**
	 * Click a stale Close Uploads link and land on the page it goes back to.
	 *
	 * @param Competitions_Repository $competitions Competitions.
	 * @param string                  $ref_page     Page the link was on.
	 */
	private function close_uploads_when_already_closed( Competitions_Repository $competitions, string $ref_page ): void {
		$id = $competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Spring Show',
				'slug'     => 'spring-show',
				'settings' => array(),
			)
		);
		Workflow_Fixtures::close_uploads( $id );

		$this->set_query(
			array(
				'action'      => 'toggle_uploads',
				'competition' => $id,
				'uploads'     => 'close',
				'ref_page'    => $ref_page,
			)
		);
		$this->set_query_nonce( 'photo_competition_toggle_uploads_' . $id );

		$location = $this->capture_redirect( array( new Competitions_Controller( $competitions ), 'handle_actions' ) );
		$this->assertStringContainsString( 'page=photo-competition-manager-' . $ref_page, $location );

		$this->land_on( $location );
	}

	/**
	 * Render a screen.
	 *
	 * @param Members_Controller|Voting_Controller $controller Screen.
	 * @return string
	 */
	private function render( $controller ): string {
		ob_start();
		$controller->render();
		return (string) ob_get_clean();
	}

	/**
	 * Start a new request for a URL: nothing queued in memory, only its query string.
	 *
	 * @param string $location Redirect location.
	 */
	private function land_on( string $location ): void {
		global $wp_settings_errors;

		$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A new request starts with none.
		$this->reset_request();
		wp_parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $_GET );
	}
}
