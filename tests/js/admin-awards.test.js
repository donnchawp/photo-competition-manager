/**
 * Tests for giving awards on the Awards page, from an image or its preview.
 */

require( '../../src/assets/js/admin-awards' );

// jsdom has no modal dialogs. A browser closes the top one on Escape.
HTMLDialogElement.prototype.showModal = function () {
	this.setAttribute( 'open', '' );
};
HTMLDialogElement.prototype.close = function () {
	this.removeAttribute( 'open' );
	this.dispatchEvent( new Event( 'close' ) );
};

const AWARDS = [ 'gold', 'silver', 'bronze', 'honourable_1', 'honourable_2', 'otter', 'badger', 'fox', 'hare', 'wren' ];

const choices = () => `<div>${ AWARDS.map( ( award, index ) => `<button type="button" data-award="${ award }" aria-pressed="false" aria-keyshortcuts="${ ( index + 1 ) % 10 }">${ award }</button>` ).join( '' ) }</div>`;

/**
 * What the server renders and returns for some awards.
 *
 * @param {Object}  slots  Slot => image ID.
 * @param {boolean} locked Whether they can't change.
 * @return {Object} The response's data.
 */
function state( slots, locked = false ) {
	const given = Object.keys( slots ).length;
	const awards = {};
	Object.entries( slots ).forEach( ( [ slot, id ] ) => {
		awards[ id ] = slot;
	} );
	return {
		summary: `<ul>${ AWARDS.map( ( slot ) =>
			slots[ slot ]
				? `<li data-slot="${ slot }" data-holder="${ slots[ slot ] }"><span class="photo-comp-awards-slot-number">Image ${ slots[ slot ] }</span><button type="button" data-remove="${ awards[ slots[ slot ] ] }">x</button></li>`
				: `<li data-slot="${ slot }"><span>Empty</span></li>`
		).join( '' ) }</ul><button type="button" data-undo${ given ? '' : ' disabled' }>Undo</button>`,
		status: JSON.stringify( slots ),
		awards,
		progress: `Colour: Beginner (${ given }/5)`,
		ready: 5 === given,
		locked,
	};
}

let requests;

/**
 * Render the page with four images, and start the script.
 *
 * @param {Object} slots Awards given already: slot => image ID.
 */
function renderPage( slots = {} ) {
	const page = state( slots );
	document.body.innerHTML = `
		<p class="photo-comp-awards-groups"><a aria-current="page">${ page.progress }</a></p>
		<div class="photo-comp-awards-app" data-ajax-url="/ajax" data-action="change" data-nonce="n" data-competition-id="7" data-category="colour" data-grade="beginner" data-failed="Not saved.">
			<p role="status"></p>
			<div class="photo-comp-awards-panel">
				<div class="photo-comp-awards-summary" tabindex="-1">${ page.summary }</div>
				<p class="photo-comp-awards-error"></p>
			</div>
			<ul>${ [ 1, 2, 3, 4 ].map( ( id ) => `
				<li data-entry="${ id }">
					<button type="button" class="photo-comp-awards-open" data-full="https://example.org/full/${ id }"><span class="photo-comp-awards-meta"><span>Image ${ id }</span> <span>4${ id } points</span></span></button>
					${ choices().replace( `data-award="${ page.awards[ id ] }" aria-pressed="false"`, `data-award="${ page.awards[ id ] }" aria-pressed="true"` ) }
				</li>` ).join( '' ) }</ul>
			<dialog class="photo-comp-awards-preview" tabindex="-1">
				<p class="photo-comp-awards-preview-title"></p>
				<button type="button" data-close>Close</button>
				<div class="photo-comp-awards-preview-stage"></div>
				<button type="button" data-step="-1">Previous</button>${ choices() }<button type="button" data-step="1">Next</button>
				<p class="photo-comp-awards-error"></p>
			</dialog>
		</div>
		<input type="text" id="elsewhere" />`;

	requests = [];
	// Each request waits until the test answers it.
	window.fetch = jest.fn( ( url, options ) => new Promise( ( resolve, reject ) => {
		const { change, award, entry_id: entryId } = Object.fromEntries( options.body );
		requests.push( {
			sent: [ change, award, entryId ].filter( ( value ) => value !== undefined ),
			answer: ( success, data ) => settle( resolve( { json: () => Promise.resolve( { success, data } ) } ) ),
			answerWith: ( json ) => settle( resolve( { json } ) ),
			drop: () => settle( reject( new TypeError( 'Failed to fetch' ) ) ),
		} );
	} ) );
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
}

const settle = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
const sent = () => requests.map( ( request ) => request.sent );
const last = () => requests[ requests.length - 1 ];
const card = ( id ) => document.querySelector( `li[data-entry="${ id }"]` );
const preview = () => document.querySelector( '.photo-comp-awards-preview' );
const give = ( within, award ) => within.querySelector( `[data-award="${ award }"]` ).click();
const pressed = ( within ) => Array.from( within.querySelectorAll( '[aria-pressed="true"]' ) ).map( ( button ) => button.dataset.award );
const slot = ( name ) => document.querySelector( `[data-slot="${ name }"]` ).dataset.holder;
const errors = () => Array.from( document.querySelectorAll( '.photo-comp-awards-error' ) ).map( ( error ) => error.textContent );
const press = ( target, key, options = {} ) => {
	const event = new KeyboardEvent( 'keydown', { key, bubbles: true, cancelable: true, ...options } );
	target.dispatchEvent( event );
	return event;
};

describe( 'giving awards', () => {
	it( 'gives an award with one click, and shows it on the image, in the summary and in the count', async () => {
		renderPage();

		give( card( 2 ), 'gold' );
		expect( sent() ).toEqual( [ [ 'give', 'gold', '2' ] ] );
		await last().answer( true, state( { gold: 2 } ) );

		expect( pressed( card( 2 ) ) ).toEqual( [ 'gold' ] );
		expect( slot( 'gold' ) ).toBe( '2' );
		expect( document.querySelector( '[aria-current="page"]' ).textContent ).toBe( 'Colour: Beginner (1/5)' );
		expect( document.querySelector( '[role="status"]' ).textContent ).toBe( '{"gold":2}' );
	} );

	it( 'removes an award clicked again, or with its remove button in the summary', async () => {
		renderPage( { gold: 1, silver: 2 } );

		give( card( 1 ), 'gold' );
		await last().answer( true, state( { silver: 2 } ) );
		document.querySelector( '[data-slot="silver"] [data-remove]' ).click();
		await last().answer( true, state( {} ) );

		expect( sent() ).toEqual( [ [ 'remove', 'gold', '1' ], [ 'remove', 'silver', '2' ] ] );
		expect( pressed( document ) ).toEqual( [] );
	} );

	it( 'shows both sides of a swap', async () => {
		renderPage( { gold: 1, silver: 2 } );

		give( card( 2 ), 'gold' );
		await last().answer( true, state( { gold: 2, silver: 1 } ) );

		expect( pressed( card( 1 ) ) ).toEqual( [ 'silver' ] );
		expect( pressed( card( 2 ) ) ).toEqual( [ 'gold' ] );
	} );

	it( 'undoes, and keeps the keyboard in the summary though it is replaced', async () => {
		renderPage( { gold: 1 } );
		const undo = document.querySelector( '[data-undo]' );

		undo.focus();
		undo.click();
		expect( sent() ).toEqual( [ [ 'undo' ] ] );
		await last().answer( true, state( {} ) );

		expect( pressed( document ) ).toEqual( [] );
		expect( document.querySelector( '.photo-comp-awards-summary' ).contains( document.activeElement ) ).toBe( true );
	} );

	it( 'marks the grade as ready while it has every award', async () => {
		renderPage( { gold: 1, silver: 2, bronze: 3, honourable_1: 4 } );
		const ready = () => document.querySelector( '[aria-current="page"]' ).classList.contains( 'is-ready' );

		give( card( 4 ), 'honourable_1' );
		await last().answer( true, state( { gold: 1, silver: 2, bronze: 3, honourable_1: 4, honourable_2: 5 } ) );
		expect( ready() ).toBe( true );

		give( card( 1 ), 'gold' );
		await last().answer( true, state( { silver: 2, bronze: 3, honourable_1: 4, honourable_2: 5 } ) );
		expect( ready() ).toBe( false );
	} );

	it( 'locks every award button once the server says they are locked', async () => {
		renderPage( { gold: 1 } );

		give( card( 2 ), 'silver' );
		await last().answer( false, { message: 'Published.', ...state( { gold: 1 }, true ) } );

		expect( Array.from( document.querySelectorAll( '[data-award]' ) ).every( ( button ) => button.disabled ) ).toBe( true );
	} );
} );

describe( 'clicks faster than they are saved', () => {
	it( 'saves one at a time, in order', async () => {
		renderPage();

		give( card( 1 ), 'gold' );
		give( card( 2 ), 'silver' );
		give( card( 3 ), 'gold' );
		expect( sent() ).toEqual( [ [ 'give', 'gold', '1' ] ] );

		await last().answer( true, state( { gold: 1 } ) );
		expect( last().sent ).toEqual( [ 'give', 'silver', '2' ] );
		await last().answer( true, state( { gold: 1, silver: 2 } ) );
		expect( last().sent ).toEqual( [ 'give', 'gold', '3' ] );
		await last().answer( true, state( { gold: 3, silver: 2 } ) );

		expect( requests ).toHaveLength( 3 );
		expect( pressed( card( 1 ) ) ).toEqual( [] );
		expect( pressed( card( 3 ) ) ).toEqual( [ 'gold' ] );
	} );

	it( 'takes a click as meant after the ones before it', async () => {
		renderPage( { gold: 1 } );

		give( card( 2 ), 'gold' );
		give( card( 1 ), 'gold' );
		await last().answer( true, state( { gold: 2 } ) );

		expect( last().sent ).toEqual( [ 'give', 'gold', '1' ] );
	} );

	it( 'gives an award back to the first image when it is clicked again last', async () => {
		renderPage();

		give( card( 1 ), 'gold' );
		give( card( 2 ), 'gold' );
		give( card( 1 ), 'gold' );
		await last().answer( true, state( { gold: 1 } ) );
		await last().answer( true, state( { gold: 2 } ) );

		expect( sent() ).toEqual( [ [ 'give', 'gold', '1' ], [ 'give', 'gold', '2' ], [ 'give', 'gold', '1' ] ] );
	} );

	it( 'removes the award its button named, though the image is about to swap it', async () => {
		renderPage( { gold: 1, silver: 2 } );

		give( card( 2 ), 'gold' );
		document.querySelector( '[data-slot="gold"] [data-remove]' ).click();
		await last().answer( true, state( { gold: 2, silver: 1 } ) );

		expect( last().sent ).toEqual( [ 'remove', 'gold', '1' ] );
	} );

	it.each( [
		[ 'an award', () => give( card( 2 ), 'gold' ) ],
		[ 'Undo', () => document.querySelector( '[data-undo]' ).click() ],
	] )( 'takes a double click on %s as one', async ( name, click ) => {
		renderPage( { gold: 1 } );

		click();
		click();
		await last().answer( true, state( { gold: 2 } ) );

		expect( requests ).toHaveLength( 1 );
	} );
} );

describe( 'a change that fails', () => {
	it( 'says why, shows the awards the server has and drops the clicks behind it', async () => {
		renderPage( { gold: 1 } );

		give( card( 2 ), 'gold' );
		give( card( 3 ), 'silver' );
		await last().answer( false, { message: 'Changed in another window.', ...state( { gold: 4 } ) } );

		expect( errors()[ 0 ] ).toBe( 'Changed in another window.' );
		expect( pressed( card( 4 ) ) ).toEqual( [ 'gold' ] );
		expect( slot( 'gold' ) ).toBe( '4' );
		expect( requests ).toHaveLength( 1 );
	} );

	it.each( [
		[ 'the connection drops', () => last().drop() ],
		[ 'the session has expired', () => last().answerWith( () => Promise.resolve( -1 ) ) ],
		[ 'the reply is not JSON', () => last().answerWith( () => Promise.reject( new SyntaxError() ) ) ],
	] )( 'keeps the saved awards when %s, and can try again', async ( name, fail ) => {
		renderPage( { gold: 1 } );

		give( card( 2 ), 'gold' );
		await fail();
		expect( errors()[ 0 ] ).toBe( 'Not saved.' );
		expect( pressed( document ) ).toEqual( [ 'gold' ] );
		expect( pressed( card( 1 ) ) ).toEqual( [ 'gold' ] );
		expect( document.querySelector( '.is-saving' ) ).toBeNull();

		give( card( 2 ), 'gold' );
		await last().answer( true, state( { gold: 2 } ) );
		expect( errors()[ 0 ] ).toBe( '' );
		expect( pressed( card( 2 ) ) ).toEqual( [ 'gold' ] );
	} );
} );

describe( 'the preview', () => {
	const open = ( id ) => card( id ).querySelector( '.photo-comp-awards-open' ).click();
	const shown = () => preview().querySelector( 'img' ).src;

	it( 'shows the image with its award, and moves with the buttons and arrow keys', () => {
		renderPage( { silver: 2 } );

		open( 2 );
		expect( preview().open ).toBe( true );
		expect( shown() ).toBe( 'https://example.org/full/2' );
		expect( preview().querySelector( '.photo-comp-awards-preview-title' ).textContent ).toBe( 'Image 2 · 42 points' );
		expect( pressed( preview() ) ).toEqual( [ 'silver' ] );

		preview().querySelector( '[data-step="1"]' ).click();
		expect( shown() ).toBe( 'https://example.org/full/3' );
		expect( pressed( preview() ) ).toEqual( [] );

		press( preview(), 'ArrowLeft' );
		press( preview(), 'ArrowLeft' );
		press( preview(), 'ArrowLeft' );
		expect( shown() ).toBe( 'https://example.org/full/1' );
	} );

	it( 'gives awards as the shortlist does, and shows them in all three places', async () => {
		renderPage( { gold: 1 } );
		open( 2 );

		give( preview(), 'gold' );
		expect( sent() ).toEqual( [ [ 'give', 'gold', '2' ] ] );
		await last().answer( true, state( { gold: 2 } ) );

		expect( pressed( preview() ) ).toEqual( [ 'gold' ] );
		expect( pressed( card( 2 ) ) ).toEqual( [ 'gold' ] );
		expect( slot( 'gold' ) ).toBe( '2' );
	} );

	it( 'gives an award to the image it was clicked on, though another is shown by the time it is saved', async () => {
		renderPage();
		open( 1 );

		give( preview(), 'gold' );
		press( preview(), 'ArrowRight' );
		await last().answer( true, state( { gold: 1 } ) );

		expect( pressed( preview() ) ).toEqual( [] );
		expect( pressed( card( 1 ) ) ).toEqual( [ 'gold' ] );
	} );

	it( 'shows a failure, as the page behind it cannot be seen', async () => {
		renderPage();
		open( 1 );
		give( preview(), 'gold' );
		await last().drop();

		expect( preview().querySelector( '.photo-comp-awards-error' ).textContent ).toBe( 'Not saved.' );
	} );
} );

describe( 'keyboard shortcuts', () => {
	it( 'give awards by their place in the list to the image that has focus, or is previewed', () => {
		renderPage();
		press( card( 1 ).querySelector( '.photo-comp-awards-open' ), '1' );
		expect( last().sent ).toEqual( [ 'give', 'gold', '1' ] );

		renderPage();
		card( 3 ).querySelector( '.photo-comp-awards-open' ).click();
		press( preview(), '0' );
		expect( last().sent ).toEqual( [ 'give', 'wren', '3' ] );
	} );

	it( 'do nothing for a number past the end of the list, or any other key', () => {
		renderPage();
		document.querySelectorAll( '[data-award="wren"]' ).forEach( ( button ) => button.remove() );

		[ '0', 'g', 'Enter' ].forEach( ( key ) => press( card( 1 ).querySelector( '.photo-comp-awards-open' ), key ) );

		expect( requests ).toHaveLength( 0 );
	} );

	it( 'leave other controls and browser shortcuts alone', () => {
		renderPage( { gold: 1 } );

		press( document.getElementById( 'elsewhere' ), '1' );
		press( document.querySelector( '[data-undo]' ), '1' );
		const find = press( card( 1 ).querySelector( '.photo-comp-awards-open' ), '1', { metaKey: true } );

		expect( find.defaultPrevented ).toBe( false );
		expect( requests ).toHaveLength( 0 );
	} );
} );
