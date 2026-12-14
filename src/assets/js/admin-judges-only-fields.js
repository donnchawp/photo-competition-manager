/**
 * Shows "Judges score live" and "Judges write critiques" on the type and
 * competition settings forms only while judges score.
 *
 * @package PhotoCompetitionManager
 */

document.addEventListener( 'DOMContentLoaded', function () {
	const fields = document.querySelectorAll( '.photo-comp-judges-only-field' );
	const whoScores = document.getElementById( 'voting_auth_mode' );
	if ( ! fields.length || ! whoScores ) {
		return;
	}

	function showFields() {
		fields.forEach( function ( field ) {
			field.hidden = 'judges' !== whoScores.value;
		} );
	}

	whoScores.addEventListener( 'change', showFields );
	showFields();
} );
