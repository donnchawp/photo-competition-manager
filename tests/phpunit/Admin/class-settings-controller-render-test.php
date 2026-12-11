<?php
/**
 * Golden-master snapshot tests for Settings_Controller::render().
 *
 * Pins the exact rendered HTML ahead of the template-partial extraction (#40).
 * The per-run nonce and its accompanying referer field are normalized so
 * snapshots do not churn per run; everything else is asserted byte-exact.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Settings_Controller;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Log_Retention;
use PhotoCompetitionManager\Support\Competition_Settings;

/**
 * @covers \PhotoCompetitionManager\Admin\Settings_Controller
 */
class Settings_Controller_Render_Test extends Admin_Controller_Test_Case {

	use \PhotoCompetitionManager\Tests\Matches_Snapshot;

	/** @var Settings_Controller */
	private $controller;

	public function set_up(): void {
		parent::set_up();
		$this->controller = new Settings_Controller( new Members_Repository() );
	}

	public function tear_down(): void {
		delete_option( 'photo_comp_default_settings' );
		delete_option( 'photo_comp_voting_ui_type' );
		delete_option( Log_Retention::OPTION );
		parent::tear_down();
	}

	/**
	 * Render the page and return normalized HTML.
	 */
	private function render_normalized(): string {
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		// Normalize the per-run nonce hidden-field value from wp_nonce_field().
		$html = preg_replace(
			'/(id="photo_competition_nonce" name="photo_competition_nonce" value=")[a-f0-9]{10}(")/',
			'$1NONCE$2',
			$html
		);

		// Normalize the referer hidden field wp_nonce_field() emits by default;
		// its value is the current REQUEST_URI, which is test-runner dependent.
		$html = preg_replace( '/(name="_wp_http_referer" value=")[^"]*(")/', '$1REFERER$2', $html );

		// Fold numeric &#038; to &amp; so snapshots are agnostic to which
		// ampersand entity WordPress emits (esc_url uses &#038;, esc_attr
		// &amp;; core has changed usage between releases).
		$html = preg_replace( '/&#0*38;/', '&amp;', $html );

		return $html;
	}

	/**
	 * Assert live output equals the stored snapshot (see Matches_Snapshot).
	 *
	 * @param string $scenario Snapshot scenario name.
	 */
	private function assert_matches_snapshot( string $scenario ): void {
		$this->assert_snapshot( __DIR__ . '/../fixtures/settings-render', $scenario, $this->render_normalized() );
	}

	/*
	 * -----------------------------------------------------------------
	 * Scenarios.
	 * -----------------------------------------------------------------
	 */

	public function test_with_nothing_saved_it_shows_the_default_grades_and_choices(): void {
		$html = $this->render_normalized();

		$grades = Competition_Settings::defaults()['grades'];
		foreach ( $grades as $index => $grade ) {
			$this->assertSame( 1, $this->count_matching( $html, '//input[@name="grades[' . $index . '][slug]"][@value="' . $grade['slug'] . '"]' ), $grade['slug'] );
		}
		$this->assertSame( 0, $this->count_matching( $html, '//input[@name="grades[' . count( $grades ) . '][slug]"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//select//option[@selected]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="log_retention"][@checked]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//input[@type="url"][@value!=""]' ) );
	}

	public function test_render_configured_settings(): void {
		// Fully configured settings: 2 grades (different from the 3
		// defaults, to prove the grade-field loop emits the right number of
		// rows), dropdown voting UI, custom email sender fields, and custom
		// URLs for all four pages. The old competition defaults (categories,
		// upload, voting, slideshow) are stored too, and must not render:
		// they're set on competition types now.
		$settings = array(
			'categories' => array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 2,
				),
				array(
					'slug'  => 'mono',
					'label' => 'Monochrome',
					'quota' => 1,
				),
				array(
					'slug'  => 'nature',
					'label' => 'Nature',
					'quota' => 3,
				),
			),
			'grades'     => array(
				array(
					'slug'  => 'novice',
					'label' => 'Novice',
				),
				array(
					'slug'  => 'expert',
					'label' => 'Expert',
				),
			),
			'upload'     => array(
				'max_file_size_mb' => 8,
				'max_width'        => 2000,
				'max_height'       => 1500,
				'allowed_formats'  => array( 'jpg', 'jpeg' ),
			),
			'voting'     => array(
				'score_matrix'        => array( 10, 8, 6, 4, 2 ),
				'auth_mode'           => 'token',
				'password'            => 'secret123',
				'click_image_to_zoom' => true,
				'ui_type'             => 'default',
			),
			'slideshow'  => array(
				'progress_meter_type' => 'radial',
				'preview_duration'    => 20,
				'voting_duration'     => 25,
				'critique_duration'   => 5,
			),
			'email'      => array(
				'from_name'  => 'Camera Club',
				'from_email' => 'info@example.com',
			),
			'urls'       => array(
				'upload_page'  => 'https://example.com/upload',
				'voting_page'  => 'https://example.com/vote',
				'results_page' => 'https://example.com/results',
				'top3_page'    => 'https://example.com/top3',
			),
		);

		update_option( 'photo_comp_default_settings', Competition_Settings::encode( $settings ) );
		update_option( 'photo_comp_voting_ui_type', 'dropdown' );
		update_option( Log_Retention::OPTION, 6 );

		$this->assert_matches_snapshot( 'configured-settings' );
	}

	public function test_a_save_error_shows_above_the_form(): void {
		// A registered settings error (e.g. from a failed validation on the
		// prior POST) renders via settings_errors() before the form; default
		// settings otherwise.
		add_settings_error(
			'photo_competition_settings',
			'missing_categories',
			'At least one category is required.',
			'error'
		);

		$this->assertSame( 1, $this->count_matching( $this->render_normalized(), '//div[@id="setting-error-missing_categories"][following::form]' ) );
	}

	public function test_one_month_reads_in_the_singular(): void {
		update_option( Log_Retention::OPTION, 1 );

		$html = $this->render_normalized();

		$this->assertStringContainsString( '/> month</label>', $html );
		$this->assertStringNotContainsString( ' months</label>', $html );
	}
}
