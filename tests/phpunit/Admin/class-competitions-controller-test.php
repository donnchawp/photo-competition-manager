<?php
/**
 * Characterization tests for Competitions_Controller.
 *
 * Pins current behavior of the competitions admin action router
 * (handle_actions) ahead of a planned refactor. These tests assert what the
 * code does TODAY, including quirks, and must not be treated as a spec.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Competitions_Controller;
use PhotoCompetitionManager\Tests\Vote_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competition_Types_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Repository\Voting_Token_Repository;
use PhotoCompetitionManager\Service\Awards;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Service\Upload_Link_Service;
use PhotoCompetitionManager\Service\Upload_Links_On_Open;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use function PhotoCompetitionManager\Support\utc_time;

/**
 * Characterization tests for the competitions controller.
 *
 * @covers \PhotoCompetitionManager\Admin\Competitions_Controller
 */
class Competitions_Controller_Test extends Admin_Controller_Test_Case {

	/**
	 * A voting password hashed the way old versions stored it.
	 */
	private const OLD_HASH = '$P$B1234567890abcdefghijklmnopqrstuv0';

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Controller under test.
	 *
	 * @var Competitions_Controller
	 */
	private $controller;

	/**
	 * Set up the controller and repository.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->competitions = new Competitions_Repository();
		$this->controller   = new Competitions_Controller( $this->competitions );
	}

	/**
	 * Create a competition and return its ID.
	 *
	 * @param string      $title      Title.
	 * @param string      $slug       Slug.
	 * @param string|null $open_date  Open date (UTC) or null.
	 * @param string|null $close_date Close date (UTC) or null.
	 * @return int Competition ID.
	 */
	private function create_competition( string $title, string $slug, ?string $open_date = null, ?string $close_date = null ): int {
		$id = $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => $title,
				'slug'       => $slug,
				'open_date'  => $open_date,
				'close_date' => $close_date,
				'settings'   => array(),
				'share_hash' => 'seed-hash-' . $slug,
			)
		);

		$this->assertIsInt( $id, 'Failed to seed competition.' );
		return $id;
	}

	/**
	 * A site-timezone date, as typed into the competition form, the given
	 * number of days from now.
	 *
	 * @param int $days Days from now; negative for the past.
	 * @return string Y-m-d date.
	 */
	private function form_date( int $days ): string {
		return wp_date( 'Y-m-d', time() + $days * DAY_IN_SECONDS );
	}

	/**
	 * Parsed settings for a competition.
	 *
	 * @param int $competition_id Competition ID.
	 * @return array<string, mixed>
	 */
	private function settings( int $competition_id ): array {
		$competition = $this->competitions->find( $competition_id, true );
		return Competition_Settings::parse( $competition->settings );
	}

	/**
	 * A competition's settings as stored, without defaults filled in.
	 *
	 * @param int $competition_id Competition ID.
	 * @return array<string, mixed>
	 */
	private function stored_settings( int $competition_id ): array {
		return (array) json_decode( (string) $this->competitions->find( $competition_id, true )->settings, true );
	}

	/**
	 * Count votes recorded for a competition/category.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @return int
	 */
	private function vote_count( int $competition_id, string $category ): int {
		return count( ( new Votes_Repository() )->find_by_competition( $competition_id, $category ) );
	}

	/*
	 * -----------------------------------------------------------------
	 * Capability guard.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Without manage_photo_competitions, handle_actions() is a no-op.
	 */
	public function test_handle_actions_noop_without_capability(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->set_post(
			array(
				'photo_competition_action' => 'create_competition',
				'competition_title'        => 'Blocked',
				'competition_slug'         => 'blocked',
			)
		);
		$this->set_post_nonce( 'photo_competition_create', 'photo_competition_nonce' );

		$before = $this->competitions->count( false );
		$this->controller->handle_actions();

		$this->assertSame( $before, $this->competitions->count( false ), 'No competition should be created without capability.' );
		$this->assertSame( array(), $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/*
	 * -----------------------------------------------------------------
	 * create_competition.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Creating a competition succeeds and redirects to the dashboard.
	 */
	public function test_create_competition_success(): void {
		$this->set_post(
			array(
				'photo_competition_action' => 'create_competition',
				'competition_title'        => 'Autumn Show',
				'competition_slug'         => 'autumn-show',
				'competition_open_date'    => '',
				'competition_close_date'   => '',
			)
		);
		$this->set_post_nonce( 'photo_competition_create', 'photo_competition_nonce' );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertStringNotContainsString( 'action=edit', $location );
		$this->assertContains( 'created', $this->settings_error_codes( 'photo_competition_manager' ) );
		$competition = $this->competitions->find_by_slug( 'autumn-show' );
		$this->assertNotNull( $competition );
		// Competitions use the club's grades, so none are copied in.
		$this->assertArrayNotHasKey( 'grades', $this->stored_settings( (int) $competition->id ) );
	}

	/**
	 * Replace the site's types with the given ones.
	 *
	 * @param array<string, array<string, mixed>> $types Settings by type name.
	 * @return array<string, int> Type IDs by name.
	 */
	private function use_types( array $types ): array {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $wpdb->prefix . 'photocomp_competition_types' ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET type_id = NULL', $wpdb->prefix . 'photocomp_members' ) );

		$repo = new Competition_Types_Repository();
		$ids  = array();
		foreach ( $types as $name => $settings ) {
			$ids[ $name ] = (int) $repo->create( $name, $settings );
		}

		return $ids;
	}

	/**
	 * Post the create form.
	 *
	 * @param array<string, mixed> $extra Extra posted fields.
	 * @return string Redirect location.
	 */
	private function post_create( array $extra = array() ): string {
		$this->set_post(
			array_merge(
				array(
					'photo_competition_action' => 'create_competition',
					'competition_title'        => 'Typed Show',
					'competition_slug'         => 'typed-show',
					'competition_open_date'    => '',
					'competition_close_date'   => '',
				),
				$extra
			)
		);
		$this->set_post_nonce( 'photo_competition_create', 'photo_competition_nonce' );

		return $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);
	}

	/**
	 * Post the general tab's form.
	 *
	 * @param int                  $id    Competition ID.
	 * @param array<string, mixed> $extra Extra posted fields.
	 * @return string Redirect location.
	 */
	private function post_update( int $id, array $extra = array() ): string {
		$this->set_post(
			array_merge(
				array(
					'photo_competition_action' => 'update_competition',
					'competition_id'           => (string) $id,
					'competition_title'        => 'Typed Show',
					'competition_slug'         => 'typed-show',
					'competition_open_date'    => '',
					'competition_close_date'   => '',
				),
				$extra
			)
		);
		$this->set_post_nonce( 'photo_competition_update_' . $id, 'photo_competition_nonce' );

		return $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);
	}

	/**
	 * With one type the form has no type field, so the competition takes that type.
	 */
	public function test_create_with_one_type_needs_no_type_field(): void {
		$ids = $this->use_types( array( 'Individual' => array( 'categories' => array( array( 'label' => 'Open', 'slug' => 'open', 'quota' => 2 ) ) ) ) );

		$this->post_create();

		$competition = $this->competitions->find_by_slug( 'typed-show' );
		$this->assertNotNull( $competition );
		$this->assertSame( $ids['Individual'], (int) $competition->type_id );
		$this->assertSame( 'all', $competition->entry_mode );
	}

	/**
	 * A new competition keeps its own copy of its type's categories and settings,
	 * and the club's page links, not the club's categories.
	 */
	public function test_create_copies_type_categories_and_settings(): void {
		$open = array(
			'slug'  => 'open',
			'label' => 'Open',
			'quota' => 2,
		);
		$this->use_types(
			array(
				'Individual' => array(
					'categories' => array( $open ),
					'voting'     => array( 'score_matrix' => array( 3, 2, 1 ) ),
				),
			)
		);
		update_option( 'photo_comp_default_settings', Competition_Settings::encode( array( 'categories' => array( array_merge( $open, array( 'slug' => 'club' ) ) ) ) ) );

		$this->post_create();

		$stored = $this->stored_settings( (int) $this->competitions->find_by_slug( 'typed-show' )->id );
		$this->assertSame( array( $open ), $stored['categories'] );
		$this->assertSame( array( 3, 2, 1 ), $stored['voting']['score_matrix'] );
		$this->assertArrayNotHasKey( 'grades', $stored );

		// A copy, not a reference: editing the type afterwards leaves the competition alone.
		$type_id = (int) $this->competitions->find_by_slug( 'typed-show' )->type_id;
		( new Competition_Types_Repository() )->update(
			$type_id,
			'Individual',
			array(
				'categories' => array( array( 'label' => 'Changed', 'slug' => 'changed', 'quota' => 9 ) ),
				'voting'     => array( 'score_matrix' => array( 9, 9 ) ),
			),
			array(),
			array()
		);
		$after = $this->stored_settings( (int) $this->competitions->find_by_slug( 'typed-show' )->id );
		$this->assertSame( $stored['categories'], $after['categories'] );
		$this->assertSame( array( 3, 2, 1 ), $after['voting']['score_matrix'] );
	}

	/**
	 * With several types, one has to be chosen.
	 */
	public function test_create_with_two_types_requires_a_type(): void {
		$cats = array( 'categories' => array( array( 'label' => 'Open', 'slug' => 'open', 'quota' => 2 ) ) );
		$ids  = $this->use_types(
			array(
				'Individual' => $cats,
				'Team'       => $cats,
			)
		);

		$this->post_create();
		$this->assertNull( $this->competitions->find_by_slug( 'typed-show' ) );
		$this->assertContains( 'invalid_type', $this->settings_error_codes( 'photo_competition_manager' ) );

		$this->post_create( array( 'competition_type' => (string) $ids['Team'] ) );
		$this->assertSame( $ids['Team'], (int) $this->competitions->find_by_slug( 'typed-show' )->type_id );
	}

	/**
	 * Changing a competition's type before it has entries takes the new type's categories and settings, and keeps its own page links.
	 */
	public function test_changing_type_replaces_categories_and_settings_but_keeps_urls(): void {
		$ids = $this->use_types(
			array(
				'Individual' => array( 'categories' => array( array( 'label' => 'Open', 'slug' => 'open', 'quota' => 2 ) ) ),
				'Team'       => array(
					'categories' => array( array( 'label' => 'Duo', 'slug' => 'duo', 'quota' => 1 ) ),
					'voting'     => array( 'score_matrix' => array( 3, 2, 1 ) ),
				),
			)
		);

		$this->post_create( array( 'competition_type' => (string) $ids['Individual'] ) );
		$id = (int) $this->competitions->find_by_slug( 'typed-show' )->id;
		$this->competitions->update(
			$id,
			array( 'settings' => array_merge( $this->stored_settings( $id ), array( 'urls' => array( 'upload_page' => 'https://example.com/own-upload/' ) ) ) )
		);

		$this->post_update( $id, array( 'competition_type' => (string) $ids['Team'] ) );

		$settings = $this->stored_settings( $id );
		$this->assertSame( $ids['Team'], (int) $this->competitions->find( $id )->type_id );
		$this->assertSame( array( 'duo' ), wp_list_pluck( $settings['categories'], 'slug' ) );
		$this->assertSame( array( 3, 2, 1 ), $settings['voting']['score_matrix'] );
		$this->assertSame( 'https://example.com/own-upload/', $settings['urls']['upload_page'] );
		$this->assertContains( 'type_settings_copied', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * Once a competition has entries its type is fixed.
	 */
	public function test_type_cannot_change_once_competition_has_entries(): void {
		$cats = array( 'categories' => array( array( 'label' => 'Open', 'slug' => 'open', 'quota' => 2 ) ) );
		$ids  = $this->use_types(
			array(
				'Individual' => $cats,
				'Team'       => $cats,
			)
		);

		$this->post_create( array( 'competition_type' => (string) $ids['Individual'] ) );
		$id = (int) $this->competitions->find_by_slug( 'typed-show' )->id;
		Entry_Fixtures::insert_entry( $id, 'open', 1, array() );

		$this->post_update( $id, array( 'competition_type' => (string) $ids['Team'] ) );

		$this->assertSame( $ids['Individual'], (int) $this->competitions->find( $id )->type_id );
		$this->assertContains( 'type_locked', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * A duplicate slug surfaces the repository error code.
	 */
	public function test_create_competition_duplicate_slug_error(): void {
		$this->create_competition( 'First', 'dupe-slug', '2020-01-01 00:00:00', '2020-02-01 00:00:00' );

		$this->set_post(
			array(
				'photo_competition_action' => 'create_competition',
				'competition_title'        => 'Second',
				'competition_slug'         => 'dupe-slug',
			)
		);
		$this->set_post_nonce( 'photo_competition_create', 'photo_competition_nonce' );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertContains( 'duplicate_slug', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * Only one competition may be open at a time, so a new competition whose
	 * dates overlap an existing one is refused.
	 */
	public function test_create_competition_overlapping_dates_error(): void {
		$stale_id = $this->create_competition( 'Stale', 'stale', '2020-01-01 00:00:00' );

		$this->set_post(
			array(
				'photo_competition_action' => 'create_competition',
				'competition_title'        => 'October',
				'competition_slug'         => 'october',
				'competition_open_date'    => $this->form_date( 10 ),
				'competition_close_date'   => $this->form_date( 40 ),
			)
		);
		$this->set_post_nonce( 'photo_competition_create', 'photo_competition_nonce' );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertContains( 'competition_overlap', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertNull( $this->competitions->find_by_slug( 'october' ) );

		// The competition in the way may be too old for the dashboard list,
		// so the message links to its edit screen.
		$messages = implode( ' ', wp_list_pluck( get_settings_errors( 'photo_competition_manager' ), 'message' ) );
		$this->assertMatchesRegularExpression( '/<a href="[^"]*action=edit&(#038;|amp;)?competition=' . $stale_id . '">Stale<\/a>/', $messages );
	}

	public function test_overlap_error_names_a_grade_title_without_the_placeholder(): void {
		$this->create_competition( '{grade} Current', 'current', '2020-01-01 00:00:00' );

		$this->set_post(
			array(
				'photo_competition_action' => 'create_competition',
				'competition_title'        => 'October',
				'competition_slug'         => 'october',
				'competition_open_date'    => $this->form_date( 10 ),
				'competition_close_date'   => $this->form_date( 40 ),
			)
		);
		$this->set_post_nonce( 'photo_competition_create', 'photo_competition_nonce' );
		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$messages = implode( ' ', wp_list_pluck( get_settings_errors( 'photo_competition_manager' ), 'message' ) );
		$this->assertStringContainsString( 'Current</a>', $messages );
		$this->assertStringNotContainsString( '{grade}', $messages );
	}

	/**
	 * After Close Competition, the next competition can open today. Close
	 * Competition stores the current time, which is later than the next
	 * competition's midnight open date, but they are never open together.
	 */
	public function test_create_competition_opening_today_after_close_competition(): void {
		$id = $this->create_competition( 'This Month', 'this-month', '2020-01-01 00:00:00' );

		$this->set_query(
			array(
				'action'      => 'close_competition',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_close_' . $id );
		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->set_post(
			array(
				'photo_competition_action' => 'create_competition',
				'competition_title'        => 'Next Month',
				'competition_slug'         => 'next-month',
				'competition_open_date'    => $this->form_date( 0 ),
				'competition_close_date'   => $this->form_date( 30 ),
			)
		);
		$this->set_post_nonce( 'photo_competition_create', 'photo_competition_nonce' );
		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertNotContains( 'competition_overlap', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertNotNull( $this->competitions->find_by_slug( 'next-month' ) );
	}

	/**
	 * A missing/invalid nonce aborts create via wp_die().
	 */
	public function test_create_competition_bad_nonce_dies(): void {
		$this->set_post(
			array(
				'photo_competition_action' => 'create_competition',
				'competition_title'        => 'No Nonce',
				'competition_slug'         => 'no-nonce',
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/*
	 * -----------------------------------------------------------------
	 * update_competition.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Updating a competition persists the change and redirects to dashboard.
	 */
	public function test_update_competition_success(): void {
		$id = $this->create_competition( 'Old Title', 'old-title' );

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition',
				'competition_id'           => $id,
				'competition_title'        => 'New Title',
				'competition_slug'         => 'new-title',
				'competition_open_date'    => '',
				'competition_close_date'   => '',
			)
		);
		$this->set_post_nonce( 'photo_competition_update_' . $id, 'photo_competition_nonce' );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertStringNotContainsString( 'action=edit', $location );
		$this->assertContains( 'updated', $this->settings_error_codes( 'photo_competition_manager' ) );

		$competition = $this->competitions->find( $id );
		$this->assertSame( 'New Title', $competition->title );
	}

	/**
	 * A duplicate slug on update surfaces an error and redirects to the edit screen.
	 */
	public function test_update_competition_duplicate_slug_error(): void {
		$this->create_competition( 'Alpha', 'alpha', '2020-01-01 00:00:00', '2020-02-01 00:00:00' );
		$id = $this->create_competition( 'Beta', 'beta' );

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition',
				'competition_id'           => $id,
				'competition_title'        => 'Beta',
				'competition_slug'         => 'alpha',
			)
		);
		$this->set_post_nonce( 'photo_competition_update_' . $id, 'photo_competition_nonce' );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'action=edit', $location );
		$this->assertStringContainsString( 'competition=' . $id, $location );
		$this->assertContains( 'duplicate_slug', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * Changing a competition's dates so they overlap another is refused and
	 * returns to the edit screen with the dates unchanged.
	 */
	public function test_update_competition_overlapping_dates_error(): void {
		$this->create_competition( 'Current', 'current', utc_time( -10 * DAY_IN_SECONDS ), utc_time( 20 * DAY_IN_SECONDS ) );
		$next_open = utc_time( 20 * DAY_IN_SECONDS );
		$id        = $this->create_competition( 'Next', 'next', $next_open, utc_time( 50 * DAY_IN_SECONDS ) );

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition',
				'competition_id'           => $id,
				'competition_title'        => 'Next',
				'competition_slug'         => 'next',
				'competition_open_date'    => $this->form_date( 10 ),
				'competition_close_date'   => $this->form_date( 50 ),
			)
		);
		$this->set_post_nonce( 'photo_competition_update_' . $id, 'photo_competition_nonce' );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'action=edit', $location );
		$this->assertContains( 'competition_overlap', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( $next_open, $this->competitions->find( $id )->open_date );
	}

	/**
	 * Dates out of order are refused back on the edit screen, which shows
	 * what the admin typed so they can fix it (#431).
	 */
	public function test_update_competition_dates_out_of_order_keeps_what_was_typed(): void {
		$id = $this->create_competition( 'March', 'march', '2027-03-01 00:00:00', '2027-03-20 00:00:00' );

		$location = $this->post_update(
			$id,
			array(
				'competition_title'      => 'March Renamed',
				'competition_open_date'  => '2027-03-10',
				'competition_close_date' => '2027-03-01',
			)
		);

		$this->assertStringContainsString( 'action=edit', $location );
		$this->assertContains( 'invalid_dates', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( '2027-03-01 00:00:00', $this->competitions->find( $id )->open_date );

		$this->reset_request();
		$this->set_query( array( 'action' => 'edit', 'competition' => $id ) );
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="competition_title"][@value="March Renamed"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="competition_open_date"][@value="2027-03-10"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="competition_close_date"][@value="2027-03-01"]' ) );

		// Only the next screen gets them; after that the edit form shows the saved values.
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="competition_title"][@value="March"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//input[@name="competition_title"][@value="March Renamed"]' ) );
	}

	/**
	 * What was typed into one competition's refused edit form doesn't show
	 * up on another competition's edit form.
	 */
	public function test_refused_edit_form_values_stay_off_another_competitions_edit_form(): void {
		$id    = $this->create_competition( 'March', 'march', '2027-03-01 00:00:00', '2027-03-20 00:00:00' );
		$other = $this->create_competition( 'April', 'april', '2027-04-01 00:00:00', '2027-04-20 00:00:00' );

		$this->post_update(
			$id,
			array(
				'competition_title'      => 'March Renamed',
				'competition_open_date'  => '2027-03-10',
				'competition_close_date' => '2027-03-01',
			)
		);

		$this->reset_request();
		$this->set_query( array( 'action' => 'edit', 'competition' => $other ) );
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="competition_title"][@value="April"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//input[@name="competition_title"][@value="March Renamed"]' ) );
	}

	/**
	 * A new competition refused for its dates keeps what was typed in the
	 * create form, so the admin doesn't start again.
	 */
	public function test_create_competition_dates_out_of_order_keeps_what_was_typed(): void {
		$this->post_create(
			array(
				'competition_open_date'  => '2027-03-10',
				'competition_close_date' => '2027-03-10',
			)
		);

		$this->assertContains( 'invalid_dates', $this->settings_error_codes( 'photo_competition_manager' ) );

		$this->reset_request();
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="competition_title"][@value="Typed Show"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="competition_slug"][@value="typed-show"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="competition_open_date"][@value="2027-03-10"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="competition_close_date"][@value="2027-03-10"]' ) );

		// Only the next screen gets them.
		ob_start();
		$this->controller->render();
		$this->assertSame( 0, $this->count_matching( (string) ob_get_clean(), '//input[@name="competition_title"][@value="Typed Show"]' ) );
	}

	/**
	 * Save the edit form with a close date, keeping the title and slug.
	 *
	 * @param int    $id         Competition ID.
	 * @param string $close_date Close date as the form sends it (Y-m-d).
	 */
	private function save_close_date( int $id, string $close_date ): void {
		$competition = $this->competitions->find( $id );

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition',
				'competition_id'           => $id,
				'competition_title'        => $competition->title,
				'competition_slug'         => $competition->slug,
				'competition_open_date'    => gmdate( 'Y-m-d', strtotime( $competition->open_date . ' UTC' ) ),
				'competition_close_date'   => $close_date,
			)
		);
		$this->set_post_nonce( 'photo_competition_update_' . $id, 'photo_competition_nonce' );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertContains( 'updated', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * The form only has the day, so saving it with the day unchanged keeps
	 * the time the competition closed, such as one set by Close Competition.
	 */
	public function test_saving_the_form_keeps_the_close_time_when_the_day_is_unchanged(): void {
		$closed_at = gmdate( 'Y-m-d 21:15:33', time() - DAY_IN_SECONDS );
		$id        = $this->create_competition( 'Closed', 'closed', utc_time( -10 * DAY_IN_SECONDS ), $closed_at );

		$this->save_close_date( $id, substr( $closed_at, 0, 10 ) );

		$this->assertSame( $closed_at, $this->competitions->find( $id )->close_date );
	}

	/**
	 * Closing an open competition through the form closes it when it's
	 * saved, not at midnight, so nothing done earlier that day, such as
	 * hiding results to correct them, counts as after the close (#196).
	 */
	public function test_closing_through_the_form_closes_the_competition_when_saved(): void {
		$id     = $this->create_competition( 'Open', 'open', utc_time( -10 * DAY_IN_SECONDS ), utc_time( 5 * DAY_IN_SECONDS ) );
		$before = utc_time();

		$this->save_close_date( $id, gmdate( 'Y-m-d' ) );

		$close_date = $this->competitions->find( $id )->close_date;
		$this->assertGreaterThanOrEqual( $before, $close_date );
		$this->assertLessThanOrEqual( utc_time(), $close_date );
	}

	/**
	 * A close date still to come is stored as the start of that day.
	 */
	public function test_a_future_close_date_from_the_form_starts_that_day(): void {
		$id    = $this->create_competition( 'Open', 'open', utc_time( -10 * DAY_IN_SECONDS ), utc_time( 5 * DAY_IN_SECONDS ) );
		$later = gmdate( 'Y-m-d', time() + 10 * DAY_IN_SECONDS );

		$this->save_close_date( $id, $later );

		$this->assertSame( $later . ' 00:00:00', $this->competitions->find( $id )->close_date );
	}

	/**
	 * Moving a closed competition's close date to another past day keeps
	 * the day given: it had already closed, so it doesn't close again now.
	 */
	public function test_moving_a_past_close_date_through_the_form_keeps_the_day_given(): void {
		$id      = $this->create_competition( 'Closed', 'closed', utc_time( -30 * DAY_IN_SECONDS ), gmdate( 'Y-m-d 21:15:33', time() - 10 * DAY_IN_SECONDS ) );
		$earlier = gmdate( 'Y-m-d', time() - 12 * DAY_IN_SECONDS );

		$this->save_close_date( $id, $earlier );

		$this->assertSame( $earlier . ' 00:00:00', $this->competitions->find( $id )->close_date );
	}

	/**
	 * A missing/invalid nonce aborts update via wp_die().
	 */
	public function test_update_competition_bad_nonce_dies(): void {
		$id = $this->create_competition( 'Guarded', 'guarded' );

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition',
				'competition_id'           => $id,
				'competition_title'        => 'Changed',
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/*
	 * -----------------------------------------------------------------
	 * generate_results_link.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Generating a results link rotates the share hash and reports success.
	 */
	public function test_generate_results_link_success(): void {
		$id     = $this->create_competition( 'Shareable', 'shareable' );
		$before = $this->competitions->find( $id )->share_hash;

		$this->set_query(
			array(
				'action'      => 'generate_results_link',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_generate_results_link_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertContains( 'results_link_generated', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertNotSame( $before, $this->competitions->find( $id )->share_hash );
	}

	/**
	 * A missing competition yields a not-found error.
	 */
	public function test_generate_results_link_not_found(): void {
		$missing = 999999;

		$this->set_query(
			array(
				'action'      => 'generate_results_link',
				'competition' => $missing,
			)
		);
		$this->set_query_nonce( 'photo_competition_generate_results_link_' . $missing );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertContains( 'competition_not_found', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/*
	 * -----------------------------------------------------------------
	 * close_competition.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Closing sets the close date to now so the competition is no longer open.
	 */
	public function test_close_competition_sets_close_date_to_now(): void {
		$id = $this->create_competition( 'To Close', 'to-close', '2020-01-01 00:00:00' );
		$this->assertTrue( ( new Competition_Workflow() )->is_open( $this->competitions->find( $id ) ) );

		$this->set_query(
			array(
				'action'      => 'close_competition',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_close_' . $id );

		$before   = time();
		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$competition = $this->competitions->find( $id );
		$closed_at   = strtotime( $competition->close_date . ' UTC' );

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertContains( 'competition_closed', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertGreaterThanOrEqual( $before, $closed_at );
		$this->assertLessThanOrEqual( time(), $closed_at );
		$this->assertFalse( ( new Competition_Workflow() )->is_open( $competition ) );
	}

	/**
	 * Closing a competition with a category open for voting closes that
	 * voting the same way the Voting Controls "Close Voting" step does.
	 */
	public function test_close_competition_closes_open_voting(): void {
		$id = $this->create_competition( 'Mid Vote', 'mid-vote', '2020-01-01 00:00:00' );
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_VOTING );

		$this->set_query(
			array(
				'action'      => 'close_competition',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_close_' . $id );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertSame( Competition_Workflow::STAGE_CRITIQUE, ( new Competition_Workflow() )->stage( $this->competitions->find( $id, true ), 'colour' ) );
	}

	/**
	 * Closing a missing competition reports competition_not_found.
	 */
	public function test_close_competition_not_found(): void {
		$this->set_query(
			array(
				'action'      => 'close_competition',
				'competition' => 999999,
			)
		);
		$this->set_query_nonce( 'photo_competition_close_999999' );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertContains( 'competition_not_found', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * Closing an already-closed competition (a replayed link) leaves its
	 * close date alone.
	 */
	public function test_close_competition_already_closed(): void {
		$id = $this->create_competition( 'Done', 'done', '2020-01-01 00:00:00', '2020-02-01 00:00:00' );

		$this->set_query(
			array(
				'action'      => 'close_competition',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_close_' . $id );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertContains( 'competition_already_closed', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( '2020-02-01 00:00:00', $this->competitions->find( $id )->close_date );
	}

	/**
	 * A missing/invalid nonce aborts close via wp_die().
	 */
	public function test_close_competition_bad_nonce_dies(): void {
		$id = $this->create_competition( 'Guarded Close', 'guarded-close', '2020-01-01 00:00:00' );

		$this->set_query(
			array(
				'action'      => 'close_competition',
				'competition' => $id,
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/*
	 * -----------------------------------------------------------------
	 * archive / restore (shared group).
	 * -----------------------------------------------------------------
	 */

	/**
	 * Archiving soft-deletes the competition and reports success.
	 */
	public function test_archive_success(): void {
		$id = $this->create_competition( 'To Archive', 'to-archive' );

		$this->set_query(
			array(
				'action'      => 'archive',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_archive_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertContains( 'archived', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertNull( $this->competitions->find( $id ), 'Archived competition should be hidden from default find().' );
		$this->assertNotNull( $this->competitions->find( $id, true ) );
	}

	/**
	 * A missing/invalid nonce aborts the archive group via wp_die().
	 */
	public function test_archive_bad_nonce_dies(): void {
		$id = $this->create_competition( 'Guarded Archive', 'guarded-archive' );

		$this->set_query(
			array(
				'action'      => 'archive',
				'competition' => $id,
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/**
	 * Restoring an archived competition reports success and redirects to the archived view.
	 */
	public function test_restore_success(): void {
		$id = $this->create_competition( 'To Restore', 'to-restore' );
		$this->competitions->archive( $id );

		$this->set_query(
			array(
				'action'      => 'restore',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_restore_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'view=archived', $location );
		$this->assertContains( 'restored', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertNotNull( $this->competitions->find( $id ), 'Restored competition should reappear in default find().' );
	}

	/**
	 * Restoring a competition schedules its upload links again, since the
	 * event can fire while it's archived and find nothing.
	 */
	public function test_restore_schedules_the_upload_links(): void {
		$id = $this->create_competition( 'To Restore', 'to-restore', gmdate( 'Y-m-d H:i:s', time() + 5 * DAY_IN_SECONDS ) );
		$this->competitions->archive( $id );

		$this->set_query(
			array(
				'action'      => 'restore',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_restore_' . $id );
		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertSame( strtotime( $this->competitions->find( $id )->open_date . ' UTC' ), wp_next_scheduled( Upload_Links_On_Open::HOOK, array( $id ) ) );
	}

	/**
	 * Restoring a competition whose dates overlap another is refused, so
	 * restore can't bring back a second open competition.
	 */
	public function test_restore_overlapping_dates_error(): void {
		$id = $this->create_competition( 'Old', 'old' );
		$this->competitions->archive( $id );
		$this->create_competition( 'Current', 'current', '2020-01-01 00:00:00' );

		$this->set_query(
			array(
				'action'      => 'restore',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_restore_' . $id );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertContains( 'competition_overlap', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertNull( $this->competitions->find( $id ), 'Competition should stay archived.' );
	}

	/*
	 * -----------------------------------------------------------------
	 * delete.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Saving a competition schedules its upload links for its open date, and
	 * moving the date moves them.
	 */
	public function test_saving_schedules_the_upload_links_for_the_open_date(): void {
		$this->post_create( array( 'competition_open_date' => gmdate( 'Y-m-d', time() + 5 * DAY_IN_SECONDS ) ) );
		$competition = $this->competitions->find_by_slug( 'typed-show' );
		$this->assertSame( strtotime( $competition->open_date . ' UTC' ), wp_next_scheduled( Upload_Links_On_Open::HOOK, array( (int) $competition->id ) ) );

		$this->post_update( (int) $competition->id, array( 'competition_open_date' => gmdate( 'Y-m-d', time() + 8 * DAY_IN_SECONDS ) ) );

		$competition = $this->competitions->find( (int) $competition->id );
		$this->assertSame( strtotime( $competition->open_date . ' UTC' ), wp_next_scheduled( Upload_Links_On_Open::HOOK, array( (int) $competition->id ) ) );
	}

	/*
	 * -----------------------------------------------------------------
	 * delete and reset_votes: the admin types the competition's name.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Post a delete or reset_votes confirmation, as its screen's form sends it.
	 *
	 * @param string               $action delete or reset_votes.
	 * @param int                  $id     Competition ID.
	 * @param string               $typed  What the admin typed as the name.
	 * @param array<string, mixed> $extra  Other posted fields.
	 * @return string Redirect location.
	 */
	private function confirm_by_name( string $action, int $id, string $typed, array $extra = array() ): string {
		$this->set_query( array( 'competition' => $id ) );
		$this->set_post(
			array_merge(
				array(
					'photo_competition_action' => $action,
					'confirm_name'             => $typed,
				),
				$extra
			)
		);
		$this->set_post_nonce( 'photo_competition_' . $action . '_' . $id );

		return $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);
	}

	/**
	 * The confirmation screen the list's Delete or Reset Voting link opens.
	 *
	 * @param string $confirm delete or reset_votes.
	 * @param int    $id      Competition ID.
	 * @return string
	 */
	private function render_confirm_screen( string $confirm, int $id ): string {
		$this->set_query(
			array(
				'confirm'     => $confirm,
				'competition' => $id,
			)
		);
		ob_start();
		$this->controller->render();
		return (string) ob_get_clean();
	}

	/**
	 * Delete asks for the competition's name before deleting anything.
	 */
	public function test_the_delete_screen_asks_for_the_competitions_name(): void {
		$id = $this->create_competition( 'To Delete', 'to-delete' );

		$html = $this->render_confirm_screen( 'delete', $id );

		$this->assertSame( 1, $this->count_matching( $html, '//form[.//input[@name="photo_competition_action"][@value="delete"]]//input[@name="confirm_name"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//input[@name="keep_votes"]' ) );
	}

	/**
	 * Reset Voting asks for the name, and keeps the votes unless the admin unticks the box.
	 */
	public function test_the_reset_screen_asks_for_the_name_and_keeps_the_votes_unless_unticked(): void {
		$id = $this->competition_with_votes();

		$html = $this->render_confirm_screen( 'reset_votes', $id );

		$this->assertSame( 1, $this->count_matching( $html, '//form[.//input[@name="photo_competition_action"][@value="reset_votes"]]//input[@name="confirm_name"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@type="checkbox"][@name="keep_votes"][@checked]' ) );
	}

	/**
	 * Reset Voting on a competition whose voting hasn't started only warns: there's nothing to reset.
	 */
	public function test_the_reset_screen_only_warns_when_voting_hasnt_started(): void {
		$id = $this->create_competition( 'To Reset', 'to-reset' );

		$html = $this->render_confirm_screen( 'reset_votes', $id );

		$this->assertSame( 0, $this->count_matching( $html, '//form' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "notice-warning")]' ) );
	}

	/**
	 * A name that doesn't match deletes nothing and sends the admin back to the screen.
	 */
	public function test_delete_keeps_the_competition_when_the_typed_name_does_not_match(): void {
		$id = $this->create_competition( 'To Delete', 'to-delete' );

		$location = $this->confirm_by_name( 'delete', $id, 'To Delet' );

		$this->assertNotNull( $this->competitions->find( $id, true ) );
		$this->assertContains( 'confirm_name_mismatch', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertStringContainsString( 'confirm=delete', $location );
	}

	/**
	 * The typed name needn't match the title's case or surrounding spaces.
	 */
	public function test_the_typed_name_ignores_case_and_surrounding_spaces(): void {
		$id = $this->create_competition( 'To Delete', 'to-delete' );

		$this->confirm_by_name( 'delete', $id, '  to DELETE ' );

		$this->assertNull( $this->competitions->find( $id, true ) );
	}

	/**
	 * An old Delete link, with its nonce but no typed name, deletes nothing and
	 * opens the screen without saying a name was mistyped.
	 */
	public function test_an_old_delete_link_without_the_name_deletes_nothing(): void {
		$id = $this->create_competition( 'To Delete', 'to-delete' );

		$this->set_query(
			array(
				'action'      => 'delete',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_delete_' . $id );
		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertNotNull( $this->competitions->find( $id, true ) );
		$this->assertStringContainsString( 'confirm=delete', $location );
		$this->assertNotContains( 'confirm_name_mismatch', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * Deleting a competition clears its scheduled upload links.
	 */
	public function test_delete_clears_the_scheduled_upload_links(): void {
		$id = $this->create_competition( 'To Delete', 'to-delete', gmdate( 'Y-m-d H:i:s', time() + 5 * DAY_IN_SECONDS ) );
		( new Upload_Links_On_Open() )->schedule( $this->competitions->find( $id ) );

		$this->confirm_by_name( 'delete', $id, 'To Delete' );

		$this->assertFalse( wp_next_scheduled( Upload_Links_On_Open::HOOK, array( $id ) ) );
	}

	/**
	 * Deleting permanently removes the competition and reports success.
	 */
	public function test_delete_success(): void {
		$id = $this->create_competition( 'To Delete', 'to-delete' );

		$location = $this->confirm_by_name( 'delete', $id, 'To Delete' );

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertStringNotContainsString( 'confirm=', $location );
		$this->assertContains( 'deleted', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertNull( $this->competitions->find( $id, true ), 'Competition should be permanently gone.' );
	}

	/**
	 * An archived competition can be deleted.
	 */
	public function test_an_archived_competition_can_be_deleted(): void {
		$id = $this->create_competition( 'To Delete', 'to-delete' );
		$this->competitions->archive( $id );

		$this->confirm_by_name( 'delete', $id, 'To Delete' );

		$this->assertNull( $this->competitions->find( $id, true ) );
	}

	/**
	 * Deleting a competition removes its entries first.
	 */
	public function test_delete_removes_the_competitions_entries(): void {
		$id       = $this->create_competition( 'To Delete', 'to-delete' );
		$entry_id = Entry_Fixtures::insert_entry( $id, 'colour', 1, array( 7 ) );

		$this->confirm_by_name( 'delete', $id, 'To Delete' );

		$this->assertContains( 'deleted', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertNull( $this->competitions->find( $id, true ) );
		$this->assertNull( ( new Images_Repository() )->find( $entry_id ) );
	}

	/**
	 * A competition whose entries won't all go is kept, with the error shown.
	 */
	public function test_delete_keeps_the_competition_when_an_entry_wont_go(): void {
		$id = $this->create_competition( 'To Delete', 'to-delete' );
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );

		$failing_repo     = new class() extends Images_Repository {
			public function delete( int $id ) {
				return new \WP_Error( 'db_delete_failed', 'Could not delete image record.' );
			}
		};
		$this->controller = new Competitions_Controller( $this->competitions, null, new Entries( $this->competitions, $failing_repo ) );

		$this->confirm_by_name( 'delete', $id, 'To Delete' );

		$this->assertContains( 'db_delete_failed', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertNotNull( $this->competitions->find( $id, true ) );
	}

	/**
	 * Deleting a competition stops its unfinished email jobs.
	 */
	public function test_delete_discards_unfinished_email_jobs(): void {
		$id     = $this->create_competition( 'To Delete', 'to-delete' );
		$jobs   = ( new \PhotoCompetitionManager\Dependencies() )->email_job_manager;
		$job_id = $jobs->create_job( 'results_published', $id, array( 1 ) );

		$this->confirm_by_name( 'delete', $id, 'To Delete' );

		$this->assertSame( 'failed', $jobs->get_job( $job_id )['status'] );
		$this->assertSame( array(), $jobs->get_abandoned_jobs() );
	}

	/**
	 * Deleting a missing competition surfaces the error code.
	 */
	public function test_delete_not_found_error(): void {
		$this->confirm_by_name( 'delete', 999999, 'Anything' );

		$this->assertSame( array( 'competition_not_found' ), $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * Seed a competition with a vote, a voting link and a category at critique.
	 *
	 * @return int Competition ID.
	 */
	private function competition_with_votes(): int {
		$id = $this->create_competition( 'To Reset', 'to-reset' );

		Vote_Fixtures::cast_by_link( $id, 'colour', 4321, array( 1234 => 5 ) );
		( new Voting_Token_Repository() )->renew( $this->admin_id, $id, 'colour', 'hash_colour', '2099-12-31 00:00:00' );
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_CRITIQUE );

		return $id;
	}

	/**
	 * Resetting with the box unticked deletes the votes and starts voting over.
	 */
	public function test_reset_votes_success(): void {
		$id = $this->competition_with_votes();

		$location = $this->confirm_by_name( 'reset_votes', $id, 'To Reset' );

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertStringNotContainsString( 'confirm=', $location );
		$this->assertContains( 'votes_reset', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( 0, $this->vote_count( $id, 'colour' ), 'Votes must be deleted on reset.' );
		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, ( new Competition_Workflow() )->stage( $this->competitions->find( $id ), 'colour' ) );
	}

	/**
	 * Resetting with Keep the votes ticked starts voting over and keeps the votes.
	 */
	public function test_reset_votes_can_keep_the_votes(): void {
		$id = $this->competition_with_votes();

		$this->confirm_by_name( 'reset_votes', $id, 'To Reset', array( 'keep_votes' => '1' ) );

		$this->assertSame( 1, $this->vote_count( $id, 'colour' ) );
		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, ( new Competition_Workflow() )->stage( $this->competitions->find( $id ), 'colour' ) );
	}

	/**
	 * A name that doesn't match resets nothing.
	 */
	public function test_reset_votes_changes_nothing_when_the_typed_name_does_not_match(): void {
		$id = $this->competition_with_votes();

		$location = $this->confirm_by_name( 'reset_votes', $id, 'Something else' );

		$this->assertSame( 1, $this->vote_count( $id, 'colour' ) );
		$this->assertSame( Competition_Workflow::STAGE_CRITIQUE, ( new Competition_Workflow() )->stage( $this->competitions->find( $id ), 'colour' ) );
		$this->assertStringContainsString( 'confirm=reset_votes', $location );
	}

	/**
	 * A missing/invalid nonce aborts reset_votes via wp_die().
	 */
	public function test_reset_votes_bad_nonce_dies(): void {
		$id = $this->create_competition( 'Guarded Reset', 'guarded-reset' );

		$this->set_query( array( 'competition' => $id ) );
		$this->set_post(
			array(
				'photo_competition_action' => 'reset_votes',
				'confirm_name'             => 'Guarded Reset',
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/*
	 * -----------------------------------------------------------------
	 * send_emails.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Sending reminder emails on an open competition queues a background job
	 * and redirects to the dashboard, which shows its progress.
	 */
	public function test_send_emails_success(): void {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => 'https://example.com/upload/' ) ) ) );
		// Open competition: null open/close dates make is_open() true.
		$id = $this->create_competition( 'Open Comp', 'open-comp' );
		( new Members_Repository() )->create(
			array(
				'name'   => 'Member One',
				'email'  => 'member-one@example.com',
				'grade'  => 'beginner',
				'active' => 1,
			)
		);

		$this->set_query(
			array(
				'action'      => 'send_emails',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_emails_' . $id );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertStringContainsString( 'job_id=email_job_', $location );
		$this->assertSame( array(), $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * Sending reminder emails on a closed competition surfaces the not-open error.
	 */
	public function test_send_emails_competition_not_open(): void {
		$id = $this->create_competition( 'Closed Comp', 'closed-comp', '2000-01-01 00:00:00', '2000-12-31 00:00:00' );

		$this->set_query(
			array(
				'action'      => 'send_emails',
				'competition' => $id,
			)
		);
		$this->set_query_nonce( 'photo_competition_send_emails_' . $id );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertContains( 'competition_not_open', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/*
	 * -----------------------------------------------------------------
	 * toggle_uploads.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Click a Close or Reopen Uploads link and return where it redirected.
	 *
	 * @param int         $id       Competition ID.
	 * @param string|null $intent   'close', 'reopen', or null for a link without one.
	 * @param string      $ref_page Page the link came from, or '' for none.
	 * @return string
	 */
	private function click_toggle_uploads( int $id, ?string $intent, string $ref_page = '' ): string {
		$query = array(
			'action'      => 'toggle_uploads',
			'competition' => $id,
		);
		if ( null !== $intent ) {
			$query['uploads'] = $intent;
		}
		if ( '' !== $ref_page ) {
			$query['ref_page'] = $ref_page;
		}

		$this->set_query( $query );
		$this->set_query_nonce( 'photo_competition_toggle_uploads_' . $id );

		return $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);
	}

	/**
	 * Whether a competition's uploads are closed.
	 *
	 * @param int $id Competition ID.
	 * @return bool
	 */
	private function uploads_closed( int $id ): bool {
		return ( new Competition_Workflow() )->uploads_closed( $this->competitions->find( $id ) );
	}

	/**
	 * Close on open uploads closes them and redirects to the dashboard.
	 */
	public function test_close_uploads_when_open_closes_them(): void {
		$id = $this->create_competition( 'Toggle Comp', 'toggle-comp' );

		$location = $this->click_toggle_uploads( $id, 'close' );

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertContains( 'uploads_toggled', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertTrue( $this->uploads_closed( $id ) );
	}

	/**
	 * A Close click on uploads that are already closed (a double click, or a
	 * stale tab) must not reopen them.
	 */
	public function test_close_uploads_when_already_closed_leaves_them_closed(): void {
		$id = $this->create_competition( 'Closed Comp', 'closed-comp' );
		Workflow_Fixtures::close_uploads( $id );

		$this->click_toggle_uploads( $id, 'close' );

		$this->assertSame( array( 'uploads_already_closed' ), $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertTrue( $this->uploads_closed( $id ) );
	}

	/**
	 * A Reopen click on uploads that are already open must not close them.
	 */
	public function test_reopen_uploads_when_already_open_leaves_them_open(): void {
		$id = $this->create_competition( 'Open Comp', 'open-comp' );

		$this->click_toggle_uploads( $id, 'reopen' );

		$this->assertSame( array( 'uploads_already_open' ), $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertFalse( $this->uploads_closed( $id ) );
	}

	/**
	 * Reopen on closed uploads reopens them.
	 */
	public function test_reopen_uploads_when_closed_reopens_them(): void {
		$id = $this->create_competition( 'Reopen Comp', 'reopen-comp' );
		Workflow_Fixtures::close_uploads( $id );

		$this->click_toggle_uploads( $id, 'reopen' );

		$this->assertSame( array( 'uploads_toggled' ), $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertFalse( $this->uploads_closed( $id ) );
	}

	/**
	 * A link without an intent (from a page loaded before links carried one)
	 * changes nothing, whichever state uploads are in.
	 */
	public function test_uploads_request_without_intent_changes_nothing(): void {
		$id = $this->create_competition( 'No Intent', 'no-intent' );

		$this->click_toggle_uploads( $id, null );
		$this->assertFalse( $this->uploads_closed( $id ), 'Open uploads stay open.' );

		Workflow_Fixtures::close_uploads( $id );
		$this->click_toggle_uploads( $id, null );
		$this->assertTrue( $this->uploads_closed( $id ), 'Closed uploads stay closed.' );

		$this->assertSame( array( 'uploads_intent_missing', 'uploads_intent_missing' ), $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * Reopening uploads once votes are cast is refused with the workflow's reason.
	 */
	public function test_toggle_uploads_refuses_to_reopen_after_votes(): void {
		$id = $this->create_competition( 'Voted Comp', 'voted-comp' );
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array( 9 ) );
		Workflow_Fixtures::close_uploads( $id );

		$this->click_toggle_uploads( $id, 'reopen' );

		$this->assertContains( 'votes_exist', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertTrue( $this->uploads_closed( $id ) );
	}

	/**
	 * The ref_page=voting query var routes the toggle redirect to the voting page.
	 */
	public function test_toggle_uploads_ref_page_voting_redirect(): void {
		$id = $this->create_competition( 'Toggle Ref', 'toggle-ref' );

		$location = $this->click_toggle_uploads( $id, 'close', 'voting' );

		$this->assertStringContainsString( 'page=photo-competition-manager-voting', $location );
	}

	/**
	 * A missing competition still redirects but registers no settings error.
	 *
	 * Characterizes the current silent behavior of the not-found path.
	 */
	public function test_toggle_uploads_not_found_is_silent(): void {
		$location = $this->click_toggle_uploads( 999999, 'close' );

		$this->assertStringContainsString( 'page=photo-competition-manager', $location );
		$this->assertSame( array(), $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/*
	 * -----------------------------------------------------------------
	 * update_competition_settings.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Saving competition settings persists and redirects to the settings tab.
	 */
	public function test_update_competition_settings_success(): void {
		$id = $this->create_competition( 'Settings Comp', 'settings-comp' );

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition_settings',
				'competition_id'           => $id,
				'categories'               => array(
					array(
						'label' => 'Colour',
						'slug'  => 'colour',
						'quota' => '2',
					),
				),
				'grades'                   => array(
					array( 'label' => 'A Grade' ),
				),
				'score_matrix'             => '9, 8, 7, 6, 5',
				'voting_auth_mode'         => 'password',
				'voting_ui_type'           => 'buttons',
				'progress_meter_type'      => 'bar',
			)
		);
		$this->set_post_nonce( 'photo_competition_update_settings_' . $id, 'photo_competition_nonce' );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'action=edit', $location );
		$this->assertStringContainsString( 'tab=settings', $location );
		$this->assertContains( 'settings_updated', $this->settings_error_codes( 'photo_competition_manager' ) );

		$settings = $this->settings( $id );
		$this->assertSame( 'colour', $settings['categories'][0]['slug'] );
		$this->assertSame( 2, $settings['categories'][0]['quota'] );
	}

	/**
	 * Settings the competition form doesn't show keep their values on save.
	 */
	public function test_update_competition_settings_keeps_settings_the_form_leaves_out(): void {
		$id = $this->create_competition( 'Settings Comp', 'settings-comp' );
		$this->competitions->update(
			$id,
			array(
				'settings' => array(
					'categories'      => array( array( 'label' => 'Colour', 'slug' => 'colour', 'quota' => 1 ) ),
					'slideshow'       => array( 'preview_duration' => 42 ),
					'email_reminders' => array( 'enabled' => false ),
					'leave_out_unpaid' => true,
				),
			)
		);

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition_settings',
				'competition_id'           => $id,
				'categories'               => array( array( 'label' => 'Colour', 'slug' => 'colour', 'quota' => '2' ) ),
				'score_matrix'             => '9, 8, 7',
			)
		);
		$this->set_post_nonce( 'photo_competition_update_settings_' . $id, 'photo_competition_nonce' );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$settings = $this->stored_settings( $id );
		$this->assertSame( 2, $settings['categories'][0]['quota'] );
		$this->assertSame( 42, $settings['slideshow']['preview_duration'] );
		$this->assertFalse( $settings['email_reminders']['enabled'] );
		$this->assertTrue( $settings['leave_out_unpaid'] );
		$this->assertArrayNotHasKey( 'grades', $settings );
	}

	/**
	 * An old hashed voting password isn't shown in the form, so saving with
	 * the field blank keeps it.
	 */
	public function test_saving_with_a_blank_password_keeps_an_old_hashed_password(): void {
		$id = $this->competition_with_an_old_hashed_password();

		$this->post_scored_by( $id, 'password', array( 'voting_password' => '' ) );

		$this->assertSame( self::OLD_HASH, $this->stored_settings( $id )['voting']['password'] );
	}

	/**
	 * Ticking "Remove password protection" clears an old hashed password.
	 */
	public function test_removing_password_protection_clears_an_old_hashed_password(): void {
		$id = $this->competition_with_an_old_hashed_password();

		$this->post_scored_by(
			$id,
			'password',
			array(
				'voting_password'       => '',
				'voting_password_clear' => '1',
			)
		);

		$this->assertSame( '', $this->stored_settings( $id )['voting']['password'] );
	}

	/**
	 * A competition whose voting password was stored as a phpass hash by an old version.
	 *
	 * @return int
	 */
	private function competition_with_an_old_hashed_password(): int {
		$id = $this->create_competition( 'Settings Comp', 'settings-comp' );
		$this->competitions->update(
			$id,
			array(
				'settings' => array(
					'categories' => array( array( 'label' => 'Colour', 'slug' => 'colour', 'quota' => 1 ) ),
					'voting'     => array( 'password' => self::OLD_HASH ),
				),
			)
		);

		return $id;
	}

	/**
	 * A competition can't be saved with no categories, and keeps the ones it has.
	 */
	public function test_update_competition_settings_refuses_no_categories(): void {
		$id = $this->create_competition( 'Settings Comp', 'settings-comp' );
		$this->competitions->update(
			$id,
			array( 'settings' => array( 'categories' => array( array( 'label' => 'Colour', 'slug' => 'colour', 'quota' => 2 ) ) ) )
		);
		$before = $this->settings( $id )['categories'];
		$this->assertCount( 1, $before );

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition_settings',
				'competition_id'           => $id,
				'categories'               => array(),
				'score_matrix'             => '9, 8, 7',
			)
		);
		$this->set_post_nonce( 'photo_competition_update_settings_' . $id, 'photo_competition_nonce' );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'tab=settings', $location );
		$this->assertContains( 'missing_categories', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertNotContains( 'settings_updated', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( $before, $this->settings( $id )['categories'] );
	}

	/**
	 * The settings screen keeps the competition's own size limit, even when
	 * PHP's is lower. Only the upload page shows the lower one.
	 */
	public function test_a_size_limit_above_the_servers_is_saved_and_shown_as_entered(): void {
		$server_limit = static function () {
			return 2 * MB_IN_BYTES;
		};
		add_filter( 'photo_competition_manager_server_upload_limit', $server_limit );
		$id = $this->create_competition( 'Big Files', 'big-files' );

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition_settings',
				'competition_id'           => $id,
				'categories'               => array(
					array(
						'label' => 'Colour',
						'slug'  => 'colour',
						'quota' => '1',
					),
				),
				'score_matrix'             => '9, 8, 7',
				'max_file_size_mb'         => '10',
			)
		);
		$this->set_post_nonce( 'photo_competition_update_settings_' . $id, 'photo_competition_nonce' );
		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertSame( 10, $this->settings( $id )['upload']['max_file_size_mb'] );

		$html = $this->render_settings_tab( $id );
		$this->assertMatchesRegularExpression( '/name="max_file_size_mb"[^>]* value="10"/', $html );
	}

	/**
	 * Saving the Settings tab during competition night used to reopen
	 * uploads and reset the voting stages (#121).
	 */
	public function test_update_competition_settings_leaves_the_workflow_alone(): void {
		$id = $this->create_competition( 'Night', 'night', '2020-01-01 00:00:00' );
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_CRITIQUE );

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition_settings',
				'competition_id'           => $id,
				'categories'               => array(
					array(
						'label' => 'Colour',
						'slug'  => 'colour',
						'quota' => '1',
					),
				),
				'score_matrix'             => '9, 8, 7',
				'voting_password'          => 'changed',
			)
		);
		$this->set_post_nonce( 'photo_competition_update_settings_' . $id, 'photo_competition_nonce' );

		$this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$workflow    = new Competition_Workflow();
		$competition = $this->competitions->find( $id );
		$this->assertContains( 'settings_updated', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertTrue( $workflow->uploads_closed( $competition ) );
		$this->assertSame( Competition_Workflow::STAGE_CRITIQUE, $workflow->stage( $competition, 'colour' ) );
		$this->assertSame( 'changed', $this->settings( $id )['voting']['password'] );
	}

	/**
	 * Saving a competition's settings writes no grade list, even if the
	 * competition had one stored and the form posted one.
	 */
	public function test_update_competition_settings_writes_no_grades(): void {
		$id = $this->create_competition( 'No Grades', 'no-grades' );
		$this->competitions->update(
			$id,
			array(
				'settings' => array(
					'grades' => array(
						array(
							'label' => 'Old',
							'slug'  => 'old',
						),
					),
				),
			)
		);

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition_settings',
				'competition_id'           => $id,
				'categories'               => array(
					array(
						'label' => 'Colour',
						'slug'  => 'colour',
						'quota' => '1',
					),
				),
				'grades'                   => array(
					array( 'label' => 'Posted' ),
				),
				'score_matrix'             => '9, 8, 7, 6, 5',
			)
		);
		$this->set_post_nonce( 'photo_competition_update_settings_' . $id, 'photo_competition_nonce' );

		$this->capture_redirect( array( $this->controller, 'handle_actions' ) );

		$this->assertContains( 'settings_updated', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertArrayNotHasKey( 'grades', $this->stored_settings( $id ) );
	}

	/**
	 * Invalid settings (no categories) surface a validation error and redirect back.
	 */
	public function test_update_competition_settings_validation_error(): void {
		$id = $this->create_competition( 'Bad Settings', 'bad-settings' );

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition_settings',
				'competition_id'           => $id,
				'grades'                   => array(),
			)
		);
		$this->set_post_nonce( 'photo_competition_update_settings_' . $id, 'photo_competition_nonce' );

		$location = $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);

		$this->assertStringContainsString( 'action=edit', $location );
		$this->assertStringContainsString( 'tab=settings', $location );
		$this->assertContains( 'missing_categories', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * A missing/invalid nonce aborts settings save via wp_die().
	 */
	public function test_update_competition_settings_bad_nonce_dies(): void {
		$id = $this->create_competition( 'Guarded Settings', 'guarded-settings' );

		$this->set_post(
			array(
				'photo_competition_action' => 'update_competition_settings',
				'competition_id'           => $id,
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/*
	 * -----------------------------------------------------------------
	 * Who scores, and the judges panel.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Post the settings form with just the scored-by choice.
	 *
	 * @param int    $id        Competition ID.
	 * @param string $auth_mode Choice for voting_auth_mode.
	 * @return string Redirect location.
	 */
	private function post_scored_by( int $id, string $auth_mode, array $extra = array() ): string {
		$this->set_post(
			array_merge(
				array(
					'photo_competition_action' => 'update_competition_settings',
					'competition_id'           => $id,
					'categories'               => array(
						array(
							'label' => 'Colour',
							'slug'  => 'colour',
							'quota' => '2',
						),
					),
					'voting_auth_mode'         => $auth_mode,
				),
				$extra
			)
		);
		$this->set_post_nonce( 'photo_competition_update_settings_' . $id, 'photo_competition_nonce' );

		return $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);
	}

	/**
	 * Who scores can be set to judges.
	 */
	public function test_scored_by_can_be_set_to_judges(): void {
		$id = $this->create_competition( 'Judged', 'judged' );

		$this->post_scored_by( $id, 'judges' );

		$this->assertSame( 'judges', $this->settings( $id )['voting']['auth_mode'] );
	}

	/**
	 * Once votes exist, who scores can't move between members and judges, but
	 * it can still move between the two member options.
	 */
	public function test_scored_by_cannot_change_once_votes_exist(): void {
		$id = $this->create_competition( 'Voted', 'voted' );
		Vote_Fixtures::cast_by_link( $id, 'colour', 4321, array( 1234 => 5 ) );

		$this->post_scored_by( $id, 'judges' );

		$this->assertContains( 'scored_by_locked', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertNotContains( 'settings_updated', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( 'password', $this->settings( $id )['voting']['auth_mode'] );

		$GLOBALS['wp_settings_errors'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test isolation.
		$this->post_scored_by( $id, 'token' );

		$this->assertContains( 'settings_updated', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( 'token', $this->settings( $id )['voting']['auth_mode'] );
	}

	public function test_a_new_competition_gives_awards_when_its_type_does_until_its_own_settings_say_otherwise(): void {
		$this->use_types(
			array(
				'Individual' => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 1,
						),
					),
					'voting'     => array( 'give_awards' => true ),
				),
			)
		);
		$this->post_create();
		$id = (int) $this->competitions->find_by_slug( 'typed-show' )->id;
		$this->assertTrue( \PhotoCompetitionManager\Service\Awards::enabled( $this->competitions->find( $id ) ) );

		$this->post_scored_by( $id, 'password' );
		$this->assertFalse( \PhotoCompetitionManager\Service\Awards::enabled( $this->competitions->find( $id ) ), 'Unticked.' );

		$this->post_scored_by( $id, 'password', array( 'give_awards' => '1' ) );
		$this->assertTrue( \PhotoCompetitionManager\Service\Awards::enabled( $this->competitions->find( $id ) ), 'Ticked.' );
	}

	/**
	 * A new competition copies its type's list, and can then change its own.
	 * Changing the type's afterwards leaves the competition's alone.
	 */
	public function test_a_new_competition_copies_its_types_awards_and_keeps_its_own_from_then_on(): void {
		$type = array(
			'categories' => array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 1,
				),
			),
			'voting'     => array(
				'give_awards' => true,
				'awards'      => array( array( 'id' => 'otter', 'name' => 'Otter' ) ),
			),
		);
		$this->use_types( array( 'Children' => $type ) );
		$this->post_create();
		$id = (int) $this->competitions->find_by_slug( 'typed-show' )->id;
		$this->assertSame( array( 'otter' => 'Otter' ), $this->award_names( $id ) );

		$type['voting']['awards'][0]['name'] = 'Badger';
		( new Competition_Types_Repository() )->update( (int) $this->competitions->find( $id )->type_id, 'Children', $type, array(), array() );
		$this->assertSame( array( 'otter' => 'Otter' ), $this->award_names( $id ) );

		$this->post_awards( $id, array( 'new-1' => 'Kingfisher', 'otter' => 'Otter' ) );
		$this->assertSame( array( 'Kingfisher', 'Otter' ), array_values( $this->award_names( $id ) ) );
	}

	/**
	 * @dataProvider awards_changed_after_one_is_given
	 *
	 * @param array<string, string> $posted  Posted list.
	 * @param bool                  $allowed Whether it's saved.
	 */
	public function test_once_an_award_is_given_awards_can_be_renamed_and_reordered_but_not_added_or_removed( array $posted, bool $allowed ): void {
		$id    = $this->create_competition( 'Awarded', 'awarded' );
		$entry = Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Ann', 'beginner', array( 9 ) );
		$this->post_awards( $id, array( 'gold' => 'Gold', 'silver' => 'Silver' ) );
		$this->assertTrue( ( new Awards() )->give( $id, 'colour', 'beginner', 'gold', $entry ) );
		$GLOBALS['wp_settings_errors'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test isolation.

		$this->post_awards( $id, $posted );

		$this->assertSame( $allowed ? array_filter( $posted ) : array( 'gold' => 'Gold', 'silver' => 'Silver' ), $this->award_names( $id ) );
		$this->assertContains( $allowed ? 'settings_updated' : 'awards_given', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * @return array<string, array{0: array<string, string>, 1: bool}>
	 */
	public function awards_changed_after_one_is_given(): array {
		return array(
			'renamed'   => array( array( 'gold' => 'Kingfisher', 'silver' => 'Otter' ), true ),
			'reordered' => array( array( 'silver' => 'Silver', 'gold' => 'Gold' ), true ),
			'added'     => array( array( 'gold' => 'Gold', 'silver' => 'Silver', 'new-1' => 'Otter' ), false ),
			'removed'   => array( array( 'gold' => 'Gold' ), false ),
			'blanked'   => array( array( 'gold' => 'Gold', 'silver' => '' ), false ),
		);
	}

	/**
	 * Turning Give awards off mustn't be a way past it: the awards given are
	 * still there when it's turned back on.
	 */
	public function test_awards_cant_be_removed_by_turning_give_awards_off_first(): void {
		$id    = $this->create_competition( 'Awarded', 'awarded' );
		$entry = Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Ann', 'beginner', array( 9 ) );
		$this->post_awards( $id, array( 'gold' => 'Gold' ) );
		( new Awards() )->give( $id, 'colour', 'beginner', 'gold', $entry );

		$this->post_awards( $id, array( 'new-1' => 'Otter' ), array( 'give_awards' => '' ) );

		$this->assertSame( array( 'gold' => 'Gold' ), $this->award_names( $id ) );
	}

	public function test_awards_can_be_added_again_once_the_ones_given_are_cleared(): void {
		$id    = $this->create_competition( 'Awarded', 'awarded' );
		$entry = Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Ann', 'beginner', array( 9 ) );
		$gone  = Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Bob', 'beginner', array( 8 ) );
		$this->post_awards( $id, array( 'gold' => 'Gold', 'silver' => 'Silver' ) );
		( new Awards() )->give( $id, 'colour', 'beginner', 'gold', $entry );
		( new Awards() )->give( $id, 'colour', 'beginner', 'silver', $gone );

		( new Awards() )->remove( $id, 'colour', 'beginner', 'gold', $entry );
		// The Awards page no longer shows it, so its award can't be taken away there.
		( new Images_Repository() )->update_entry_status( $gone, 'disqualified' );

		$this->post_awards( $id, array( 'gold' => 'Gold', 'silver' => 'Silver', 'new-1' => 'Otter' ) );
		$this->assertSame( array( 'Gold', 'Silver', 'Otter' ), array_values( $this->award_names( $id ) ) );
	}

	public function test_once_results_are_published_an_awards_name_can_be_corrected_but_none_added(): void {
		$id    = $this->create_competition( 'Awarded', 'awarded' );
		$entry = Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Ann', 'beginner', array( 9 ) );
		$this->post_awards( $id, array( 'gold' => 'Kingfsher' ) );
		( new Awards() )->give( $id, 'colour', 'beginner', 'gold', $entry );
		Workflow_Fixtures::publish_results( $id );
		// Even with its one award's image gone, the awards stay locked.
		( new Images_Repository() )->update_entry_status( $entry, 'disqualified' );

		$this->post_awards( $id, array( 'gold' => 'Kingfisher', 'new-1' => 'Otter' ) );
		$this->assertSame( array( 'gold' => 'Kingfsher' ), $this->award_names( $id ) );

		$this->post_awards( $id, array( 'gold' => 'Kingfisher' ) );
		$this->assertSame( array( 'gold' => 'Kingfisher' ), $this->award_names( $id ) );
	}

	public function test_the_settings_form_lists_the_competitions_awards_to_edit_until_one_is_given(): void {
		$id    = $this->create_competition( 'Awarded', 'awarded' );
		$entry = Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Ann', 'beginner', array( 9 ) );
		$this->post_awards( $id, array( 'gold' => 'Otter "& Co"', 'silver' => 'Silver' ) );
		$add_or_remove = '//button[@data-add-award or @data-remove-award]';

		$html = $this->render_settings_tab( $id );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="awards[gold]"][@value=\'Otter "& Co"\']' ) );
		$this->assertGreaterThan( 0, $this->count_matching( $html, $add_or_remove ) );

		( new Awards() )->give( $id, 'colour', 'beginner', 'gold', $entry );

		$html = $this->render_settings_tab( $id );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="awards[silver]"][@value="Silver"]' ), 'It can still be renamed.' );
		$this->assertSame( 0, $this->count_matching( $html, $add_or_remove ) );
	}

	/**
	 * Otherwise saving the form for any other reason would pick a page nobody chose.
	 */
	public function test_the_settings_form_leaves_a_page_address_blank_when_the_competition_has_none(): void {
		$dead = home_url( '/no-such-page/' );
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => $dead ) ) ) );
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '[competition_upload] [competition_voting]',
			)
		);
		$id = $this->competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'No Address',
				'slug'     => 'no-address',
				'settings' => array( 'urls' => array( 'voting_page' => $dead ) ),
			)
		);

		$html = $this->render_settings_tab( $id );

		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="upload_page_url"][@value=""]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="voting_page_url"][@value="' . $dead . '"]' ), 'A saved address is still shown, to correct it.' );
	}

	/**
	 * A competition's Settings tab.
	 *
	 * @param int $id Competition ID.
	 * @return string
	 */
	private function render_settings_tab( int $id ): string {
		$this->reset_request();
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $id,
				'tab'         => 'settings',
			)
		);

		ob_start();
		$this->controller->render();

		return (string) ob_get_clean();
	}

	/**
	 * Save a competition's settings with a list of awards.
	 *
	 * @param int                   $id     Competition ID.
	 * @param array<string, string> $awards Posted names.
	 * @param array<string, string> $extra  Other fields.
	 */
	private function post_awards( int $id, array $awards, array $extra = array() ): void {
		$this->post_scored_by(
			$id,
			'password',
			$extra + array(
				'give_awards'    => '1',
				'awards_section' => '1',
				'awards'         => $awards,
			)
		);
	}

	/**
	 * The awards a competition gives.
	 *
	 * @param int $id Competition ID.
	 * @return array<string, string> Award ID => name.
	 */
	private function award_names( int $id ): array {
		return Awards::names( $this->competitions->find( $id, true ) );
	}

	public function test_several_categories_can_take_votes_once_turned_on_before_voting(): void {
		$id = $this->create_competition( 'Several', 'several' );

		$this->post_scored_by( $id, 'password', array( 'voting_several_categories' => '1' ) );

		$this->assertContains( 'settings_updated', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertTrue( \PhotoCompetitionManager\Service\Ballots::takes_several_categories( $this->competitions->find( $id, true ) ) );
	}

	public function test_several_categories_cant_be_turned_on_once_a_category_has_started_voting(): void {
		$id = $this->create_competition( 'Started', 'started' );
		$this->post_scored_by( $id, 'password' );
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_VOTING );
		$GLOBALS['wp_settings_errors'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test isolation.

		$this->post_scored_by( $id, 'password', array( 'voting_several_categories' => '1' ) );

		$this->assertContains( 'several_categories_locked', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertFalse( \PhotoCompetitionManager\Service\Ballots::takes_several_categories( $this->competitions->find( $id, true ) ) );
	}

	public function test_judging_live_can_be_turned_on_before_voting_only_for_judges(): void {
		$id = $this->create_competition( 'Live', 'live' );

		$this->post_scored_by( $id, 'password', array( 'live_judging' => '1' ) );
		$this->assertFalse( $this->settings( $id )['voting']['live_judging'], 'members score' );

		$this->post_scored_by( $id, 'judges', array( 'live_judging' => '1' ) );
		$this->assertTrue( $this->settings( $id )['voting']['live_judging'] );
	}

	public function test_judging_live_cant_be_combined_with_several_categories_at_once(): void {
		$id = $this->create_competition( 'Live', 'live' );

		$this->post_scored_by(
			$id,
			'judges',
			array(
				'live_judging'              => '1',
				'voting_several_categories' => '1',
			)
		);

		$this->assertContains( 'live_judging_one_category', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertFalse( $this->settings( $id )['voting']['live_judging'] ?? false );
	}

	public function test_judging_live_cant_be_turned_on_or_off_once_voting_has_started(): void {
		$id = $this->create_judged_competition();
		Workflow_Fixtures::close_uploads( $id );
		$this->competitions->save_workflow( $id, array( 'stages' => array( 'colour' => Competition_Workflow::STAGE_VOTING ) ) );

		$this->post_scored_by( $id, 'judges', array( 'live_judging' => '1' ) );

		$this->assertContains( 'live_judging_locked', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertFalse( $this->settings( $id )['voting']['live_judging'] ?? false );
	}

	public function test_judges_can_be_asked_to_write_critiques_before_voting_only_when_they_score(): void {
		$id = $this->create_competition( 'Critiques', 'critiques' );

		$this->post_scored_by( $id, 'password', array( 'written_critiques' => '1' ) );
		$this->assertFalse( $this->settings( $id )['voting']['written_critiques'], 'members score' );

		$this->post_scored_by( $id, 'judges', array( 'written_critiques' => '1' ) );
		$this->assertTrue( $this->settings( $id )['voting']['written_critiques'] );
	}

	public function test_written_critiques_cant_be_combined_with_judging_live(): void {
		$id = $this->create_judged_competition();

		$this->post_scored_by(
			$id,
			'judges',
			array(
				'live_judging'      => '1',
				'written_critiques' => '1',
			)
		);

		$this->assertContains( 'live_judging_no_critiques', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertFalse( $this->settings( $id )['voting']['written_critiques'] );
	}

	/**
	 * @dataProvider times_critiques_are_locked
	 *
	 * @param string $stage The category's stage.
	 * @param bool   $voted Whether there are votes.
	 */
	public function test_written_critiques_cant_be_turned_off_once_voting_has_started_or_while_votes_are_kept( string $stage, bool $voted ): void {
		$id = $this->create_judged_competition();
		$this->post_scored_by( $id, 'judges', array( 'written_critiques' => '1' ) );
		$this->competitions->save_workflow( $id, array( 'stages' => array( 'colour' => $stage ) ) );
		if ( $voted ) {
			Vote_Fixtures::cast_by_judge( $id, 'colour', 5, array( 1234 => 5 ) );
		}

		$this->post_scored_by( $id, 'judges', array( 'written_critiques' => '' ) );

		$this->assertContains( 'written_critiques_locked', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertTrue( $this->settings( $id )['voting']['written_critiques'] );
	}

	/**
	 * @return array<string, array{string, bool}>
	 */
	public function times_critiques_are_locked(): array {
		return array(
			'voting has started'                => array( Competition_Workflow::STAGE_VOTING, false ),
			'a reset category\'s votes are kept' => array( Competition_Workflow::STAGE_NOT_STARTED, true ),
		);
	}

	/**
	 * The slideshow waits for every judge, so one added now would hold it up for good.
	 */
	public function test_judges_cant_be_added_or_taken_off_while_a_category_is_being_judged_live(): void {
		$id     = $this->create_judged_competition();
		$judges = new Judges_Repository();
		$links  = new Competition_Judges_Repository();
		$ann    = $judges->create( 'Ann', 'ann@example.com' );
		$bob    = $judges->create( 'Bob', 'bob@example.com' );
		$links->assign( $id, $ann );
		$this->post_scored_by( $id, 'judges', array( 'live_judging' => '1' ) );
		$this->competitions->save_workflow( $id, array( 'stages' => array( 'colour' => Competition_Workflow::STAGE_VOTING ) ) );

		$this->post_judges_action( $id, 'update_competition_judges', array( 'judge_ids' => array( (string) $bob ) ) );

		$this->assertContains( 'judging_live', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( array( 'Ann' ), wp_list_pluck( $links->judges_for( $id ), 'name' ) );

		$this->competitions->save_workflow( $id, array( 'stages' => array( 'colour' => Competition_Workflow::STAGE_CRITIQUE ) ) );
		$this->post_judges_action( $id, 'update_competition_judges', array( 'judge_ids' => array( (string) $ann, (string) $bob ) ) );
		$this->assertSame( array( 'Ann', 'Bob' ), wp_list_pluck( $links->judges_for( $id ), 'name' ), 'between categories' );
	}

	/**
	 * A judged competition with votes can't go back to members either.
	 */
	public function test_scored_by_cannot_leave_judges_once_votes_exist(): void {
		$id = $this->create_competition( 'Judged Voted', 'judged-voted' );
		$this->post_scored_by( $id, 'judges' );
		Vote_Fixtures::cast_by_link( $id, 'colour', 4321, array( 1234 => 5 ) );
		$GLOBALS['wp_settings_errors'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test isolation.

		$this->post_scored_by( $id, 'password' );

		$this->assertContains( 'scored_by_locked', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( 'judges', $this->settings( $id )['voting']['auth_mode'] );
	}

	/**
	 * Create a judged competition with a voting page.
	 *
	 * @return int Competition ID.
	 */
	private function create_judged_competition(): int {
		$id = $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'    => 'Judged Show',
				'slug'     => 'judged-show',
				'settings' => array(
					'voting' => array( 'auth_mode' => 'judges' ),
					'urls'   => array( 'voting_page' => 'https://example.com/vote/' ),
				),
			)
		);
		$this->assertIsInt( $id );
		return $id;
	}

	/**
	 * Post one of the judges panel's actions.
	 *
	 * @param int                  $id      Competition ID.
	 * @param string               $action  Action.
	 * @param array<string, mixed> $extra   Extra request variables.
	 * @return string Redirect location.
	 */
	private function post_judges_action( int $id, string $action, array $extra = array() ): string {
		$this->set_post( array_merge( array( 'photo_competition_action' => $action, 'competition_id' => $id ), $extra ) );
		$this->set_post_nonce( 'photo_competition_judges_' . $id, 'photo_competition_nonce' );

		return $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);
	}

	/**
	 * Ticking judges assigns them and unticking unassigns them.
	 */
	public function test_assign_and_unassign_judges(): void {
		$id     = $this->create_judged_competition();
		$judges = new Judges_Repository();
		$ann    = $judges->create( 'Ann', 'ann@example.com' );
		$bob    = $judges->create( 'Bob', 'bob@example.com' );
		$links  = new Competition_Judges_Repository();

		$location = $this->post_judges_action( $id, 'update_competition_judges', array( 'judge_ids' => array( (string) $ann, (string) $bob ) ) );

		$this->assertStringContainsString( 'tab=settings', $location );
		$this->assertSame( array( 'Ann', 'Bob' ), wp_list_pluck( $links->judges_for( $id ), 'name' ) );

		$this->post_judges_action( $id, 'update_competition_judges', array( 'judge_ids' => array( (string) $bob ) ) );

		$this->assertSame( array( 'Bob' ), wp_list_pluck( $links->judges_for( $id ), 'name' ) );
	}

	/**
	 * The room knows live judges by number, so it mustn't see Judge 2 without a Judge 1.
	 */
	public function test_swapping_the_only_judge_for_another_still_numbers_from_one(): void {
		$id     = $this->create_judged_competition();
		$judges = new Judges_Repository();
		$ann    = $judges->create( 'Ann', 'ann@example.com' );
		$bob    = $judges->create( 'Bob', 'bob@example.com' );
		$this->post_judges_action( $id, 'update_competition_judges', array( 'judge_ids' => array( (string) $bob ) ) );

		$this->post_judges_action( $id, 'update_competition_judges', array( 'judge_ids' => array( (string) $ann ) ) );

		$this->assertEquals( array( 'Ann' => 1 ), wp_list_pluck( ( new Competition_Judges_Repository() )->judges_for( $id ), 'judge_number', 'name' ) );
	}

	/**
	 * Judges can't be assigned to a competition members score.
	 */
	public function test_judges_cant_be_assigned_to_a_member_voted_competition(): void {
		$id    = $this->create_competition( 'Members', 'members' );
		$judge = ( new Judges_Repository() )->create( 'Ann', 'ann@example.com' );

		$this->post_judges_action( $id, 'update_competition_judges', array( 'judge_ids' => array( (string) $judge ) ) );

		$this->assertContains( 'judges_not_scoring', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( array(), ( new Competition_Judges_Repository() )->judges_for( $id ) );
	}

	/**
	 * Send link emails one judge their link and notes when it was sent.
	 */
	public function test_send_judge_link_emails_judge(): void {
		$id    = $this->create_judged_competition();
		$ann   = ( new Judges_Repository() )->create( 'Ann', 'ann@example.com' );
		$bob   = ( new Judges_Repository() )->create( 'Bob', 'bob@example.com' );
		$links = new Competition_Judges_Repository();
		$token = $links->assign( $id, $ann );
		$links->assign( $id, $bob );
		reset_phpmailer_instance();

		$this->post_judges_action( $id, 'send_judge_link', array( 'judge_id' => (string) $ann ) );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertCount( 1, $mailer->mock_sent );
		$this->assertSame( 'ann@example.com', $mailer->mock_sent[0]['to'][0][0] );
		$this->assertStringContainsString( 'https://example.com/vote/?judge=' . rawurlencode( $token ), $mailer->mock_sent[0]['body'] );
		$this->assertStringContainsString( 'Your judging link for Judged Show', $mailer->mock_sent[0]['subject'] );
		$this->assertContains( 'judge_links_sent', $this->settings_error_codes( 'photo_competition_manager' ) );

		$sent = wp_list_pluck( $links->judges_for( $id ), 'sent_at', 'name' );
		$this->assertNotEmpty( $sent['Ann'] );
		$this->assertEmpty( $sent['Bob'] );
	}

	/**
	 * Send link to all judges emails each assigned judge.
	 */
	public function test_send_all_judge_links_emails_every_assigned_judge(): void {
		$id    = $this->create_judged_competition();
		$links = new Competition_Judges_Repository();
		$links->assign( $id, ( new Judges_Repository() )->create( 'Ann', 'ann@example.com' ) );
		$links->assign( $id, ( new Judges_Repository() )->create( 'Bob', 'bob@example.com' ) );
		( new Judges_Repository() )->create( 'Cat', 'cat@example.com' );
		reset_phpmailer_instance();

		$location = $this->post_judges_action( $id, 'send_all_judge_links' );

		$this->assertStringContainsString( 'tab=settings', $location );
		$this->assertStringEndsWith( '#photo-comp-judges', $location );
		$this->assertCount( 2, tests_retrieve_phpmailer_instance()->mock_sent );
		$this->assertNotContains( '', array_map( 'strval', wp_list_pluck( $links->judges_for( $id ), 'sent_at' ) ) );
	}

	/**
	 * Run a link action from the competitions list.
	 *
	 * @param int    $id     Competition ID.
	 * @param string $action Action.
	 * @param string $nonce  Nonce action prefix.
	 * @return string Redirect location.
	 */
	private function get_list_action( int $id, string $action, string $nonce ): string {
		$this->set_query(
			array(
				'action'      => $action,
				'competition' => $id,
			)
		);
		$this->set_query_nonce( $nonce . $id );

		return $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);
	}

	/**
	 * Email Judges on the competitions list emails each assigned judge and
	 * lands on the competition's Judges section, where Last sent shows it.
	 */
	public function test_email_judges_from_the_list_emails_every_assigned_judge(): void {
		$id    = $this->create_judged_competition();
		$links = new Competition_Judges_Repository();
		$links->assign( $id, ( new Judges_Repository() )->create( 'Ann', 'ann@example.com' ) );
		$links->assign( $id, ( new Judges_Repository() )->create( 'Bob', 'bob@example.com' ) );
		( new Judges_Repository() )->create( 'Cat', 'cat@example.com' );
		reset_phpmailer_instance();

		$location = $this->get_list_action( $id, 'email_judges', 'photo_competition_email_judges_' );

		$this->assertStringContainsString( 'competition=' . $id, $location );
		$this->assertStringContainsString( 'tab=settings', $location );
		$this->assertStringEndsWith( '#photo-comp-judges', $location );
		$this->assertSame( array( 'ann@example.com', 'bob@example.com' ), array_map( fn( $m ) => $m['to'][0][0], tests_retrieve_phpmailer_instance()->mock_sent ) );
		$this->assertContains( 'judge_links_sent', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * Email Judges on a competition members score sends nothing.
	 */
	public function test_email_judges_on_a_member_voted_competition_sends_nothing(): void {
		$id = $this->create_competition( 'Members', 'members' );
		reset_phpmailer_instance();

		$this->get_list_action( $id, 'email_judges', 'photo_competition_email_judges_' );

		$this->assertSame( array( 'judges_not_scoring' ), $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertCount( 0, tests_retrieve_phpmailer_instance()->mock_sent );
	}

	public function test_send_judge_link_with_an_unpublished_voting_page_says_so_and_sends_nothing(): void {
		$id    = $this->competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Binned Page',
				'slug'     => 'binned-page',
				'settings' => array(
					'voting' => array( 'auth_mode' => 'judges' ),
					'urls'   => array( 'voting_page' => home_url( '/no-such-page/' ) ),
				),
			)
		);
		$judge = ( new Judges_Repository() )->create( 'Ann', 'ann@example.com' );
		( new Competition_Judges_Repository() )->assign( $id, $judge );
		reset_phpmailer_instance();

		$this->post_judges_action( $id, 'send_judge_link', array( 'judge_id' => (string) $judge ) );

		$notices = wp_list_pluck( get_settings_errors( 'photo_competition_manager' ), 'message', 'code' );
		$this->assertStringContainsString( 'The voting page saved in this competition\'s settings isn\'t published', $notices['judge_link_no_voting_page'] );
		$this->assertSame( array(), tests_retrieve_phpmailer_instance()->mock_sent );
	}

	/**
	 * Without a voting page there is no link, so nothing is sent.
	 */
	public function test_send_judge_link_without_a_voting_page_sends_nothing(): void {
		$id = $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'    => 'No Page',
				'slug'     => 'no-page',
				'settings' => array( 'voting' => array( 'auth_mode' => 'judges' ) ),
			)
		);
		$judge = ( new Judges_Repository() )->create( 'Ann', 'ann@example.com' );
		( new Competition_Judges_Repository() )->assign( $id, $judge );
		reset_phpmailer_instance();

		$this->post_judges_action( $id, 'send_judge_link', array( 'judge_id' => (string) $judge ) );

		$this->assertContains( 'judge_link_no_voting_page', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( array(), tests_retrieve_phpmailer_instance()->mock_sent );
	}

	/**
	 * A bad nonce aborts the judges actions.
	 */
	public function test_judges_actions_bad_nonce_dies(): void {
		$id = $this->create_judged_competition();
		$this->set_post(
			array(
				'photo_competition_action' => 'send_all_judge_links',
				'competition_id'           => $id,
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	/*
	 * -----------------------------------------------------------------
	 * Entrants panel.
	 * -----------------------------------------------------------------
	 */

	/**
	 * Create a competition open for uploads, with an upload page.
	 *
	 * @param string $entry_mode 'all' or 'selected'.
	 * @return int Competition ID.
	 */
	private function create_entry_competition( string $entry_mode = 'selected' ): int {
		$id = $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Entry Show',
				'slug'       => 'entry-show',
				'entry_mode' => $entry_mode,
				'settings'   => array( 'urls' => array( 'upload_page' => 'https://example.com/upload/' ) ),
			)
		);
		$this->assertIsInt( $id );
		return $id;
	}

	/**
	 * Create a member.
	 *
	 * @param string $name Name; the email is made from it.
	 * @return int Member ID.
	 */
	private function create_member( string $name ): int {
		$id = ( new Members_Repository() )->create(
			array(
				'name'  => $name,
				'email' => sanitize_title( $name ) . '@example.com',
				'grade' => 'beginner',
			)
		);
		$this->assertIsInt( $id );
		return $id;
	}

	/**
	 * Post one of the entrants panel's actions.
	 *
	 * @param int                  $id     Competition ID.
	 * @param string               $action Action.
	 * @param array<string, mixed> $extra  Extra request variables.
	 * @return string Redirect location.
	 */
	private function post_entrants_action( int $id, string $action, array $extra = array() ): string {
		$this->set_post( array_merge( array( 'photo_competition_action' => $action, 'competition_id' => $id ), $extra ) );
		$this->set_post_nonce( 'photo_competition_entrants_' . $id, 'photo_competition_nonce' );

		return $this->capture_redirect(
			function () {
				$this->controller->handle_actions();
			}
		);
	}

	public function test_set_entry_mode_to_selected(): void {
		$id = $this->create_entry_competition( 'all' );

		$location = $this->post_entrants_action( $id, 'set_entry_mode', array( 'entry_mode' => 'selected' ) );

		$this->assertStringContainsString( 'tab=entrants', $location );
		$this->assertSame( 'selected', $this->competitions->find( $id )->entry_mode );
		$this->assertContains( 'entry_mode_updated', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	public function test_add_entrants_from_the_picker(): void {
		$id  = $this->create_entry_competition();
		$ann = $this->create_member( 'Ann' );
		$bob = $this->create_member( 'Bob' );
		$this->create_member( 'Cat' );
		reset_phpmailer_instance();

		$this->post_entrants_action( $id, 'add_entrants', array( 'member_ids' => array( (string) $ann, (string) $bob ) ) );

		$this->assertSame( array( $ann, $bob ), ( new Entrants_Repository() )->member_ids( $id ) );
		$this->assertCount( 2, tests_retrieve_phpmailer_instance()->mock_sent );
		$this->assertContains( 'entrants_added', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	public function test_add_entrants_while_open_to_all_shows_the_error_once(): void {
		$id  = $this->create_entry_competition( 'all' );
		$ann = $this->create_member( 'Ann' );
		$bob = $this->create_member( 'Bob' );

		$this->post_entrants_action( $id, 'add_entrants', array( 'member_ids' => array( (string) $ann, (string) $bob ) ) );

		$this->assertSame( array( 'not_selected_mode' ), $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( array(), ( new Entrants_Repository() )->member_ids( $id ) );
	}

	public function test_remove_entrant_with_entries_shows_the_error(): void {
		$id  = $this->create_entry_competition();
		$ann = $this->create_member( 'Ann' );
		( new Entrants_Repository() )->add( $id, $ann );
		Entry_Fixtures::insert_entry( $id, 'colour', $ann, array() );

		$this->post_entrants_action( $id, 'remove_entrant', array( 'member_id' => (string) $ann ) );

		$this->assertContains( 'entrant_has_entries', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( array( $ann ), ( new Entrants_Repository() )->member_ids( $id ) );
	}

	public function test_remove_entrant(): void {
		$id  = $this->create_entry_competition();
		$ann = $this->create_member( 'Ann' );
		( new Entrants_Repository() )->add( $id, $ann );

		$this->post_entrants_action( $id, 'remove_entrant', array( 'member_id' => (string) $ann ) );

		$this->assertContains( 'entrant_removed', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( array(), ( new Entrants_Repository() )->member_ids( $id ) );
	}

	public function test_set_the_entry_fee_from_the_entrants_tab(): void {
		$id = $this->create_entry_competition();

		$this->post_entrants_action(
			$id,
			'set_entry_fee',
			array(
				'entry_fee'            => '€20',
				'payment_instructions' => 'Pay by PayPal.',
			)
		);

		$competition = $this->competitions->find( $id );
		$this->assertSame( '€20', $competition->entry_fee );
		$this->assertSame( 'Pay by PayPal.', $competition->payment_instructions );
		$this->assertContains( 'entry_fee_updated', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	public function test_turn_on_registration_with_a_close_day_from_the_entrants_tab(): void {
		$id = $this->create_entry_competition();

		$this->post_entrants_action(
			$id,
			'set_registration',
			array(
				'registration_open'   => '1',
				'registration_closes' => '2030-05-01',
			)
		);

		$competition = $this->competitions->find( $id );
		$this->assertSame( '1', (string) $competition->registration_open );
		$this->assertSame( '2030-05-01 00:00:00', $competition->registration_closes );
		$this->assertContains( 'registration_updated', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	public function test_mark_an_entrant_unpaid_from_the_entrants_tab(): void {
		$id  = $this->create_entry_competition();
		$ann = $this->create_member( 'Ann' );
		( new Entrants_Repository() )->add( $id, $ann );
		$this->competitions->update( $id, array( 'entry_fee' => '€20' ) );

		$this->post_entrants_action( $id, 'set_entrant_paid', array( 'member_id' => (string) $ann, 'paid' => '0' ) );

		$this->assertSame( array( $ann ), ( new Entrants_Repository() )->unpaid_member_ids( $id ) );
	}

	public function test_mark_an_entrant_unpaid_bad_nonce_dies(): void {
		$id  = $this->create_entry_competition();
		$ann = $this->create_member( 'Ann' );
		( new Entrants_Repository() )->add( $id, $ann );
		$this->competitions->update( $id, array( 'entry_fee' => '€20' ) );
		$this->set_post(
			array(
				'photo_competition_action' => 'set_entrant_paid',
				'competition_id'           => $id,
				'member_id'                => $ann,
				'paid'                     => '0',
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	public function test_create_member_and_enter_them(): void {
		$id = $this->create_entry_competition();
		reset_phpmailer_instance();

		$this->post_entrants_action(
			$id,
			'add_new_entrant',
			array(
				'member_name'  => 'Dan Guest',
				'member_email' => 'dan@example.com',
				'member_grade' => 'beginner',
			)
		);

		$members = new Members_Repository();
		$dan     = $members->find_by_email( 'dan@example.com' );
		$this->assertNotNull( $dan );
		$this->assertSame( 'Dan Guest', $dan->name );
		$this->assertSame( array( (int) $dan->id ), ( new Entrants_Repository() )->member_ids( $id ) );
		// Tagged by the one-type rule.
		$this->assertSame( Type_Fixtures::id(), (int) $members->find( (int) $dan->id )->type_id );
		$this->assertSame( 'dan@example.com', tests_retrieve_phpmailer_instance()->mock_sent[0]['to'][0][0] );
		$this->assertContains( 'entrants_added', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	/**
	 * A grade named in a script with no Latin spelling, such as Greek, can
	 * be given to a new member.
	 */
	public function test_create_member_and_enter_them_in_a_grade_named_in_greek(): void {
		// As the Settings screen saves a grade typed in with no slug.
		$grades = Competition_Settings::sanitize_grades( array( array( 'label' => 'Αρχάριος' ) ) );
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'grades' => $grades ) ) );
		$slug = Competition_Settings::club_grades()[0]['slug'];
		$id   = $this->create_entry_competition();

		$this->post_entrants_action(
			$id,
			'add_new_entrant',
			array(
				'member_name'  => 'Eleni',
				'member_email' => 'eleni@example.com',
				'member_grade' => $slug,
			)
		);

		$eleni = ( new Members_Repository() )->find_by_email( 'eleni@example.com' );
		$this->assertNotNull( $eleni );
		$this->assertSame( $slug, $eleni->grade );
		$this->assertSame( array( (int) $eleni->id ), ( new Entrants_Repository() )->member_ids( $id ) );
	}

	public function test_create_member_and_enter_them_tags_them_with_the_competitions_type_on_a_multi_type_site(): void {
		$id = $this->create_entry_competition();
		Type_Fixtures::create( 'Juniors' );
		$type_id = (int) $this->competitions->find( $id )->type_id;

		$this->post_entrants_action(
			$id,
			'add_new_entrant',
			array(
				'member_name'  => 'Dan Guest',
				'member_email' => 'dan@example.com',
				'member_grade' => 'beginner',
			)
		);

		$members = new Members_Repository();
		$dan     = $members->find_by_email( 'dan@example.com' );
		$this->assertNotNull( $dan );
		$this->assertSame( $type_id, (int) $members->find( (int) $dan->id )->type_id );
	}

	public function test_create_member_with_an_existing_email_enters_that_member(): void {
		$id  = $this->create_entry_competition();
		$ann = $this->create_member( 'Ann' );
		reset_phpmailer_instance();

		$this->post_entrants_action(
			$id,
			'add_new_entrant',
			array(
				'member_name'  => 'Ann Again',
				'member_email' => 'ANN@example.com',
				'member_grade' => 'advanced',
			)
		);

		$members = new Members_Repository();
		$this->assertCount( 1, $members->find_all_by_email( 'ann@example.com' ) );
		$this->assertSame( 'Ann', $members->find( $ann )->name );
		$this->assertSame( array( $ann ), ( new Entrants_Repository() )->member_ids( $id ) );
		$this->assertCount( 1, tests_retrieve_phpmailer_instance()->mock_sent );
		$this->assertSame( array( 'existing_member_entered' ), $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	public function test_create_member_with_an_inactive_members_email_enters_no_one(): void {
		$id      = $this->create_entry_competition();
		$ann     = $this->create_member( 'Ann' );
		$members = new Members_Repository();
		$members->set_active( $ann, false );

		$this->post_entrants_action(
			$id,
			'add_new_entrant',
			array(
				'member_name'  => 'Ann',
				'member_email' => 'ann@example.com',
				'member_grade' => 'beginner',
			)
		);

		$this->assertCount( 1, $members->find_all_by_email( 'ann@example.com' ) );
		$this->assertSame( array(), ( new Entrants_Repository() )->member_ids( $id ) );
		$this->assertSame( array( 'inactive_member' ), $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	public function test_create_member_with_a_bad_email_shows_the_error(): void {
		$id = $this->create_entry_competition();

		$this->post_entrants_action(
			$id,
			'add_new_entrant',
			array(
				'member_name'  => 'Dan Guest',
				'member_email' => 'not-an-email',
				'member_grade' => 'beginner',
			)
		);

		$this->assertContains( 'invalid_email', $this->settings_error_codes( 'photo_competition_manager' ) );
		$this->assertSame( array(), ( new Entrants_Repository() )->member_ids( $id ) );
	}

	public function test_create_member_after_voting_started_creates_no_one(): void {
		$id  = $this->create_entry_competition();
		$ann = $this->create_member( 'Ann' );
		( new Entrants_Repository() )->add( $id, $ann );
		Entry_Fixtures::insert_entry( $id, 'colour', $ann, array() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_VOTING );

		$this->post_entrants_action(
			$id,
			'add_new_entrant',
			array(
				'member_name'  => 'Dan Guest',
				'member_email' => 'dan@example.com',
				'member_grade' => 'beginner',
			)
		);

		$this->assertNull( ( new Members_Repository() )->find_by_email( 'dan@example.com' ) );
		$this->assertContains( 'voting_started', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	public function test_create_member_while_open_to_all_creates_no_one(): void {
		$id = $this->create_entry_competition( 'all' );

		$this->post_entrants_action(
			$id,
			'add_new_entrant',
			array(
				'member_name'  => 'Dan Guest',
				'member_email' => 'dan@example.com',
				'member_grade' => 'beginner',
			)
		);

		$this->assertNull( ( new Members_Repository() )->find_by_email( 'dan@example.com' ) );
		$this->assertContains( 'not_selected_mode', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	public function test_resend_upload_link_to_entrant(): void {
		$id  = $this->create_entry_competition();
		$ann = $this->create_member( 'Ann' );
		( new Entrants_Repository() )->add( $id, $ann );
		( new Upload_Link_Service() )->send_to_member( $id, $ann );
		reset_phpmailer_instance();

		// Sent again although one went out moments ago.
		$this->post_entrants_action( $id, 'send_entrant_upload_link', array( 'member_id' => (string) $ann ) );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertCount( 1, $mailer->mock_sent );
		$this->assertSame( 'ann@example.com', $mailer->mock_sent[0]['to'][0][0] );
		$this->assertContains( 'upload_link_sent', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	public function test_upload_link_is_only_sent_to_an_entrant(): void {
		$id  = $this->create_entry_competition();
		$ann = $this->create_member( 'Ann' );
		reset_phpmailer_instance();

		$this->post_entrants_action( $id, 'send_entrant_upload_link', array( 'member_id' => (string) $ann ) );

		$this->assertSame( array(), tests_retrieve_phpmailer_instance()->mock_sent );
		$this->assertContains( 'not_an_entrant', $this->settings_error_codes( 'photo_competition_manager' ) );
	}

	public function test_entrants_actions_bad_nonce_dies(): void {
		$id = $this->create_entry_competition();
		$this->set_post(
			array(
				'photo_competition_action' => 'set_entry_mode',
				'competition_id'           => $id,
				'entry_mode'               => 'all',
			)
		);

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}
}
