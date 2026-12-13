/**
 * The list of awards on the type and competition settings forms: add, remove
 * and reorder them. Their order in the form is the order they're saved in.
 *
 * @package PhotoCompetitionManager
 */

document.addEventListener( 'DOMContentLoaded', function () {
	const list = document.querySelector( '.photo-comp-award-list' );
	if ( ! list ) {
		return;
	}

	const giveAwards = document.getElementById( 'give_awards' );
	const rows = list.querySelector( 'ol' );
	// Not there once awards can't be added.
	const addButton = list.querySelector( '[data-add-award]' );
	let added = 0;

	function showList() {
		list.hidden = ! giveAwards.checked;
	}

	function limitRows() {
		if ( addButton ) {
			addButton.disabled = rows.children.length >= Number( list.dataset.max );
		}
	}

	function addRow() {
		const row = list.querySelector( 'template' ).content.firstElementChild.cloneNode( true );
		const name = row.querySelector( 'input' );
		added++;
		// The server gives it an ID, as this isn't one it knows.
		name.name = 'awards[new-' + added + ']';
		rows.append( row );
		name.focus();
	}

	function moveRow( button ) {
		const row = button.closest( 'li' );
		if ( '-1' === button.dataset.move && row.previousElementSibling ) {
			row.previousElementSibling.before( row );
		} else if ( '1' === button.dataset.move && row.nextElementSibling ) {
			row.nextElementSibling.after( row );
		}
		// Moving it drops the focus.
		button.focus();
	}

	list.addEventListener( 'click', function ( e ) {
		const button = e.target.closest( 'button' );
		if ( ! button ) {
			return;
		}

		if ( button === addButton ) {
			addRow();
		} else if ( button.dataset.move ) {
			moveRow( button );
		} else if ( 'removeAward' in button.dataset ) {
			button.closest( 'li' ).remove();
		}
		limitRows();
		if ( ! button.isConnected ) {
			addButton.focus();
		}
	} );

	giveAwards.addEventListener( 'change', showList );
	showList();
	limitRows();
} );
