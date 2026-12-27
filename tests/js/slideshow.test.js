/**
 * Tests for the [competition_slideshow] shortcode's slideshow, which anyone who can see the page can run.
 */

const IMAGES = [
	{ id: 1, url: '/1.jpg', random_number: 4, position: 1 },
	{ id: 2, url: '/2.jpg', random_number: 9, position: 2 },
];

const PAGE = `
	<div class="photo-comp-slideshow-container" data-images='${ JSON.stringify( IMAGES ) }'>
		<button class="slideshow-start"></button>
		<button class="slideshow-stop" disabled></button>
		<input id="slideshow-interval" value="10" />
		<div class="slideshow-display" style="display: none;">
			<img class="slideshow-current-image" />
			<button class="slideshow-exit"></button>
		</div>
	</div>`;

/** An image that loads as soon as it's given its address. */
class LoadedImage {
	set src( url ) {
		this.complete = true;
		this.onload();
	}
}

const settle = () => jest.advanceTimersByTimeAsync( 0 );
const click = ( selector ) => document.querySelector( selector ).click();
const isPlaying = () => 'none' !== document.querySelector( '.slideshow-display' ).style.display;

beforeEach( async () => {
	jest.resetModules();
	document.body.innerHTML = PAGE;
	window.Image = LoadedImage;
	window.jQuery = require( 'jquery' );
	window.jQuery.fx.off = true;
	window.jQuery.ajax = jest.fn();
	jest.useFakeTimers();
	require( '../../src/assets/js/slideshow' );
	await settle();
	click( '.slideshow-start' );
	await settle();
	expect( isPlaying() ).toBe( true );
} );

afterEach( () => {
	window.jQuery( document ).off();
	jest.useRealTimers();
	expect( window.jQuery.ajax ).not.toHaveBeenCalled();
} );

describe( 'the public slideshow ends straight away, without a request', () => {
	it( 'when Stop is clicked', () => {
		click( '.slideshow-stop' );

		expect( isPlaying() ).toBe( false );
	} );

	it( 'when the X button is clicked', () => {
		click( '.slideshow-exit' );

		expect( isPlaying() ).toBe( false );
	} );

	// Full screen can be refused or unsupported; then the page does see the key.
	it( 'when Escape is pressed outside full screen', () => {
		document.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );

		expect( isPlaying() ).toBe( false );
	} );

	it( 'after the last image', async () => {
		await jest.advanceTimersByTimeAsync( 20000 );

		expect( isPlaying() ).toBe( false );
	} );

	// Escape in full screen: the browser leaves full screen and the page never sees the key.
	it( 'when the browser leaves full screen', () => {
		document.dispatchEvent( new Event( 'fullscreenchange' ) );

		expect( isPlaying() ).toBe( false );
	} );
} );

it( 'keeps playing when it goes full screen, and Stop leaves full screen', async () => {
	const setFullScreen = ( element ) => {
		document.fullscreenElement = element;
		document.dispatchEvent( new Event( 'fullscreenchange' ) );
	};
	window.HTMLElement.prototype.requestFullscreen = async function () {
		setFullScreen( this );
	};
	document.exitFullscreen = async () => setFullScreen( null );

	try {
		click( '.slideshow-stop' );
		click( '.slideshow-start' );
		await settle();

		expect( document.fullscreenElement ).not.toBeNull();
		expect( isPlaying() ).toBe( true );

		click( '.slideshow-stop' );

		expect( document.fullscreenElement ).toBeNull();
		expect( isPlaying() ).toBe( false );
	} finally {
		delete window.HTMLElement.prototype.requestFullscreen;
		delete document.exitFullscreen;
		delete document.fullscreenElement;
	}
} );
