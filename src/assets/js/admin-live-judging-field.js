/**
 * Shows "Judges score live" on the type and competition settings forms only
 * while judges score.
 *
 * @package PhotoCompetitionManager
 */

document.addEventListener( 'DOMContentLoaded', function () {
	const field = document.querySelector( '.photo-comp-live-judging-field' );
	const whoScores = document.getElementById( 'voting_auth_mode' );
	if ( ! field || ! whoScores ) {
		return;
	}

	function showField() {
		field.hidden = 'judges' !== whoScores.value;
	}

	whoScores.addEventListener( 'change', showField );
	showField();
} );
