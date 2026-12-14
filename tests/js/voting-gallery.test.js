/**
 * Tests for the voting gallery: images full screen, scored there or on the grid.
 */

Object.defineProperty( document, 'readyState', { configurable: true, get: () => 'loading' } );
require( '../../assets/src/js/voting-validation' );
require( '../../assets/src/js/voting-gallery' );

// jsdom has no modal dialogs. A browser closes one on Escape, unless the page stops it.
HTMLDialogElement.prototype.showModal = function () {
	this.setAttribute( 'open', '' );
	this.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'Escape' && ! e.defaultPrevented && this.open ) {
			this.close();
		}
	} );
};
HTMLDialogElement.prototype.close = function () {
	this.removeAttribute( 'open' );
	this.dispatchEvent( new Event( 'close' ) );
};

const buttons = ( id ) => `
	<div class="vote-selector">
		<span class="vote-label" id="vote_${ id }_legend">Score:</span>
		<div class="vote-options" role="radiogroup" aria-labelledby="vote_${ id }_legend">
			<input type="radio" name="votes[${ id }]" id="vote_${ id }_0" value="9" /><label for="vote_${ id }_0">9</label>
			<input type="radio" name="votes[${ id }]" id="vote_${ id }_1" value="8" /><label for="vote_${ id }_1">8</label>
		</div>
	</div>`;

const dropdown = ( id ) => `
	<div class="vote-selector">
		<label class="vote-label" for="vote_${ id }">Score:</label>
		<select name="votes[${ id }]" id="vote_${ id }"><option value="">-</option><option value="9">9 pts</option><option value="8">8 pts</option></select>
	</div>`;

/**
 * Render a voting page and start the scripts on it.
 *
 * @param {number[][]} categories The image IDs of each category, one form each.
 * @param {Function}   picker     Makes an image's score picker.
 */
function renderPage( categories, picker = buttons ) {
	const forms = categories.map( ( ids ) => `
		<form class="voting-form voting-gallery">
			${ ids.map( ( id ) => `
				<div class="voting-image-item" data-image-id="${ id }">
					<div class="image-wrapper"><a class="image-link" target="_blank" href="https://example.org/full/${ id }"><img src="thumb-${ id }" alt="Image ${ id }" /></a></div>
					${ picker( id ) }
				</div>` ).join( '' ) }
			<div class="voting-submit"><button type="submit">Submit</button></div>
		</form>` );
	document.body.innerHTML = `<div class="photo-comp-voting">${ forms.join( '' ) }</div>`;
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
}

const thumbnail = ( id ) => document.querySelector( `[data-image-id="${ id }"] .image-link` );
const view = () => document.querySelector( 'dialog[open]' );
const shown = () => view().querySelector( '.voting-gallery-stage img' );
const button = ( label ) => Array.from( view().querySelectorAll( 'button' ) ).find( ( b ) => ( b.getAttribute( 'aria-label' ) || b.textContent ) === label );
const press = ( key, target = view() ) => {
	const event = new KeyboardEvent( 'keydown', { key, bubbles: true, cancelable: true } );
	target.dispatchEvent( event );
	return event;
};

/**
 * Drag one or more fingers across the image.
 *
 * @param {number} x       How far right.
 * @param {number} y       How far down.
 * @param {number} fingers How many fingers.
 */
function swipe( x, y, fingers = 1 ) {
	const touch = ( type, touches, changedTouches ) =>
		shown().dispatchEvent( Object.assign( new Event( type, { bubbles: true } ), { touches, changedTouches } ) );
	const start = Array( fingers ).fill( { clientX: 300, clientY: 300 } );
	const end = { clientX: 300 + x, clientY: 300 + y };

	touch( 'touchstart', start, start );
	touch( 'touchend', start.slice( 1 ), [ end ] );
}

describe( 'voting gallery', () => {
	let fetched;

	beforeEach( () => {
		Element.prototype.scrollIntoView = jest.fn();
		fetched = [];
		window.Image = class {
			set src( url ) {
				fetched.push( url );
			}
		};
	} );

	it( 'opens a thumbnail full screen, with its number, instead of a new tab', () => {
		renderPage( [ [ 1, 2, 3 ] ] );

		const click = new MouseEvent( 'click', { bubbles: true, cancelable: true } );
		thumbnail( 2 ).querySelector( 'img' ).dispatchEvent( click );

		expect( click.defaultPrevented ).toBe( true );
		expect( shown().src ).toBe( 'https://example.org/full/2' );
		expect( document.getElementById( view().getAttribute( 'aria-labelledby' ) ).textContent ).toBe( 'Image 2' );
		expect( view().contains( document.activeElement ) ).toBe( true );
	} );

	it( 'leaves a Ctrl-click to open a new tab', () => {
		renderPage( [ [ 1 ] ] );

		thumbnail( 1 ).dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true, ctrlKey: true } ) );

		expect( view() ).toBeNull();
	} );

	it( 'moves with the buttons, the arrow keys and a swipe', () => {
		renderPage( [ [ 1, 2, 3 ] ] );
		thumbnail( 1 ).click();

		button( 'Next image' ).click();
		expect( shown().src ).toBe( 'https://example.org/full/2' );
		button( 'Previous image' ).click();
		expect( shown().src ).toBe( 'https://example.org/full/1' );

		press( 'ArrowRight' );
		expect( shown().src ).toBe( 'https://example.org/full/2' );
		press( 'ArrowLeft' );
		expect( shown().src ).toBe( 'https://example.org/full/1' );

		swipe( -120, 10 );
		expect( shown().src ).toBe( 'https://example.org/full/2' );
		swipe( 120, 10 );
		expect( shown().src ).toBe( 'https://example.org/full/1' );
	} );

	it( 'ignores a tap, a vertical drag and a pinch', () => {
		renderPage( [ [ 1, 2 ] ] );
		thumbnail( 1 ).click();

		swipe( -5, 0 );
		swipe( -60, 200 );
		swipe( -120, 0, 2 );

		expect( shown().src ).toBe( 'https://example.org/full/1' );
	} );

	it( 'stays inside the category it was opened in', () => {
		renderPage( [ [ 1, 2 ], [ 3, 4 ] ] );

		thumbnail( 2 ).click();
		expect( button( 'Next image' ).getAttribute( 'aria-disabled' ) ).toBe( 'true' );
		press( 'ArrowRight' );
		button( 'Next image' ).click();
		expect( shown().src ).toBe( 'https://example.org/full/2' );
		button( 'Close' ).click();

		thumbnail( 3 ).click();
		expect( button( 'Previous image' ).getAttribute( 'aria-disabled' ) ).toBe( 'true' );
		press( 'ArrowLeft' );
		expect( shown().src ).toBe( 'https://example.org/full/3' );
	} );

	it( 'loads the next image ahead, and no others', () => {
		renderPage( [ [ 1, 2, 3, 4 ] ] );
		expect( fetched ).toEqual( [] );

		thumbnail( 1 ).click();
		expect( fetched ).toEqual( [ 'https://example.org/full/2' ] );

		press( 'ArrowRight' );
		expect( fetched ).toEqual( [ 'https://example.org/full/2', 'https://example.org/full/3' ] );
	} );

	describe.each( [
		[ 'buttons', buttons ],
		[ 'a dropdown', dropdown ],
	] )( 'with scores picked from %s', ( name, picker ) => {
		/**
		 * The score picked on the grid, as the form would send it.
		 *
		 * @param {number} id Image ID.
		 * @return {string|null} The score.
		 */
		const submitted = ( id ) => new FormData( document.querySelector( '.voting-form' ) ).get( `votes[${ id }]` ) || null;

		/**
		 * Pick a score for an image, on the grid or full screen.
		 *
		 * @param {Element} within Where the picker is.
		 * @param {string}  score  The score.
		 */
		const pick = ( within, score ) => {
			const select = within.querySelector( 'select' );
			if ( select ) {
				select.value = score;
				select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} else {
				within.querySelector( `input[value="${ score }"]` ).click();
			}
		};
		const picked = ( within ) => within.querySelector( 'select' )?.value || within.querySelector( 'input:checked' )?.value || null;
		const item = ( id ) => document.querySelector( `[data-image-id="${ id }"]` );

		it( 'puts a score picked full screen on the grid, to be sent with the form', () => {
			renderPage( [ [ 1, 2 ] ], picker );
			thumbnail( 1 ).click();
			pick( view(), '9' );
			press( 'ArrowRight' );
			expect( picked( view() ) ).toBeNull();
			pick( view(), '8' );
			press( 'ArrowLeft' );
			expect( picked( view() ) ).toBe( '9' );
			button( 'Close' ).click();

			expect( [ submitted( 1 ), submitted( 2 ) ] ).toEqual( [ '9', '8' ] );
			expect( [ picked( item( 1 ) ), picked( item( 2 ) ) ] ).toEqual( [ '9', '8' ] );
			expect( document.querySelector( 'button[type="submit"]' ).disabled ).toBe( false );
		} );

		it( 'shows a score picked on the grid full screen, and changes it there', () => {
			renderPage( [ [ 1, 2 ] ], picker );
			pick( item( 1 ), '9' );

			thumbnail( 1 ).click();
			expect( picked( view() ) ).toBe( '9' );
			pick( view(), '8' );

			expect( picked( item( 1 ) ) ).toBe( '8' );
		} );

		it( 'counts the images scored in either place', () => {
			renderPage( [ [ 1, 2, 3 ] ], picker );
			pick( item( 3 ), '9' );
			thumbnail( 1 ).click();
			expect( view().textContent ).toContain( '1 of 3 scored' );

			pick( view(), '9' );
			expect( view().textContent ).toContain( '2 of 3 scored' );
			pick( view(), '8' );
			expect( view().textContent ).toContain( '2 of 3 scored' );
			expect( document.querySelector( '.vote-counter' ).textContent ).toContain( '2 of 3' );
		} );

		it( 'moves without changing the score when the arrow is pressed in the picker, and stays in the picker', () => {
			renderPage( [ [ 1, 2 ] ], picker );
			pick( item( 2 ), '8' );
			thumbnail( 1 ).click();
			pick( view(), '9' );
			const control = view().querySelector( 'input:checked, select' );
			control.focus();

			expect( press( 'ArrowRight', control ).defaultPrevented ).toBe( true );

			expect( shown().src ).toBe( 'https://example.org/full/2' );
			expect( view().contains( document.activeElement ) ).toBe( true );
			expect( document.activeElement.value ).toBe( '8' );
			expect( picked( item( 1 ) ) ).toBe( '9' );
		} );

		// The browser rings whatever has the focus, so the next image's first score looked picked.
		it( 'leaves the next picker alone after a score is clicked, until a key is used in it', () => {
			renderPage( [ [ 1, 2, 3 ] ], picker );
			thumbnail( 1 ).click();
			const control = () => view().querySelector( 'input, select' );
			control().dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
			control().focus();

			press( 'ArrowRight', control() );
			expect( document.activeElement ).toBe( view() );

			control().focus();
			press( 'ArrowDown', control() );
			press( 'ArrowRight', control() );
			expect( shown().src ).toBe( 'https://example.org/full/3' );
			expect( document.activeElement ).toBe( control() );
		} );
	} );

	describe( 'with critiques', () => {
		const withBox = ( id ) => buttons( id ) + `
			<div class="critique-box">
				<label for="vote_${ id }_critique">Critique of image ${ id }</label>
				<textarea name="critiques[${ id }]" id="vote_${ id }_critique" data-max-length="1000" aria-describedby="vote_${ id }_critique_length"></textarea>
				<p class="critique-length" id="vote_${ id }_critique_length"></p>
			</div>`;
		const write = ( text, box = view().querySelector( 'textarea' ) ) => {
			box.value = text;
			box.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		};

		it( 'leaves the arrow keys to the critique box', () => {
			renderPage( [ [ 1, 2 ] ], withBox );
			thumbnail( 1 ).click();

			expect( press( 'ArrowRight', view().querySelector( 'textarea' ) ).defaultPrevented ).toBe( false );
			expect( shown().src ).toBe( 'https://example.org/full/1' );
		} );

		it( 'edits the same text as the grid, and submits it once', () => {
			renderPage( [ [ 1, 2 ] ], withBox );
			thumbnail( 1 ).click();
			write( 'First' );
			press( 'ArrowRight' );
			expect( view().querySelector( 'textarea' ).value ).toBe( '' );
			write( 'Second' );
			press( 'ArrowLeft' );
			expect( view().querySelector( 'textarea' ).value ).toBe( 'First' );

			const data = new FormData( document.querySelector( 'form' ) );
			expect( [ data.getAll( 'critiques[1]' ), data.getAll( 'critiques[2]' ) ] ).toEqual( [ [ 'First' ], [ 'Second' ] ] );
		} );

		it( 'labels the full-screen box without repeating an ID from the grid', () => {
			renderPage( [ [ 1 ] ], withBox );
			thumbnail( 1 ).click();

			const ids = Array.from( document.querySelectorAll( '[id]' ), ( e ) => e.id );
			expect( new Set( ids ).size ).toBe( ids.length );
			const box = view().querySelector( 'textarea' );
			expect( box.labels[ 0 ].textContent ).toBe( 'Critique of image 1' );
			expect( view().contains( document.getElementById( box.getAttribute( 'aria-describedby' ) ) ) ).toBe( true );
		} );
	} );

	it( 'labels the full-screen picker without repeating an ID from the grid', () => {
		renderPage( [ [ 1 ] ] );
		thumbnail( 1 ).click();

		const ids = Array.from( document.querySelectorAll( '[id]' ), ( e ) => e.id );
		expect( new Set( ids ).size ).toBe( ids.length );
		const group = view().querySelector( '[role="radiogroup"]' );
		expect( view().contains( document.getElementById( group.getAttribute( 'aria-labelledby' ) ) ) ).toBe( true );
		expect( view().querySelector( 'input' ).labels[ 0 ].textContent ).toBe( '9' );
	} );

	it.each( [
		[ 'Escape', () => press( 'Escape' ) ],
		[ 'the close button', () => button( 'Close' ).click() ],
	] )( 'goes back to the thumbnail of the image that was open with %s', ( name, close ) => {
		renderPage( [ [ 1, 2, 3 ] ] );
		thumbnail( 1 ).click();
		press( 'ArrowRight' );

		close();

		expect( view() ).toBeNull();
		expect( document.activeElement ).toBe( thumbnail( 2 ) );
		expect( Element.prototype.scrollIntoView.mock.instances ).toEqual( [ thumbnail( 2 ) ] );
	} );
} );
