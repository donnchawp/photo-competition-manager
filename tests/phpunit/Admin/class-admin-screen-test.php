<?php
/**
 * Tests for Admin_Screen: the scripts and styles the admin screens load.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

use PhotoCompetitionManager\Admin\Admin_Screen;

require_once __DIR__ . '/class-admin-controller-test-case.php';

/**
 * Admin_Screen tests.
 */
class Admin_Screen_Test extends Admin_Controller_Test_Case {

	/**
	 * Leave the script and style registries, and the menu's hook name, empty for later tests.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		unset( $GLOBALS['admin_page_hooks']['photo-competition-manager'] );
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Drop what these tests loaded.
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Drop what these tests loaded.
		parent::tear_down();
	}

	/**
	 * Every script and style an admin screen loads is in the plugin. The Members
	 * screen once loaded a script the build never made, so deleting a member
	 * didn't ask first.
	 */
	public function test_every_script_and_style_the_admin_screens_load_exists(): void {
		global $submenu;

		$screen = new Admin_Screen();
		$screen->register();
		$screen->register_menu();

		$pages = wp_list_pluck( $submenu['photo-competition-manager'], 2 );
		// The menu is a global other tests read too.
		unset( $submenu['photo-competition-manager'] );

		$loaded  = array();
		$missing = array();
		foreach ( $pages as $page ) {
			$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Start each screen with nothing loaded.
			$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Start each screen with nothing loaded.

			$hook = get_plugin_page_hookname( $page, 'photo-competition-manager' );
			set_current_screen( $hook );
			do_action( 'admin_enqueue_scripts', $hook );

			foreach ( array( wp_scripts(), wp_styles() ) as $assets ) {
				foreach ( $assets->queue as $handle ) {
					$src = (string) $assets->registered[ $handle ]->src;
					if ( ! str_starts_with( $src, PHOTO_COMPETITION_MANAGER_URL ) ) {
						continue;
					}
					$loaded[ $page ] = true;
					$file            = substr( $src, strlen( PHOTO_COMPETITION_MANAGER_URL ) );
					if ( ! file_exists( PHOTO_COMPETITION_MANAGER_DIR . "/$file" ) ) {
						$missing[] = "$page: $file";
					}
				}
			}
		}

		$this->assertArrayHasKey( 'photo-competition-manager-members', $loaded, 'The Members screen loads its script.' );
		$this->assertSame( array(), $missing );
	}

	/**
	 * WordPress names a submenu page's hook after the menu's translated title.
	 * Every screen loads the same scripts and styles when "Competitions" is
	 * translated as when it isn't (#464).
	 */
	public function test_screens_load_their_assets_when_the_menu_title_is_translated(): void {
		$screen = new Admin_Screen();
		$screen->register();

		$english = $this->handles_by_page( $screen );
		add_filter(
			'gettext',
			static fn( $translation, $text ) => 'Competitions' === $text ? 'Wettbewerbe' : $translation,
			10,
			2
		);
		$translated = $this->handles_by_page( $screen );

		$this->assertContains( 'photo-competition-manager-admin-slideshow', $translated['photo-competition-manager-voting'] );
		$this->assertSame( $english, $translated );
	}

	/**
	 * The Competitions page's Open label (#437) and Voting Controls' badges are
	 * styled, and the Competitions page doesn't load Voting Controls' script
	 * to get that style.
	 */
	public function test_competitions_and_voting_controls_load_the_badge_style(): void {
		$screen = new Admin_Screen();
		$screen->register();

		$competitions = $this->plugin_assets_on( 'toplevel_page_photo-competition-manager' );
		$voting       = $this->plugin_assets_on( 'competitions_page_photo-competition-manager-voting' );

		$this->assertStringContainsString( '.photo-comp-badge-success', $competitions['css'] );
		$this->assertStringContainsString( '.photo-comp-badge-success', $voting['css'] );
		$this->assertNotContains( 'assets/js/admin-slideshow.js', $competitions['scripts'] );
	}

	/**
	 * Register the menu, then load each of its pages from nothing.
	 *
	 * @param Admin_Screen $screen Admin screen, with its hooks registered.
	 * @return array<string, array<int, string>> The queued script and style handles, by page slug.
	 */
	private function handles_by_page( Admin_Screen $screen ): array {
		global $submenu;

		$screen->register_menu();
		$pages = wp_list_pluck( $submenu['photo-competition-manager'], 2 );
		// The menu is a global other tests read too.
		unset( $submenu['photo-competition-manager'] );

		$handles = array();
		foreach ( $pages as $page ) {
			$this->plugin_assets_on( get_plugin_page_hookname( $page, 'photo-competition-manager' ) );
			$handles[ $page ] = array_merge( wp_scripts()->queue, wp_styles()->queue );
		}

		return $handles;
	}

	/**
	 * Load an admin page's assets from nothing and report the plugin's own.
	 *
	 * @param string $hook Admin page hook.
	 * @return array{css: string, scripts: array<int, string>} The loaded plugin stylesheets joined, and the plugin script paths.
	 */
	private function plugin_assets_on( string $hook ): array {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Start each screen with nothing loaded.
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Start each screen with nothing loaded.
		set_current_screen( $hook );
		do_action( 'admin_enqueue_scripts', $hook );

		$styles = wp_styles();
		$styles->all_deps( $styles->queue ); // Resolve dependencies as printing does.
		$css = '';
		foreach ( $styles->to_do as $handle ) {
			$src = (string) $styles->registered[ $handle ]->src;
			if ( str_starts_with( $src, PHOTO_COMPETITION_MANAGER_URL ) ) {
				$css .= (string) file_get_contents( PHOTO_COMPETITION_MANAGER_DIR . '/' . substr( $src, strlen( PHOTO_COMPETITION_MANAGER_URL ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
			}
		}

		$scripts = array();
		foreach ( wp_scripts()->queue as $handle ) {
			$src = (string) wp_scripts()->registered[ $handle ]->src;
			if ( str_starts_with( $src, PHOTO_COMPETITION_MANAGER_URL ) ) {
				$scripts[] = substr( $src, strlen( PHOTO_COMPETITION_MANAGER_URL ) );
			}
		}

		return array(
			'css'     => $css,
			'scripts' => $scripts,
		);
	}
}
