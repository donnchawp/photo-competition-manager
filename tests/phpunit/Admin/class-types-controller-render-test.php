<?php
/**
 * Golden-master snapshot tests for Types_Controller::render().
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Types_Controller;
use PhotoCompetitionManager\Repository\Competition_Types_Repository;

/**
 * @covers \PhotoCompetitionManager\Admin\Types_Controller
 */
class Types_Controller_Render_Test extends Admin_Controller_Test_Case {

	use \PhotoCompetitionManager\Tests\Matches_Snapshot;

	/** @var Competition_Types_Repository */
	private $types;

	/** @var Types_Controller */
	private $controller;

	public function set_up(): void {
		parent::set_up();

		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $wpdb->prefix . 'photocomp_competition_types' ) );

		$this->types      = new Competition_Types_Repository();
		$this->controller = new Types_Controller( $this->types );
	}

	public function tear_down(): void {
		delete_option( 'photo_comp_default_settings' );
		parent::tear_down();
	}

	/**
	 * A type's settings.
	 *
	 * @param string $slug Category slug.
	 * @return array<string, mixed>
	 */
	private function settings( string $slug ): array {
		return array(
			'categories' => array(
				array(
					'label' => ucfirst( $slug ),
					'slug'  => $slug,
					'quota' => 2,
				),
				array(
					'label' => 'Mono',
					'slug'  => 'mono',
					'quota' => 1,
				),
			),
			'upload'     => array( 'max_file_size_mb' => 8 ),
			'voting'     => array(
				'score_matrix'        => array( 10, 8, 6 ),
				'auth_mode'           => 'judges',
				'password'            => 'secret',
				'click_image_to_zoom' => true,
			),
			'slideshow'  => array(
				'progress_meter_type' => 'radial',
				'preview_duration'    => 20,
			),
		);
	}

	/**
	 * Render the screen with per-run values normalized.
	 *
	 * @param int[] $type_ids Type IDs to normalize (auto-increment survives rollback).
	 */
	private function render_normalized( array $type_ids = array() ): string {
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$html = preg_replace( '/(name="photo_competition_type_nonce" value=")[a-f0-9]{10}(")/', '$1NONCE$2', $html );
		$html = preg_replace( '/(name="_wp_http_referer" value=")[^"]*(")/', '$1REFERER$2', $html );

		foreach ( $type_ids as $index => $id ) {
			$pattern = preg_quote( (string) $id, '/' );
			$html    = preg_replace( '/type=' . $pattern . '(?!\d)/', 'type=ID' . $index, $html );
			$html    = preg_replace( '/name="type_id" value="' . $pattern . '"/', 'name="type_id" value="ID' . $index . '"', $html );
		}

		return (string) preg_replace( '/&#0*38;/', '&amp;', $html );
	}

	/**
	 * Assert live output equals the stored snapshot (see Matches_Snapshot).
	 *
	 * @param string $scenario Snapshot scenario name.
	 * @param int[]  $type_ids Type IDs to normalize.
	 */
	private function assert_matches_snapshot( string $scenario, array $type_ids = array() ): void {
		$this->assert_snapshot( __DIR__ . '/../fixtures/types-render', $scenario, $this->render_normalized( $type_ids ) );
	}

	public function test_render_list_with_one_type_has_no_delete(): void {
		$id = $this->types->create( 'Individual', $this->settings( 'colour' ) );

		$html = $this->render_normalized( array( $id ) );

		$this->assertStringContainsString( 'type_action=edit', $html );
		$this->assertStringNotContainsString( 'type_action=delete', $html );
	}

	public function test_the_list_shows_each_type_by_name_with_its_categories_and_no_markup(): void {
		$this->types->create( 'Individual', $this->settings( 'colour' ) );
		$this->types->create( 'Club <b>Panel</b>', $this->settings( 'prints' ) );

		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//tr[td[1]="Club Panel"][td[2]="Prints, Mono"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//tr[td[1]="Individual"][td[2]="Colour, Mono"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//td//b' ) );
	}

	public function test_adding_a_type_starts_from_an_empty_name(): void {
		$this->set_query( array( 'type_action' => 'add' ) );

		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="photo_competition_action"][@value="create_type"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//input[@name="type_id"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="type_name"][@value=""]' ) );
	}

	public function test_render_edit_form(): void {
		$id = $this->types->create( 'Individual', $this->settings( 'colour' ), array( 'advanced' => 'Senior "A"' ) );
		$this->set_query(
			array(
				'type_action' => 'edit',
				'type'        => $id,
			)
		);

		$this->assert_matches_snapshot( 'edit-form', array( $id ) );
	}

	/**
	 * Once a competition has the type, "Entrants are clubs" shows but can't
	 * be changed, and the form still posts it, so saving keeps it (#323).
	 */
	public function test_render_edit_form_locks_entrants_are_clubs_once_a_competition_has_the_type(): void {
		global $wpdb;
		$settings = $this->settings( 'colour' ) + array( 'interclub' => array( 'enabled' => true ) );
		$used     = $this->types->create( 'League', $settings );
		$unused   = $this->types->create( 'Cup', $settings );
		$wpdb->insert(
			$wpdb->prefix . 'photocomp_competitions',
			array(
				'title'   => 'March League',
				'slug'    => 'march-league',
				'type_id' => $used,
			)
		);

		$this->set_query(
			array(
				'type_action' => 'edit',
				'type'        => $used,
			)
		);
		$html = $this->render_normalized();
		$this->assertStringContainsString( '<input type="hidden" name="interclub_enabled" value="1" />', $html );
		$this->assertStringNotContainsString( '<input type="checkbox" name="interclub_enabled"', $html );
		$this->assertStringContainsString( 'make a new type', $html );

		$this->set_query(
			array(
				'type_action' => 'edit',
				'type'        => $unused,
			)
		);
		$html = $this->render_normalized();
		$this->assertStringContainsString( '<input type="checkbox" name="interclub_enabled" value="1" checked=\'checked\' />', $html );
		$this->assertStringNotContainsString( 'make a new type', $html );
	}

	/**
	 * A grade the type leaves out is shown unticked, so saving keeps it out (#247).
	 */
	public function test_render_edit_form_unticks_a_grade_the_type_does_not_use(): void {
		$id = $this->types->create( 'Interclub', $this->settings( 'colour' ), array(), array( 'beginner' ) );
		$this->set_query(
			array(
				'type_action' => 'edit',
				'type'        => $id,
			)
		);

		$html = $this->render_normalized( array( $id ) );

		$this->assertStringContainsString( '<input type="checkbox" name="used_grades[beginner]" value="1" />', $html );
		$this->assertStringContainsString( '<input type="checkbox" name="used_grades[advanced]" value="1" checked=\'checked\' />', $html );
	}

	public function test_a_save_error_shows_above_the_form(): void {
		$id = $this->types->create( 'Individual', $this->settings( 'colour' ) );
		$this->set_query(
			array(
				'type_action' => 'edit',
				'type'        => $id,
			)
		);
		add_settings_error( 'photo_competition_types', 'missing_name', 'Enter a name for the type.', 'error' );

		$html = $this->render_normalized( array( $id ) );

		$this->assertSame( 1, $this->count_matching( $html, '//div[@id="setting-error-missing_name"][following::form]' ) );
	}

	public function test_editing_an_unknown_type_shows_no_form(): void {
		$this->set_query(
			array(
				'type_action' => 'edit',
				'type'        => 999999,
			)
		);

		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//a[@href="' . admin_url( 'admin.php?page=photo-competition-manager-types' ) . '"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//form' ) );
	}

	public function test_deleting_a_type_asks_first_and_names_it(): void {
		$this->types->create( 'Individual', $this->settings( 'colour' ) );
		$id = $this->types->create( 'Panel', $this->settings( 'prints' ) );
		$this->set_query(
			array(
				'type_action' => 'delete',
				'type'        => $id,
			)
		);

		$html = $this->render_normalized( array( $id ) );

		$this->assertSame( 1, $this->count_matching( $html, '//form[.//input[@name="photo_competition_action"][@value="delete_type"]][.//input[@name="type_id"][@value="ID0"]]' ) );
		// The question names the type, so the admin deletes the right one.
		$this->assertStringContainsString( 'Panel', $html );
	}
}
