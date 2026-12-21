<?php
/**
 * Tests for Frontend: the public stylesheet loads only where the plugin shows something.
 *
 * @package PhotoCompetitionManager\Tests\Frontend
 */

namespace PhotoCompetitionManager\Tests\Frontend;

use WP_UnitTestCase;

/**
 * The public stylesheet is always registered, and enqueued only on pages that need it.
 */
class Frontend_Test extends WP_UnitTestCase {

	/**
	 * The stylesheet's handle.
	 */
	const HANDLE = 'photo-competition-manager-frontend';

	/**
	 * Start each page with no styles loaded.
	 */
	public function setUp(): void {
		parent::setUp();
		$GLOBALS['wp_styles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Start each page with nothing loaded.
	}

	/**
	 * Leave no styles behind for other tests.
	 */
	public function tearDown(): void {
		$GLOBALS['wp_styles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Leave nothing loaded.
		parent::tearDown();
	}

	/**
	 * Visit a page with this content and run the head's enqueue hook.
	 *
	 * @param string $content Page content.
	 * @return void
	 */
	private function visit_page( string $content ): void {
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $content,
			)
		);
		$this->go_to( get_permalink( $page ) );
		do_action( 'wp_enqueue_scripts' );
	}

	/**
	 * A page with nothing from the plugin doesn't load the stylesheet, though anything can still print it by handle.
	 */
	public function test_page_without_a_plugin_shortcode_only_registers_the_stylesheet(): void {
		$this->visit_page( 'Club news. [gallery]' );

		$this->assertTrue( wp_style_is( self::HANDLE, 'registered' ) );
		$this->assertFalse( wp_style_is( self::HANDLE, 'enqueued' ) );
	}

	/**
	 * Every shortcode the plugin offers.
	 *
	 * @return array<string, array{string}>
	 */
	public function plugin_shortcodes(): array {
		$tags = array( 'competition_upload', 'competition_voting', 'competition_results', 'competition_top3', 'competition_slideshow', 'competition_registration', 'competition_archive', 'competition_my_entries' );

		return array_combine( $tags, array_map( static fn( $tag ) => array( $tag ), $tags ) );
	}

	/**
	 * A page showing any of the plugin's shortcodes loads the stylesheet in the head, so it isn't unstyled at first.
	 *
	 * @dataProvider plugin_shortcodes
	 *
	 * @param string $tag Shortcode.
	 */
	public function test_page_with_a_plugin_shortcode_loads_the_stylesheet_in_the_head( string $tag ): void {
		$this->visit_page( "<!-- wp:shortcode -->[{$tag} id=\"3\"]<!-- /wp:shortcode -->" );

		$this->assertTrue( wp_style_is( self::HANDLE, 'enqueued' ) );
		$this->assertStringContainsString( 'frontend.css', get_echo( 'wp_print_styles' ) );
	}

	/**
	 * A shortcode shown from a widget, block template or page builder still gets styled, in the footer.
	 *
	 * @dataProvider plugin_shortcodes
	 *
	 * @param string $tag Shortcode.
	 */
	public function test_rendering_a_plugin_shortcode_loads_the_stylesheet_when_the_content_lacks_it( string $tag ): void {
		$this->visit_page( 'Club news.' );

		do_shortcode( "[{$tag}]" );

		$this->assertTrue( wp_style_is( self::HANDLE, 'enqueued' ) );
	}
}
