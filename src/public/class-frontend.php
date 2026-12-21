<?php
/**
 * Registers public-facing shortcodes and assets.
 *
 * @package PhotoCompetitionManager\Frontend
 */

namespace PhotoCompetitionManager\Frontend;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Coordinate public functionality (shortcodes and styles).
 *
 * @since 0.1.0
 */
class Frontend {

	/**
	 * Handle of the public stylesheet.
	 *
	 * @since 0.8.0
	 */
	const STYLE_HANDLE = 'photo-competition-manager-frontend';

	/**
	 * Upload shortcode handler.
	 *
	 * @var Upload_Shortcode|null
	 */
	private $upload_shortcode;

	/**
	 * Voting shortcode handler.
	 *
	 * @var Voting_Shortcode|null
	 */
	private $voting_shortcode;

	/**
	 * Results shortcode handler.
	 *
	 * @var Results_Shortcode|null
	 */
	private $results_shortcode;

	/**
	 * Top 3 shortcode handler.
	 *
	 * @var Top3_Shortcode|null
	 */
	private $top3_shortcode;

	/**
	 * Slideshow shortcode handler.
	 *
	 * @var Slideshow_Shortcode|null
	 */
	private $slideshow_shortcode;

	/**
	 * Member page shortcode handler.
	 *
	 * @var Member_Page_Shortcode|null
	 */
	private $member_page_shortcode;

	/**
	 * Past competitions shortcode handler.
	 *
	 * @var Archive_Shortcode|null
	 */
	private $archive_shortcode;

	/**
	 * Attach public hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Register upload shortcode.
		$this->upload_shortcode = new Upload_Shortcode();
		$this->upload_shortcode->register();

		// Register voting shortcode.
		$this->voting_shortcode = new Voting_Shortcode();
		$this->voting_shortcode->register();

		// Register results shortcode.
		$this->results_shortcode = new Results_Shortcode();
		$this->results_shortcode->register();

		// Register top 3 shortcode.
		$this->top3_shortcode = new Top3_Shortcode();
		$this->top3_shortcode->register();

		// Register slideshow shortcode.
		$this->slideshow_shortcode = new Slideshow_Shortcode();
		$this->slideshow_shortcode->register();

		// Register member page shortcode.
		$this->member_page_shortcode = new Member_Page_Shortcode();
		$this->member_page_shortcode->register();

		// Register past competitions shortcode, with its permalinks.
		$this->archive_shortcode = new Archive_Shortcode();
		$this->archive_shortcode->register();

		( new Registration_Shortcode() )->register();
		( new Unsubscribe_Page() )->register();

		// Enqueue frontend styles.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		// A shortcode outside the page content (widget, block template, page builder) still needs the stylesheet; it then prints in the footer.
		add_filter( 'pre_do_shortcode_tag', array( $this, 'enqueue_for_shortcode' ), 10, 2 );
	}

	/**
	 * Register the public stylesheet; pages that show the plugin's output enqueue it.
	 *
	 * @return void
	 */
	public function enqueue_styles(): void {
		wp_register_style(
			self::STYLE_HANDLE,
			PHOTO_COMPETITION_MANAGER_URL . 'assets/css/frontend.css',
			array(),
			PHOTO_COMPETITION_MANAGER_VERSION
		);

		if ( $this->page_shows_a_shortcode() ) {
			wp_enqueue_style( self::STYLE_HANDLE );
		}
	}

	/**
	 * Enqueue the stylesheet when one of the plugin's shortcodes is about to render.
	 *
	 * @since 0.8.0
	 *
	 * @param false|string $output Output to short-circuit the shortcode with; passed through.
	 * @param string       $tag    Shortcode being rendered.
	 * @return false|string
	 */
	public function enqueue_for_shortcode( $output, $tag ) {
		if ( in_array( $tag, self::shortcodes(), true ) ) {
			wp_enqueue_style( self::STYLE_HANDLE );
		}

		return $output;
	}

	/**
	 * Whether the page being shown has one of the plugin's shortcodes in its content.
	 *
	 * @return bool
	 */
	private function page_shows_a_shortcode(): bool {
		$post = get_queried_object();
		if ( ! is_singular() || ! $post instanceof \WP_Post ) {
			return false;
		}

		foreach ( self::shortcodes() as $tag ) {
			if ( has_shortcode( $post->post_content, $tag ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The shortcodes this plugin registered: those handled by a class in this namespace.
	 *
	 * @return string[]
	 */
	private static function shortcodes(): array {
		global $shortcode_tags;

		$tags = array();
		foreach ( $shortcode_tags as $tag => $callback ) {
			if ( is_array( $callback ) && is_object( $callback[0] ) && 0 === strpos( get_class( $callback[0] ), __NAMESPACE__ . '\\' ) ) {
				$tags[] = $tag;
			}
		}

		return $tags;
	}
}
