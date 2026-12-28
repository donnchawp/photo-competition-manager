<?php
/**
 * Workflow steps partial for the admin voting controls page.
 *
 * Reads $data keys: comp_id, category_slug, category_label,
 * total_categories, image_count, prereq_refusal, current_step,
 * next_category (as in all_categories, empty unless this one is done and another isn't),
 * steps (keyed by the step number the workflow knows them by; one with a
 * duration and start_label offers a slideshow, a live one leads the judges, and one
 * with critiques shows what the judges wrote), open_voting_hint, voting_open_here,
 * open_voting_url, close_voting_url, reset_panel (HTML, empty when Reset
 * isn't offered).
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

$is_ready = '' === $data['prereq_refusal'];
$position = 0; // The number shown, which counts only the steps listed.
?>
		<div id="focus-panel" class="postbox photo-comp-workflow-card"
			data-competition-id="<?php echo esc_attr( $data['comp_id'] ); ?>"
			data-category="<?php echo esc_attr( $data['category_slug'] ); ?>"
			data-category-label="<?php echo esc_attr( $data['category_label'] ); ?>">

			<div class="inside <?php echo ! $is_ready ? 'photo-comp-workflow-disabled' : ''; ?>">
				<?php if ( $data['total_categories'] < 2 ) : ?>
					<h2 class="photo-comp-single-category-heading">
						<?php echo esc_html( $data['category_label'] ); ?>
						<span class="photo-comp-tab-count">(<?php echo (int) $data['image_count']; ?> <?php esc_html_e( 'images', 'photo-competition-manager' ); ?>)</span>
					</h2>
				<?php endif; ?>

				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped partial HTML.
				echo $data['reset_panel'];
				?>

				<?php if ( ! $is_ready ) : ?>
					<div class="notice notice-warning inline photo-comp-prereq-notice">
						<p>
						<?php echo esc_html( $data['prereq_refusal'] ); ?>
						</p>
					</div>
				<?php endif; ?>

				<div class="photo-comp-steps">
					<?php
					foreach ( $data['steps'] as $step_num => $step ) :
						$is_completed = $data['current_step'] > $step_num;
						$is_active    = $data['current_step'] === $step_num && $is_ready;
						$is_upcoming  = $data['current_step'] < $step_num || ! $is_ready;
						$is_slideshow = 'slideshow' === $step['type'];
						++$position;
						?>
						<div class="photo-comp-step <?php echo $is_completed ? 'step-completed' : ''; ?> <?php echo $is_active ? 'step-active' : ''; ?> <?php echo $is_upcoming ? 'step-upcoming' : ''; ?>">
							<div class="step-indicator">
								<?php if ( $is_completed ) : ?>
									<span class="step-circle step-circle-done">&#10003;</span>
								<?php elseif ( $is_active ) : ?>
									<span class="step-circle step-circle-active"><?php echo (int) $position; ?></span>
								<?php else : ?>
									<span class="step-circle step-circle-upcoming"><?php echo (int) $position; ?></span>
								<?php endif; ?>
							</div>
							<div class="step-content">
								<div class="step-label">
									<?php if ( $is_completed ) : ?>
										<s><?php echo esc_html( $step['label'] ); ?></s>
									<?php else : ?>
										<?php echo esc_html( $step['label'] ); ?>
									<?php endif; ?>

									<?php // Show "Voting Open" badge on completed step 2 while voting is open. ?>
									<?php if ( 2 === $step_num && $is_completed && $data['voting_open_here'] ) : ?>
										<span class="photo-comp-badge photo-comp-badge-success"><?php esc_html_e( 'Voting Open', 'photo-competition-manager' ); ?></span>
									<?php endif; ?>
								</div>

								<?php if ( $is_active ) : ?>
									<div class="step-description"><?php echo esc_html( $step['description'] ); ?></div>
									<div class="step-actions">
										<?php if ( 'voting_open' === $step['type'] ) : ?>
											<?php if ( '' !== $data['open_voting_hint'] ) : ?>
												<button type="button" class="button" disabled title="<?php echo esc_attr( $data['open_voting_hint'] ); ?>">
													<?php esc_html_e( 'Open Voting', 'photo-competition-manager' ); ?>
												</button>
												<span class="step-hint"><?php echo esc_html( $data['open_voting_hint'] ); ?></span>
											<?php else : ?>
												<a href="<?php echo esc_url( $data['open_voting_url'] ); ?>" class="button button-primary">
													<?php esc_html_e( 'Open Voting', 'photo-competition-manager' ); ?>
												</a>
											<?php endif; ?>
										<?php elseif ( 'voting_close' === $step['type'] ) : ?>
											<a href="<?php echo esc_url( $data['close_voting_url'] ); ?>" class="button button-primary">
												<?php esc_html_e( 'Close Voting', 'photo-competition-manager' ); ?>
											</a>
										<?php endif; ?>
										<?php if ( isset( $step['duration'] ) ) : ?>
											<?php
											$is_live = 'live' === $step['type'];
											$is_main = $is_slideshow || $is_live;
											?>
											<?php if ( ! $is_main ) : ?>
												<span class="step-separator">|</span>
											<?php endif; ?>
											<button type="button" class="button <?php echo $is_main ? 'button-primary ' : ''; ?><?php echo $is_live ? 'photo-comp-start-live' : 'photo-competition-manager-start-slideshow'; ?>"
												data-competition-id="<?php echo esc_attr( $data['comp_id'] ); ?>"
												data-category="<?php echo esc_attr( $data['category_slug'] ); ?>"<?php echo empty( $step['critiques'] ) ? '' : ' data-critiques="1"'; ?>>
												<?php echo esc_html( $step['start_label'] ); ?>
												&#9654;
											</button>
											<?php if ( $is_main ) : ?>
												<span class="step-separator">|</span>
											<?php endif; ?>
											<label class="step-duration-label">
												<?php $is_live ? esc_html_e( 'Show each total for:', 'photo-competition-manager' ) : esc_html_e( 'Duration:', 'photo-competition-manager' ); ?>
												<input type="number" class="small-text photo-comp-step-duration" value="<?php echo esc_attr( $step['duration'] ); ?>" min="0" max="120" step="1" />s
											</label>
											<?php if ( $is_live ) : ?>
												<span class="step-separator">|</span>
												<a href="<?php echo esc_url( $data['close_voting_url'] ); ?>" class="button">
													<?php esc_html_e( 'Close Voting', 'photo-competition-manager' ); ?>
												</a>
											<?php endif; ?>
											<?php if ( $is_slideshow ) : ?>
												<span class="step-separator">|</span>
												<button type="button" class="button photo-comp-continue-step"
													data-competition-id="<?php echo esc_attr( $data['comp_id'] ); ?>"
													data-category="<?php echo esc_attr( $data['category_slug'] ); ?>"
													data-next-step="<?php echo esc_attr( $step_num + 1 ); ?>">
													<?php esc_html_e( 'Continue', 'photo-competition-manager' ); ?> &rarr;
												</button>
											<?php endif; ?>
										<?php endif; ?>
									</div>
								<?php elseif ( $is_upcoming && ! $is_completed ) : ?>
									<span class="step-upcoming-desc"><?php echo esc_html( $step['description'] ); ?></span>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<?php if ( ! empty( $data['next_category'] ) ) : ?>
					<?php
					$next_label = $data['next_category']['category']['label'] ?? '';
					$next_url   = add_query_arg(
						array(
							'page'  => 'photo-competition-manager-voting',
							'focus' => $data['next_category']['key'],
						),
						admin_url( 'admin.php' )
					);
					?>
					<div class="notice notice-success inline photo-comp-next-category">
						<p>
							<strong>
								<?php
								/* translators: %s: category name */
								echo esc_html( sprintf( __( '%s is done.', 'photo-competition-manager' ), $data['category_label'] ) );
								?>
							</strong>
							<?php
							/* translators: %s: category name */
							echo esc_html( sprintf( __( 'Next up: %s.', 'photo-competition-manager' ), $next_label ) );
							?>
						</p>
						<a class="button button-primary" href="<?php echo esc_url( $next_url ); ?>">
							<?php
							/* translators: %s: category name */
							echo esc_html( sprintf( __( 'Go to %s', 'photo-competition-manager' ), $next_label ) );
							?>
						</a>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
