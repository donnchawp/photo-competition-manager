<?php
/**
 * Shared helper functions.
 *
 * @package PhotoCompetitionManager\Support
 */

namespace PhotoCompetitionManager\Support;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Format a competition slug.
 *
 * @param string $label Raw competition label.
 * @return string
 */
function format_slug( string $label ): string {
	$slug = strtolower( trim( preg_replace( '/[^a-zA-Z0-9]+/', '-', $label ), '-' ) );

	return ! empty( $slug ) ? $slug : 'competition';
}

/**
 * Sanitize a value for CSV output to prevent formula injection.
 *
 * Prevents CSV formula injection by prefixing values that start with
 * potentially dangerous characters (=, +, -, @, \t, \r) with a single quote.
 *
 * @param mixed $value The value to sanitize.
 * @return mixed The sanitized value.
 * @since 0.1.0
 */
function sanitize_csv_value( $value ) {
	// Handle non-string values.
	if ( ! is_string( $value ) ) {
		return $value;
	}

	// Check if value starts with a dangerous character.
	if ( preg_match( '/^[=+\-@\t\r]/', $value ) ) {
		return "'" . $value;
	}

	return $value;
}

/**
 * Sanitize an array of values for CSV output.
 *
 * @param array<mixed> $row Array of values to sanitize.
 * @return array<mixed> Sanitized array.
 * @since 0.1.0
 */
function sanitize_csv_row( array $row ): array {
	return array_map( __NAMESPACE__ . '\sanitize_csv_value', $row );
}

/**
 * Get a UTC timestamp in MySQL datetime format.
 *
 * All timestamps should be stored in UTC. Use wp_date() for display
 * to convert to the site's configured timezone.
 *
 * @param int $offset_seconds Optional offset in seconds. Positive for future, negative for past.
 * @return string UTC datetime in 'Y-m-d H:i:s' format.
 * @since 0.1.0
 */
function utc_time( int $offset_seconds = 0 ): string {
	return gmdate( 'Y-m-d H:i:s', time() + $offset_seconds );
}

/**
 * Whether a path is a file PHP received in an HTTP POST upload.
 *
 * Refusing anything else stops a request from pointing an upload handler at a
 * file already on the server.
 *
 * @since 0.5.0
 *
 * @param string $path Temporary path from a $_FILES entry.
 * @return bool
 */
function is_http_upload( string $path ): bool {
	/**
	 * Filters whether a path counts as an HTTP POST upload.
	 *
	 * Exists so tests and the Playground seed (scripts/playground/seed.php)
	 * can pass temp files as uploads. Returning true in production turns off
	 * a security check.
	 *
	 * @since 0.5.0
	 *
	 * @param bool   $is_upload Whether is_uploaded_file() accepts the path.
	 * @param string $path      Temporary path from a $_FILES entry.
	 */
	return (bool) apply_filters( 'photo_competition_manager_is_uploaded_file', is_uploaded_file( $path ), $path );
}

/**
 * Format a stored UTC datetime as a date in the site's date format and timezone.
 *
 * @since 0.4.0
 *
 * @param string|null $utc_datetime UTC datetime in 'Y-m-d H:i:s' format, or null.
 * @return string The formatted date, or '' when there is no datetime.
 */
function format_site_date( ?string $utc_datetime ): string {
	if ( empty( $utc_datetime ) ) {
		return '';
	}

	return wp_date( get_option( 'date_format' ), strtotime( $utc_datetime ) );
}

/**
 * The site name as typed. WordPress saves it HTML-escaped, so it's decoded
 * here: a plain-text email subject can use it as it is, and HTML escapes it
 * like any other text.
 *
 * @since 0.7.0
 *
 * @return string
 */
function site_name(): string {
	return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
}

/**
 * A list of image numbers as a message names them, e.g. "#4, #7".
 *
 * @since 0.8.0
 *
 * @param array<int|string> $numbers Image numbers.
 * @return string
 */
function image_number_list( array $numbers ): string {
	return implode( ', ', array_map( fn( $number ) => '#' . $number, $numbers ) );
}

/**
 * Sign the payload of a link's key, with the site's salts. The signature is
 * only good for one purpose, and only on this site: sites on a network share
 * the salts, so the site's ID is signed too.
 *
 * Changing this stops every link already sent from working.
 *
 * @since 0.7.0
 *
 * @param string $purpose What the link is for, e.g. 'photocomp-unsubscribe'.
 * @param string $payload What the key carries.
 * @return string
 */
function sign_for_site( string $purpose, string $payload ): string {
	return hash_hmac( 'sha256', $purpose . '|' . get_current_blog_id() . '|' . $payload, wp_salt( 'auth' ) );
}

/**
 * Render a template partial under src/templates/ to a string.
 *
 * The partial receives a single variable, $data (array), in scope and is
 * responsible for its own output escaping.
 *
 * @since 0.4.0
 *
 * @param string               $relative Partial path relative to src/templates/, e.g. 'email/results-table.php'.
 * @param array<string, mixed> $data     View data available to the partial as $data.
 * @return string Rendered HTML.
 */
function render_template( string $relative, array $data = array() ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The included partial reads $data.
	ob_start();
	try {
		include PHOTO_COMPETITION_MANAGER_DIR . '/templates/' . ltrim( $relative, '/' );
	} finally {
		$html = ob_get_clean();
	}
	return (string) $html;
}
