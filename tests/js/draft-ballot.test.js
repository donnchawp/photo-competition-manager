/**
 * Tests for saving a judge's scores as they work, on the voting page's own scripts.
 */

Object.defineProperty( document, 'readyState', { configurable: true, get: () => 'loading' } );
// jsdom has no modal dialogs.
HTMLDialogElement.prototype.showModal = function () {
	this.open = true;
};
require( '../../assets/src/js/voting-validation' );
require( '../../assets/src/js/voting-gallery' );

const URL = 'https://example.org/wp-json/photo-comp/v1/draft-ballot';

/**
 * Open a judge's page on a category with images 1 and 2.
 *
 * @param {Object} shown Image ID => score picked when the page loads.
 * @param {Object} draft Image ID => score saved on the server; what's shown by default.
 */
function openPage( shown = {}, draft = shown ) {
	const items = [ 1, 2 ].map( ( id ) => `
		<div class="voting-image-item" data-image-id="${ id }">
			<a class="image-link" href="full-${ id }"><img src="thumb-${ id }" alt="Image ${ id }" /></a>
			<div class="vote-selector"><select name="votes[${ id }]">
				${ [ '', '5', '4' ].map( ( score ) => `<option value="${ score }" ${ score === ( shown[ id ] || '' ) ? 'selected' : '' }></option>` ).join( '' ) }
			</select></div>
		</div>` ).join( '' );
	document.body.innerHTML = `
		<div class="photo-comp-voting">
			<form class="voting-form voting-gallery" data-draft-url="${ URL }" data-judge="token" data-draft='${ JSON.stringify( draft ) }'>
				<input type="hidden" name="category" value="colour" />
				<input type="hidden" name="draft_seen" value='${ JSON.stringify( Object.fromEntries( Object.entries( draft ).map( ( [ id, value ] ) => [ id, [ value ] ] ) ) ) }' />
				${ items }
				<div class="voting-submit"><button type="submit">Submit</button></div>
			</form>
		</div>`;
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
}

/**
 * Pick a score.
 *
 * @param {number}  image     Image ID.
 * @param {string}  value     Score, or '' to clear it.
 * @param {Element} container Where its picker is.
 */
function score( image, value, container = document.querySelector( `[data-image-id="${ image }"]` ) ) {
	const select = container.querySelector( 'select' );
	select.value = value;
	select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
}

/**
 * Hide the page, as locking the phone or switching apps does.
 */
function hidePage() {
	const visibility = jest.spyOn( document, 'visibilityState', 'get' ).mockReturnValue( 'hidden' );
	document.dispatchEvent( new Event( 'visibilitychange' ) );
	visibility.mockRestore();
}

const wait = ( ms ) => jest.advanceTimersByTimeAsync( ms );
const saves = () => window.fetch.mock.calls.map( ( [ , { body } ] ) => `${ body.get( 'image' ) }=${ body.get( 'score' ) }` );
const status = ( container = document.querySelector( 'form' ) ) => container.querySelector( '.draft-status' ).textContent;
const warnsOnLeave = () => ! window.dispatchEvent( new Event( 'beforeunload', { cancelable: true } ) );
const answer = ( code, body ) => Promise.resolve( { ok: code === 200, status: code, json: () => Promise.resolve( body ) } );
const saved = () => answer( 200, { saved: true } );

describe( 'draft ballot', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		Element.prototype.scrollIntoView = jest.fn();
		window.fetch = jest.fn( saved );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'saves only the image that changed, once the judge pauses', async () => {
		openPage( { 1: '5' } );
		score( 2, '5' );
		score( 2, '4' );
		expect( saves() ).toEqual( [] );
		expect( warnsOnLeave() ).toBe( true );

		await wait( 2000 );

		expect( saves() ).toEqual( [ '2=4' ] );
		const [ url, { body } ] = window.fetch.mock.calls[ 0 ];
		expect( url ).toBe( URL );
		expect( body.get( 'judge' ) ).toBe( 'token' );
		expect( body.get( 'category' ) ).toBe( 'colour' );
		expect( status() ).toBe( 'Saved' );
		expect( warnsOnLeave() ).toBe( false );
	} );

	it( 'saves a cleared score', async () => {
		openPage( { 1: '5' } );
		score( 1, '' );
		await wait( 2000 );

		expect( saves() ).toEqual( [ '1=' ] );
	} );

	it.each( [
		[ 'the connection fails', () => Promise.reject( new TypeError() ) ],
		[ 'the site blocks the request', () => answer( 403, { message: 'Blocked by a security plugin' } ) ],
	] )( 'says so, warns and tries again when %s', async ( name, failure ) => {
		window.fetch.mockImplementationOnce( failure );
		openPage();
		score( 1, '5' );
		await wait( 2000 );

		expect( status() ).toBe( 'Not saved, check your connection' );
		expect( warnsOnLeave() ).toBe( true );

		await wait( 15000 );
		expect( saves() ).toEqual( [ '1=5', '1=5' ] );
		expect( status() ).toBe( 'Saved' );
		expect( warnsOnLeave() ).toBe( false );
	} );

	it( 'says why a save was refused, and does not repeat it until something changes', async () => {
		window.fetch.mockImplementation( () => answer( 409, { message: 'Voting is not open for this category.' } ) );
		openPage();
		score( 1, '5' );
		await wait( 60000 );
		hidePage();

		expect( saves() ).toEqual( [ '1=5' ] );
		expect( status() ).toBe( 'Not saved. Voting is not open for this category.' );
		expect( warnsOnLeave() ).toBe( true );

		// Voting opens again.
		window.fetch.mockImplementation( saved );
		score( 2, '4' );
		await wait( 2000 );
		expect( saves().slice( 1 ) ).toEqual( [ '1=5', '2=4' ] );
		expect( status() ).toBe( 'Saved' );
	} );

	it( 'tries one score, not every unsaved one, while the whole ballot is refused', async () => {
		window.fetch.mockImplementation( () => answer( 409, { code: 'voting_closed', message: 'Voting is not open for this category.' } ) );
		openPage();
		score( 1, '5' );
		score( 2, '4' );
		await wait( 2000 );

		expect( saves() ).toEqual( [ '1=5' ] );
		expect( status() ).toBe( 'Not saved. Voting is not open for this category.' );
		expect( warnsOnLeave() ).toBe( true );
	} );

	it( 'saves the other scores when one image is refused', async () => {
		window.fetch.mockImplementationOnce( () => answer( 409, { code: 'not_on_ballot', message: 'This image is no longer in the category.' } ) );
		openPage();
		score( 1, '5' );
		score( 2, '4' );
		await wait( 2000 );

		expect( saves() ).toEqual( [ '1=5', '2=4' ] );
		expect( status() ).toBe( 'Not saved. This image is no longer in the category.' );
	} );

	it( 'saves a score changed again while the first was being saved', async () => {
		let finish;
		window.fetch.mockImplementationOnce( () => new Promise( ( resolve ) => {
			finish = () => resolve( { ok: true, status: 200, json: () => Promise.resolve( { saved: true } ) } );
		} ) );
		openPage();
		score( 1, '5' );
		await wait( 2000 );
		score( 1, '4' );
		await wait( 2000 );
		// One at a time, so the older score can't arrive last.
		expect( saves() ).toEqual( [ '1=5' ] );

		finish();
		await wait( 2000 );
		expect( saves() ).toEqual( [ '1=5', '1=4' ] );
		expect( warnsOnLeave() ).toBe( false );
	} );

	it( 'saves the scores of a refused ballot that the draft does not have', async () => {
		openPage( { 1: '5', 2: '4' }, { 1: '5', 2: '5' } );
		expect( warnsOnLeave() ).toBe( true );
		await wait( 2000 );

		expect( saves() ).toEqual( [ '2=4' ] );
		expect( warnsOnLeave() ).toBe( false );
	} );

	it( 'gives up on a save that hangs, says so and tries again', async () => {
		window.fetch.mockImplementationOnce( ( url, { signal } ) => new Promise( ( resolve, reject ) => {
			signal?.addEventListener( 'abort', () => reject( signal.reason ) );
		} ) );
		openPage();
		score( 1, '5' );
		await wait( 20000 );
		expect( saves() ).toEqual( [ '1=5' ] );
		expect( status() ).toBe( 'Not saved, check your connection' );

		await wait( 15000 );
		expect( saves() ).toEqual( [ '1=5', '1=5' ] );
		expect( status() ).toBe( 'Saved' );
	} );

	it( 'saves straight away when the judge locks their phone or switches apps', async () => {
		openPage();
		score( 1, '5' );
		hidePage();

		expect( saves() ).toEqual( [ '1=5' ] );
		// So the browser finishes the save if it closes the page.
		expect( window.fetch.mock.calls[ 0 ][ 1 ].keepalive ).toBe( true );

		await wait( 5000 );
		hidePage();
		expect( saves() ).toEqual( [ '1=5' ] );
	} );

	it( 'sends every score still waiting when the page is hidden, even with a save running', async () => {
		let finish;
		window.fetch.mockImplementationOnce( () => new Promise( ( resolve ) => {
			finish = () => resolve( { ok: true, status: 200, json: () => Promise.resolve( { saved: true } ) } );
		} ) );
		openPage( { 1: '4' } );
		score( 1, '5' );
		score( 2, '5' );
		await wait( 1500 );
		expect( saves() ).toEqual( [ '1=5' ] );
		score( 2, '4' );

		hidePage();

		expect( saves() ).toContain( '2=4' );
		finish();
		await wait( 5000 );
		expect( saves() ).not.toContain( '2=5' );
		expect( status() ).toBe( 'Saved' );
		expect( warnsOnLeave() ).toBe( false );
	} );

	it( 'submits what the page knows was saved, so a change on another device shows', async () => {
		openPage( { 1: '5' } );
		const seen = () => JSON.parse( document.querySelector( '[name="draft_seen"]' ).value );
		expect( seen() ).toEqual( { 1: [ '5' ] } );

		score( 2, '4' );
		await wait( 2000 );
		expect( seen() ).toEqual( { 1: [ '5' ], 2: [ '4' ] } );

		// The save may have arrived, even though the answer didn't.
		window.fetch.mockImplementationOnce( () => Promise.reject( new TypeError() ) );
		score( 1, '4' );
		await wait( 2000 );
		expect( seen()[ 1 ] ).toEqual( [ '5', '4' ] );
	} );

	it( 'saves and says so in the full-screen view', async () => {
		openPage();
		document.querySelector( '.image-link' ).click();
		const view = document.querySelector( 'dialog' );
		score( 1, '5', view );
		await wait( 2000 );

		expect( saves() ).toEqual( [ '1=5' ] );
		expect( status( view ) ).toBe( 'Saved' );
	} );
} );
