<?php
/**
 * Which plugin admin page is showing.
 *
 * @package PhotoCompetitionManager\Admin\Traits
 */

namespace PhotoCompetitionManager\Admin\Traits;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Tell which plugin admin page is showing, from the request or from the page's hook.
 *
 * @since 0.8.0
 */
trait Current_Plugin_Page {

	/**
	 * The admin page showing, from the request.
	 *
	 * @return string The page's slug, or '' when there's none.
	 */
	private static function page(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which page is showing.
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	}

	/**
	 * Whether a page slug is one of the plugin's admin pages.
	 *
	 * @param string $page The page's slug.
	 * @return bool
	 */
	private static function is_plugin_page( string $page ): bool {
		return str_starts_with( $page, 'photo-competition-manager' );
	}

	/**
	 * Whether an admin page hook is the one for a page in the plugin's menu.
	 *
	 * WordPress starts a submenu page's hook with the menu's title, which is
	 * translated, so only the page's slug at the end can be compared.
	 *
	 * @param string $hook Admin page hook, as admin_enqueue_scripts passes it.
	 * @param string $page The page's slug.
	 * @return bool
	 */
	private static function is_page_hook( string $hook, string $page ): bool {
		return str_ends_with( $hook, "_page_$page" );
	}
}
