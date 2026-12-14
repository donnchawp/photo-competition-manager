<?php
/**
 * Handle slideshow shortcode for in-person voting.
 *
 * @package PhotoCompetitionManager\Frontend
 */

namespace PhotoCompetitionManager\Frontend;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Competition_Labels;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Service\Results_Ranking;
use PhotoCompetitionManager\Service\Written_Critiques;
use PhotoCompetitionManager\Support\Competition_Settings;

/**
 * Shortcode renderer for competition slideshow presentation.
 *
 * Displays images in full-screen mode for in-person voting at meetings.
 * Automatically opens and closes voting windows for the selected category.
 *
 * @since 0.1.0
 */
class Slideshow_Shortcode {

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions_repo;

	/**
	 * Images repository.
	 *
	 * @var Images_Repository
	 */
	private $images_repo;

	/**
	 * Entries module.
	 *
	 * @var Entries
	 */
	private $entries;

	/**
	 * Competition workflow, which gives each category's entries in run order.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Results ranking, which gives the score slideshow each entry's total.
	 *
	 * @var Results_Ranking
	 */
	private $ranking;

	/**
	 * Constructor.
	 *
	 * @param Competitions_Repository|null $competitions_repo Competitions repository.
	 * @param Images_Repository|null       $images_repo       Images repository.
	 * @param Entries|null                 $entries           Entries module.
	 */
	public function __construct(
		?Competitions_Repository $competitions_repo = null,
		?Images_Repository $images_repo = null,
		?Entries $entries = null
	) {
		$this->competitions_repo = $competitions_repo ? $competitions_repo : new Competitions_Repository();
		$this->images_repo       = $images_repo ? $images_repo : new Images_Repository();
		$this->entries           = $entries ? $entries : new Entries( $this->competitions_repo, $this->images_repo );
		$this->workflow          = new Competition_Workflow( $this->competitions_repo, $this->images_repo );
		$this->ranking           = new Results_Ranking( $this->images_repo, new Votes_Repository(), new Members_Repository(), $this->competitions_repo, $this->workflow );
	}

	/**
	 * Register shortcode.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( 'competition_slideshow', array( $this, 'render' ) );
		add_action( 'wp_ajax_photo_comp_get_slideshow_images', array( $this, 'handle_get_images' ) );
		add_action( 'wp_ajax_photo_comp_get_score_slides', array( $this, 'handle_get_score_slides' ) );
		add_action( 'wp_ajax_photo_comp_slideshow_start', array( $this, 'handle_slideshow_start' ) );
		add_action( 'wp_ajax_photo_comp_slideshow_stop', array( $this, 'handle_slideshow_stop' ) );
	}

	/**
	 * Render slideshow shortcode.
	 *
	 * @param array<string, string> $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'competition' => '',
				'category'    => '',
			),
			$atts,
			'competition_slideshow'
		);

		if ( empty( $atts['competition'] ) ) {
			return '<p class="error">' . esc_html__( 'Please specify a competition slug.', 'photo-competition-manager' ) . '</p>';
		}

		if ( empty( $atts['category'] ) ) {
			return '<p class="error">' . esc_html__( 'Please specify a category slug.', 'photo-competition-manager' ) . '</p>';
		}

		$competition = $this->competitions_repo->find_by_slug( $atts['competition'] );
		if ( ! $competition ) {
			return '<p class="error">' . esc_html__( 'Competition not found.', 'photo-competition-manager' ) . '</p>';
		}

		$category = sanitize_text_field( $atts['category'] );
		$settings = Competition_Settings::parse( $competition->settings );

		// Verify category exists in competition settings.
		$category_config = Competition_Settings::find_category( $settings, $category );

		if ( ! $category_config ) {
			return '<p class="error">' . esc_html__( 'Invalid category specified.', 'photo-competition-manager' ) . '</p>';
		}

		$images = $this->workflow->in_run( $competition, $category );

		$image_data = $this->slides( $competition, $images );
		if ( empty( $image_data ) ) {
			return '<p class="notice">' . esc_html__( 'No images submitted in this category yet.', 'photo-competition-manager' ) . '</p>';
		}

		// Enqueue slideshow styles and scripts.
		$this->enqueue_assets();

		// Output slideshow interface.
		ob_start();
		$this->render_slideshow_interface( $competition, $category, $category_config['label'], $image_data, $settings, $this->workflow->run_length( $competition, $category, $images ) );
		$output = ob_get_clean();

		return $output ? $output : '';
	}

	/**
	 * Render slideshow interface.
	 *
	 * @param object               $competition    Competition object.
	 * @param string               $category       Category slug.
	 * @param string               $category_label Category label.
	 * @param array<int, array>    $image_data     Image data for JavaScript.
	 * @param array<string, mixed> $settings       Competition settings.
	 * @param int                  $total          Run positions in the category, gaps included.
	 * @return void
	 */
	private function render_slideshow_interface( object $competition, string $category, string $category_label, array $image_data, array $settings, int $total ): void {
		$nonce = wp_create_nonce( 'photo_comp_slideshow' );
		?>
		<div class="photo-comp-slideshow-container"
			data-competition-id="<?php echo esc_attr( $competition->id ); ?>"
			data-category="<?php echo esc_attr( $category ); ?>"
			data-nonce="<?php echo esc_attr( $nonce ); ?>"
			data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-images="<?php echo esc_attr( wp_json_encode( $image_data ) ); ?>"
			data-meter-type="<?php echo esc_attr( $settings['slideshow']['progress_meter_type'] ?? 'bar' ); ?>">

			<!-- Control Panel -->
			<div class="slideshow-controls">
				<h2><?php echo esc_html( ( new Competition_Labels() )->title_for_everyone( $competition ) ); ?> - <?php echo esc_html( $category_label ); ?></h2>

				<div class="control-buttons">
					<button type="button" class="button button-primary slideshow-start">
						<?php esc_html_e( 'Start Slideshow', 'photo-competition-manager' ); ?>
					</button>
					<button type="button" class="button slideshow-pause" disabled>
						<?php esc_html_e( 'Pause', 'photo-competition-manager' ); ?>
					</button>
					<button type="button" class="button slideshow-resume" disabled>
						<?php esc_html_e( 'Resume', 'photo-competition-manager' ); ?>
					</button>
					<button type="button" class="button slideshow-stop" disabled>
						<?php esc_html_e( 'Stop Slideshow', 'photo-competition-manager' ); ?>
					</button>
				</div>

				<div class="slideshow-settings">
					<label for="slideshow-interval">
						<?php esc_html_e( 'Display duration per image (seconds):', 'photo-competition-manager' ); ?>
						<input type="number" id="slideshow-interval" min="5" max="60" value="10" step="1" />
					</label>
					<p class="description">
						<?php esc_html_e( 'Note: This slideshow does not control voting. Open and close voting separately using the Voting Controls page.', 'photo-competition-manager' ); ?>
					</p>
				</div>

				<div class="slideshow-status">
					<p class="status-message"><?php esc_html_e( 'Ready to start', 'photo-competition-manager' ); ?></p>
					<p class="image-counter">
						<span class="current-image">0</span> / <span class="total-images"><?php echo esc_html( (string) $total ); ?></span>
					</p>
				</div>
			</div>

			<!-- Full-screen Display Area -->
			<div class="slideshow-display" style="display: none;">
				<div class="slideshow-image-container">
					<img src="" alt="" class="slideshow-current-image" />
					<div class="slideshow-image-info">
						<span class="image-number"></span>
					</div>
				</div>
				<div class="slideshow-progress">
					<div class="progress-bar" style="width: 0%;"></div>
				</div>
				<button type="button" class="slideshow-exit" aria-label="<?php esc_attr_e( 'Exit fullscreen', 'photo-competition-manager' ); ?>">
					<span class="dashicons dashicons-no-alt"></span>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle AJAX request to get slideshow images.
	 *
	 * @return void
	 */
	public function handle_get_images(): void {
		check_ajax_referer( 'photo_comp_admin_slideshow', 'nonce' );

		$competition = $this->managed_competition( isset( $_POST['competition_id'] ) ? absint( $_POST['competition_id'] ) : 0 );
		$category    = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';

		if ( ! $category ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'photo-competition-manager' ) ) );
		}

		$images = $this->workflow->in_run( $competition, $category );

		$image_data = $this->slides( $competition, $images );
		if ( empty( $image_data ) ) {
			wp_send_json_error( array( 'message' => __( 'No images found for this category.', 'photo-competition-manager' ) ) );
		}

		// Only the Critique slideshow asks. No other may show the room what judges wrote.
		if ( ! empty( $_POST['critiques'] ) && Written_Critiques::enabled( $competition ) ) {
			if ( ! $this->workflow->has_voting_closed( $competition, $category ) ) {
				wp_send_json_error( array( 'message' => __( 'Close voting in this category before showing its critiques.', 'photo-competition-manager' ) ) );
			}

			$critiques = ( new Written_Critiques() )->for_images( array_map( 'intval', array_column( $image_data, 'id' ) ) );
			foreach ( $image_data as $index => $slide ) {
				$image_data[ $index ]['critiques'] = $critiques[ (int) $slide['id'] ] ?? array();
			}
		}

		wp_send_json_success( array( 'images' => $image_data ) );
	}

	/**
	 * Handle AJAX request for the score slideshow's slides, refused until
	 * voting has closed in every category.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public function handle_get_score_slides(): void {
		check_ajax_referer( 'photo_comp_admin_slideshow', 'nonce' );

		$competition = $this->managed_competition( isset( $_POST['competition_id'] ) ? absint( $_POST['competition_id'] ) : 0 );

		$allowed = $this->workflow->can_show_scores( $competition );
		if ( is_wp_error( $allowed ) ) {
			wp_send_json_error( array( 'message' => $allowed->get_error_message() ) );
		}

		$slides = $this->score_slides( $competition );
		if ( empty( $slides ) ) {
			wp_send_json_error( array( 'message' => __( 'No images found for this competition.', 'photo-competition-manager' ) ) );
		}

		wp_send_json_success( array( 'images' => $slides ) );
	}

	/**
	 * The competition an AJAX request names. Ends the request with an error
	 * when the user can't manage competitions, or it doesn't exist. The
	 * caller checks the nonce first.
	 *
	 * @param int $competition_id Competition ID from the request.
	 * @return object Competition record.
	 */
	private function managed_competition( int $competition_id ): object {
		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'photo-competition-manager' ) ) );
		}

		$competition = $this->competitions_repo->find( $competition_id );
		if ( ! $competition ) {
			wp_send_json_error( array( 'message' => __( 'Competition not found.', 'photo-competition-manager' ) ) );
		}

		return $competition;
	}

	/**
	 * Every category's slides with their total scores: category by category,
	 * grade by grade as on the results page, and in run order within a grade.
	 *
	 * Ungraded entries are left out, as they are of the results page. In an
	 * interclub competition each slide names the image's club, never its
	 * photographer. In any other competition nobody is named.
	 *
	 * @param object $competition Competition record.
	 * @return array<int, array{id: int, url: string, random_number: int, position: int, score: int, category: string, grade: string, author?: string}>
	 */
	private function score_slides( object $competition ): array {
		$settings  = Competition_Settings::parse( $competition->settings );
		$interclub = $settings['interclub']['enabled'];
		$labels    = new Competition_Labels();
		$slides    = array();

		foreach ( Competition_Settings::get_categories( $settings ) as $category ) {
			$in_run = array_column( $this->slides( $competition, $this->workflow->in_run( $competition, $category['slug'] ) ), null, 'id' );

			foreach ( $this->ranking->rank_category( (int) $competition->id, $category['slug'] ) as $group ) {
				if ( $group['ungraded'] ) {
					continue;
				}

				$results = array();
				foreach ( $group['entries'] as $entry ) {
					if ( $entry['image'] ) {
						$results[ (int) $entry['image']->id ] = $entry;
					}
				}

				foreach ( array_intersect_key( $in_run, $results ) as $id => $slide ) {
					$slide['score']    = $results[ $id ]['total_score'];
					$slide['category'] = $category['label'];
					$slide['grade']    = $group['label'];

					if ( $interclub ) {
						$slide['author'] = $labels->member_name( $results[ $id ]['member'] );
					}

					$slides[] = $slide;
				}
			}
		}

		return $slides;
	}

	/**
	 * The slides for a category's entries, leaving out any whose image is missing.
	 *
	 * @param object        $competition Competition record.
	 * @param array<object> $images      Entry records, in run order.
	 * @return array<int, array{id: int, url: string, random_number: int, position: int}>
	 */
	private function slides( object $competition, array $images ): array {
		$slides = array();
		foreach ( $images as $image ) {
			$url = $this->entries->public_urls( $competition, $image )['full'];
			if ( '' !== $url ) {
				$slides[] = array(
					'id'            => $image->id,
					'url'           => $url,
					'random_number' => $image->random_number,
					'position'      => (int) $image->run_position,
				);
			}
		}

		return $slides;
	}

	/**
	 * Enqueue slideshow assets.
	 *
	 * @return void
	 */
	private function enqueue_assets(): void {
		wp_enqueue_style(
			'photo-competition-manager-slideshow',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/css/slideshow.css',
			array(),
			PHOTO_COMPETITION_MANAGER_VERSION
		);

		wp_enqueue_script(
			'photo-competition-manager-slideshow',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/js/slideshow.js',
			array( 'jquery' ),
			PHOTO_COMPETITION_MANAGER_VERSION,
			true
		);
	}

	/**
	 * Handle AJAX request to start slideshow.
	 *
	 * Note: This does NOT open voting. Admin must manually open voting
	 * using the "Open Voting" button on the Voting Controls page.
	 *
	 * @return void
	 */
	public function handle_slideshow_start(): void {
		check_ajax_referer( 'photo_comp_slideshow', 'nonce' );

		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'photo-competition-manager' ) ) );
		}

		$competition_id = isset( $_POST['competition_id'] ) ? absint( $_POST['competition_id'] ) : 0;
		$category       = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';

		if ( ! $competition_id || ! $category ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'photo-competition-manager' ) ) );
		}

		$competition = $this->competitions_repo->find( $competition_id );
		if ( ! $competition ) {
			wp_send_json_error( array( 'message' => __( 'Competition not found.', 'photo-competition-manager' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Slideshow started.', 'photo-competition-manager' ) ) );
	}

	/**
	 * Handle AJAX request to stop slideshow.
	 *
	 * Note: This does NOT control voting. Admin must use the Voting Controls page
	 * to open or close voting independently.
	 *
	 * @return void
	 */
	public function handle_slideshow_stop(): void {
		check_ajax_referer( 'photo_comp_slideshow', 'nonce' );

		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'photo-competition-manager' ) ) );
		}

		$competition_id = isset( $_POST['competition_id'] ) ? absint( $_POST['competition_id'] ) : 0;
		$category       = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';

		if ( ! $competition_id || ! $category ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'photo-competition-manager' ) ) );
		}

		$competition = $this->competitions_repo->find( $competition_id );
		if ( ! $competition ) {
			wp_send_json_error( array( 'message' => __( 'Competition not found.', 'photo-competition-manager' ) ) );
		}

		wp_send_json_success(
			array(
				'message' => __( 'Slideshow stopped.', 'photo-competition-manager' ),
			)
		);
	}
}
