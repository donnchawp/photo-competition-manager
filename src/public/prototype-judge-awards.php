<?php
/**
 * PROTOTYPE, throwaway. Branch prototype/judge-awards only; never merge.
 *
 * Question: what should the page look like where a judge picks Gold, Silver,
 * Bronze and two Honourable Mention from a category's top-scoring images?
 *
 * Three variants on the judge's Voting page, switchable with ?variant=A|B|C:
 *   /voting/?awards_prototype=1&competition=<slug>&variant=A
 * Uses the competition's real results (top 10 per category and grade).
 * Picks live in the browser only; nothing is saved. Loaded only with WP_DEBUG.
 *
 * Verdict (2026-12-10, maintainer): variant A, award slots above a grid of
 * the top-scoring images. B and C stay here for reference only.
 *
 * @package PhotoCompetitionManager
 */

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Service\Results_Ranking;
use PhotoCompetitionManager\Support\Competition_Settings;

defined( 'ABSPATH' ) || exit;

add_filter(
	'the_content',
	static function ( $content ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Prototype, read-only.
		if ( ! isset( $_GET['awards_prototype'] ) || ! in_the_loop() ) {
			return $content;
		}
		$slug = isset( $_GET['competition'] ) ? sanitize_title( wp_unslash( $_GET['competition'] ) ) : '';
		// phpcs:enable

		$competition = ( new Competitions_Repository() )->find_by_slug( $slug );
		if ( ! $competition ) {
			return '<p>Prototype: no competition "' . esc_html( $slug ) . '".</p>';
		}

		$ranking = new Results_Ranking( new Images_Repository(), new Votes_Repository(), new Members_Repository() );
		$entries = new Entries();
		$groups  = array();
		foreach ( Competition_Settings::get_categories( Competition_Settings::parse( $competition->settings ) ) as $category ) {
			foreach ( $ranking->rank_category( (int) $competition->id, (string) $category['slug'] ) as $grade ) {
				$top = array();
				foreach ( array_slice( $grade['entries'], 0, 10 ) as $entry ) {
					if ( ! $entry['image'] ) {
						continue;
					}
					$urls  = $entries->public_urls( $competition, $entry['image'] );
					$top[] = array(
						'id'       => (int) $entry['image']->id,
						'number'   => (int) $entry['image']->id,
						'score'    => (int) $entry['total_score'],
						'position' => (int) $entry['position'],
						'full'     => $urls['full'],
						'thumb'    => $urls['thumb'],
					);
				}
				if ( $top ) {
					$groups[] = array(
						'key'   => $category['slug'] . '/' . $grade['slug'],
						'label' => $category['label'] . ' · ' . $grade['label'],
						'top'   => $top,
					);
				}
			}
		}

		$data = array(
			'title'  => $competition->title,
			'groups' => $groups,
		);

		ob_start();
		?>
<div id="pa-root"></div>
<div id="pa-switcher" role="toolbar" aria-label="Prototype variant">
	<button type="button" data-step="-1" aria-label="Previous variant">&larr;</button>
	<span id="pa-label"></span>
	<button type="button" data-step="1" aria-label="Next variant">&rarr;</button>
</div>
<style>
#pa-root{max-width:1200px;margin:0 auto;font-size:16px}
#pa-root *{box-sizing:border-box}
#pa-root img{display:block;width:100%;height:100%;object-fit:cover}
#pa-switcher{position:fixed;bottom:16px;left:50%;transform:translateX(-50%);z-index:99999;display:flex;align-items:center;gap:12px;background:#111;color:#fff;padding:8px 14px;border-radius:999px;box-shadow:0 6px 20px rgba(0,0,0,.35);font:600 14px/1 system-ui,sans-serif}
#pa-switcher button{background:#333;color:#fff;border:0;border-radius:999px;width:30px;height:30px;cursor:pointer;font-size:16px}
.pa-groups{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 16px}
.pa-groups button{border:1px solid #bbb;background:#fff;border-radius:4px;padding:6px 10px;cursor:pointer;font-size:14px}
.pa-groups button[aria-pressed=true]{background:#1d2327;color:#fff;border-color:#1d2327}
.pa-state{margin:24px 0 80px;padding:10px;background:#f6f7f7;border:1px dashed #999;font:12px/1.4 ui-monospace,monospace;white-space:pre-wrap}
.pa-badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:700;color:#111}
.pa-gold{background:#f5c542}.pa-silver{background:#c9ced6}.pa-bronze{background:#d99a5b}.pa-hc{background:#a8d5ba}
/* A: slots */
.pa-a-slots{display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-bottom:18px;position:sticky;top:0;background:#fff;padding:8px 0;z-index:2}
.pa-a-slot{border:2px dashed #999;border-radius:8px;aspect-ratio:3/2;position:relative;cursor:pointer;overflow:hidden;background:#fafafa;display:flex;align-items:center;justify-content:center;font-weight:700}
.pa-a-slot.pa-armed{outline:3px solid #2271b1}
.pa-a-slot .pa-badge{position:absolute;top:6px;left:6px}
.pa-a-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px}
.pa-a-card{position:relative;aspect-ratio:3/2;border-radius:6px;overflow:hidden;cursor:pointer;border:3px solid transparent}
.pa-a-card.pa-sel{border-color:#2271b1}
.pa-a-card.pa-used{opacity:.35}
.pa-a-card .pa-meta{position:absolute;bottom:0;left:0;right:0;background:rgba(0,0,0,.6);color:#fff;padding:4px 8px;font-size:13px;display:flex;justify-content:space-between}
/* B: list */
.pa-b-row{display:grid;grid-template-columns:48px 260px 80px 1fr;gap:16px;align-items:center;padding:10px 0;border-bottom:1px solid #ddd}
.pa-b-row .pa-thumb{aspect-ratio:3/2;border-radius:4px;overflow:hidden}
.pa-b-pos{font-size:22px;font-weight:700;color:#777;text-align:center}
.pa-b-score{font-size:26px;font-weight:700}
.pa-b-btns{display:flex;gap:6px;flex-wrap:wrap}
.pa-b-btns button{border:1px solid #bbb;background:#fff;border-radius:4px;padding:8px 12px;cursor:pointer;font-weight:600}
.pa-b-btns button.pa-on{border-color:#111;box-shadow:inset 0 0 0 2px #111}
.pa-b-taken{color:#999;font-size:12px}
/* C: viewer */
.pa-c-stage{background:#111;border-radius:8px;padding:12px;color:#fff}
.pa-c-main{position:relative;aspect-ratio:3/2;max-height:68vh;margin:0 auto}
.pa-c-main img{object-fit:contain}
.pa-c-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}
.pa-c-keys{display:flex;gap:8px;justify-content:center;margin:12px 0}
.pa-c-keys button{background:#2c3338;color:#fff;border:1px solid #555;border-radius:6px;padding:10px 14px;cursor:pointer;font-weight:700}
.pa-c-keys button.pa-on{background:#fff;color:#111}
.pa-c-strip{display:flex;gap:6px;overflow-x:auto;padding-top:8px}
.pa-c-strip div{flex:0 0 110px;aspect-ratio:3/2;position:relative;cursor:pointer;border:3px solid transparent;border-radius:4px;overflow:hidden}
.pa-c-strip div.pa-cur{border-color:#fff}
.pa-c-strip .pa-badge{position:absolute;top:3px;left:3px;font-size:10px}
</style>
<script>
(function () {
	var DATA = <?php echo wp_json_encode( $data ); ?>;
	var AWARDS = [
		{ key: 'gold', label: 'Gold', cls: 'pa-gold', short: 'G' },
		{ key: 'silver', label: 'Silver', cls: 'pa-silver', short: 'S' },
		{ key: 'bronze', label: 'Bronze', cls: 'pa-bronze', short: 'B' },
		{ key: 'hc1', label: 'Honourable Mention', cls: 'pa-hc', short: 'HM' },
		{ key: 'hc2', label: 'Honourable Mention', cls: 'pa-hc', short: 'HM' }
	];
	var VARIANTS = { A: 'Award slots', B: 'Ranked list', C: 'One at a time' };
	var KEYS = Object.keys( VARIANTS );
	var params = new URLSearchParams( location.search );
	var variant = KEYS.indexOf( params.get( 'variant' ) ) >= 0 ? params.get( 'variant' ) : 'A';
	var group = 0;
	var picks = {}; // group key => { award key => image id }
	var ui = { selected: null, armed: null, cursor: 0 };
	var root = document.getElementById( 'pa-root' );

	function g() { return DATA.groups[ group ]; }
	function mine() { return picks[ g().key ] = picks[ g().key ] || {}; }
	function img( id ) { return g().top.filter( function ( i ) { return i.id === id; } )[0]; }
	function awardOf( id ) { var p = mine(); for ( var k in p ) { if ( p[ k ] === id ) { return k; } } return null; }
	function award( k ) { return AWARDS.filter( function ( a ) { return a.key === k; } )[0]; }
	// A Honourable Mention pick fills whichever of the two is free.
	function give( key, id ) {
		var p = mine();
		var had = awardOf( id );
		if ( had ) { delete p[ had ]; }
		if ( key === 'hc' ) { key = ! p.hc1 ? 'hc1' : ( ! p.hc2 ? 'hc2' : 'hc2' ); }
		if ( had === key ) { return; }
		p[ key ] = id;
	}
	function badge( k ) { var a = award( k ); return a ? '<span class="pa-badge ' + a.cls + '">' + a.label + '</span>' : ''; }
	function esc( s ) { return String( s ).replace( /[&<>"]/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ c ]; } ); }

	function groupsBar() {
		return '<h2>' + esc( DATA.title ) + ': awards</h2><div class="pa-groups">' + DATA.groups.map( function ( x, i ) {
			var n = Object.keys( picks[ x.key ] || {} ).length;
			return '<button type="button" data-group="' + i + '" aria-pressed="' + ( i === group ) + '">' + esc( x.label ) + ' (' + n + '/5)</button>';
		} ).join( '' ) + '</div>';
	}
	function stateBox() {
		var out = {};
		DATA.groups.forEach( function ( x ) {
			var p = picks[ x.key ] || {};
			out[ x.key ] = {};
			AWARDS.forEach( function ( a ) { if ( p[ a.key ] ) { var i = x.top.filter( function ( t ) { return t.id === p[ a.key ]; } )[0]; out[ x.key ][ a.key ] = 'No. ' + i.number + ' (' + i.score + ' pts)'; } } );
		} );
		return '<div class="pa-state">PROTOTYPE state, not saved:\n' + esc( JSON.stringify( out, null, 2 ) ) + '</div>';
	}

	// Variant A: five award slots on top; pick an image, then a slot (or a slot, then an image).
	function renderA() {
		var p = mine();
		var slots = AWARDS.map( function ( a ) {
			var i = p[ a.key ] ? img( p[ a.key ] ) : null;
			return '<div class="pa-a-slot' + ( ui.armed === a.key ? ' pa-armed' : '' ) + '" data-slot="' + a.key + '">' + ( i ? '<img src="' + i.thumb + '" alt="">' : '' ) + '<span class="pa-badge ' + a.cls + '">' + a.label + '</span>' + ( i ? '' : '<span>Empty</span>' ) + '</div>';
		} ).join( '' );
		var cards = g().top.map( function ( i ) {
			var cls = 'pa-a-card' + ( ui.selected === i.id ? ' pa-sel' : '' ) + ( awardOf( i.id ) ? ' pa-used' : '' );
			return '<div class="' + cls + '" data-card="' + i.id + '"><img src="' + i.thumb + '" alt="Image ' + i.number + '"><div class="pa-meta"><span>No. ' + i.number + '</span><span>' + i.score + ' pts</span></div></div>';
		} ).join( '' );
		return '<p>Click an image, then the award. Click a filled award to empty it.</p><div class="pa-a-slots">' + slots + '</div><div class="pa-a-grid">' + cards + '</div>';
	}
	// Variant B: ranked list, best first, with award buttons on every row.
	function renderB() {
		var p = mine();
		return g().top.map( function ( i ) {
			var has = awardOf( i.id );
			var btns = [ 'gold', 'silver', 'bronze', 'hc' ].map( function ( k ) {
				var a = k === 'hc' ? award( 'hc1' ) : award( k );
				var on = k === 'hc' ? ( has === 'hc1' || has === 'hc2' ) : has === k;
				var holder = k !== 'hc' && p[ k ] && p[ k ] !== i.id ? img( p[ k ] ) : null;
				return '<button type="button" class="' + ( on ? 'pa-on ' : '' ) + '" data-give="' + k + '" data-id="' + i.id + '"><span class="pa-badge ' + a.cls + '">' + a.label + '</span>' + ( holder ? ' <span class="pa-b-taken">now No. ' + holder.number + '</span>' : '' ) + '</button>';
			} ).join( '' ) + ( has ? '<button type="button" data-clear="' + i.id + '">None</button>' : '' );
			return '<div class="pa-b-row"><div class="pa-b-pos">' + i.position + '</div><div class="pa-thumb"><img src="' + i.thumb + '" alt="Image ' + i.number + '"></div><div><div class="pa-b-score">' + i.score + '</div><div>No. ' + i.number + '</div></div><div class="pa-b-btns">' + btns + '</div></div>';
		} ).join( '' ) + '<p>Picking an award another image holds moves it here.</p>';
	}
	// Variant C: one big image at a time, best first; keys 1 2 3 H to award, arrows to move.
	function renderC() {
		var list = g().top;
		ui.cursor = Math.min( ui.cursor, list.length - 1 );
		var i = list[ ui.cursor ];
		var has = awardOf( i.id );
		var keys = [ [ 'gold', '1' ], [ 'silver', '2' ], [ 'bronze', '3' ], [ 'hc', 'H' ] ].map( function ( k ) {
			var on = k[0] === 'hc' ? ( has === 'hc1' || has === 'hc2' ) : has === k[0];
			return '<button type="button" class="' + ( on ? 'pa-on' : '' ) + '" data-give="' + k[0] + '" data-id="' + i.id + '">' + k[1] + ' · ' + ( k[0] === 'hc' ? 'Honourable Mention' : award( k[0] ).label ) + '</button>';
		} ).join( '' ) + '<button type="button" data-clear="' + i.id + '">0 · None</button>';
		var strip = list.map( function ( t, n ) {
			return '<div class="' + ( n === ui.cursor ? 'pa-cur' : '' ) + '" data-cursor="' + n + '"><img src="' + t.thumb + '" alt="">' + badge( awardOf( t.id ) ) + '</div>';
		} ).join( '' );
		return '<div class="pa-c-stage"><div class="pa-c-top"><strong>No. ' + i.number + '</strong><span>' + ( ui.cursor + 1 ) + ' of ' + list.length + ' · ' + i.score + ' pts · position ' + i.position + '</span><span>' + ( badge( has ) || '&nbsp;' ) + '</span></div><div class="pa-c-main"><img src="' + i.full + '" alt="Image ' + i.number + '"></div><div class="pa-c-keys">' + keys + '</div><div class="pa-c-strip">' + strip + '</div></div><p>Keys: 1 Gold, 2 Silver, 3 Bronze, H Honourable Mention, 0 none; [ and ] to move.</p>';
	}

	function render() {
		if ( ! DATA.groups.length ) { root.innerHTML = '<p>No scored images.</p>'; return; }
		var body = { A: renderA, B: renderB, C: renderC }[ variant ]();
		root.innerHTML = groupsBar() + body + stateBox();
		document.getElementById( 'pa-label' ).textContent = variant + ' (' + VARIANTS[ variant ] + ')';
	}

	root.addEventListener( 'click', function ( e ) {
		var t = e.target.closest( '[data-group],[data-card],[data-slot],[data-give],[data-clear],[data-cursor]' );
		if ( ! t ) { return; }
		var d = t.dataset;
		if ( d.group ) { group = +d.group; ui = { selected: null, armed: null, cursor: 0 }; }
		if ( d.card ) {
			var id = +d.card;
			if ( ui.armed ) { give( ui.armed, id ); ui.armed = null; ui.selected = null; } else { ui.selected = ui.selected === id ? null : id; }
		}
		if ( d.slot ) {
			if ( ui.selected ) { give( d.slot, ui.selected ); ui.selected = null; } else if ( mine()[ d.slot ] ) { delete mine()[ d.slot ]; } else { ui.armed = ui.armed === d.slot ? null : d.slot; }
		}
		if ( d.give ) { give( d.give, +d.id ); }
		if ( d.clear ) { var k = awardOf( +d.clear ); if ( k ) { delete mine()[ k ]; } }
		if ( d.cursor ) { ui.cursor = +d.cursor; }
		render();
	} );

	function setVariant( step ) {
		variant = KEYS[ ( KEYS.indexOf( variant ) + step + KEYS.length ) % KEYS.length ];
		params.set( 'variant', variant );
		history.replaceState( null, '', '?' + params.toString() );
		render();
	}
	document.getElementById( 'pa-switcher' ).addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-step]' );
		if ( b ) { setVariant( +b.dataset.step ); }
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.target.closest && e.target.closest( 'input,textarea,select,[contenteditable]' ) ) { return; }
		if ( e.key === 'ArrowLeft' ) { setVariant( -1 ); return; }
		if ( e.key === 'ArrowRight' ) { setVariant( 1 ); return; }
		if ( variant !== 'C' ) { return; }
		var list = g().top, i = list[ ui.cursor ];
		var map = { '1': 'gold', '2': 'silver', '3': 'bronze', h: 'hc', H: 'hc' };
		if ( map[ e.key ] ) { give( map[ e.key ], i.id ); }
		else if ( e.key === '0' ) { var k = awardOf( i.id ); if ( k ) { delete mine()[ k ]; } }
		else if ( e.key === ']' ) { ui.cursor = Math.min( ui.cursor + 1, list.length - 1 ); }
		else if ( e.key === '[' ) { ui.cursor = Math.max( ui.cursor - 1, 0 ); }
		else { return; }
		render();
	} );

	render();
}());
</script>
		<?php
		return (string) ob_get_clean();
	},
	20
);
