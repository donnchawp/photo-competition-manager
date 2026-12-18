<?php
/**
 * The competition progress guide at the top of Voting Controls: the row of
 * steps, with what to do next under it.
 *
 * Reads $data keys: steps (list of {number, name, state, detail}), next,
 * button ({label, url} or null), finalise ({label, url} or null), hide_url.
 * A step's state is done, current, todo, optional or skipped.
 *
 * Pure function of $data — reaches into no controller/trait state.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.
$state_labels = array(
	'done'     => __( 'Done', 'photo-competition-manager' ),
	'current'  => __( 'Current step', 'photo-competition-manager' ),
	'todo'     => __( 'To do', 'photo-competition-manager' ),
	'optional' => __( 'Optional', 'photo-competition-manager' ),
	'skipped'  => __( 'Skipped', 'photo-competition-manager' ),
);
?>
<div class="photo-comp-progress">
	<a class="photo-comp-progress-toggle" href="<?php echo esc_url( $data['hide_url'] ); ?>"><?php esc_html_e( 'Hide', 'photo-competition-manager' ); ?></a>
	<ol class="photo-comp-progress-steps">
		<?php foreach ( $data['steps'] as $step ) : ?>
			<li class="photo-comp-progress-step is-<?php echo esc_attr( $step['state'] ); ?>"<?php echo 'current' === $step['state'] ? ' aria-current="step"' : ''; ?>>
				<?php
				if ( 'done' === $step['state'] ) {
					$dot = '<span class="dashicons dashicons-yes"></span>';
				} elseif ( 'skipped' === $step['state'] ) {
					$dot = '<span class="dashicons dashicons-minus"></span>';
				} else {
					$dot = (string) (int) $step['number'];
				}
				?>
				<span class="photo-comp-progress-dot" aria-hidden="true"><?php echo $dot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup or an integer. ?></span>
				<span class="photo-comp-progress-name"><?php echo esc_html( $step['name'] ); ?></span>
				<span class="screen-reader-text"><?php echo esc_html( $state_labels[ $step['state'] ] ?? '' ); ?></span>
				<span class="photo-comp-progress-detail"><?php echo esc_html( $step['detail'] ); ?></span>
			</li>
		<?php endforeach; ?>
	</ol>
	<div class="photo-comp-progress-next">
		<p><strong><?php esc_html_e( 'Next:', 'photo-competition-manager' ); ?></strong> <?php echo esc_html( $data['next'] ); ?></p>
		<?php if ( ! empty( $data['finalise'] ) ) : ?>
			<a class="button" href="<?php echo esc_url( $data['finalise']['url'] ); ?>"><?php echo esc_html( $data['finalise']['label'] ); ?></a>
		<?php endif; ?>
		<?php if ( ! empty( $data['button'] ) ) : ?>
			<a class="button button-primary" href="<?php echo esc_url( $data['button']['url'] ); ?>"><?php echo esc_html( $data['button']['label'] ); ?></a>
		<?php endif; ?>
	</div>
</div>
