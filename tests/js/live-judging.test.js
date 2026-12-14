/**
 * Tests for a judge's phone while judging live: it follows the slideshow.
 */
Object.defineProperty( document, 'readyState', { configurable: true, get: () => 'loading' } );
require( '../../assets/src/js/live-judging' );

const JUDGE_URL = '/live-judging/judge';
const DRAFT_URL = '/draft-ballot';
const COLOUR_4 = { category: 'colour', image: { id: 1, number: 4, url: '/1.jpg' }, score: null };
const COLOUR_9 = { category: 'colour', image: { id: 2, number: 9, url: '/2.jpg' }, score: null };
const WAITING = { category: '', image: null, score: null };

// What the server says to the next polls, and to the next saves.
let view;
let save;
let saves;

const answer = ( body, status = 200 ) => Promise.resolve( { ok: status < 400, status, json: () => Promise.resolve( body ) } );
const settle = () => jest.advanceTimersByTimeAsync( 0 );
const nextPoll = () => jest.advanceTimersByTimeAsync( 2000 );
const find = ( selector ) => document.querySelector( selector );
const isShown = ( selector ) => ! find( selector ).closest( '[hidden]' );
const picked = () => find( 'input:checked' )?.value || '';
const status = () => find( '.live-judging-status' ).textContent;
const tap = async ( score ) => {
	find( `input[value="${ score }"]` ).click();
	await settle();
};

beforeEach( async () => {
	jest.useFakeTimers();
	view = () => answer( COLOUR_4 );
	save = () => answer( { saved: true } );
	saves = [];
	window.fetch = jest.fn( ( url, { body } ) => {
		if ( url === JUDGE_URL ) {
			return view();
		}
		saves.push( Object.fromEntries( body ) );
		return save();
	} );
	document.body.innerHTML = `
		<div class="photo-comp-live-judging" data-judge="token" data-judge-url="${ JUDGE_URL }" data-draft-url="${ DRAFT_URL }">
			<p class="live-judging-waiting">Waiting for the slideshow</p>
			<div class="live-judging-image" hidden>
				<p class="live-judging-number"></p>
				<img alt="" />
				${ [ 5, 4, 3 ].map( ( score ) => `<input type="radio" name="live_score" value="${ score }" />` ).join( '' ) }
			</div>
			<p class="live-judging-status"></p>
		</div>`;
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
	await settle();
} );

afterEach( () => {
	jest.clearAllTimers();
	jest.useRealTimers();
} );

it( 'moves to each image as the slideshow does, and waits when there is none', async () => {
	expect( find( 'img' ).getAttribute( 'src' ) ).toBe( '/1.jpg' );
	expect( find( '.live-judging-number' ).textContent ).toBe( '#4' );
	await tap( 5 );

	view = () => answer( COLOUR_9 );
	await nextPoll();
	expect( find( 'img' ).getAttribute( 'src' ) ).toBe( '/2.jpg' );
	expect( picked() ).toBe( '' );
	expect( status() ).toBe( '' );

	view = () => answer( WAITING );
	await nextPoll();
	expect( isShown( '.live-judging-waiting' ) ).toBe( true );
	expect( isShown( 'img' ) ).toBe( false );
} );

it( 'saves a tapped score for the image on screen, and shows it again after reopening', async () => {
	await tap( 5 );
	expect( saves ).toEqual( [ { judge: 'token', category: 'colour', image: '1', score: '5' } ] );
	expect( status() ).toBe( 'Saved' );

	// Their other device changed it.
	view = () => answer( { ...COLOUR_4, score: 3 } );
	await nextPoll();
	expect( picked() ).toBe( '3' );
} );

it( 'says when a score is not saved, and lets the same one be tapped again', async () => {
	save = () => Promise.reject( new Error( 'offline' ) );
	await tap( 5 );
	expect( status() ).toContain( 'Not saved' );
	expect( picked() ).toBe( '' );

	save = () => answer( { saved: true } );
	await tap( 5 );
	expect( saves ).toHaveLength( 2 );
	expect( status() ).toBe( 'Saved' );
	expect( picked() ).toBe( '5' );
} );

it( 'says why a score was refused', async () => {
	save = () => answer( { code: 'invalid_score', message: 'This score is no longer in the score list.' }, 409 );
	await tap( 5 );
	expect( status() ).toContain( 'This score is no longer in the score list.' );
	expect( picked() ).toBe( '' );
} );

describe( 'a change that arrives too late', () => {
	let refuse;
	beforeEach( async () => {
		await tap( 5 );
		save = () => new Promise( ( resolve ) => ( refuse = () => resolve( answer( { code: 'not_on_screen', message: 'No longer on screen.' }, 409 ) ) ) );
		await tap( 3 );
	} );
	const moveOn = () => {
		view = () => answer( COLOUR_9 );
		return nextPoll();
	};

	it.each( [
		[ 'before', async () => { refuse(); await settle(); await moveOn(); } ],
		[ 'after', async () => { await moveOn(); refuse(); await settle(); } ],
	] )( 'is still reported on the next image, refused %s the phone gets there', async ( when, happen ) => {
		await happen();
		expect( find( '.live-judging-number' ).textContent ).toBe( '#9' );
		expect( picked() ).toBe( '' );
		expect( status() ).toContain( 'Too late to change #4' );
		expect( status() ).toContain( 'still 5' );

		save = () => answer( { saved: true } );
		await tap( 4 );
		expect( status() ).toBe( 'Saved' );
	} );
} );

it( 'saves the last of two quick taps last', async () => {
	let finishFirst;
	save = () => new Promise( ( resolve ) => ( finishFirst = () => resolve( { ok: true, status: 200, json: () => Promise.resolve( { saved: true } ) } ) ) );
	await tap( 5 );
	await tap( 4 );
	expect( saves ).toHaveLength( 1 );

	// An answer from before the tap mustn't undo it on the phone.
	await nextPoll();
	expect( picked() ).toBe( '4' );

	save = () => answer( { saved: true } );
	finishFirst();
	await settle();
	expect( saves.map( ( { score } ) => score ) ).toEqual( [ '5', '4' ] );
	expect( picked() ).toBe( '4' );
} );

it( 'saves a score tapped while the last image\'s save still hangs', async () => {
	let finishFirst;
	save = () => new Promise( ( resolve ) => ( finishFirst = () => resolve( { ok: true, status: 200, json: () => Promise.resolve( { saved: true } ) } ) ) );
	await tap( 5 );
	view = () => answer( COLOUR_9 );
	await nextPoll();
	await tap( 4 );

	save = () => answer( { saved: true } );
	finishFirst();
	await settle();
	expect( saves.map( ( { image, score } ) => [ image, score ] ) ).toEqual( [ [ '1', '5' ], [ '2', '4' ] ] );
	expect( status() ).toBe( 'Saved' );
} );

it( 'catches up as soon as the phone wakes', async () => {
	view = () => answer( COLOUR_9 );
	document.dispatchEvent( new Event( 'visibilitychange' ) );
	await settle();
	expect( find( 'img' ).getAttribute( 'src' ) ).toBe( '/2.jpg' );
} );

it( 'says when the connection is lost, and carries on when it is back', async () => {
	view = () => Promise.reject( new Error( 'offline' ) );
	await nextPoll();
	expect( status() ).toContain( 'connection' );

	view = () => answer( COLOUR_9 );
	await nextPoll();
	expect( find( 'img' ).getAttribute( 'src' ) ).toBe( '/2.jpg' );
	expect( status() ).toBe( '' );
} );
