<?php
/**
 * Slideshow container partial for the admin voting controls page.
 *
 * Takes no $data; markup is static and driven entirely by JS.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;
?>
		<div id="photo-comp-slideshow-modal" class="slideshow-display" style="display: none;">
			<div class="slideshow-image-container">
				<img src="" alt="" class="slideshow-current-image" />
				<div class="slideshow-image-info">
					<span class="image-number"></span>
					<div class="slideshow-score-info" style="display: none;">
						<div class="slide-category"></div>
						<div><?php esc_html_e( 'Total score', 'photo-competition-manager' ); ?> <span class="slide-score"></span></div>
						<div class="slide-author"></div>
					</div>
					<div class="slideshow-live-total" style="display: none;"><?php esc_html_e( 'Total score', 'photo-competition-manager' ); ?> <span class="live-total"></span></div>
				</div>
			</div>
			<div class="slideshow-critiques" hidden></div>
			<div class="slideshow-progress">
				<div class="progress-bar" style="width: 0%;"></div>
			</div>
			<div class="slideshow-judges"></div>
			<div class="slideshow-live-over" style="display: none;"><?php esc_html_e( 'That was the last image. Press Escape to finish.', 'photo-competition-manager' ); ?></div>
			<button type="button" class="slideshow-exit" aria-label="<?php esc_attr_e( 'Exit slideshow', 'photo-competition-manager' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
			<div class="slideshow-controls-overlay">
				<button type="button" class="button button-large slideshow-pause">
		<?php esc_html_e( 'Pause', 'photo-competition-manager' ); ?>
				</button>
				<button type="button" class="button button-large slideshow-resume" style="display: none;">
		<?php esc_html_e( 'Resume', 'photo-competition-manager' ); ?>
				</button>
				<button type="button" class="button button-large button-primary slideshow-stop">
		<?php esc_html_e( 'Stop Slideshow', 'photo-competition-manager' ); ?>
				</button>
			</div>
		</div>
		<?php
