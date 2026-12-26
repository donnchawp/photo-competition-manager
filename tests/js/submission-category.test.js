/**
 * Tests for moving entries between categories on the upload page.
 */

const { setLocaleData, resetLocaleData } = require( '@wordpress/i18n' );

require( '../../assets/src/js/submission-category' );

/**
 * Render the member's entries, each with a category drop-down, and start the script on them.
 *
 * @param {string[]} entryCategories The category each entry is in.
 * @param {Object}   categories      The competition's categories, keyed by slug.
 * @param {string[]} statuses        Each entry's status, entered when left out.
 */
function renderPage( entryCategories, categories, statuses = [] ) {
	window.photoCompCategoryUpdate = { token: 'abc', apiUrl: 'https://example.com/wp-json/', nonce: 'n', categories };
	const options = Object.keys( categories ).map( ( slug ) => `<option value="${ slug }">${ slug }</option>` ).join( '' );
	const selects = entryCategories.map( ( category, i ) => `
		<select class="submission-category-select" data-submission-id="${ i + 1 }" data-original-category="${ category }" data-entry-status="${ statuses[ i ] || 'entered' }">${ options }</select>` ).join( '' );
	document.body.innerHTML = `
		<div id="category-change-status" class="category-change-status" style="display: none;"></div>
		${ selects }
		<button type="button" id="save-category-changes" style="display: none;">
			Save Category Changes
		</button>`;
	document.querySelectorAll( '.submission-category-select' ).forEach( ( select, i ) => {
		select.value = entryCategories[ i ];
	} );
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
}

/**
 * Move an entry to another category.
 *
 * @param {number} index    Which entry, counting from 0.
 * @param {string} category The category to move it to.
 */
function move( index, category ) {
	const select = document.querySelectorAll( '.submission-category-select' )[ index ];
	select.value = category;
	select.dispatchEvent( new Event( 'change' ) );
}

const status = () => document.getElementById( 'category-change-status' );
const saveButton = () => document.getElementById( 'save-category-changes' );
const threeCategories = {
	colour: { label: 'Colour', quota: 1 },
	mono: { label: 'Mono', quota: 2 },
	nature: { label: 'Nature', quota: 2 },
};

describe( 'category changes', () => {
	beforeEach( () => {
		window.alert = jest.fn();
	} );

	it( 'says one change is pending, in the singular', () => {
		renderPage( [ 'colour', 'mono' ], threeCategories );
		move( 0, 'nature' );

		expect( status().textContent ).toBe( '1 category change pending. Click "Save Category Changes" to apply.' );
	} );

	it( 'says how many changes are pending, in the plural', () => {
		renderPage( [ 'colour', 'mono' ], threeCategories );
		move( 0, 'nature' );
		move( 1, 'nature' );

		expect( status().textContent ).toBe( '2 category changes pending. Click "Save Category Changes" to apply.' );
	} );

	it( 'lists the categories over quota', () => {
		renderPage( [ 'mono', 'nature' ], threeCategories );
		move( 1, 'colour' );
		move( 0, 'colour' );

		expect( status().querySelector( 'strong' ).textContent ).toBe( 'Warning: Category quotas exceeded' );
		expect( Array.from( status().querySelectorAll( 'li' ), ( li ) => li.textContent ) ).toEqual( [ 'Colour: 2/1 (over quota)' ] );
		expect( status().querySelector( 'p' ).textContent ).toBe( 'Please adjust categories before saving.' );
		expect( saveButton().disabled ).toBe( true );
	} );

	it( "counts a panel's substitutes apart from its entries, and leaves out disqualified ones", () => {
		const panels = {
			colour: { label: 'Colour', quota: 1, substitutes: 1 },
			mono: { label: 'Mono', quota: 1, substitutes: 1 },
		};
		renderPage( [ 'colour', 'colour', 'colour', 'mono' ], panels, [ 'entered', 'substitute', 'disqualified', 'substitute' ] );

		move( 3, 'colour' );
		expect( Array.from( status().querySelectorAll( 'li' ), ( li ) => li.textContent ) ).toEqual( [ 'Colour: 2/1 substitutes (over the limit)' ] );

		move( 3, 'mono' );
		move( 0, 'mono' );
		expect( status().querySelectorAll( 'li' ) ).toHaveLength( 0 );
		expect( saveButton().disabled ).toBe( false );
	} );

	describe( 'with two entries and two categories', () => {
		const twoCategories = ( quota, substitutes = 0 ) => ( {
			colour: { label: 'Colour', quota, substitutes },
			mono: { label: 'Mono', quota, substitutes },
		} );
		const chosen = () => Array.from( document.querySelectorAll( '.submission-category-select' ), ( select ) => select.value );

		it( 'swaps the other entry out of a category that takes one', () => {
			renderPage( [ 'colour', 'mono' ], twoCategories( 1 ) );
			move( 0, 'mono' );

			expect( chosen() ).toEqual( [ 'mono', 'colour' ] );
			expect( saveButton().disabled ).toBe( false );
		} );

		it( 'leaves the other entry where it is when the category takes both', () => {
			renderPage( [ 'colour', 'mono' ], twoCategories( 2 ) );
			move( 0, 'mono' );

			expect( chosen() ).toEqual( [ 'mono', 'mono' ] );
			expect( status().textContent ).toBe( '1 category change pending. Click "Save Category Changes" to apply.' );
			expect( saveButton().disabled ).toBe( false );
		} );

		it( 'leaves a substitute beside the entry when the panel has a place for each', () => {
			renderPage( [ 'colour', 'mono' ], twoCategories( 1, 1 ), [ 'entered', 'substitute' ] );
			move( 0, 'mono' );

			expect( chosen() ).toEqual( [ 'mono', 'mono' ] );
			expect( saveButton().disabled ).toBe( false );
		} );

		it( 'has nothing to save once a swap is undone', () => {
			renderPage( [ 'colour', 'mono' ], twoCategories( 1 ) );
			move( 0, 'mono' );
			move( 0, 'colour' );

			expect( chosen() ).toEqual( [ 'colour', 'mono' ] );
			expect( saveButton().style.display ).toBe( 'none' );
		} );

		it( 'puts the other entry back when a swap is undone, even where the first category takes both', () => {
			const categories = twoCategories( 1 );
			categories.colour.quota = 2;
			renderPage( [ 'colour', 'mono' ], categories );
			move( 0, 'mono' );
			move( 0, 'colour' );

			expect( chosen() ).toEqual( [ 'colour', 'mono' ] );
			expect( saveButton().style.display ).toBe( 'none' );
		} );

		it( 'leaves the other entry where it is once the swap is saved', async () => {
			global.fetch = jest.fn().mockResolvedValue( { ok: true, json: async () => ( {} ) } );
			const categories = twoCategories( 1 );
			categories.colour.quota = 2;
			renderPage( [ 'colour', 'mono' ], categories );
			move( 0, 'mono' );
			saveButton().click();
			await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
			delete global.fetch;
			move( 0, 'colour' );

			expect( chosen() ).toEqual( [ 'colour', 'colour' ] );
		} );
	} );

	it( 'shows a category label with HTML in it as written', () => {
		renderPage( [ 'mono', 'nature' ], { ...threeCategories, colour: { label: '<b>Colour</b>', quota: 1 } } );
		move( 1, 'colour' );
		move( 0, 'colour' );

		expect( status().querySelector( 'li' ).textContent ).toBe( '<b>Colour</b>: 2/1 (over quota)' );
		expect( status().querySelector( 'b' ) ).toBeNull();
	} );

	describe( 'saving', () => {
		afterEach( () => {
			delete global.fetch;
		} );

		it( 'says the changes were saved and puts the button back', async () => {
			global.fetch = jest.fn().mockResolvedValue( { ok: true, json: async () => ( {} ) } );
			renderPage( [ 'colour', 'mono' ], threeCategories );
			move( 0, 'nature' );

			saveButton().click();
			expect( saveButton().textContent ).toBe( 'Saving...' );
			expect( status().textContent ).toBe( 'Saving changes...' );
			await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

			expect( status().textContent ).toBe( '✓ Successfully updated 1 category assignment.' );
			expect( saveButton().textContent ).toBe( 'Save Category Changes' );
			expect( global.fetch ).toHaveBeenCalledTimes( 1 );
			const [ url, options ] = global.fetch.mock.calls[ 0 ];
			expect( url ).toBe( 'https://example.com/wp-json/photo-comp/v1/upload/categories?token=abc' );
			expect( JSON.parse( options.body ) ).toEqual( { changes: { 1: 'nature' } } );
		} );

		it( 'says why nothing changed', async () => {
			global.fetch = jest.fn().mockResolvedValue( { ok: false, json: async () => ( { message: 'Too many.' } ) } );
			renderPage( [ 'colour', 'mono' ], threeCategories );
			move( 0, 'nature' );

			saveButton().click();
			await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

			expect( status().textContent ).toBe( 'No categories were changed: Too many.' );
		} );
	} );

	describe( 'on a site in another language', () => {
		beforeEach( () => {
			setLocaleData(
				{
					'': { domain: 'photo-competition-manager', plural_forms: 'nplurals=2; plural=n != 1;' },
					'%1$d category change pending. Click "%2$s" to apply.': [
						'%1$d athrú amháin. Brúigh "%2$s".',
						'%1$d athruithe. Brúigh "%2$s".',
					],
					'Please adjust categories before saving.': [ '<b>Athraigh</b> na catagóirí.' ],
				},
				'photo-competition-manager'
			);
		} );

		afterEach( () => {
			resetLocaleData( undefined, 'photo-competition-manager' );
		} );

		it( 'picks the translated singular and plural, naming the button as the page shows it', () => {
			renderPage( [ 'colour', 'mono' ], threeCategories );
			move( 0, 'nature' );
			expect( status().textContent ).toBe( '1 athrú amháin. Brúigh "Save Category Changes".' );

			move( 1, 'nature' );
			expect( status().textContent ).toBe( '2 athruithe. Brúigh "Save Category Changes".' );
		} );

		it( 'shows markup in a translation as written', () => {
			renderPage( [ 'mono', 'nature' ], threeCategories );
			move( 1, 'colour' );
			move( 0, 'colour' );

			expect( status().querySelector( 'p' ).textContent ).toBe( '<b>Athraigh</b> na catagóirí.' );
			expect( status().querySelector( 'b' ) ).toBeNull();
		} );
	} );
} );
