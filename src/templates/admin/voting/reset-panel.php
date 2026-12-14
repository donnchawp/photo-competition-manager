<?php
/**
 * The Reset link and its confirmation panel on the admin voting controls
 * page, for a category or for a whole competition.
 *
 * Reads $data keys: reset_url, question (escaped HTML), clear_label.
 *
 * @package PhotoCompetitionManager
 * @since 0.7.0
 */

defined( 'ABSPATH' ) || exit;
?>
				<a href="#" class="photo-comp-reset-toggle">
					<?php esc_html_e( 'Reset', 'photo-competition-manager' ); ?>
				</a>
				<div class="photo-comp-reset-panel" style="display: none;">
					<p><?php echo wp_kses( $data['question'], array( 'strong' => array() ) ); ?></p>
					<label>
						<input type="checkbox" class="photo-comp-reset-clear-votes" />
						<?php echo esc_html( $data['clear_label'] ); ?>
					</label>
					<div class="photo-comp-reset-actions">
						<a href="<?php echo esc_url( $data['reset_url'] ); ?>" class="button button-small photo-comp-reset-confirm" data-base-url="<?php echo esc_url( $data['reset_url'] ); ?>" data-clear-url="<?php echo esc_url( $data['reset_url'] . '&clear_votes=1' ); ?>">
							<?php esc_html_e( 'Reset', 'photo-competition-manager' ); ?>
						</a>
						<a href="#" class="button button-small button-link photo-comp-reset-cancel"><?php esc_html_e( 'Cancel', 'photo-competition-manager' ); ?></a>
					</div>
				</div>
