<?php
/**
 * Warning partial above a competition's Settings and Entrants tabs, shown
 * once it has entries: changing its settings now can disrupt it.
 *
 * Reads $data['finalised'] (bool): whether its entries are finalised, for the
 * stronger wording, and $data['finalise_url'] (string): its Finalise entries
 * page while finalising can still be undone, for the "Undo finalising" link,
 * or '' once voting has started.
 *
 * Pure function of $data — reaches into no controller/trait state.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

echo '<div class="notice notice-warning inline"><p><strong>';
if ( '' !== $data['finalise_url'] ) {
	printf(
		/* translators: 1: opening link tag to the Finalise entries page, 2: closing link tag */
		esc_html__( 'This competition\'s entries are finalised. Changing its settings now can make the printed run order, the ballot and the results disagree. %1$sUndo finalising%2$s first if you need to change it.', 'photo-competition-manager' ),
		'<a href="' . esc_url( $data['finalise_url'] ) . '">',
		'</a>'
	);
} elseif ( $data['finalised'] ) {
	esc_html_e( 'This competition\'s entries are finalised and voting has started. Changing its settings now can make the ballot and the results disagree.', 'photo-competition-manager' );
} else {
	esc_html_e( 'This competition has entries. Changing its settings now can disrupt it.', 'photo-competition-manager' );
}
echo '</strong></p></div>';
