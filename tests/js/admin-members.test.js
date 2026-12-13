/**
 * Tests for the Members screen: asking before a delete, and the bulk action pickers.
 */

require( '../../src/assets/js/admin-members' );

function renderScreen() {
	document.body.innerHTML = `
		<form id="bulk-members-form">
			<select id="bulk-action-selector-top">
				<option value="-1">Bulk Actions</option>
				<option value="bulk_activate">Activate</option>
				<option value="bulk_update_grade">Update Grade</option>
				<option value="bulk_set_type">Change type to</option>
			</select>
			<select id="bulk-grade-selector" style="display:none;"><option value="">Select Grade...</option></select>
			<select id="bulk-type-selector" style="display:none;"><option value="">Select Type...</option></select>
			<a href="#delete" class="delete-member-link" data-member-name="Jane Doe">Delete</a>
		</form>`;
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
}

describe( 'Members screen', () => {
	beforeEach( () => {
		window.photoCompMembersAdmin = {
			confirmDelete: 'Delete this member?',
			memberLabel: 'Member:',
			cannotUndo: 'This action cannot be undone.',
		};
		renderScreen();
	} );

	it.each( [
		[ 'stops the delete when the organiser cancels', false ],
		[ 'goes ahead with the delete once the organiser agrees', true ],
	] )( '%s', ( name, agrees ) => {
		window.confirm = jest.fn( () => agrees );

		const followed = document
			.querySelector( '.delete-member-link' )
			.dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true } ) );

		expect( window.confirm ).toHaveBeenCalledWith( expect.stringContaining( 'Jane Doe' ) );
		expect( followed ).toBe( agrees );
	} );

	it( 'shows the grade or type picker only for the bulk action that needs it', () => {
		const action = document.getElementById( 'bulk-action-selector-top' );
		const shown = ( value ) => {
			action.value = value;
			action.dispatchEvent( new Event( 'change' ) );
			return [ 'bulk-grade-selector', 'bulk-type-selector' ].filter(
				( id ) => document.getElementById( id ).style.display !== 'none'
			);
		};

		expect( shown( 'bulk_update_grade' ) ).toEqual( [ 'bulk-grade-selector' ] );
		expect( shown( 'bulk_set_type' ) ).toEqual( [ 'bulk-type-selector' ] );
		expect( shown( 'bulk_activate' ) ).toEqual( [] );
	} );
} );
