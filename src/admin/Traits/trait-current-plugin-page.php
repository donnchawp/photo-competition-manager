<?php
/**
 * Which plugin admin page is showing.
 *
 * @package PhotoCompetitionManager\Admin\Traits
 */

namespace PhotoCompetitionManager\Admin\Traits;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Read the admin page from the request, for notices shown on the plugin's pages.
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
}
