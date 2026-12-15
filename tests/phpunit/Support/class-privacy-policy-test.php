<?php
/**
 * Tests for the plugin's suggested privacy-policy text.
 *
 * @package PhotoCompetitionManager\Tests\Support
 */

namespace PhotoCompetitionManager\Tests\Support;

use PhotoCompetitionManager\Support\Privacy_Policy;
use WP_Privacy_Policy_Content;
use WP_UnitTestCase;

/**
 * Settings > Privacy > Policy Guide shows what the club holds about members.
 *
 * @covers \PhotoCompetitionManager\Support\Privacy_Policy
 */
class Privacy_Policy_Test extends WP_UnitTestCase {

	public function test_the_policy_guide_suggests_the_plugins_text(): void {
		global $wp_actions;

		// As in wp-admin, once admin_init has fired; the test case restores both afterwards.
		set_current_screen( 'dashboard' );
		$wp_actions['admin_init'] = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Privacy_Policy::suggest();

		$suggested = array_values(
			array_filter(
				WP_Privacy_Policy_Content::get_suggested_policy_text(),
				static function ( $content ) {
					return 'Photo Competition Manager' === $content['plugin_name'];
				}
			)
		);

		$this->assertCount( 1, $suggested );
	}

	public function test_the_suggested_text_says_what_is_held_about_judges_and_that_they_can_ask_for_a_copy(): void {
		global $wp_actions;

		set_current_screen( 'dashboard' );
		$wp_actions['admin_init'] = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Privacy_Policy::suggest();

		$text = implode(
			' ',
			array_column(
				array_filter(
					WP_Privacy_Policy_Content::get_suggested_policy_text(),
					static function ( $content ) {
						return 'Photo Competition Manager' === $content['plugin_name'];
					}
				),
				'policy_text'
			)
		);

		$this->assertStringContainsString( 'For each judge, we hold their name and email address, the competitions they judge, the scores they give and anything they write about the images.', $text );
		$this->assertStringContainsString( 'A judge can ask for a copy of what we hold about them, or ask us to delete it.', $text );
	}

	public function tearDown(): void {
		set_current_screen( 'front' );

		parent::tearDown();
	}
}
