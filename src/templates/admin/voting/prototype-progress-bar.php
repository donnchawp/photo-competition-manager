<?php
/**
 * PROTOTYPE (throwaway, branch prototype/progress-bar): three variants of a
 * competition progress guide on Voting Controls, switchable via ?variant=A|B|C.
 * ?step=1..7 pretends the competition is at that step. Never merge to main.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable

$steps   = $data['steps'];
$current = $data['current'];
$variant = in_array( $data['variant'], array( 'A', 'B', 'C' ), true ) ? $data['variant'] : 'A';
$names   = array(
	'A' => 'Stepper across the top',
	'B' => 'One next step, the rest folded',
	'C' => 'Checklist down the side',
);
$cur     = $steps[ $current ];
$icon    = static function ( string $state, int $n ): string {
	if ( 'done' === $state ) {
		return '<span class="dashicons dashicons-yes"></span>';
	}
	if ( 'skipped' === $state ) {
		return '<span class="dashicons dashicons-minus"></span>';
	}
	return (string) $n;
};
$button  = static function ( array $step, bool $primary = true ): string {
	return sprintf( '<a class="button %s" href="%s">%s</a>', $primary ? 'button-primary' : '', esc_url( $step['action'][1] ), esc_html( $step['action'][0] ) );
};
?>
<style>
.pcm-proto * { box-sizing: border-box; }
.pcm-proto { margin: 12px 0 16px; }
.pcm-proto .dashicons { font-size: 18px; width: 18px; height: 18px; line-height: 1; }

/* A: stepper */
.pcm-a { background: #fff; border: 1px solid #c3c4c7; padding: 18px 20px 14px; }
.pcm-a ol { display: flex; list-style: none; margin: 0; padding: 0; }
.pcm-a li { flex: 1; position: relative; text-align: center; margin: 0; font-size: 12px; color: #646970; }
.pcm-a li::before { content: ""; position: absolute; top: 15px; left: -50%; width: 100%; height: 2px; background: #dcdcde; z-index: 0; }
.pcm-a li:first-child::before { display: none; }
.pcm-a li.done::before, .pcm-a li.current::before, .pcm-a li.skipped::before, .pcm-a li.available::before { background: #00a32a; }
.pcm-a .dot { position: relative; z-index: 1; display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 50%; background: #fff; border: 2px solid #dcdcde; font-weight: 600; color: #646970; margin-bottom: 6px; }
.pcm-a .done .dot { background: #00a32a; border-color: #00a32a; color: #fff; }
.pcm-a .current .dot { background: #2271b1; border-color: #2271b1; color: #fff; box-shadow: 0 0 0 4px #c5d9ed; }
.pcm-a .available .dot, .pcm-a .skipped .dot { border-style: dashed; }
.pcm-a .current .name { color: #1d2327; font-weight: 600; }
.pcm-a .opt { display: block; font-size: 11px; font-style: italic; }
.pcm-a .next { margin-top: 16px; padding-top: 14px; border-top: 1px solid #f0f0f1; display: flex; gap: 16px; align-items: center; }
.pcm-a .next p { margin: 0; flex: 1; }
.pcm-a .next .also { color: #646970; font-size: 12px; }

/* B: next step card */
.pcm-b { background: #fff; border: 1px solid #c3c4c7; border-left: 4px solid #2271b1; padding: 16px 20px; }
.pcm-b .eyebrow { text-transform: uppercase; letter-spacing: .04em; font-size: 11px; color: #646970; margin: 0 0 4px; }
.pcm-b h2 { font-size: 20px; margin: 0 0 6px; }
.pcm-b .row { display: flex; gap: 20px; align-items: center; }
.pcm-b .row p { flex: 1; margin: 0; font-size: 14px; }
.pcm-b .detail { color: #646970; font-size: 13px; margin-top: 4px !important; }
.pcm-b .meter { display: flex; gap: 4px; margin: 14px 0 10px; }
.pcm-b .meter span { flex: 1; height: 6px; border-radius: 3px; background: #dcdcde; }
.pcm-b .meter .done { background: #00a32a; }
.pcm-b .meter .current { background: #2271b1; }
.pcm-b .meter .skipped, .pcm-b .meter .available { background: repeating-linear-gradient(90deg, #dcdcde 0 4px, transparent 4px 7px); }
.pcm-b .optional-now { background: #f6f7f7; border: 1px dashed #c3c4c7; padding: 8px 12px; margin-top: 10px; font-size: 13px; }
.pcm-b details summary { cursor: pointer; color: #2271b1; font-size: 13px; }
.pcm-b details ol { margin: 8px 0 0 20px; }
.pcm-b details li { margin: 4px 0; }
.pcm-b details .done { color: #646970; text-decoration: line-through; }
.pcm-b details .current { font-weight: 600; }

/* C: checklist down the side */
body.pcm-has-c .photo-comp-voting-controls { margin-right: 330px; }
.pcm-c { position: fixed; right: 20px; top: 46px; width: 300px; max-height: calc(100vh - 120px); overflow: auto; background: #fff; border: 1px solid #c3c4c7; box-shadow: 0 2px 8px rgba(0,0,0,.06); z-index: 50; }
.pcm-c header { padding: 12px 16px; border-bottom: 1px solid #f0f0f1; }
.pcm-c header strong { display: block; font-size: 14px; }
.pcm-c header small { color: #646970; }
.pcm-c ul { margin: 0; padding: 0; list-style: none; }
.pcm-c li { display: flex; gap: 10px; padding: 10px 16px; margin: 0; border-bottom: 1px solid #f0f0f1; }
.pcm-c .box { flex: none; width: 22px; height: 22px; border-radius: 4px; border: 2px solid #c3c4c7; display: flex; align-items: center; justify-content: center; font-size: 11px; color: #646970; font-weight: 600; }
.pcm-c .done .box { background: #00a32a; border-color: #00a32a; color: #fff; }
.pcm-c .done .t { color: #646970; }
.pcm-c .skipped .box, .pcm-c .available .box { border-style: dashed; }
.pcm-c .current { background: #f0f6fc; box-shadow: inset 3px 0 0 #2271b1; }
.pcm-c .current .box { border-color: #2271b1; color: #2271b1; }
.pcm-c .t { font-weight: 600; font-size: 13px; }
.pcm-c .t em { font-weight: 400; color: #646970; }
.pcm-c .d { font-size: 12px; color: #646970; margin: 2px 0 0; }
.pcm-c .h { font-size: 12px; margin: 4px 0 8px; }

/* Switcher: not part of the design */
.pcm-switch { position: fixed; bottom: 16px; left: 50%; transform: translateX(-50%); z-index: 100000; background: #1d1d1d; color: #fff; border-radius: 999px; padding: 6px 10px; display: flex; gap: 8px; align-items: center; font: 13px/1.2 -apple-system, sans-serif; box-shadow: 0 4px 16px rgba(0,0,0,.35); }
.pcm-switch a { color: #fff; text-decoration: none; padding: 4px 10px; border-radius: 999px; background: #3a3a3a; }
.pcm-switch a:hover { background: #555; }
.pcm-switch select { background: #3a3a3a; color: #fff; border: 0; border-radius: 999px; padding: 2px 8px; min-height: 26px; }
.pcm-switch .lbl { min-width: 230px; text-align: center; }
.pcm-switch .tag { color: #f0b849; font-weight: 600; }
</style>

<?php if ( 'A' === $variant ) : ?>
<div class="pcm-proto pcm-a">
	<ol>
		<?php foreach ( $steps as $n => $s ) : ?>
			<li class="<?php echo esc_attr( $s['state'] ); ?>" title="<?php echo esc_attr( $s['detail'] ); ?>">
				<span class="dot"><?php echo $icon( $s['state'], $n ); ?></span><br>
				<span class="name"><?php echo esc_html( $s['short'] ); ?></span>
				<?php if ( ! empty( $s['optional'] ) ) : ?><span class="opt">optional</span><?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
	<div class="next">
		<p><strong>Next: <?php echo esc_html( $cur['label'] ); ?>.</strong> <?php echo esc_html( $cur['hint'] ); ?>
			<br><span class="also"><?php echo esc_html( $cur['detail'] ); ?>
			<?php if ( 'available' === $steps[4]['state'] ) : ?> · If you need a fixed running order, <a href="<?php echo esc_url( $steps[4]['action'][1] ); ?>">finalise entries</a> first.<?php endif; ?></span></p>
		<?php echo $button( $cur ); ?>
	</div>
</div>

<?php elseif ( 'B' === $variant ) : ?>
<div class="pcm-proto pcm-b">
	<p class="eyebrow">Step <?php echo (int) $current; ?> of 7</p>
	<div class="row">
		<div style="flex:1">
			<h2><?php echo esc_html( $cur['label'] ); ?></h2>
			<p><?php echo esc_html( $cur['hint'] ); ?></p>
			<p class="detail"><?php echo esc_html( $cur['detail'] ); ?></p>
		</div>
		<?php echo $button( $cur ); ?>
	</div>
	<?php if ( 'available' === $steps[4]['state'] ) : ?>
		<div class="optional-now"><strong>Optional first:</strong> <?php echo esc_html( $steps[4]['hint'] ); ?> <a href="<?php echo esc_url( $steps[4]['action'][1] ); ?>">Finalise entries</a></div>
	<?php endif; ?>
	<div class="meter">
		<?php foreach ( $steps as $s ) : ?><span class="<?php echo esc_attr( $s['state'] ); ?>" title="<?php echo esc_attr( $s['label'] ); ?>"></span><?php endforeach; ?>
	</div>
	<details>
		<summary>All the steps of a competition</summary>
		<ol>
			<?php foreach ( $steps as $s ) : ?>
				<li class="<?php echo esc_attr( $s['state'] ); ?>"><?php echo esc_html( $s['label'] ); ?><?php echo ! empty( $s['optional'] ) ? ' <em>(optional)</em>' : ''; ?> — <span style="color:#646970"><?php echo esc_html( $s['detail'] ); ?></span></li>
			<?php endforeach; ?>
		</ol>
	</details>
</div>

<?php else : ?>
<aside class="pcm-c">
	<header><strong>Your competition, step by step</strong><small><?php echo (int) count( array_filter( $steps, static fn( $s ) => 'done' === $s['state'] ) ); ?> of 7 done</small></header>
	<ul>
		<?php foreach ( $steps as $n => $s ) : ?>
			<li class="<?php echo esc_attr( $s['state'] ); ?>">
				<span class="box"><?php echo $icon( $s['state'], $n ); ?></span>
				<div>
					<div class="t"><?php echo esc_html( $s['label'] ); ?><?php echo ! empty( $s['optional'] ) ? ' <em>optional</em>' : ''; ?></div>
					<p class="d"><?php echo esc_html( $s['detail'] ); ?></p>
					<?php if ( 'current' === $s['state'] || 'available' === $s['state'] ) : ?>
						<p class="h"><?php echo esc_html( $s['hint'] ); ?></p>
						<?php echo $button( $s, 'current' === $s['state'] ); ?>
					<?php endif; ?>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
</aside>
<script>document.body.classList.add('pcm-has-c');</script>
<?php endif; ?>

<?php
$keys   = array( 'A', 'B', 'C' );
$i      = array_search( $variant, $keys, true );
$prev   = $keys[ ( $i + 2 ) % 3 ];
$next   = $keys[ ( $i + 1 ) % 3 ];
$url_of = static fn( string $v ) => add_query_arg( 'variant', $v );
?>
<div class="pcm-switch" role="toolbar" aria-label="Prototype switcher">
	<a href="<?php echo esc_url( $url_of( $prev ) ); ?>" data-pcm="prev">&larr;</a>
	<span class="lbl"><span class="tag">PROTOTYPE</span> <?php echo esc_html( $variant . ' (' . $names[ $variant ] . ')' ); ?></span>
	<a href="<?php echo esc_url( $url_of( $next ) ); ?>" data-pcm="next">&rarr;</a>
	<select aria-label="Pretend step" onchange="location.href=this.value">
		<option value="<?php echo esc_url( remove_query_arg( 'step' ) ); ?>">Real state<?php echo $data["forced"] ? "" : " (step " . (int) $current . ")"; ?></option>
		<?php for ( $n = 1; $n <= 7; $n++ ) : ?>
			<option value="<?php echo esc_url( add_query_arg( 'step', $n ) ); ?>" <?php selected( $data['forced'], $n ); ?>>Pretend step <?php echo (int) $n; ?>: <?php echo esc_html( $steps[ $n ]['short'] ); ?></option>
		<?php endfor; ?>
	</select>
</div>
<script>
document.addEventListener('keydown', function (e) {
	var t = e.target;
	if (t.closest && t.closest('input, textarea, select, [contenteditable]')) return;
	if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
		var a = document.querySelector('.pcm-switch [data-pcm="' + (e.key === 'ArrowLeft' ? 'prev' : 'next') + '"]');
		if (a) location.href = a.href;
	}
});
</script>
