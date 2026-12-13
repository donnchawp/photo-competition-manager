/**
 * Tests for editing the list of awards on the type and competition settings forms.
 */

require( '../../src/assets/js/admin-award-list' );

const row = ( id, name ) => `
	<li>
		<input type="text" name="awards[${ id }]" value="${ name }" />
		<button type="button" data-move="-1">Up</button>
		<button type="button" data-move="1">Down</button>
		<button type="button" data-remove-award>Remove</button>
	</li>`;

/**
 * Render a form, and start the script.
 *
 * @param {Object}  awards Award ID => name.
 * @param {boolean} give   Whether Give awards is ticked.
 */
function renderForm( awards, give = true ) {
	document.body.innerHTML = `
		<form>
			<input type="checkbox" id="give_awards"${ give ? ' checked' : '' } />
			<div class="photo-comp-award-list" data-max="10">
				<ol>${ Object.entries( awards ).map( ( [ id, name ] ) => row( id, name ) ).join( '' ) }</ol>
				<template>${ row( 'new', '' ) }</template>
				<button type="button" data-add-award>Add award</button>
			</div>
		</form>`;
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
}

const posted = () => Array.from( new FormData( document.querySelector( 'form' ) ) );
const addButton = () => document.querySelector( '[data-add-award]' );
const button = ( id, selector ) => document.querySelector( `[name="awards[${ id }]"]` ).closest( 'li' ).querySelector( selector );

describe( 'the list of awards', () => {
	it( 'posts each award added as one of its own, after the others', () => {
		renderForm( { gold: 'Gold' } );

		addButton().click();
		document.activeElement.value = 'Otter';
		addButton().click();
		document.activeElement.value = 'Otter';

		const fields = posted();
		expect( fields.map( ( [ , name ] ) => name ) ).toEqual( [ 'Gold', 'Otter', 'Otter' ] );
		expect( new Set( fields.map( ( [ field ] ) => field ) ).size ).toBe( 3 );
	} );

	it( 'posts the awards in the order they were moved to, and keeps the keyboard on the button', () => {
		renderForm( { gold: 'Gold', silver: 'Silver', bronze: 'Bronze' } );
		const up = button( 'bronze', '[data-move="-1"]' );

		up.focus();
		up.click();
		expect( document.activeElement ).toBe( up );
		up.click();
		up.click();
		button( 'gold', '[data-move="1"]' ).click();

		expect( posted() ).toEqual( [ [ 'awards[bronze]', 'Bronze' ], [ 'awards[silver]', 'Silver' ], [ 'awards[gold]', 'Gold' ] ] );
	} );

	it( 'takes no more than the most allowed until one is removed', () => {
		renderForm( { a: 'A', b: 'B', c: 'C', d: 'D', e: 'E', f: 'F', g: 'G', h: 'H', i: 'I' } );
		expect( addButton().disabled ).toBe( false );

		addButton().click();
		expect( addButton().disabled ).toBe( true );

		button( 'c', '[data-remove-award]' ).click();
		expect( addButton().disabled ).toBe( false );
		expect( posted() ).toHaveLength( 9 );
	} );

	it( 'shows only while the competition gives awards', () => {
		renderForm( { gold: 'Gold' }, false );
		const list = document.querySelector( '.photo-comp-award-list' );
		expect( list.hidden ).toBe( true );

		document.getElementById( 'give_awards' ).click();
		expect( list.hidden ).toBe( false );
	} );
} );
