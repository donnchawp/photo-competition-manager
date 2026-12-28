/**
 * Tests for the Voting Controls slideshow.
 */

const IMAGES = [
	{ id: 1, url: '/1.jpg', random_number: 4, score: 17, category: 'Colour', grade: 'Beginner', author: 'Lee Camera Club' },
	{ id: 2, url: '/2.jpg', random_number: 9, score: 0, category: 'Mono', grade: 'Advanced', author: 'Shandon Photo Club' },
];

const PAGE = `
	<input id="replay-slideshow-duration" value="3" />
	<input id="replay-critique-duration" value="0" />
	<button id="scores" class="photo-comp-show-scores" data-competition-id="7" data-duration-input="#replay-slideshow-duration"></button>
	<ul><li class="complete-category-item">
		<button id="replay" class="photo-competition-manager-start-slideshow" data-competition-id="7" data-category="colour" data-duration-input="#replay-slideshow-duration"></button>
		<button id="critique" class="photo-competition-manager-start-slideshow" data-competition-id="7" data-category="colour" data-duration-input="#replay-critique-duration" data-critiques="1"></button>
	</li></ul>
	<div class="photo-comp-step">
		<button id="live" class="photo-comp-start-live" data-competition-id="7" data-category="colour"></button>
		<input class="photo-comp-step-duration" value="3" />
	</div>
	<div class="photo-comp-judges-progress"><p>0 of 3 scored</p></div>
	<div id="photo-comp-slideshow-modal" style="display: none;">
		<img class="slideshow-current-image" />
		<div class="slideshow-image-info">
			<span class="image-number"></span>
			<div class="slideshow-score-info">
				<span class="slide-category"></span>
				<span class="slide-score"></span>
				<span class="slide-author"></span>
			</div>
			<div class="slideshow-live-total"><span class="live-total"></span></div>
		</div>
		<div class="slideshow-critiques" hidden></div>
		<div class="slideshow-progress"><div class="progress-bar"></div></div>
		<div class="slideshow-judges"></div>
		<div class="slideshow-live-over" style="display: none;"></div>
		<button class="slideshow-pause"></button><button class="slideshow-resume"></button><button class="slideshow-stop"></button>
	</div>`;

/** An image that loads as soon as it's given its address. */
class LoadedImage {
	set src( url ) {
		this.complete = true;
		this.onload();
	}
}

/** An image that loads when the test says so: finishLoading( url ). */
class SlowImage extends EventTarget {
	set src( url ) {
		SlowImage.loading[ url ] = this;
	}
}
const finishLoading = async ( url ) => {
	const image = SlowImage.loading[ url ];
	image.complete = true;
	image.onload();
	image.dispatchEvent( new Event( 'load' ) );
	await settle();
};

const settle = () => jest.advanceTimersByTimeAsync( 0 );
const seconds = ( count ) => jest.advanceTimersByTimeAsync( count * 1000 );
const shown = () => document.querySelector( '.slideshow-current-image' ).getAttribute( 'src' );
const text = ( selector ) => document.querySelector( selector ).textContent;
const press = ( key ) => window.jQuery( document ).trigger( window.jQuery.Event( 'keydown', { key } ) );
const pressEscape = () => press( 'Escape' );
const isPlaying = () => 'none' !== document.getElementById( 'photo-comp-slideshow-modal' ).style.display;

async function play( button, images = IMAGES ) {
	window.jQuery.ajax = ( request ) => request.success( { success: true, data: { images } } );
	document.getElementById( button ).click();
	await settle();
}

beforeEach( async () => {
	jest.resetModules();
	document.body.innerHTML = PAGE;
	window.Image = LoadedImage;
	window.photoCompetitionManagerSlideshow = {
		ajaxUrl: '/ajax',
		nonce: 'n',
		restNonce: 'r',
		liveUrls: { start: '/live/start', show: '/live/show', stop: '/live/stop' },
		strings: { judge: 'Judge %d', reconnecting: 'Reconnecting' },
	};
	window.alert = jest.fn();
	window.jQuery = require( 'jquery' );
	window.jQuery.fx.off = true;
	jest.useFakeTimers();
	require( '../../src/assets/js/admin-slideshow' );
	await settle();
} );

afterEach( () => {
	window.jQuery( document ).off();
	jest.useRealTimers();
} );

describe( 'the score slideshow', () => {
	it( 'shows each image with its total score, author, category and grade', async () => {
		await play( 'scores' );

		expect( shown() ).toBe( '/1.jpg' );
		expect( text( '.slide-score' ) ).toBe( '17' );
		expect( text( '.slide-author' ) ).toBe( 'Lee Camera Club' );
		expect( text( '.slide-category' ) ).toContain( 'Colour' );
		expect( text( '.slide-category' ) ).toContain( 'Beginner' );

		await seconds( 3 );

		expect( shown() ).toBe( '/2.jpg' );
		expect( text( '.slide-score' ) ).toBe( '0' );
		expect( text( '.slide-author' ) ).toBe( 'Shandon Photo Club' );
	} );

	it( 'names nobody when the slides have no author', async () => {
		await play( 'scores' );
		expect( text( '.slide-author' ) ).toBe( 'Lee Camera Club' );
		pressEscape();

		await play( 'scores', [ { ...IMAGES[ 1 ], author: undefined } ] );

		expect( text( '.slide-author' ) ).toBe( '' );
	} );

	it( 'starts again after the last image until Escape is pressed', async () => {
		await play( 'scores' );
		await seconds( 6 );

		expect( shown() ).toBe( '/1.jpg' );
		expect( isPlaying() ).toBe( true );

		pressEscape();
		await seconds( 3 );

		expect( isPlaying() ).toBe( false );
		expect( shown() ).toBe( '/1.jpg' );
	} );

	it( 'goes back from the first image to the last, for another look after it starts again', async () => {
		await play( 'scores' );

		press( 'ArrowLeft' );
		await settle();

		expect( shown() ).toBe( '/2.jpg' );
	} );

	it( 'stops when Escape only leaves full screen, as browsers keep that key press to themselves', async () => {
		await play( 'scores' );
		expect( isPlaying() ).toBe( true );

		document.dispatchEvent( new Event( 'fullscreenchange' ) );
		await settle();

		expect( isPlaying() ).toBe( false );
	} );

	it( 'starts once when the button is pressed again, before it starts or while it plays', async () => {
		const requests = [];
		window.jQuery.ajax = ( request ) => requests.push( request );
		const button = document.getElementById( 'scores' );
		button.click();
		button.click();
		requests.forEach( ( request ) => request.success( { success: true, data: { images: IMAGES } } ) );
		await settle();
		await seconds( 3 );
		button.click();

		expect( requests ).toHaveLength( 1 );
		expect( shown() ).toBe( '/2.jpg' );

		pressEscape();
		button.click();
		expect( requests ).toHaveLength( 2 );
	} );

	it.each( [
		[ 'is refused', ( request ) => request.success( { success: false, data: {} } ) ],
		[ 'fails', ( request ) => request.error() ],
	] )( 'can be started again after a request %s', async ( name, answer ) => {
		window.jQuery.ajax = answer;
		document.getElementById( 'scores' ).click();

		await play( 'scores' );

		expect( isPlaying() ).toBe( true );
	} );

	describe( 'with images that load slowly', () => {
		const THREE = [ ...IMAGES, { ...IMAGES[ 0 ], id: 3, url: '/3.jpg', score: 25 } ];

		beforeEach( async () => {
			SlowImage.loading = {};
			window.Image = SlowImage;
			await play( 'scores', THREE );
			await finishLoading( '/1.jpg' );
		} );

		it( 'gives an image its full time when a key is pressed just before the last one ran out', async () => {
			await seconds( 2 );
			press( 'ArrowRight' );
			await seconds( 2 );
			await finishLoading( '/2.jpg' );
			await finishLoading( '/3.jpg' );

			expect( shown() ).toBe( '/2.jpg' );
			await seconds( 2 );
			expect( shown() ).toBe( '/2.jpg' );
			await seconds( 1 );
			expect( shown() ).toBe( '/3.jpg' );
		} );

		it( 'ignores an image that loads after the slideshow moved on from it', async () => {
			press( 'ArrowLeft' );
			press( 'ArrowRight' );
			await settle();
			await finishLoading( '/3.jpg' );

			expect( shown() ).toBe( '/1.jpg' );
			expect( text( '.slide-score' ) ).toBe( '17' );
		} );

		it( 'ignores an image that loads after another slideshow started', async () => {
			press( 'ArrowLeft' );
			pressEscape();
			await play( 'replay', [ { id: 1, url: '/1.jpg', random_number: 4 } ] );
			await finishLoading( '/3.jpg' );

			expect( shown() ).toBe( '/1.jpg' );
			expect( document.querySelector( '.slideshow-score-info' ).style.display ).toBe( 'none' );
		} );
	} );

	it( 'says why the scores were refused', async () => {
		window.jQuery.ajax = ( request ) => request.success( { success: false, data: { message: 'Close voting first.' } } );
		document.getElementById( 'scores' ).click();

		expect( window.alert ).toHaveBeenCalledWith( 'Close voting first.' );
	} );
} );

describe( "a category's replay", () => {
	it( 'uses the slideshow duration, shows no score and ends after the last image', async () => {
		await play( 'scores' );
		pressEscape();

		await play( 'replay', IMAGES.map( ( { id, url, random_number } ) => ( { id, url, random_number } ) ) );

		expect( text( '.image-number' ) ).toBe( '#4' );
		expect( document.querySelector( '.slideshow-score-info' ).style.display ).toBe( 'none' );

		await seconds( 3 );
		expect( shown() ).toBe( '/2.jpg' );

		await seconds( 3 );
		expect( isPlaying() ).toBe( false );
	} );

	it.each( [
		[ 'critique', 1 ],
		[ 'replay', undefined ],
	] )( 'asks for critiques only from a Critique button: %s', ( button, critiques ) => {
		window.jQuery.ajax = jest.fn();
		document.getElementById( button ).click();

		expect( window.jQuery.ajax.mock.calls[ 0 ][ 0 ].data.critiques ).toBe( critiques );
	} );

	it( 'shows each critique as plain text beside its image, and nothing beside one without any', async () => {
		const panel = () => document.querySelector( '.slideshow-critiques' );
		const written = { ...IMAGES[ 0 ], score: undefined, critiques: [ '<img src=x>\nLovely', 'Too dark' ] };
		const bare = { ...IMAGES[ 1 ], score: undefined, critiques: [] };
		await play( 'critique', [ written, bare ] );

		expect( panel().hidden ).toBe( false );
		expect( Array.from( panel().children, ( child ) => child.textContent ) ).toEqual( [ '<img src=x>\nLovely', 'Too dark' ] );
		expect( panel().querySelector( 'img' ) ).toBeNull();

		press( 'ArrowRight' );
		await settle();
		expect( shown() ).toBe( '/2.jpg' );
		expect( panel().hidden ).toBe( true );

		press( 'ArrowLeft' );
		await settle();
		pressEscape();
		await play( 'replay', [ IMAGES[ 1 ] ] );
		expect( panel().hidden ).toBe( true );
	} );

	it.each( [
		[ 'ArrowDown', 'ArrowUp' ],
		[ 'PageDown', 'PageUp' ],
	] )( 'scrolls critiques too long for the screen with %s and %s, staying on the image', async ( down, up ) => {
		const panel = () => document.querySelector( '.slideshow-critiques' );
		await play( 'critique', [ { ...IMAGES[ 0 ], score: undefined, critiques: [ 'A long critique' ] }, IMAGES[ 1 ] ] );
		Object.defineProperty( panel(), 'clientHeight', { value: 200 } );
		Object.defineProperty( panel(), 'scrollHeight', { value: 1000 } );

		press( down );
		await settle();
		expect( panel().scrollTop ).toBeGreaterThan( 0 );
		expect( shown() ).toBe( '/1.jpg' );

		press( up );
		await settle();
		expect( panel().scrollTop ).toBe( 0 );
		expect( shown() ).toBe( '/1.jpg' );
	} );

	it( 'waits on each image when its critique duration is 0', async () => {
		await play( 'critique' );
		await seconds( 60 );

		expect( shown() ).toBe( '/1.jpg' );
	} );
} );

describe( 'the live judging slideshow', () => {
	const SLIDES = [
		{ id: 1, url: '/1.jpg', random_number: 4 },
		{ id: 2, url: '/2.jpg', random_number: 9 },
		{ id: 3, url: '/3.jpg', random_number: 2 },
	];
	// Image ID => the scores its two judges have given, null for none.
	let scores;
	let disqualified;
	let refusal;
	let reported;
	let offline;
	let lag; // Seconds the server takes to answer a report.
	let taking; // The image whose scores the server takes.

	const ticks = () => Array.from( document.querySelectorAll( '.slideshow-judge' ), ( judge ) => judge.classList.contains( 'is-scored' ) );
	const total = () => ( 'none' === document.querySelector( '.slideshow-live-total' ).style.display ? null : text( '.live-total' ) );
	const answer = ( body, status = 200 ) => Promise.resolve( { ok: status < 400, status, json: () => Promise.resolve( body ) } );

	beforeEach( () => {
		scores = { 1: [ null, null ], 2: [ null, null ], 3: [ null, null ] };
		disqualified = [];
		refusal = null;
		reported = [];
		offline = false;
		lag = 0;
		taking = null;
		// The page, which it loads again as it stops.
		window.jQuery.ajax = () => window.jQuery.Deferred().promise();
		window.fetch = jest.fn( ( url, { body } ) => {
			if ( offline ) {
				return Promise.reject( new Error( 'offline' ) );
			}
			if ( '/live/start' === url ) {
				return refusal ? answer( refusal, 409 ) : answer( { run: 'run', slides: SLIDES, start: startAt } );
			}
			if ( '/live/stop' === url ) {
				reported.push( 'stop' );
				return answer( {} );
			}
			if ( refusal ) {
				return answer( refusal, 409 );
			}
			const image = Number( body.get( 'image' ) );
			reported.push( image );
			taking = body.get( 'closing' ) ? null : image;
			const given = scores[ image ];
			const state = {
				judges: given.map( ( score, i ) => ( { number: i + 1, scored: null !== score } ) ),
				total: given.includes( null ) ? null : given[ 0 ] + given[ 1 ],
				on_ballot: ! disqualified.includes( image ),
			};
			return new Promise( ( resolve ) => ( lag ? setTimeout( resolve, lag * 1000 ) : resolve() ) ).then( () => answer( state ) );
		} );
	} );

	let startAt = 0;
	async function playLive( { from = 0, duration = 3 } = {} ) {
		startAt = from;
		document.querySelector( '.photo-comp-step-duration' ).value = duration;
		document.getElementById( 'live' ).click();
		await settle();
		await settle();
	}

	it( 'waits for every judge, then shows the total for its time and moves on', async () => {
		await playLive();
		expect( text( '.image-number' ) ).toBe( '#4' );
		expect( text( '.slideshow-judges' ) ).toContain( 'Judge 2' );

		scores[ 1 ] = [ null, 5 ];
		await seconds( 60 );
		expect( ticks() ).toEqual( [ false, true ] );
		expect( total() ).toBeNull();
		press( ' ' );
		press( 'ArrowRight' );
		await settle();
		expect( shown() ).toBe( '/1.jpg' );

		scores[ 1 ] = [ 4, 5 ];
		await seconds( 1 );
		expect( total() ).toBe( '9' );
		await seconds( 2 );
		expect( shown() ).toBe( '/1.jpg' );
		await seconds( 1 );
		expect( shown() ).toBe( '/2.jpg' );
		expect( total() ).toBeNull();
		expect( ticks() ).toEqual( [ false, false ] );
		expect( reported ).toContain( 2 );
	} );

	it( 'updates a total that changes, and starts its time again', async () => {
		scores[ 1 ] = [ 4, 5 ];
		await playLive();
		expect( total() ).toBe( '9' );
		await seconds( 1 );
		scores[ 1 ] = [ 3, 5 ];
		await seconds( 1 );
		expect( total() ).toBe( '8' );
		await seconds( 2 );
		expect( shown() ).toBe( '/1.jpg' );
		await seconds( 1 );
		expect( shown() ).toBe( '/2.jpg' );
	} );

	it.each( [ [ 'a fast', 0, 2.5 ], [ 'a slow', 0.7, 3.5 ] ] )( 'shows a total changed at the last moment for its full time, on %s connection', async ( speed, delay, at ) => {
		scores[ 1 ] = [ 4, 5 ];
		lag = delay;
		await playLive();
		await seconds( at );
		expect( total() ).toBe( '9' );
		scores[ 1 ] = [ 3, 5 ];
		await seconds( 1.4 );
		expect( total() ).toBe( '8' );
		expect( taking ).toBe( 1 );
		await seconds( 1.5 );
		expect( shown() ).toBe( '/1.jpg' );
		await seconds( 3 );
		expect( shown() ).toBe( '/2.jpg' );
	} );

	it( 'stays on the image while it cannot check for a late change', async () => {
		scores[ 1 ] = [ 4, 5 ];
		await playLive();
		await seconds( 2.5 );
		offline = true;
		await seconds( 60 );
		expect( shown() ).toBe( '/1.jpg' );
		offline = false;
		await seconds( 1 );
		expect( shown() ).toBe( '/2.jpg' );
	} );

	it( 'waits for Space once the total is up when the duration is 0', async () => {
		scores[ 1 ] = [ 4, 5 ];
		await playLive( { duration: 0 } );
		await seconds( 60 );
		expect( shown() ).toBe( '/1.jpg' );
		press( ' ' );
		await settle();
		expect( shown() ).toBe( '/2.jpg' );
	} );

	it( 'goes back to an earlier image and keeps the last total up until it is stopped', async () => {
		scores = { 1: [ 1, 1 ], 2: [ 2, 2 ], 3: [ 3, 3 ] };
		await playLive( { from: 2 } );
		expect( total() ).toBe( '6' );
		await seconds( 60 );
		press( 'ArrowRight' );
		expect( isPlaying() ).toBe( true );
		expect( shown() ).toBe( '/3.jpg' );

		press( 'ArrowLeft' );
		await seconds( 0 );
		expect( shown() ).toBe( '/2.jpg' );
		expect( total() ).toBe( '4' );

		document.querySelector( '.slideshow-stop' ).click();
		await settle();
		expect( isPlaying() ).toBe( false );
		expect( reported.pop() ).toBe( 'stop' );
		reported = [];
		await seconds( 10 );
		expect( reported ).toEqual( [] );
	} );

	it( 'says so once the last image has its total, and then leaving full screen finishes', async () => {
		const saysLast = () => 'none' !== document.querySelector( '.slideshow-live-over' ).style.display;
		const leaveFullScreen = () => document.dispatchEvent( new Event( 'fullscreenchange' ) );
		scores = { 1: [ 1, 1 ], 2: [ 2, 2 ], 3: [ 3, null ] };
		await playLive( { from: 1 } );
		expect( saysLast() ).toBe( false );
		await seconds( 3 );
		expect( shown() ).toBe( '/3.jpg' );
		expect( saysLast() ).toBe( false );
		leaveFullScreen();
		expect( isPlaying() ).toBe( true );

		scores[ 3 ] = [ 3, 3 ];
		await seconds( 1 );
		expect( saysLast() ).toBe( true );
		leaveFullScreen();
		expect( isPlaying() ).toBe( false );
	} );

	// Everyone watches the judges' labels, so the message goes where they were (#483).
	it( 'swaps the judges for the last-image message, until it goes back an image', async () => {
		const isShown = ( selector ) => 'none' !== document.querySelector( selector ).style.display;
		const onScreen = () => [ '.slideshow-judges', '.slideshow-live-over' ].filter( isShown );
		scores = { 1: [ 1, 1 ], 2: [ 2, 2 ], 3: [ 3, null ] };
		await playLive( { from: 2 } );
		expect( onScreen() ).toEqual( [ '.slideshow-judges' ] );

		scores[ 3 ] = [ 3, 3 ];
		await seconds( 1 );
		expect( onScreen() ).toEqual( [ '.slideshow-live-over' ] );
		await seconds( 5 );
		expect( onScreen() ).toEqual( [ '.slideshow-live-over' ] );

		press( 'ArrowLeft' );
		await seconds( 0 );
		expect( onScreen() ).toEqual( [ '.slideshow-judges' ] );
	} );

	it( 'says the connection dropped in place of the last-image message, until it is back', async () => {
		const isShown = ( selector ) => 'none' !== document.querySelector( selector ).style.display;
		scores = { 1: [ 1, 1 ], 2: [ 2, 2 ], 3: [ 3, 3 ] };
		await playLive( { from: 2 } );
		expect( isShown( '.slideshow-live-over' ) ).toBe( true );

		offline = true;
		await seconds( 1 );
		expect( isShown( '.slideshow-judges' ) ).toBe( true );
		expect( isShown( '.slideshow-live-over' ) ).toBe( false );

		offline = false;
		await seconds( 1 );
		expect( isShown( '.slideshow-judges' ) ).toBe( false );
		expect( isShown( '.slideshow-live-over' ) ).toBe( true );
	} );

	it( 'brings the judges\' progress on the page up to date when it stops', async () => {
		window.jQuery.ajax = () => window.jQuery.Deferred().resolve( '<div><div class="photo-comp-judges-progress"><p>2 of 3 scored</p></div></div>' ).promise();
		await playLive();
		document.querySelector( '.slideshow-stop' ).click();
		await settle();
		expect( text( '.photo-comp-judges-progress' ) ).toBe( '2 of 3 scored' );
	} );

	it( 'stays paused until resumed', async () => {
		scores[ 1 ] = [ 4, 5 ];
		await playLive();
		press( ' ' );
		await seconds( 60 );
		expect( shown() ).toBe( '/1.jpg' );
		press( ' ' );
		await seconds( 3 );
		expect( shown() ).toBe( '/2.jpg' );
	} );

	it( 'skips an image disqualified partway', async () => {
		await playLive();
		disqualified = [ 1 ];
		await seconds( 1 );
		expect( shown() ).toBe( '/2.jpg' );
		press( 'ArrowLeft' );
		await settle();
		expect( shown() ).toBe( '/2.jpg' );
	} );

	it( 'stops and says why when the server refuses, but rides out a lost connection', async () => {
		await playLive();
		offline = true;
		await seconds( 5 );
		expect( isPlaying() ).toBe( true );
		expect( text( '.slideshow-judges' ) ).toContain( 'Reconnecting' );
		offline = false;
		await seconds( 1 );
		expect( text( '.slideshow-judges' ) ).not.toContain( 'Reconnecting' );

		refusal = { code: 'taken_over', message: 'Started in another window.' };
		await seconds( 1 );
		expect( isPlaying() ).toBe( false );
		expect( window.alert ).toHaveBeenCalledWith( 'Started in another window.' );
	} );

	it( 'says why it cannot start', async () => {
		refusal = { code: 'voting_closed', message: 'Voting is not open.' };
		await playLive();
		expect( isPlaying() ).toBe( false );
		expect( window.alert ).toHaveBeenCalledWith( 'Voting is not open.' );
	} );

	it( 'leaves the other slideshows without totals or judges', async () => {
		await playLive();
		document.querySelector( '.slideshow-stop' ).click();
		await settle();
		await play( 'replay', [ { id: 1, url: '/1.jpg', random_number: 4 } ] );
		expect( total() ).toBeNull();
		expect( ticks() ).toEqual( [] );
		press( 'ArrowRight' );
		expect( isPlaying() ).toBe( false );
	} );
} );
