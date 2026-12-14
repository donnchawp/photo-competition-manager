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
}
