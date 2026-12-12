<?php
/**
 * Tests for saving the club's default settings.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Settings_Controller;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competition_Types_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Competition_Archive;
use PhotoCompetitionManager\Service\Public_Results;
use PhotoCompetitionManager\Service\Log_Retention;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Support\Email_Configuration;
use PhotoCompetitionManager\Tests\Member_Fixtures;

/**
 * @covers \PhotoCompetitionManager\Admin\Settings_Controller
 */
class Settings_Controller_Test extends Admin_Controller_Test_Case {

	/**
	 * Members repository.
	 *
	 * @var Members_Repository
	 */
	private $members;

	/**
	 * Controller under test.
	 *
	 * @var Settings_Controller
	 */
	private $controller;

	/**
	 * Set up the controller with the club's default grades.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->members    = new Members_Repository();
		$this->controller = new Settings_Controller( $this->members );
	}

	/**
	 * Remove the saved settings.
	 */
	public function tear_down(): void {
		delete_option( 'photo_comp_default_settings' );
		delete_option( 'photo_comp_voting_ui_type' );
		delete_option( Log_Retention::OPTION );
		delete_option( Competition_Archive::OPTION );
		parent::tear_down();
	}

	/**
	 * Create a member holding a grade.
	 *
	 * @param string $name   Name.
	 * @param string $grade  Grade slug.
	 * @param bool   $active Whether the member is active.
	 * @return int Member ID.
	 */
	private function create_member( string $name, string $grade, bool $active = true ): int {
		$id = $this->members->create(
			array(
				'name'   => $name,
				'email'  => sanitize_title( $name ) . '@example.com',
				'grade'  => $grade,
				'active' => $active,
			)
		);

		$this->assertIsInt( $id, 'Failed to seed member.' );
		return $id;
	}

	/**
	 * A member's grade.
	 *
	 * @param int $member_id Member ID.
	 * @return string
	 */
	private function grade_of( int $member_id ): string {
		return (string) $this->members->find( $member_id )->grade;
	}

	/**
	 * The saved club grades.
	 *
	 * @return array<int, array{label: string, slug: string}>
	 */
	private function saved_grades(): array {
		return Competition_Settings::club_grades();
	}

	/**
	 * Post the settings form with the given grade rows.
	 *
	 * A row with a slug is an existing grade; a row without one was added in
	 * the browser.
	 *
	 * @param array<int, array<string, string>> $grades Grade rows as posted.
	 * @param array<string, string>             $fields Other fields as posted.
	 */
	private function save_grades( array $grades, array $fields = array() ): void {
		$this->set_post(
			$fields + array(
				'photo_competition_action' => 'update_global_settings',
				'categories'               => array(
					array(
						'label' => 'Colour',
						'slug'  => 'colour',
						'quota' => '1',
					),
				),
				'grades'                   => $grades,
				'score_matrix'             => '9, 8, 7, 6, 5',
			)
		);
		$this->set_post_nonce( 'photo_competition_global_settings', 'photo_competition_nonce' );

		$this->capture_redirect( array( $this->controller, 'handle_actions' ) );
	}

	/**
	 * Post the settings form with a choice of how long logs are kept.
	 *
	 * @param string     $choice 'forever' or 'months'.
	 * @param string     $months Number of months as posted.
	 * @param array|null $rows   Grade rows to post, or null for the defaults.
	 */
	private function save_log_retention( string $choice, string $months, ?array $rows = null ): void {
		$this->save_grades(
			$rows ?? $this->default_grade_rows(),
			array(
				'log_retention'        => $choice,
				'log_retention_months' => $months,
			)
		);
	}

	/**
	 * The default grades as the form posts them.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function default_grade_rows(): array {
		return array(
			array(
				'label' => 'Beginner',
				'slug'  => 'beginner',
			),
			array(
				'label' => 'Intermediate',
				'slug'  => 'intermediate',
			),
			array(
				'label' => 'Advanced',
				'slug'  => 'advanced',
			),
		);
	}

	public function test_the_organiser_email_is_saved(): void {
		$this->save_grades( $this->default_grade_rows(), array( 'email_organiser_email' => 'organiser@example.com' ) );

		$this->assertSame( 'organiser@example.com', Email_Configuration::organiser_email() );
	}

	public function test_an_invalid_organiser_email_is_refused_and_nothing_is_saved(): void {
		$this->save_grades(
			$this->default_grade_rows(),
			array(
				'email_from_name'       => 'Camera Club',
				'email_organiser_email' => 'not an address',
			)
		);

		$this->assertSame( array( 'invalid_organiser_email' ), $this->settings_error_codes( 'photo_competition_settings' ) );
		$this->assertArrayNotHasKey( 'email', json_decode( (string) get_option( 'photo_comp_default_settings', '{}' ), true ) ?? array() );
	}

	/**
	 * Renaming a grade keeps its slug, so its members still hold it.
	 */
	public function test_renaming_a_grade_keeps_its_slug(): void {
		$member = $this->create_member( 'Ann Advanced', 'advanced' );

		$rows             = $this->default_grade_rows();
		$rows[2]['label'] = 'Senior';
		$this->save_grades( $rows );

		$this->assertSame(
			array(
				'label' => 'Senior',
				'slug'  => 'advanced',
			),
			$this->saved_grades()[2]
		);
		$this->assertSame( 'advanced', $this->grade_of( $member ) );
	}

	/**
	 * A grade named in Greek before 0.5.1 has a %-encoded slug. Saving
	 * Settings keeps it, so its members stay in the grade.
	 */
	public function test_saving_keeps_a_grade_slug_made_before_slugs_were_plain_keys(): void {
		$old_slug = sanitize_title( 'Αρχάριος' );
		$member   = Member_Fixtures::insert_with_grade( 'Eleni', 'eleni@example.com', $old_slug );

		$rows   = $this->default_grade_rows();
		$rows[] = array(
			'label' => 'Αρχάριος',
			'slug'  => $old_slug,
		);
		$this->save_grades( $rows );

		$this->assertSame( $old_slug, $this->saved_grades()[3]['slug'] );
		$this->assertSame( $old_slug, $this->grade_of( $member ) );
	}

	/**
	 * After a rename, a new grade can take the old name. Its slug is made
	 * unique because the renamed grade kept the old one.
	 */
	public function test_new_grade_can_reuse_a_renamed_grades_old_name(): void {
		$member = $this->create_member( 'Ann Advanced', 'advanced' );

		$rows             = $this->default_grade_rows();
		$rows[2]['label'] = 'Senior';
		$this->save_grades( $rows );

		$rows[] = array( 'label' => 'Advanced' );
		$this->save_grades( $rows );

		$this->assertSame(
			array(
				array(
					'label' => 'Senior',
					'slug'  => 'advanced',
				),
				array(
					'label' => 'Advanced',
					'slug'  => 'advanced-2',
				),
			),
			array_slice( $this->saved_grades(), 2 )
		);
		$this->assertSame( 'advanced', $this->grade_of( $member ) );
	}

	/**
	 * A member whose grade isn't in the list keeps it.
	 */
	public function test_member_with_unknown_grade_is_unchanged(): void {
		$member = Member_Fixtures::insert_with_grade( 'Uma Unknown', 'uma@example.com', 'expert' );

		$this->save_grades( $this->default_grade_rows() );

		$this->assertSame( 'expert', $this->grade_of( $member ) );
	}

	/**
	 * Labels differing only by case or accents are duplicates.
	 */
	public function test_labels_differing_by_accent_are_rejected(): void {
		$rows             = $this->default_grade_rows();
		$rows[0]['label'] = 'Ógánach';
		$rows[1]['label'] = 'ógánach';
		$this->save_grades( $rows );

		$this->assertSame( 'Beginner', $this->saved_grades()[0]['label'] );
		$this->assertSame( array( 'duplicate_grade' ), $this->settings_error_codes( 'photo_competition_settings' ) );
	}

	/**
	 * A grade added in the browser gets a slug made from its label.
	 */
	public function test_new_grade_gets_slug_from_label(): void {
		$rows   = $this->default_grade_rows();
		$rows[] = array( 'label' => 'Salon Level' );
		$this->save_grades( $rows );

		$this->assertSame( 'salon-level', $this->saved_grades()[3]['slug'] );
	}

	/**
	 * Inserting a grade first changes no member's grade.
	 */
	public function test_inserting_a_grade_first_changes_no_member_grade(): void {
		$beginner = $this->create_member( 'Bob Beginner', 'beginner' );
		$advanced = $this->create_member( 'Ann Advanced', 'advanced' );

		$this->save_grades( array_merge( array( array( 'label' => 'Novice' ) ), $this->default_grade_rows() ) );

		$this->assertSame( 'novice', $this->saved_grades()[0]['slug'] );
		$this->assertSame( 'beginner', $this->grade_of( $beginner ) );
		$this->assertSame( 'advanced', $this->grade_of( $advanced ) );
	}

	/**
	 * Reordering the grades changes no member's grade.
	 */
	public function test_reordering_grades_changes_no_member_grade(): void {
		$beginner = $this->create_member( 'Bob Beginner', 'beginner' );
		$advanced = $this->create_member( 'Ann Advanced', 'advanced' );

		$this->save_grades( array_reverse( $this->default_grade_rows() ) );

		$this->assertSame( 'advanced', $this->saved_grades()[0]['slug'] );
		$this->assertSame( 'beginner', $this->grade_of( $beginner ) );
		$this->assertSame( 'advanced', $this->grade_of( $advanced ) );
	}

	/**
	 * A member without a grade keeps their empty grade.
	 */
	public function test_member_with_empty_grade_is_unchanged(): void {
		$member = Member_Fixtures::insert_with_grade( 'Nora None', 'nora@example.com', '' );

		$this->save_grades( $this->default_grade_rows() );

		$this->assertSame( '', $this->grade_of( $member ) );
	}

	public function test_one_choice_decides_who_sees_results_and_past_competitions(): void {
		$cases = array(
			'private' => array( false, false ),
			'public'  => array( true, false ),
			'archive' => array( true, true ),
		);
		foreach ( $cases as $choice => list( $public, $archive ) ) {
			$this->save_grades( $this->default_grade_rows(), array( 'results_visibility' => $choice ) );

			$this->assertSame( $public, Public_Results::enabled(), $choice );
			$this->assertSame( $archive, Competition_Archive::settings()['enabled'], $choice );
		}
	}

	public function test_a_settings_form_without_the_results_choice_leaves_it_alone(): void {
		Public_Results::save( Public_Results::WITH_ARCHIVE );

		// A Settings page loaded before the choice existed doesn't post it.
		unset( $_POST['results_visibility'] );
		$this->save_grades( $this->default_grade_rows() );

		$this->assertSame( Public_Results::WITH_ARCHIVE, Public_Results::visibility() );
	}

	public function test_saving_settings_switches_past_competitions_winners_on_and_off(): void {
		$this->save_grades(
			$this->default_grade_rows(),
			array(
				'results_visibility'   => 'archive',
				'archive_show_winners' => '1',
			)
		);
		$this->assertTrue( Competition_Archive::settings()['show_winners'] );

		// An unticked box isn't posted.
		unset( $_POST['archive_show_winners'] );
		$this->save_grades( $this->default_grade_rows() );
		$this->assertFalse( Competition_Archive::settings()['show_winners'] );
	}

	/**
	 * Saving the club settings leaves every competition's stored settings
	 * alone.
	 */
	public function test_saving_club_settings_leaves_competitions_alone(): void {
		$competitions = new Competitions_Repository();
		$id           = $competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'    => 'Old Comp',
				'slug'     => 'old-comp',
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
		$before = $competitions->find( $id, true )->settings;

		$rows             = $this->default_grade_rows();
		$rows[0]['label'] = 'Starter';
		$this->save_grades( $rows );

		$this->assertSame( $before, $competitions->find( $id, true )->settings );
	}

	/**
	 * Removing a grade nobody holds succeeds.
	 */
	public function test_removing_an_unheld_grade_succeeds(): void {
		$this->create_member( 'Bob Beginner', 'beginner' );

		$rows = $this->default_grade_rows();
		unset( $rows[2] );
		$this->save_grades( array_values( $rows ) );

		$this->assertSame( array( 'beginner', 'intermediate' ), wp_list_pluck( $this->saved_grades(), 'slug' ) );
		$this->assertContains( 'settings_saved', $this->settings_error_codes( 'photo_competition_settings' ) );
	}

	/**
	 * Removing a grade a member holds saves nothing and names the member.
	 */
	public function test_removing_a_held_grade_fails_and_names_the_member(): void {
		$this->create_member( 'Ann Advanced', 'advanced' );

		$rows             = $this->default_grade_rows();
		$rows[0]['label'] = 'Starter';
		unset( $rows[2] );
		$this->save_grades( array_values( $rows ) );

		$this->assertSame( array( 'Beginner', 'Intermediate', 'Advanced' ), wp_list_pluck( $this->saved_grades(), 'label' ) );

		$errors = get_settings_errors( 'photo_competition_settings' );
		$this->assertSame( array( 'grade_in_use' ), wp_list_pluck( $errors, 'code' ) );
		$this->assertStringContainsString( 'Advanced', $errors[0]['message'] );
		$this->assertStringContainsString( 'Ann Advanced', $errors[0]['message'] );
	}

	/**
	 * An inactive member also blocks removing their grade.
	 */
	public function test_inactive_member_blocks_removing_their_grade(): void {
		$this->create_member( 'Ian Inactive', 'advanced', false );

		$rows = $this->default_grade_rows();
		unset( $rows[2] );
		$this->save_grades( array_values( $rows ) );

		$this->assertCount( 3, $this->saved_grades() );
		$errors = get_settings_errors( 'photo_competition_settings' );
		$this->assertSame( array( 'grade_in_use' ), wp_list_pluck( $errors, 'code' ) );
		$this->assertStringContainsString( 'Ian Inactive', $errors[0]['message'] );
	}

	/**
	 * Two grades with the same label are rejected.
	 */
	public function test_duplicate_grade_labels_are_rejected(): void {
		$rows   = $this->default_grade_rows();
		$rows[] = array( 'label' => 'advanced' );
		$this->save_grades( $rows );

		$this->assertCount( 3, $this->saved_grades() );
		$this->assertSame( array( 'duplicate_grade' ), $this->settings_error_codes( 'photo_competition_settings' ) );
	}

	/**
	 * A renamed grade can't take another grade's label.
	 */
	public function test_renaming_to_another_grades_label_is_rejected(): void {
		$rows             = $this->default_grade_rows();
		$rows[0]['label'] = 'Advanced';
		$this->save_grades( $rows );

		$this->assertSame( 'Beginner', $this->saved_grades()[0]['label'] );
		$this->assertSame( array( 'duplicate_grade' ), $this->settings_error_codes( 'photo_competition_settings' ) );
	}

	public function test_logs_can_be_kept_for_a_number_of_months(): void {
		$this->save_log_retention( 'months', '12' );

		$this->assertSame( 12, Log_Retention::months() );
		$this->assertSame( array( 'settings_saved' ), $this->settings_error_codes( 'photo_competition_settings' ) );
	}

	/**
	 * Competition defaults belong to types now, so Settings neither saves
	 * them on a type nor changes the old copies in the club option.
	 */
	public function test_settings_save_no_longer_touches_competition_defaults(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $wpdb->prefix . 'photocomp_competition_types' ) );

		$types   = new Competition_Types_Repository();
		$type_id = $types->create(
			'Individual',
			array(
				'categories' => array(
					array(
						'label' => 'Open',
						'slug'  => 'open',
						'quota' => 1,
					),
				),
				'voting'     => array(
					'score_matrix' => array( 3, 2, 1 ),
					'auth_mode'    => 'token',
				),
			)
		);
		$before = $types->find( $type_id )->settings;

		$old_club = array(
			'categories' => array(
				array(
					'label' => 'Old',
					'slug'  => 'old',
					'quota' => 1,
				),
			),
			'voting'     => array(
				'score_matrix' => array( 7, 6 ),
				'auth_mode'    => 'password',
			),
			'slideshow'  => array( 'preview_duration' => 30 ),
		);
		update_option( 'photo_comp_default_settings', Competition_Settings::encode( $old_club ) );

		$this->save_grades(
			$this->default_grade_rows(),
			array(
				'voting_auth_mode'    => 'judges',
				'score_matrix'        => '10, 9',
				'voting_password'     => 'new',
				'click_image_to_zoom' => '1',
				'max_file_size_mb'    => '9',
				'preview_duration'    => '5',
				'voting_ui_type'      => 'dropdown',
				'email_from_name'     => 'Camera Club',
			)
		);

		$this->assertSame( array( 'settings_saved' ), $this->settings_error_codes( 'photo_competition_settings' ) );
		$this->assertSame( $before, $types->find( $type_id )->settings );

		$saved = json_decode( (string) get_option( 'photo_comp_default_settings' ), true );
		foreach ( array( 'categories', 'voting', 'slideshow' ) as $key ) {
			$this->assertSame( $old_club[ $key ], $saved[ $key ], "Club option key {$key} changed." );
		}
		$this->assertArrayNotHasKey( 'upload', $saved );
		$this->assertSame( 'Camera Club', $saved['email']['from_name'] );
		$this->assertSame( 'dropdown', get_option( 'photo_comp_voting_ui_type' ) );
	}

	/**
	 * Settings saves without any category posted.
	 */
	public function test_settings_save_without_categories(): void {
		$this->set_post(
			array(
				'photo_competition_action' => 'update_global_settings',
				'grades'                   => $this->default_grade_rows(),
			)
		);
		$this->set_post_nonce( 'photo_competition_global_settings', 'photo_competition_nonce' );

		$this->capture_redirect( array( $this->controller, 'handle_actions' ) );

		$this->assertSame( array( 'settings_saved' ), $this->settings_error_codes( 'photo_competition_settings' ) );
	}

	public function test_logs_can_be_kept_forever(): void {
		update_option( Log_Retention::OPTION, 12 );

		$this->save_log_retention( 'forever', '12' );

		$this->assertSame( 0, Log_Retention::months() );
	}

	/**
	 * @dataProvider invalid_months
	 *
	 * @param string $months Number of months as posted.
	 */
	public function test_a_period_that_isnt_a_positive_whole_number_saves_nothing( string $months ): void {
		update_option( Log_Retention::OPTION, 6 );

		$rows             = $this->default_grade_rows();
		$rows[0]['label'] = 'Starter';
		$this->save_log_retention( 'months', $months, $rows );

		$this->assertSame( 6, Log_Retention::months() );
		$this->assertSame( 'Beginner', $this->saved_grades()[0]['label'] );
		$this->assertSame( array( 'invalid_log_retention' ), $this->settings_error_codes( 'photo_competition_settings' ) );
	}

	/**
	 * Numbers of months that aren't positive whole numbers.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function invalid_months(): array {
		return array(
			'zero'     => array( '0' ),
			'negative' => array( '-3' ),
			'fraction' => array( '1.5' ),
			'word'     => array( 'twelve' ),
			'empty'    => array( '' ),
		);
	}
}
