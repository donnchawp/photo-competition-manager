<?php
/**
 * Finalise entries screen partial: the entrants, the Finalise or Undo
 * button, and the run order, one category to a printed page.
 *
 * Reads $data['competition'] (row, or null when not found), and with one:
 * $data['title'], $data['uploads_closed'], $data['finalised'],
 * $data['can_finalise'] (true or WP_Error), $data['can_undo'] (bool),
 * $data['has_fee'], $data['entrants'] (arrays with member_id, name, grade,
 * counts by category slug, can_toggle, paid and left_out: whether their
 * entries aren't judged), $data['judged_entries'] and
 * $data['judged_entrants']: how many entries and entrants are judged,
 * $data['left_out'] (the entrant rows with entries left out),
 * $data['left_out_entries'] (how many entries those rows leave out),
 * $data['categories'], $data['filter'], $data['run'] (sections with label
 * and rows of position, number: the image number voters see, thumb, by, gap), $data['page'],
 * $data['nonce_action'] and $data['action_url'].
 *
 * Pure function of $data — reaches into no controller/trait state.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

echo '<div class="wrap photo-comp-finalise">';

if ( ! $data['competition'] ) {
	echo '<h1>' . esc_html__( 'Finalise entries', 'photo-competition-manager' ) . '</h1>';
	echo '<p>' . esc_html__( 'Competition not found.', 'photo-competition-manager' ) . '</p>';
	echo '</div>';
	return;
}

$competition_id = (int) $data['competition']->id;

/* translators: %s: competition title */
echo '<h1>' . esc_html( sprintf( __( 'Finalise entries: %s', 'photo-competition-manager' ), $data['title'] ) ) . '</h1>';

if ( ! $data['uploads_closed'] ) {
	echo '<p class="photo-comp-no-print">' . esc_html__( 'Entries can be finalised once uploads close. Finalising fixes which entries are judged and the order they\'re shown in, so prints can be sorted and numbered to match.', 'photo-competition-manager' ) . '</p>';
	echo '</div>';
	return;
}

if ( $data['entrants'] ) {
	echo '<h2 class="photo-comp-no-print">' . esc_html__( 'Entrants', 'photo-competition-manager' ) . '</h2>';
	echo '<table class="widefat striped photo-comp-no-print"><thead><tr>';
	echo '<th>' . esc_html__( 'Entrant', 'photo-competition-manager' ) . '</th>';
	echo '<th>' . esc_html__( 'Grade', 'photo-competition-manager' ) . '</th>';
	foreach ( $data['categories'] as $category ) {
		echo '<th>' . esc_html( $category['label'] ) . '</th>';
	}
	if ( $data['has_fee'] ) {
		echo '<th>' . esc_html__( 'Entry fee', 'photo-competition-manager' ) . '</th>';
	}
	echo '</tr></thead><tbody>';

	foreach ( $data['entrants'] as $entrant ) {
		echo '<tr><td>' . esc_html( $entrant['name'] ) . '</td><td>' . esc_html( $entrant['grade'] ) . '</td>';
		foreach ( $data['categories'] as $category ) {
			echo '<td>' . esc_html( (string) ( $entrant['counts'][ $category['slug'] ] ?? 0 ) ) . '</td>';
		}

		if ( $data['has_fee'] ) {
			echo '<td>';
			if ( $entrant['can_toggle'] ) {
				echo '<form method="post" action="' . esc_url( $data['action_url'] ) . '">';
				wp_nonce_field( $data['nonce_action'], 'photo_comp_finalise_nonce' );
				echo '<input type="hidden" name="photo_competition_action" value="finalise_set_paid" />';
				echo '<input type="hidden" name="competition_id" value="' . esc_attr( (string) $competition_id ) . '" />';
				echo '<input type="hidden" name="member_id" value="' . esc_attr( (string) $entrant['member_id'] ) . '" />';
				echo '<input type="hidden" name="paid" value="' . ( $entrant['paid'] ? '0' : '1' ) . '" />';
				echo $entrant['paid'] ? esc_html__( 'Paid', 'photo-competition-manager' ) : '<strong>' . esc_html__( 'Unpaid', 'photo-competition-manager' ) . '</strong>';
				echo ' <button type="submit" class="button-link">' . ( $entrant['paid'] ? esc_html__( 'Mark unpaid', 'photo-competition-manager' ) : esc_html__( 'Mark paid', 'photo-competition-manager' ) ) . '</button>';
				echo '</form>';
			} else {
				echo '&mdash;';
			}
			if ( $entrant['left_out'] ) {
				echo '<br /><strong>' . ( $data['finalised'] && $entrant['paid']
					? esc_html__( 'Paid after finalising, so left out. Undo finalising to include them.', 'photo-competition-manager' )
					: esc_html__( 'Left out: unpaid', 'photo-competition-manager' ) ) . '</strong>';
			}
			echo '</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}

if ( ! $data['finalised'] ) {
	echo '<p class="photo-comp-no-print">' . esc_html(
		sprintf(
			/* translators: 1: number of entries, such as "3 entries", 2: number of entrants, such as "2 entrants" */
			__( '%1$s from %2$s will be finalised.', 'photo-competition-manager' ),
			/* translators: %d: number of entries */
			sprintf( _n( '%d entry', '%d entries', $data['judged_entries'], 'photo-competition-manager' ), $data['judged_entries'] ),
			/* translators: %d: number of entrants */
			sprintf( _n( '%d entrant', '%d entrants', $data['judged_entrants'], 'photo-competition-manager' ), $data['judged_entrants'] )
		)
	) . '</p>';

	if ( $data['left_out'] ) {
		echo '<p class="photo-comp-no-print"><strong>' . esc_html(
			sprintf(
				/* translators: 1: number of entrants, such as "2 entrants", 2: number of entries, such as "3 entries", 3: their names */
				__( '%1$s (%2$s) left out as unpaid: %3$s.', 'photo-competition-manager' ),
				/* translators: %d: number of entrants */
				sprintf( _n( '%d entrant', '%d entrants', count( $data['left_out'] ), 'photo-competition-manager' ), count( $data['left_out'] ) ),
				/* translators: %d: number of entries */
				sprintf( _n( '%d entry', '%d entries', $data['left_out_entries'], 'photo-competition-manager' ), $data['left_out_entries'] ),
				wp_sprintf( '%l', array_column( $data['left_out'], 'name' ) )
			)
		) . '</strong></p>';
	}

	if ( true === $data['can_finalise'] ) {
		echo '<form method="post" action="' . esc_url( $data['action_url'] ) . '" class="photo-comp-no-print">';
		wp_nonce_field( $data['nonce_action'], 'photo_comp_finalise_nonce' );
		echo '<input type="hidden" name="photo_competition_action" value="finalise_entries" />';
		echo '<input type="hidden" name="competition_id" value="' . esc_attr( (string) $competition_id ) . '" />';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Finalise entries', 'photo-competition-manager' ) . '</button></p>';
		echo '</form>';
	} else {
		echo '<p class="photo-comp-no-print">' . esc_html( $data['can_finalise']->get_error_message() ) . '</p>';
	}
} elseif ( $data['can_undo'] ) {
	echo '<form method="post" action="' . esc_url( $data['action_url'] ) . '" class="photo-comp-no-print">';
	wp_nonce_field( $data['nonce_action'], 'photo_comp_finalise_nonce' );
	echo '<input type="hidden" name="photo_competition_action" value="undo_finalise" />';
	echo '<input type="hidden" name="competition_id" value="' . esc_attr( (string) $competition_id ) . '" />';
	echo '<p>' . esc_html__( 'Undoing finalising lets entries change again, and run positions are worked out afresh, so numbers already written on prints may then be wrong.', 'photo-competition-manager' ) . '</p>';
	echo '<p><button type="submit" class="button">' . esc_html__( 'Undo finalising', 'photo-competition-manager' ) . '</button></p>';
	echo '</form>';
}

echo '<h2 class="photo-comp-no-print">' . esc_html__( 'Run order', 'photo-competition-manager' ) . '</h2>';
echo '<p class="photo-comp-no-print">' . ( $data['finalised']
	? esc_html__( 'These positions are final. Print this page to sort the prints; each category starts a new page.', 'photo-competition-manager' )
	: '<strong>' . esc_html__( 'Not final: positions can change until entries are finalised.', 'photo-competition-manager' ) . '</strong>'
) . '</p>';
echo '<p class="photo-comp-no-print">' . esc_html__( 'Each category\'s entries are shuffled into the same random order that members see on the ballot and the slideshow shows. Finalising saves each entry\'s position in that order.', 'photo-competition-manager' ) . '</p>';
echo '<p class="photo-comp-no-print">' . esc_html__( 'If an entry is disqualified or removed after finalising, its number is left as a gap and nothing is renumbered, so the numbers already written on prints stay right. A substitute brought in after finalising goes at the end.', 'photo-competition-manager' ) . '</p>';

echo '<form method="get" class="photo-comp-no-print">';
echo '<input type="hidden" name="page" value="' . esc_attr( $data['page'] ) . '" />';
echo '<input type="hidden" name="competition" value="' . esc_attr( (string) $competition_id ) . '" />';
echo '<label>' . esc_html__( 'Category', 'photo-competition-manager' ) . ' <select name="category">';
echo '<option value="">' . esc_html__( 'All categories', 'photo-competition-manager' ) . '</option>';
foreach ( $data['categories'] as $category ) {
	echo '<option value="' . esc_attr( $category['slug'] ) . '"' . selected( $data['filter'], $category['slug'], false ) . '>' . esc_html( $category['label'] ) . '</option>';
}
echo '</select></label> <button type="submit" class="button">' . esc_html__( 'Show', 'photo-competition-manager' ) . '</button>';
echo '</form>';

foreach ( $data['run'] as $section ) {
	echo '<div class="photo-comp-run-category">';
	echo '<h3>' . esc_html( $data['title'] . ' — ' . $section['label'] ) . '</h3>';

	if ( ! $section['rows'] ) {
		echo '<p>' . esc_html__( 'No entries in this category.', 'photo-competition-manager' ) . '</p>';
		echo '</div>';
		continue;
	}

	echo '<table class="widefat striped photo-comp-run"><thead><tr>';
	echo '<th>' . esc_html__( 'Position', 'photo-competition-manager' ) . '</th>';
	echo '<th>' . esc_html__( 'Image #', 'photo-competition-manager' ) . '</th>';
	echo '<th>' . esc_html__( 'Image', 'photo-competition-manager' ) . '</th>';
	echo '<th>' . esc_html__( 'By', 'photo-competition-manager' ) . '</th>';
	echo '</tr></thead><tbody>';

	foreach ( $section['rows'] as $row ) {
		if ( '' !== $row['gap'] ) {
			echo '<tr class="photo-comp-run-gap"><td><s>' . esc_html( (string) $row['position'] ) . '</s></td><td colspan="3"><s>' . esc_html( $row['gap'] ) . '</s></td></tr>';
			continue;
		}

		echo '<tr><td><strong>' . esc_html( (string) $row['position'] ) . '</strong></td><td>#' . esc_html( (string) $row['number'] ) . '</td><td>';
		if ( '' !== $row['thumb'] ) {
			echo '<img src="' . esc_url( $row['thumb'] ) . '" alt="" width="80" />';
		}
		echo '</td><td>' . esc_html( $row['by'] ) . '</td></tr>';
	}

	echo '</tbody></table></div>';
}

echo '</div>';
