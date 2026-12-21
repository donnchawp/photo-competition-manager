<?php
/**
 * The screen that asks the admin to type a competition's name before it's
 * deleted or its voting is reset.
 *
 * Reads $data keys: found (bool), action ('delete' or 'reset_votes'),
 * nothing_to_do (bool: voting hasn't started, so there's nothing to reset),
 * name (the name to type), form_url, nonce_action, dashboard_url.
 *
 * @package PhotoCompetitionManager
 * @since 0.8.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.
$is_delete = 'delete' === $data['action'];
$heading   = $is_delete ? __( 'Delete Competition', 'photo-competition-manager' ) : __( 'Reset Voting', 'photo-competition-manager' );
$name_html = '<strong>' . esc_html( $data['name'] ) . '</strong>';
$with_name = static fn( string $format ): string => wp_kses( sprintf( $format, $name_html ), array( 'strong' => array() ) );
?>
<div class="wrap">
	<h1><?php echo esc_html( $heading ); ?></h1>

	<?php if ( ! $data['found'] ) : ?>
		<p><?php esc_html_e( 'Competition not found. Return to the list and try again.', 'photo-competition-manager' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( $data['dashboard_url'] ); ?>"><?php esc_html_e( 'Back to competitions', 'photo-competition-manager' ); ?></a></p>
	<?php elseif ( $data['nothing_to_do'] ) : ?>
		<div class="notice notice-warning inline">
			<p>
				<?php
				/* translators: %s: competition name */
				echo $with_name( __( 'Voting hasn\'t started in %s, so there\'s nothing to reset.', 'photo-competition-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in $with_name.
				?>
			</p>
		</div>
		<p><a class="button" href="<?php echo esc_url( $data['dashboard_url'] ); ?>"><?php esc_html_e( 'Back to competitions', 'photo-competition-manager' ); ?></a></p>
	<?php else : ?>
		<p>
			<?php
			$intro = $is_delete
				/* translators: %s: competition name */
				? __( 'This permanently deletes %s, with its entries and their images, its votes and its voting links. It can\'t be undone.', 'photo-competition-manager' )
				/* translators: %s: competition name */
				: __( 'This puts every category of %s back to step 1 of voting.', 'photo-competition-manager' );
			echo $with_name( $intro ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in $with_name.
			?>
		</p>

		<form method="post" action="<?php echo esc_url( $data['form_url'] ); ?>">
			<?php wp_nonce_field( $data['nonce_action'] ); ?>
			<input type="hidden" name="photo_competition_action" value="<?php echo esc_attr( $data['action'] ); ?>" />

			<?php if ( ! $is_delete ) : ?>
				<p>
					<label>
						<input type="checkbox" name="keep_votes" value="1" checked="checked" />
						<?php esc_html_e( 'Keep the votes. Untick to also delete every vote, judges\' unsaved scores, the voting links, and the awards that aren\'t locked.', 'photo-competition-manager' ); ?>
					</label>
				</p>
			<?php endif; ?>

			<p>
				<label for="photo-comp-confirm-name">
					<?php
					/* translators: %s: competition name */
					echo $with_name( __( 'To confirm, type the competition\'s name, %s:', 'photo-competition-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in $with_name.
					?>
				</label><br />
				<input type="text" id="photo-comp-confirm-name" name="confirm_name" class="regular-text" autocomplete="off" spellcheck="false" required />
			</p>

			<p>
				<button type="submit" class="button <?php echo $is_delete ? 'button-link-delete' : 'button-primary'; ?>"><?php echo esc_html( $heading ); ?></button>
				<a class="button" href="<?php echo esc_url( $data['dashboard_url'] ); ?>"><?php esc_html_e( 'Cancel', 'photo-competition-manager' ); ?></a>
			</p>
		</form>
	<?php endif; ?>
</div>
