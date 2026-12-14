/**
 * Tests for the email job progress notice.
 */

require( '../../src/assets/js/admin-email-job' );

const RUNNING = '<div class="notice photo-comp-email-job" data-ajax-url="/ajax" data-job-id="job"></div>';
const FINISHED = '<div class="notice notice-success">Sent 2 of 2 emails.</div>';

async function sendLastBatch( page ) {
	document.body.innerHTML = RUNNING + page;
	window.fetch = jest.fn( () =>
		Promise.resolve( {
			json: () => Promise.resolve( { success: true, data: { html: FINISHED } } ),
		} )
	);

	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
	await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
}

describe( 'when the last email is sent', () => {
	const realLocation = window.location;

	beforeEach( () => {
		delete window.location;
		window.location = { reload: jest.fn() };
	} );

	afterEach( () => {
		window.location = realLocation;
		delete window.fetch;
	} );

	it( 'reloads a page that left things out while sending', async () => {
		await sendLastBatch( '<p data-photo-comp-reload-when-sent></p>' );

		expect( window.location.reload ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'shows the result without reloading any other page, which may have unsaved changes', async () => {
		await sendLastBatch( '<form></form>' );

		expect( document.body.textContent ).toContain( 'Sent 2 of 2 emails.' );
		expect( window.location.reload ).not.toHaveBeenCalled();
	} );
} );
