<?php
/**
 * The page an unsubscribe link opens.
 *
 * @package PhotoCompetitionManager\Frontend
 */

namespace PhotoCompetitionManager\Frontend;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Service\Unsubscribe_Link;

use function PhotoCompetitionManager\Support\site_name;

/**
 * Stops announcements for the member whose link it is, with no login. It's a
 * page of its own, not a shortcode, so the links in announcements work without
 * the club making a page for them.
 *
 * Opening it changes nothing, since mail scanners open links. Announcements
 * stop when its button is pressed, or when a mail app posts the one-click
 * unsubscribe its List-Unsubscribe-Post header offers.
 *
 * @since 0.7.0
 */
class Unsubscribe_Page {

	/**
	 * Unsubscribe links.
	 *
	 * @var Unsubscribe_Link
	 */
	private $link;

	/**
	 * Who gets announcements.
	 *
	 * @var Announcements
	 */
	private $announcements;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->link          = new Unsubscribe_Link();
		$this->announcements = new Announcements();
	}

	/**
	 * Attach hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Before redirect_canonical(), which could redirect the link elsewhere.
		add_action( 'template_redirect', array( $this, 'maybe_serve' ), 0 );
	}

	/**
	 * Serve the page when the request is for it.
	 *
	 * @return void
	 */
	public function maybe_serve(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The key is its own authentication.
		$key = isset( $_GET[ Unsubscribe_Link::QUERY_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ Unsubscribe_Link::QUERY_ARG ] ) ) : null;
		if ( null === $key ) {
			return;
		}

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- DONOTCACHEPAGE is a WP Super Cache constant.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		status_header( 200 );
		nocache_headers();
		send_frame_options_header();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );

		echo $this->respond( $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it's built.
		exit;
	}

	/**
	 * Stop announcements if the request asks to, and say where things stand.
	 *
	 * @since 0.7.0
	 *
	 * @param string $key Key from the link.
	 * @return string The page.
	 */
	public function respond( string $key ): string {
		$member = $this->link->member( $key );
		if ( ! $member ) {
			status_header( 403 );
			return $this->page( array( __( "This link isn't valid.", 'photo-competition-manager' ) ) );
		}

		$nonce_action = 'photo_comp_unsubscribe_' . (int) $member->id;
		$nonce        = isset( $_POST['photo_comp_unsubscribe_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['photo_comp_unsubscribe_nonce'] ) ) : '';
		$pressed      = '' !== $nonce && wp_verify_nonce( $nonce, $nonce_action );
		// A mail app's own unsubscribe button posts this (RFC 8058). It never saw the page, so it has no nonce: the key authorises it.
		$one_click = isset( $_POST['List-Unsubscribe'] ) && 'One-Click' === $_POST['List-Unsubscribe'];

		$intro = __( "We'll stop telling you about competitions before they open. You'll still get other emails, such as upload links, voting links and results.", 'photo-competition-manager' );

		if ( ( $pressed || $one_click ) && ! $this->announcements->set( $member, false ) ) {
			status_header( 500 );
			return $this->page( array( __( "That couldn't be saved. Please try again.", 'photo-competition-manager' ), $intro ), $nonce_action );
		}

		if ( $this->announcements->stopped( $member ) ) {
			return $this->page(
				array(
					__( "You won't get any more emails about future competitions.", 'photo-competition-manager' ),
					__( "You'll still get other emails, such as upload links, voting links and results.", 'photo-competition-manager' ),
				)
			);
		}

		if ( '' !== $nonce ) {
			return $this->page( array( __( 'This page was open for too long, so nothing has changed yet. Please press the button again.', 'photo-competition-manager' ), $intro ), $nonce_action );
		}

		return $this->page( array( $intro ), $nonce_action );
	}

	/**
	 * The whole page.
	 *
	 * @param string[] $paragraphs   What it says, unescaped.
	 * @param string   $nonce_action Nonce action for the form with the button, or '' for no form.
	 * @return string
	 */
	private function page( array $paragraphs, string $nonce_action = '' ): string {
		( new Frontend() )->enqueue_styles();

		$site_name = site_name();
		$heading   = __( 'Emails about future competitions', 'photo-competition-manager' );

		ob_start();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( $heading . ' - ' . $site_name ); ?></title>
		<?php wp_print_styles( 'photo-competition-manager-frontend' ); ?>
</head>
<body class="photo-comp-unsubscribe-page">
	<main class="photo-comp-unsubscribe">
		<p><?php echo esc_html( $site_name ); ?></p>
		<h1><?php echo esc_html( $heading ); ?></h1>
		<?php foreach ( $paragraphs as $paragraph ) : ?>
			<p><?php echo esc_html( $paragraph ); ?></p>
		<?php endforeach; ?>
		<?php if ( '' !== $nonce_action ) : ?>
			<form method="post" class="photo-comp-form">
				<?php wp_nonce_field( $nonce_action, 'photo_comp_unsubscribe_nonce', false ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Stop emails about future competitions', 'photo-competition-manager' ); ?></button>
			</form>
		<?php endif; ?>
	</main>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}
}
