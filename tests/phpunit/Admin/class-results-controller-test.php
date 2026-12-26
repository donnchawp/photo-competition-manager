<?php
/**
 * Characterization tests for Results_Controller.
 *
 * Pins current behavior of the results action router (email /
 * send-results / export) ahead of a later refactor. Asserts observable
 * settings-error codes and redirect targets, not internals.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Results_Controller;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Logs_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Recorded_Results_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Email_Job_Manager;
use PhotoCompetitionManager\Service\Email_Service;
use PhotoCompetitionManager\Service\Results_Analytics;
use PhotoCompetitionManager\Service\Results_Ranking;
use PhotoCompetitionManager\Service\Actor;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Vote_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_Error;

use function PhotoCompetitionManager\Support\utc_time;

/**
 * Characterization tests for the results controller.
 *
 * @covers \PhotoCompetitionManager\Admin\Results_Controller
 */
class Results_Controller_Test extends Admin_Controller_Test_Case {

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Members repository.
	 *
	 * @var Members_Repository
	 */
	private $members;

	/**
	 * Images repository.
	 *
	 * @var Images_Repository
	 */
	private $images;

	/**
	 * Controller under test.
	 *
	 * @var Results_Controller
	 */
	private $controller;

	/**
	 * Seeded competition ID.
	 *
	 * @var int
	 */
	private $competition_id;

	/**
	 * Competitions made by create_dated_competition(), used to order their created_at.
	 *
	 * @var int
	 */
	private $created_count = 0;

	/**
	 * Set up the controller and a seeded competition.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->competitions = new Competitions_Repository();
		$this->images       = new Images_Repository();
		$this->members      = new Members_Repository();
		$this->controller   = $this->build_controller();

		$this->competition_id = $this->create_competition();
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'results_page' => 'https://example.com/results' ) ) ) );
	}

	/**
	 * Build the controller on this test's repositories.
	 *
	 * @param Recorded_Results_Repository|null $record Where results are recorded; the real table by default.
	 * @return Results_Controller
	 */
	private function build_controller( ?Recorded_Results_Repository $record = null ): Results_Controller {
		$votes     = new Votes_Repository();
		$analytics = new Results_Analytics( $this->competitions, $this->images, $this->members, $votes );
		$ranking   = new Results_Ranking( $this->images, $votes, $this->members, null, null, $record );

		return new Results_Controller(
			$this->competitions,
			$this->images,
			$this->members,
			$votes,
			$analytics,
			$ranking,
			new Email_Job_Manager( $this->competitions, $this->images, $this->members, $votes, $analytics, $ranking, new Email_Service() )
		);
	}

	/**
	 * Create a competition and return its ID.
	 *
	 * @param array<string, mixed> $overrides Field overrides (share_hash, settings, etc.).
	 * @return int Competition ID.
	 */
	private function create_competition( array $overrides = array() ): int {
		return $this->competitions->create(
			array_merge(
				array(
					'type_id'    => Type_Fixtures::id(),
					'title'      => 'Spring Show',
					'slug'       => 'spring-show-' . wp_generate_password( 6, false ),
					// A past, closed range is clock-independent and never overlaps,
					// so tests can create as many as they need.
					'open_date'  => '2020-01-01 00:00:00',
					'close_date' => '2020-02-01 00:00:00',
					'settings'   => array(),
				),
				$overrides
			)
		);
	}

	/**
	 * Create a competition with no dates, so it's open and its results are
	 * worked out from the votes until they're published.
	 *
	 * @param array<string, mixed> $overrides Field overrides.
	 * @return int Competition ID.
	 */
	private function create_open_competition( array $overrides = array() ): int {
		return $this->create_competition(
			array(
				'open_date'  => null,
				'close_date' => null,
			) + $overrides
		);
	}

	/**
	 * Seed a member and an image they submitted in a category.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @return int Member ID.
	 */
	private function seed_member_with_image( int $competition_id, string $category ): int {
		$member_id = $this->members->create(
			array(
				'name'      => 'Ada Member',
				'email'     => 'ada+' . wp_generate_password( 6, false ) . '@example.com',
				'grade'     => 'beginner',
				'active'    => 1,
				'committee' => 1,
			)
		);

		$this->images->create(
			array(
				'competition_id' => $competition_id,
				'member_id'      => $member_id,
				'category'       => $category,
				'filename'       => 'photo.jpg',
			)
		);

		return (int) $member_id;
	}

	/*
	 * -------------------------------------------------------------------------
	 * Capability guard.
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Without the capability, handle_actions() is a no-op (no error, no redirect).
	 */
	public function test_handle_actions_noop_without_capability(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->set_query(
			array(
				'action'      => 'email_results',
				'competition' => $this->competition_id,
			)
		);
		$this->set_query_nonce( 'photo_competition_email_results_' . $this->competition_id );

		// Should simply return without redirecting or recording an error.
		$this->controller->handle_actions();

		$this->assertSame( array(), $this->settings_error_codes( 'photo_competition_results' ) );
	}

	/*
	 * -------------------------------------------------------------------------
	 * email_results (background job).
	 * -------------------------------------------------------------------------
	 */

	/**
	 * When members have submissions, a job is created and the user is redirected
	 * to the processing view carrying the job id.
	 */
	public function test_email_results_success_redirects_with_job(): void {
		$this->seed_member_with_image( $this->competition_id, 'colour' );
		Workflow_Fixtures::publish_results( $this->competition_id );

		$this->set_query(
			array(
				'action'      => 'email_results',
				'competition' => $this->competition_id,
			)
		);
		$this->set_query_nonce( 'photo_competition_email_results_' . $this->competition_id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'page=photo-competition-manager-results', $location );
		$this->assertStringContainsString( 'status=processing', $location );
		$this->assertStringContainsString( 'job_id=', $location );
		// Success path does not record a settings error.
		$this->assertSame( array(), $this->settings_error_codes( 'photo_competition_results' ) );
	}

	/**
	 * With no members/submissions the job cannot be created; an error is recorded
	 * and the user is redirected back to the competition.
	 */
	public function test_email_results_no_members_records_error(): void {
		Workflow_Fixtures::publish_results( $this->competition_id );
		$this->set_query(
			array(
				'action'      => 'email_results',
				'competition' => $this->competition_id,
			)
		);
		$this->set_query_nonce( 'photo_competition_email_results_' . $this->competition_id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertContains( 'email_job_failed', $this->settings_error_codes( 'photo_competition_results' ) );
		$this->assertStringContainsString( 'competition=' . $this->competition_id, $location );
	}

	/**
	 * Detailed results wait for Publish Results, so the position each entrant
	 * is told is the recorded one.
	 */
	public function test_email_results_before_results_are_published_is_refused(): void {
		$id = $this->create_open_competition();
		$this->seed_member_with_image( $id, 'colour' );
		$this->set_query(
			array(
				'action'      => 'email_results',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_email_results_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertContains( 'results_not_published', $this->settings_error_codes( 'photo_competition_results' ) );
		$this->assertStringNotContainsString( 'job_id=', $location );
		$this->assertStringContainsString( 'or once the competition has closed', implode( ' ', wp_list_pluck( get_settings_errors( 'photo_competition_results' ), 'message' ) ) );
	}

	/**
	 * A competition that closed without anyone pressing Publish Results is read
	 * from its record, so its results can be emailed.
	 */
	public function test_email_results_once_the_competition_has_closed_is_allowed(): void {
		$this->seed_member_with_image( $this->competition_id, 'colour' );
		$this->set_query(
			array(
				'action'      => 'email_results',
				'competition' => $this->competition_id,
			)
		);
		$this->set_query_nonce( 'photo_competition_email_results_' . $this->competition_id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'job_id=', $location );
		$this->assertSame( array(), $this->settings_error_codes( 'photo_competition_results' ) );
	}

	/**
	 * A missing/invalid nonce aborts the email action via wp_die().
	 */
	public function test_email_results_bad_nonce_dies(): void {
		$this->set_query(
			array(
				'action'      => 'email_results',
				'competition' => $this->competition_id,
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/*
	 * -------------------------------------------------------------------------
	 * send_results_committee / send_results_all (share link).
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Sending the results link to committee members succeeds when a share hash
	 * and results-page URL are configured.
	 */
	public function test_send_results_committee_success(): void {
		$id = $this->create_competition(
			array(
				'share_hash' => 'abc123hash',
			)
		);
		$this->seed_member_with_image( $id, 'colour' );

		$this->set_query(
			array(
				'action'      => 'send_results_committee',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_results_committee_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'competition=' . $id, $location );
		$this->assertStringContainsString( 'job_id=email_job_', $location );
		$this->assertSame( array(), $this->settings_error_codes( 'photo_competition_results' ) );
	}

	/**
	 * The results link is built on the club's results page when the
	 * competition has none, ahead of a page holding the results shortcode.
	 */
	public function test_send_results_links_the_clubs_results_page(): void {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'results_page' => 'https://example.com/club-results/' ) ) ) );
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[competition_results]',
			)
		);
		$id = $this->create_competition( array( 'share_hash' => 'abc123hash' ) );
		$this->seed_member_with_image( $id, 'colour' );
		Workflow_Fixtures::publish_results( $id );

		$this->set_query(
			array(
				'action'      => 'send_results_all',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_results_all_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);
		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
		$job = ( new \PhotoCompetitionManager\Dependencies() )->email_job_manager->get_job( $query['job_id'] );

		$this->assertSame( 'https://example.com/club-results/?share=abc123hash', $job['args']['share_url'] );
	}

	/**
	 * Sending the results link to all active members succeeds under the same
	 * preconditions (covers the send_results_all branch).
	 */
	public function test_send_results_all_success(): void {
		$id = $this->create_competition(
			array(
				'share_hash' => 'def456hash',
			)
		);
		$this->seed_member_with_image( $id, 'colour' );
		Workflow_Fixtures::publish_results( $id );

		$this->set_query(
			array(
				'action'      => 'send_results_all',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_results_all_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'job_id=email_job_', $location );
	}

	/**
	 * The results link to all members goes only to the active members of the competition's type.
	 */
	public function test_send_results_all_goes_only_to_members_of_the_competitions_type(): void {
		$other_type = Type_Fixtures::create( 'Juniors' );
		$own_type   = Type_Fixtures::id();

		$id = $this->create_competition(
			array(
				'type_id'    => $own_type,
				'share_hash' => 'def456hash',
			)
		);
		Workflow_Fixtures::publish_results( $id );

		$inside  = (int) $this->members->create(
			array(
				'name'     => 'Inside',
				'email'    => 'inside@example.com',
				'grade'    => 'beginner',
				'active'   => 1,
				'type_id'  => $own_type,
			)
		);
		$outside = (int) $this->members->create(
			array(
				'name'     => 'Outside',
				'email'    => 'outside@example.com',
				'grade'    => 'beginner',
				'active'   => 1,
				'type_id'  => $other_type,
			)
		);

		$this->set_query(
			array(
				'action'      => 'send_results_all',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_results_all_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);
		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
		$job = ( new \PhotoCompetitionManager\Dependencies() )->email_job_manager->get_job( $query['job_id'] );

		$this->assertContains( $inside, array_map( 'intval', $job['member_ids'] ) );
		$this->assertNotContains( $outside, array_map( 'intval', $job['member_ids'] ) );
	}

	/**
	 * The results link goes to every member only once results are published.
	 */
	public function test_send_results_all_before_results_are_published_is_refused(): void {
		$id = $this->create_open_competition(
			array(
				'share_hash' => 'jkl012hash',
			)
		);
		$this->seed_member_with_image( $id, 'colour' );

		$this->set_query(
			array(
				'action'      => 'send_results_all',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_results_all_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertContains( 'results_not_published', $this->settings_error_codes( 'photo_competition_results' ) );
		$this->assertStringNotContainsString( 'job_id=', $location );
	}

	/**
	 * Once the competition has closed, its results are read from the
	 * record, so every member can be sent the link.
	 */
	public function test_send_results_all_once_the_competition_has_closed_is_allowed(): void {
		$id = $this->create_competition(
			array(
				'share_hash' => 'closedhash',
			)
		);
		$this->seed_member_with_image( $id, 'colour' );

		$this->set_query(
			array(
				'action'      => 'send_results_all',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_results_all_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'job_id=email_job_', $location );
		$this->assertSame( array(), $this->settings_error_codes( 'photo_competition_results' ) );
	}

	/**
	 * With nobody to email, no job is queued and an error is recorded.
	 */
	public function test_send_results_no_recipients(): void {
		$id = $this->create_competition(
			array(
				'share_hash' => 'ghi789hash',
			)
		);

		$this->set_query(
			array(
				'action'      => 'send_results_committee',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_results_committee_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringNotContainsString( 'job_id=', $location );
		$this->assertContains( 'no_recipients', $this->settings_error_codes( 'photo_competition_results' ) );
	}

	/**
	 * A stale link to a competition archived since queues no email to its members.
	 */
	public function test_email_results_of_an_archived_competition_is_not_found(): void {
		$this->competitions->archive( $this->competition_id );
		$this->set_query(
			array(
				'action'      => 'email_results',
				'competition' => $this->competition_id,
			)
		);
		$this->set_query_nonce( 'photo_competition_email_results_' . $this->competition_id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertSame( array( 'competition_not_found' ), $this->settings_error_codes( 'photo_competition_results' ) );
		$this->assertStringNotContainsString( 'job_id=', $location );
	}

	/**
	 * A missing competition yields a not-found error.
	 */
	public function test_send_results_competition_not_found(): void {
		$missing = 999999;

		$this->set_query(
			array(
				'action'      => 'send_results_committee',
				'competition' => $missing,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_results_committee_' . $missing );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertContains( 'competition_not_found', $this->settings_error_codes( 'photo_competition_results' ) );
	}

	/**
	 * A competition without a share hash is rejected.
	 */
	public function test_send_results_no_share_hash(): void {
		$id = $this->create_competition();

		$this->set_query(
			array(
				'action'      => 'send_results_committee',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_results_committee_' . $id );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertContains( 'no_share_hash', $this->settings_error_codes( 'photo_competition_results' ) );
	}

	/**
	 * A competition with a share hash but no results-page URL is rejected.
	 */
	public function test_send_results_no_results_page(): void {
		delete_option( 'photo_comp_default_settings' );
		$id = $this->create_competition( array( 'share_hash' => 'hash-no-url' ) );

		$this->set_query(
			array(
				'action'      => 'send_results_committee',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_results_committee_' . $id );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertContains( 'no_results_page', $this->settings_error_codes( 'photo_competition_results' ) );
	}

	public function test_send_results_with_an_unpublished_results_page_says_so(): void {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'results_page' => home_url( '/no-such-page/' ) ) ) ) );
		$id = $this->create_competition( array( 'share_hash' => 'abc123hash' ) );
		$this->set_query(
			array(
				'action'      => 'send_results_committee',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_results_committee_' . $id );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$notices = wp_list_pluck( get_settings_errors( 'photo_competition_results' ), 'message', 'code' );
		$this->assertStringContainsString( 'The results page saved in Settings isn\'t published', $notices['no_results_page'] );
	}

	/**
	 * A missing/invalid nonce aborts the send-results action via wp_die().
	 */
	public function test_send_results_bad_nonce_dies(): void {
		$this->set_query(
			array(
				'action'      => 'send_results_committee',
				'competition' => $this->competition_id,
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/*
	 * -------------------------------------------------------------------------
	 * export_results_csv.
	 * -------------------------------------------------------------------------
	 *
	 * The success path streams a CSV to php://output, sends headers, then the
	 * router calls exit; that is not observable in PHPUnit, so only the
	 * failure paths (bad nonce, missing competition -> wp_die) are pinned here.
	 */

	/**
	 * Exporting a missing competition aborts via wp_die().
	 */
	public function test_export_results_csv_competition_not_found_dies(): void {
		$missing = 999999;

		$this->set_query(
			array(
				'action'      => 'export_results_csv',
				'competition' => $missing,
			)
		);
		$this->set_query_nonce( 'photo_competition_export_results_' . $missing );

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/**
	 * A missing/invalid nonce aborts the export action via wp_die().
	 */
	public function test_export_results_csv_bad_nonce_dies(): void {
		$this->set_query(
			array(
				'action'      => 'export_results_csv',
				'competition' => $this->competition_id,
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/**
	 * Seed a graded member with one scored image in a category.
	 *
	 * @param string $name     Member name.
	 * @param string $grade    Grade slug.
	 * @param string $category Category slug.
	 * @param int    $score    Total score, given as one vote.
	 * @return void
	 */
	private function seed_scored_entry( string $name, string $grade, string $category, int $score ): void {
		// Any grade, so a test can seed one that isn't in the club's list.
		Entry_Fixtures::insert_scored_entry( $this->competition_id, $category, $name, $grade, array( $score ) );
	}

	/**
	 * Map export rows to "grade|category|rank|member" strings, dropping the header.
	 *
	 * @param array<int, array<int, mixed>> $rows Export rows.
	 * @return array<int, string>
	 */
	private function summarize_export_rows( array $rows ): array {
		$this->assertSame( array( 'Competition', 'Grade', 'Category', 'Rank' ), array_slice( $rows[0], 0, 4 ) );

		return array_map(
			static function ( array $row ): string {
				return implode( '|', array( $row[1], $row[2], $row[3], $row[5] ) );
			},
			array_slice( $rows, 1 )
		);
	}

	public function test_an_interclub_export_names_each_entrys_photographer(): void {
		$this->competition_id = $this->create_competition(
			array(
				'settings' => array(
					'interclub'  => array( 'enabled' => true ),
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
				),
			)
		);
		$image_id = Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Lee Camera Club', 'beginner', array( 9 ) );
		( new Images_Repository() )->update_photographer( $image_id, 'Ann Murphy' );

		$rows = $this->controller->get_export_rows( $this->competitions->find( $this->competition_id ) );

		$by_header = array_combine( $rows[0], $rows[1] );
		$this->assertSame( 'Lee Camera Club', $by_header['Member Name'] );
		$this->assertSame( 'Ann Murphy', $by_header['Photographer'] );
		// The same name as in the originals ZIP, which is the club's and never the photographer's.
		$this->assertSame( "lee-camera-club-colour-{$image_id}.jpg", $by_header['Filename'] );
	}

	/**
	 * Rows are grouped by grade (configured order), then category; ranks restart
	 * for each grade within each category.
	 */
	public function test_export_rows_rank_within_grade_and_category(): void {
		$this->competition_id = $this->create_competition(
			array(
				'settings' => array(
					'categories' => array(
						array(
							'slug'  => 'open',
							'label' => 'Open',
						),
						array(
							'slug'  => 'mono',
							'label' => 'Mono',
						),
					),
					'grades'     => array(
						array(
							'slug'  => 'beginner',
							'label' => 'Beginner',
						),
						array(
							'slug'  => 'advanced',
							'label' => 'Advanced',
						),
					),
				),
			)
		);

		$this->seed_scored_entry( 'Adv High', 'advanced', 'open', 50 );
		$this->seed_scored_entry( 'Beg High', 'beginner', 'open', 40 );
		$this->seed_scored_entry( 'Adv Low', 'advanced', 'open', 30 );
		$this->seed_scored_entry( 'Beg Low', 'beginner', 'open', 20 );
		$this->seed_scored_entry( 'Mono Adv', 'advanced', 'mono', 10 );

		$rows = $this->controller->get_export_rows( $this->competitions->find( $this->competition_id ) );

		$this->assertSame(
			array(
				'Beginner|Open|1|Beg High',
				'Beginner|Open|2|Beg Low',
				'Advanced|Open|1|Adv High',
				'Advanced|Open|2|Adv Low',
				'Advanced|Mono|1|Mono Adv',
			),
			$this->summarize_export_rows( $rows )
		);
	}

	/**
	 * A member deleted after results are recorded is exported in their place
	 * as a former member, with no email or image.
	 */
	public function test_export_rows_keep_a_deleted_members_entry_as_a_former_member(): void {
		$this->seed_scored_entry( 'Winner', 'beginner', 'colour', 9 );
		$this->seed_scored_entry( 'Runner Up', 'beginner', 'colour', 5 );
		$competition = $this->competitions->find( $this->competition_id );
		$this->controller->get_export_rows( $competition );
		$winner = $this->members->find_by_email( 'winner@example.com' );

		( new Entries() )->remove_member_entries( Actor::admin(), (int) $winner->id );
		$this->members->delete( (int) $winner->id );
		$rows = $this->controller->get_export_rows( $competition );

		$this->assertSame(
			array(
				'Beginner|Colour|1|Former member',
				'Beginner|Colour|2|Runner Up',
			),
			$this->summarize_export_rows( $rows )
		);
		$this->assertSame( array( '', '', '' ), array( $rows[1][4], $rows[1][6], $rows[1][9] ) );
	}

	/**
	 * Before results are recorded, an entry whose member is missing is an
	 * ungraded data error, not a former member's, so it's exported as
	 * "Unknown", as the Results screen shows it.
	 */
	public function test_export_rows_call_a_missing_member_unknown_before_results_are_recorded(): void {
		$this->competition_id = $this->create_open_competition();
		$this->seed_scored_entry( 'Winner', 'beginner', 'colour', 9 );
		$this->images->create(
			array(
				'competition_id' => $this->competition_id,
				'member_id'      => 999999,
				'category'       => 'colour',
				'filename'       => 'orphan.jpg',
			)
		);

		$rows = $this->controller->get_export_rows( $this->competitions->find( $this->competition_id ) );

		$this->assertSame(
			array(
				'Beginner|Colour|1|Winner',
				'Ungraded|Colour|1|Unknown',
			),
			$this->summarize_export_rows( $rows )
		);
	}

	/*
	 * -------------------------------------------------------------------------
	 * Default competition (no ?competition= in the URL).
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Results night: next month's competition was created a few days early.
	 * The screen opens on the competition being judged, not the newest one.
	 */
	public function test_default_is_the_current_competition_not_the_newest(): void {
		$this->create_dated_competition( 'This Month', -3, 1 );
		$this->create_dated_competition( 'Next Month', 25, 30 );

		$this->assertSame( 'This Month', $this->selected_competition_title() );
	}

	/**
	 * With every competition still to open, the screen falls back to the first
	 * one in the selector, the newest created.
	 */
	public function test_default_when_nothing_has_opened_is_the_first_in_the_selector(): void {
		// The set_up() competition opened in 2020.
		$this->competitions->archive( $this->competition_id );
		$this->create_dated_competition( 'Soon', 5, 10 );
		$this->create_dated_competition( 'Later', 20, 25 );

		$this->assertSame( 'Later', $this->selected_competition_title() );
	}

	public function test_competition_in_the_url_overrides_the_default(): void {
		$this->create_dated_competition( 'This Month', -3, 1 );
		$chosen_id = $this->create_dated_competition( 'Next Month', 25, 30 );

		$this->set_query( array( 'competition' => (string) $chosen_id ) );

		$this->assertSame( 'Next Month', $this->selected_competition_title() );
	}

	/**
	 * Create a competition open from $opens_in to $closes_in days from now.
	 *
	 * Each one is stamped as created after every competition before it,
	 * including the set_up() one, so creation order follows call order.
	 * Those created_at times are in the future, which is only safe because
	 * every competition here has an open date: without one, it would count
	 * as not yet opened.
	 *
	 * @param string $title     Title.
	 * @param int    $opens_in  Days from now until it opens (negative: in the past).
	 * @param int    $closes_in Days from now until it closes.
	 * @return int Competition ID.
	 */
	private function create_dated_competition( string $title, int $opens_in, int $closes_in ): int {
		global $wpdb;

		$id = $this->create_competition(
			array(
				'title'      => $title,
				'open_date'  => utc_time( $opens_in * DAY_IN_SECONDS ),
				'close_date' => utc_time( $closes_in * DAY_IN_SECONDS ),
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $this->competitions->table(), array( 'created_at' => utc_time( ++$this->created_count * MINUTE_IN_SECONDS ) ), array( 'id' => $id ) );

		return $id;
	}

	/*
	 * -------------------------------------------------------------------------
	 * Publishing the results of a competition that has closed.
	 * -------------------------------------------------------------------------
	 */

	/**
	 * A competition that closed without its results being published, as
	 * November 2025 and January 2026 did on the club's site, can be
	 * published from the Results screen, so it shows on the past competitions page.
	 */
	public function test_publish_results_of_a_closed_competition_publishes_them(): void {
		$this->set_query(
			array(
				'action'      => 'publish_results',
				'competition' => $this->competition_id,
			)
		);
		$this->set_query_nonce( 'photo_competition_publish_results_' . $this->competition_id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$workflow    = new Competition_Workflow();
		$competition = $this->competitions->find( $this->competition_id );
		$this->assertTrue( $workflow->results_published( $competition ) );
		// Close Uploads was never pressed on it. Published results always have uploads
		// closed, so moving its close date into the future later doesn't reopen uploads.
		$this->assertTrue( $workflow->uploads_closed( $competition ) );
		$this->assertContains( 'results_published', $this->settings_error_codes( 'photo_competition_results' ) );
		$this->assertStringContainsString( 'competition=' . $this->competition_id, $location );
	}

	/**
	 * The competition still running is published from Voting Controls, once
	 * its voting is done, not from here.
	 */
	public function test_publish_results_of_a_competition_still_running_is_refused(): void {
		$id = $this->create_open_competition();
		Workflow_Fixtures::close_uploads( $id );
		$this->set_query(
			array(
				'action'      => 'publish_results',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_publish_results_' . $id );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertFalse( ( new Competition_Workflow() )->results_published( $this->competitions->find( $id ) ) );
		$this->assertContains( 'competition_not_closed', $this->settings_error_codes( 'photo_competition_results' ) );
	}

	/**
	 * A stale link to a competition that has since been archived, or deleted,
	 * says so instead of pointing at Voting Controls.
	 */
	public function test_publish_results_of_an_archived_competition_is_not_found(): void {
		$this->competitions->archive( $this->competition_id );
		$this->set_query(
			array(
				'action'      => 'publish_results',
				'competition' => $this->competition_id,
			)
		);
		$this->set_query_nonce( 'photo_competition_publish_results_' . $this->competition_id );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertSame( array( 'competition_not_found' ), $this->settings_error_codes( 'photo_competition_results' ) );
	}

	/**
	 * A missing nonce aborts publishing via wp_die().
	 */
	public function test_publish_results_bad_nonce_dies(): void {
		$this->set_query(
			array(
				'action'      => 'publish_results',
				'competition' => $this->competition_id,
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/**
	 * The button shows only where it can work: on a closed competition whose
	 * results aren't published yet.
	 */
	public function test_publish_results_button_shows_only_for_a_closed_unpublished_competition(): void {
		$published = $this->create_competition();
		Workflow_Fixtures::publish_results( $published );
		$running = $this->create_open_competition();

		$this->assertStringContainsString( 'action=publish_results', $this->render_screen( $this->competition_id ) );
		$this->assertStringNotContainsString( 'action=publish_results', $this->render_screen( $published ) );
		$this->assertStringNotContainsString( 'action=publish_results', $this->render_screen( $running ) );
	}

	/**
	 * Saving the grades panel moves a member's entries to the grade they
	 * entered in, says so, and logs who changed what.
	 */
	public function test_correct_grades_moves_a_members_entries_and_logs_it(): void {
		$member_id = $this->seed_member_with_image( $this->competition_id, 'colour' );
		$this->members->update( $member_id, array( 'grade' => 'intermediate' ) );
		$this->post_grades( $this->competition_id, array( $member_id => 'beginner' ) );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$groups = ( new Results_Ranking( $this->images, new Votes_Repository(), $this->members ) )->rank_category( $this->competition_id, 'colour' );
		$this->assertSame( array( 'beginner' ), array_column( $groups, 'slug' ) );
		$this->assertContains( 'grades_corrected', $this->settings_error_codes( 'photo_competition_results' ) );
		$this->assertStringContainsString( 'competition=' . $this->competition_id, $location );

		$logs = ( new Logs_Repository() )->find_about_members( array( $member_id ), array() );
		$this->assertCount( 1, $logs );
		$this->assertSame( 'grade_corrected', $logs[0]->event_type );
	}

	public function test_correct_grades_of_a_competition_still_running_is_refused(): void {
		$id        = $this->create_open_competition();
		$member_id = $this->seed_member_with_image( $id, 'colour' );
		$this->post_grades( $id, array( $member_id => 'advanced' ) );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertSame( array( 'competition_not_closed' ), $this->settings_error_codes( 'photo_competition_results' ) );
	}

	public function test_correct_grades_bad_nonce_dies(): void {
		$member_id = $this->seed_member_with_image( $this->competition_id, 'colour' );
		$this->post_grades( $this->competition_id, array( $member_id => 'advanced' ) );
		$this->set_query( array( '_wpnonce' => 'stale' ) );

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/**
	 * The panel shows where a correction sticks: a closed competition with
	 * recorded entries. One still running follows members' own grades.
	 */
	public function test_grades_panel_shows_only_for_a_closed_competition(): void {
		$this->seed_member_with_image( $this->competition_id, 'colour' );
		$running = $this->create_open_competition();
		$this->seed_member_with_image( $running, 'colour' );

		$this->assertStringContainsString( 'name="grades[', $this->render_screen( $this->competition_id ) );
		$this->assertStringNotContainsString( 'name="grades[', $this->render_screen( $running ) );
	}

	/**
	 * When a closed competition's results can't be recorded, the panel says
	 * so instead of quietly not showing, so the admin knows why there's
	 * nothing to correct.
	 */
	public function test_grades_panel_says_when_the_results_could_not_be_recorded(): void {
		$this->seed_member_with_image( $this->competition_id, 'colour' );
		$record = new class() extends Recorded_Results_Repository {
			/**
			 * Refuse to record.
			 *
			 * @param array $rows Rows to record.
			 * @return WP_Error
			 */
			public function insert( array $rows ) {
				return new WP_Error( 'record_failed', 'The disk is full.' );
			}
		};
		$this->controller = $this->build_controller( $record );

		$this->assertStringContainsString( 'The disk is full.', $this->render_screen( $this->competition_id ) );
	}

	/**
	 * A grade the competition's type renames is offered under both names, as
	 * the rest of the admin shows it, so the admin can tell which club grade
	 * it is.
	 */
	public function test_grades_panel_names_a_renamed_grade_with_the_clubs_grade(): void {
		$id = $this->create_competition( array( 'type_id' => Type_Fixtures::create( 'Cup', array( 'advanced' => 'Cup' ) ) ) );
		$this->seed_member_with_image( $id, 'colour' );

		$this->assertMatchesRegularExpression( '#<option value="advanced"[^>]*>Cup \(Advanced\)</option>#', $this->render_screen( $id ) );
	}

	/**
	 * An entry two judges wrote about, Judy and one deleted since, and one who didn't.
	 *
	 * @return array{int, array<string, int>} The entry's ID, and the ID of each vote by its critique.
	 */
	private function seed_critiques(): array {
		$image  = Entry_Fixtures::insert_entry( $this->competition_id, 'colour', Member_Fixtures::insert_with_grade( 'Ann', 'ann@example.com', 'beginner' ), array() );
		$judges = new Judges_Repository();
		$gone   = $judges->create( 'Punch', 'punch@example.com' );
		Vote_Fixtures::cast_by_judge( $this->competition_id, 'colour', $judges->create( 'Judy', 'judy@example.com' ), array( $image => 4 ), '', array( $image => "<b>Lovely</b>\nlight" ) );
		Vote_Fixtures::cast_by_judge( $this->competition_id, 'colour', $gone, array( $image => 3 ), '', array( $image => 'Too dark' ) );
		Vote_Fixtures::cast_by_judge( $this->competition_id, 'colour', $judges->create( 'Quiet', 'quiet@example.com' ), array( $image => 3 ) );
		$judges->delete( $gone );

		return array( $image, array_column( ( new Votes_Repository() )->find_by_image( $image ), 'id', 'critique' ) );
	}

	/**
	 * Post the form around one critique on an image's details page.
	 *
	 * @param int                   $image  Image ID.
	 * @param int                   $vote   Vote ID.
	 * @param array<string, string> $fields Posted fields.
	 */
	private function post_critique( int $image, int $vote, array $fields ): void {
		$this->set_query(
			array(
				'action'      => 'edit_critique',
				'competition' => $this->competition_id,
				'image'       => $image,
				'critique'    => $vote,
			)
		);
		$this->set_query_nonce( 'photo_competition_edit_critique_' . $vote );
		$this->set_post( $fields );
	}

	/**
	 * An image's details page.
	 *
	 * @param int $image Image ID.
	 * @return string
	 */
	private function render_details( int $image ): string {
		$this->set_query( array( 'image' => $image ) );

		return $this->render_screen( $this->competition_id );
	}

	public function test_image_details_show_each_critique_with_its_judge_and_say_which_were_edited(): void {
		list( $image, $votes ) = $this->seed_critiques();

		$html = $this->render_details( $image );
		$this->assertMatchesRegularExpression( '#Judge: Judy</label>.*<textarea[^>]*>&lt;b&gt;Lovely&lt;/b&gt;\nlight</textarea>#s', $html );
		$this->assertMatchesRegularExpression( '#Former judge \#\d+</label>(?:(?!<textarea).)*<textarea[^>]*>Too dark</textarea>#s', $html );
		$this->assertSame( 2, substr_count( $html, '<textarea' ), 'none for the judge who wrote nothing' );
		$this->assertStringNotContainsString( 'Edited', $html );

		$this->post_critique( $image, (int) $votes['Too dark'], array( 'critique' => "It's \"dark\"" ) );
		$location = $this->capture_redirect( array( $this->controller, 'handle_actions' ) );

		$this->assertStringContainsString( 'image=' . $image, $location );
		$this->assertContains( 'critique_saved', $this->settings_error_codes( 'photo_competition_results' ) );
		$html = html_entity_decode( $this->render_details( $image ), ENT_QUOTES );
		$this->assertStringContainsString( "It's \"dark\"</textarea>", $html );
		$this->assertSame( 1, substr_count( $html, 'Edited' ) );
	}

	public function test_the_remove_button_removes_a_critique(): void {
		list( $image, $votes ) = $this->seed_critiques();
		$this->post_critique(
			$image,
			(int) $votes['Too dark'],
			array(
				'critique' => 'Too dark',
				'remove'   => '1',
			)
		);

		$this->capture_redirect( array( $this->controller, 'handle_actions' ) );

		$this->assertStringNotContainsString( 'Too dark', $this->render_details( $image ) );
	}

	/**
	 * The address stays in the browser when an edit is too long, so it can be
	 * opened again without the form.
	 */
	public function test_opening_a_critiques_save_address_leaves_the_critique_alone(): void {
		list( $image, $votes ) = $this->seed_critiques();
		$this->post_critique( $image, (int) $votes['Too dark'], array() );

		$location = $this->capture_redirect( array( $this->controller, 'handle_actions' ) );

		$this->assertStringContainsString( 'image=' . $image, $location );
		$this->assertStringContainsString( '>Too dark</textarea>', $this->render_details( $image ) );
	}

	public function test_saving_an_emptied_critique_says_it_was_removed(): void {
		list( $image, $votes ) = $this->seed_critiques();
		$this->post_critique( $image, (int) $votes['Too dark'], array( 'critique' => " \n" ) );

		$this->capture_redirect( array( $this->controller, 'handle_actions' ) );

		$this->assertContains( 'Critique removed.', array_column( get_settings_errors( 'photo_competition_results' ), 'message' ) );
	}

	public function test_a_critique_the_admin_made_too_long_stays_on_screen_with_why(): void {
		list( $image, $votes ) = $this->seed_critiques();
		$long                  = str_repeat( 'Too long. ', 101 );
		$this->post_critique( $image, (int) $votes['Too dark'], array( 'critique' => $long ) );

		$this->controller->handle_actions();

		$html = $this->render_details( $image );
		$this->assertStringContainsString( 'up to 1,000 characters', $html );
		$this->assertStringContainsString( '>' . $long . '</textarea>', $html );
	}

	public function test_editing_a_critique_with_a_bad_nonce_dies(): void {
		list( $image, $votes ) = $this->seed_critiques();
		$this->post_critique( $image, (int) $votes['Too dark'], array( 'critique' => 'Mine' ) );
		$this->set_query( array( '_wpnonce' => 'stale' ) );

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/**
	 * Post the grades panel for a competition, with a valid nonce.
	 *
	 * @param int                $competition_id Competition ID.
	 * @param array<int, string> $grades         Member ID => grade slug.
	 */
	private function post_grades( int $competition_id, array $grades ): void {
		// The form's action URL is nonced and names the competition; only the grades are posted.
		$this->set_query(
			array(
				'action'      => 'correct_grades',
				'competition' => $competition_id,
			)
		);
		$this->set_query_nonce( 'photo_competition_correct_grades_' . $competition_id );
		$this->set_post( array( 'grades' => $grades ) );
	}

	/**
	 * Render the Results screen, for a competition or the one it opens on.
	 *
	 * @param int|null $competition_id Competition ID, or null for the default.
	 * @return string
	 */
	private function render_screen( ?int $competition_id = null ): string {
		if ( null !== $competition_id ) {
			$this->set_query( array( 'competition' => $competition_id ) );
		}
		ob_start();
		$this->controller->render();

		return (string) ob_get_clean();
	}

	/**
	 * Render the Results screen and return the title selected in its competition selector.
	 *
	 * @return string|null
	 */
	private function selected_competition_title(): ?string {
		return preg_match( '#<option[^>]* selected>([^<]+)</option>#', $this->render_screen(), $match ) ? $match[1] : null;
	}
}
