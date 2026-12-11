<?php
/**
 * One list of steps for a competition taking several categories at once,
 * on the admin voting controls page.
 *
 * Reads $data keys: comp_id, judged, current_step (1 open, 2 close,
 * 3 critique), prereq_refusal, open_refusal, open_all_url, close_all_url,
 * reset_url, can_reset, categories (each: slug, label, image_count,
 * taking_votes, critiqued), left_out (labels of categories with no
 * entries), critique_duration.
 *
 * @package PhotoCompetitionManager
 * @since 0.7.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

$is_ready = '' === $data['prereq_refusal'];
$steps    = array(
	1 => array(
		'label'       => __( 'Open Voting', 'photo-competition-manager' ),
		'description' => $data['judged']
			? __( 'Judges score every category on their private links', 'photo-competition-manager' )
			: __( 'Members vote in every category on their devices', 'photo-competition-manager' ),
	),
	2 => array(
		'label'       => __( 'Close Voting', 'photo-competition-manager' ),
		'description' => __( 'Lock in votes in every category', 'photo-competition-manager' ),
	),
	3 => array(
		'label'       => __( 'Critique', 'photo-competition-manager' ),
		'description' => __( 'A manual slideshow for discussion, one category at a time, in any order', 'photo-competition-manager' ),
	),
);
?>
		<div id="focus-panel" class="postbox photo-comp-workflow-card" data-competition-id="<?php echo esc_attr( $data['comp_id'] ); ?>">
			<div class="inside <?php echo ! $is_ready ? 'photo-comp-workflow-disabled' : ''; ?>">
				<?php if ( $data['can_reset'] ) : ?>
					<a href="#" class="photo-comp-reset-toggle">
						<?php esc_html_e( 'Reset', 'photo-competition-manager' ); ?>
					</a>
					<div class="photo-comp-reset-panel" style="display: none;">
						<p><?php esc_html_e( 'Reset every category back to step 1?', 'photo-competition-manager' ); ?></p>
						<label>
							<input type="checkbox" class="photo-comp-reset-clear-votes" />
							<?php esc_html_e( 'Also clear all votes', 'photo-competition-manager' ); ?>
						</label>
						<div class="photo-comp-reset-actions">
							<a href="<?php echo esc_url( $data['reset_url'] ); ?>" class="button button-small photo-comp-reset-confirm" data-base-url="<?php echo esc_url( $data['reset_url'] ); ?>" data-clear-url="<?php echo esc_url( $data['reset_url'] . '&clear_votes=1' ); ?>">
								<?php esc_html_e( 'Reset', 'photo-competition-manager' ); ?>
							</a>
							<a href="#" class="button button-small button-link photo-comp-reset-cancel"><?php esc_html_e( 'Cancel', 'photo-competition-manager' ); ?></a>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( ! $is_ready ) : ?>
					<div class="notice notice-warning inline photo-comp-prereq-notice">
						<p><?php echo esc_html( $data['prereq_refusal'] ); ?></p>
					</div>
				<?php endif; ?>

				<div class="photo-comp-steps">
					<?php
					foreach ( $steps as $step_num => $step ) :
						$is_completed = $data['current_step'] > $step_num;
						$is_active    = $data['current_step'] === $step_num && $is_ready;
						$is_upcoming  = ! $is_completed && ! $is_active;
						?>
						<div class="photo-comp-step <?php echo $is_completed ? 'step-completed' : ''; ?> <?php echo $is_active ? 'step-active' : ''; ?> <?php echo $is_upcoming ? 'step-upcoming' : ''; ?>">
							<div class="step-indicator">
								<?php if ( $is_completed ) : ?>
									<span class="step-circle step-circle-done">&#10003;</span>
								<?php else : ?>
									<span class="step-circle <?php echo $is_active ? 'step-circle-active' : 'step-circle-upcoming'; ?>"><?php echo (int) $step_num; ?></span>
								<?php endif; ?>
							</div>
							<div class="step-content">
								<div class="step-label">
									<?php if ( $is_completed ) : ?>
										<s><?php echo esc_html( $step['label'] ); ?></s>
									<?php else : ?>
										<?php echo esc_html( $step['label'] ); ?>
									<?php endif; ?>
								</div>

								<?php if ( ! $is_active ) : ?>
									<?php if ( $is_upcoming ) : ?>
										<span class="step-upcoming-desc"><?php echo esc_html( $step['description'] ); ?></span>
									<?php endif; ?>
								<?php elseif ( 1 === $step_num ) : ?>
									<div class="step-description"><?php echo esc_html( $step['description'] ); ?></div>
									<div class="step-actions">
										<?php if ( '' !== $data['open_refusal'] ) : ?>
											<button type="button" class="button" disabled title="<?php echo esc_attr( $data['open_refusal'] ); ?>"><?php esc_html_e( 'Open Voting', 'photo-competition-manager' ); ?></button>
											<span class="step-hint"><?php echo esc_html( $data['open_refusal'] ); ?></span>
										<?php else : ?>
											<a href="<?php echo esc_url( $data['open_all_url'] ); ?>" class="button button-primary"><?php esc_html_e( 'Open Voting', 'photo-competition-manager' ); ?></a>
										<?php endif; ?>
									</div>
								<?php elseif ( 2 === $step_num ) : ?>
									<div class="step-description"><?php echo esc_html( $step['description'] ); ?></div>
									<ul class="photo-comp-category-states">
										<?php foreach ( $data['categories'] as $category ) : ?>
											<li>
												<strong><?php echo esc_html( $category['label'] ); ?></strong>
												<span class="photo-comp-tab-count">(<?php echo (int) $category['image_count']; ?>)</span>
												<?php if ( $category['taking_votes'] ) : ?>
													<span class="photo-comp-voting-dot" title="<?php esc_attr_e( 'Voting open', 'photo-competition-manager' ); ?>"></span>
												<?php endif; ?>
											</li>
										<?php endforeach; ?>
									</ul>
									<div class="step-actions">
										<a href="<?php echo esc_url( $data['close_all_url'] ); ?>" class="button button-primary"><?php esc_html_e( 'Close Voting', 'photo-competition-manager' ); ?></a>
									</div>
								<?php else : ?>
									<div class="step-description"><?php echo esc_html( $step['description'] ); ?></div>
									<label class="step-duration-label">
										<?php esc_html_e( 'Duration:', 'photo-competition-manager' ); ?>
										<input type="number" class="small-text photo-comp-step-duration" value="<?php echo esc_attr( $data['critique_duration'] ); ?>" min="0" max="120" step="1" />s
									</label>
									<ul class="photo-comp-category-states">
										<?php foreach ( $data['categories'] as $category ) : ?>
											<li>
												<strong><?php echo esc_html( $category['label'] ); ?></strong>
												<span class="photo-comp-tab-count">(<?php echo (int) $category['image_count']; ?>)</span>
												<?php if ( $category['critiqued'] ) : ?>
													<span class="photo-comp-badge photo-comp-badge-success"><?php esc_html_e( 'Critiqued', 'photo-competition-manager' ); ?></span>
												<?php else : ?>
													<button type="button" class="button button-primary button-small photo-competition-manager-start-slideshow"
														data-competition-id="<?php echo esc_attr( $data['comp_id'] ); ?>"
														data-category="<?php echo esc_attr( $category['slug'] ); ?>"
														data-category-label="<?php echo esc_attr( $category['label'] ); ?>">
														<?php esc_html_e( 'Start Critique', 'photo-competition-manager' ); ?> &#9654;
													</button>
													<button type="button" class="button button-small photo-comp-continue-step"
														data-competition-id="<?php echo esc_attr( $data['comp_id'] ); ?>"
														data-category="<?php echo esc_attr( $category['slug'] ); ?>"
														data-next-step="6">
														<?php esc_html_e( 'Done', 'photo-competition-manager' ); ?>
													</button>
												<?php endif; ?>
											</li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<?php if ( ! empty( $data['left_out'] ) ) : ?>
					<p class="description">
						<?php
						/* translators: %s: comma-separated category names */
						printf( esc_html__( 'No entries, so left out: %s', 'photo-competition-manager' ), esc_html( implode( ', ', $data['left_out'] ) ) );
						?>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
