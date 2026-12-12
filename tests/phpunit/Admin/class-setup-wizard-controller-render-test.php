<?php
/**
 * Golden-master snapshot tests for Setup_Wizard_Controller::render().
 *
 * Pins the exact rendered HTML ahead of the template-partial extraction (#40).
 * Nonces are normalized so snapshots do not churn per run.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Setup_Wizard_Controller;
use PhotoCompetitionManager\Support\Competition_Settings;

/**
 * @covers \PhotoCompetitionManager\Admin\Setup_Wizard_Controller
 */
class Setup_Wizard_Controller_Render_Test extends Admin_Controller_Test_Case {

	use \PhotoCompetitionManager\Tests\Matches_Snapshot;

	/** @var Setup_Wizard_Controller */
	private $controller;

	public function set_up(): void {
		parent::set_up();
		delete_option( 'photo_comp_default_settings' );
		$this->controller = new Setup_Wizard_Controller();
	}

	public function tear_down(): void {
		delete_option( 'photo_comp_default_settings' );
		parent::tear_down();
	}

	/**
	 * Render the page and return normalized HTML.
	 */
	private function render_normalized(): string {
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();
		// Normalize per-run nonces: _wpnonce=<10 hex> query args and the
		// custom-named nonce field (wp_nonce_field( ..., 'photo_competition_nonce' )).
		$html = preg_replace( '/(_wpnonce=)[a-f0-9]{10}/', '$1NONCE', $html );
		$html = preg_replace( '/(name="photo_competition_nonce" value=")[a-f0-9]{10}/', '$1NONCE', $html );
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
		$this->assert_snapshot( __DIR__ . '/../fixtures/setup-wizard-render', $scenario, $this->render_normalized() );
	}

	public function test_render_no_existing_settings(): void {
		// No `photo_comp_default_settings` option at all: no "already configured"
		// notice, and no seeded pages, so render_existing_pages_info() bails out
		// early (empty $found_pages -> no "Existing Pages" section).
		$this->assert_matches_snapshot( 'no-existing-settings' );
	}

	public function test_with_page_urls_saved_it_warns_that_new_pages_replace_them(): void {
		$settings         = Competition_Settings::parse( '' );
		$settings['urls'] = array(
			'upload_page' => 'https://example.org/upload/',
			'voting_page' => 'https://example.org/vote/',
		);
		update_option( 'photo_comp_default_settings', Competition_Settings::encode( $settings ) );

		$this->assertSame( 1, $this->count_matching( $this->render_normalized(), '//div[contains(@class, "notice-info")]' ) );
	}

	public function test_it_lists_published_pages_that_already_hold_a_shortcode(): void {
		$upload_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Upload Photos',
				'post_content' => '[competition_upload]',
			)
		);
		$voting_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Cast Your Vote',
				'post_content' => '[competition_voting]',
			)
		);
		$results_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'See Results',
				'post_content' => '[competition_results]',
			)
		);

		$html = $this->render_normalized();

		foreach ( array( 'Upload' => $upload_id, 'Voting' => $voting_id, 'Results' => $results_id ) as $heading => $page_id ) {
			$item = '//h3[.="' . $heading . '"]/following-sibling::ul[1]/li';
			$this->assertSame( 1, $this->count_matching( $html, $item . '/a[@href="' . get_permalink( $page_id ) . '"]' ), $heading );
			$this->assertSame( 1, $this->count_matching( $html, $item . '//a[contains(@href, "post.php?post=' . $page_id . '&action=edit")]' ), $heading );
		}
	}
}
