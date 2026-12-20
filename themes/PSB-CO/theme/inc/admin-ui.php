<?php
/**
 * Shared dashboard UI kit for the theme's own settings screens (RFQ settings / bots, careers settings …).
 *
 * One look for every PSB screen: header with lead text, status tiles, «how it works» steps, numbered cards with a
 * plain-language description, fields with help text, switches, pills, notes and a sticky side column with the
 * save button. Brand tokens: DESIGN.md (red #D60F1A, graphite #14171C, muted #525C6B, borders #D9DEE5, radii 4/6/8).
 * Existing `form-table` rows inside a card are restyled to the same field layout, so row helpers keep working.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

if ( function_exists( 'psb_ui_open' ) ) {
	return;
}

/** Theme icon (inline SVG) or ''. */
function psb_ui_icon( $name ) {
	return function_exists( 'psb_icon' ) ? psb_icon( $name, 'psb-ui-ic' ) : '';
}

/** Persian digits. */
function psb_ui_n( $n ) {
	return function_exists( 'psb_fa_num' ) ? psb_fa_num( $n ) : strtr( (string) $n, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
}

function psb_ui_css() {
	return '<style id="psb-ui-css">
.psb-ui{max-width:1240px;color:#14171C}
.psb-ui *{box-sizing:border-box}
.psb-ui-ic{width:18px;height:18px;flex:none}
.psb-ui-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin:14px 0 16px}
.psb-ui-head h1{font-size:22px;font-weight:700;margin:0 0 4px;padding:0;line-height:1.5}
.psb-ui-head p{margin:0;color:#525C6B;font-size:13px;max-width:780px;line-height:1.9}
.psb-ui-head-actions{display:flex;gap:8px;flex-wrap:wrap;flex:none}
.psb-ui .notice{margin:0 0 16px}
.psb-ui-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:10px;margin:0 0 16px}
.psb-ui-tile{background:#fff;border:1px solid #D9DEE5;border-radius:8px;padding:12px 14px;min-width:0;color:inherit;text-decoration:none;display:block}
a.psb-ui-tile:hover{border-color:#14171C;color:inherit}
.psb-ui-tile span{display:block;font-size:12px;color:#525C6B}
.psb-ui-tile b{display:flex;align-items:center;gap:6px;font-size:16px;margin:4px 0 2px;line-height:1.5}
.psb-ui-tile small{display:block;font-size:12px;color:#525C6B;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.psb-ui-dot{width:8px;height:8px;border-radius:50%;background:#9AA3AF;flex:none;display:inline-block}
.psb-ui-dot.is-ok{background:#15803D}.psb-ui-dot.is-bad{background:#D60F1A}.psb-ui-dot.is-warn{background:#B45309}
.psb-ui-flow{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));background:#fff;border:1px solid #D9DEE5;border-radius:8px;margin:0 0 16px;overflow:hidden}
.psb-ui-step{padding:14px 16px;border-inline-start:1px solid #EEF1F4}
.psb-ui-step:first-child{border-inline-start:0}
.psb-ui-step em{font-style:normal;display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:#14171C;color:#fff;font-size:12px;margin-inline-end:6px}
.psb-ui-step b{font-size:13px}
.psb-ui-step p{margin:6px 0 0;font-size:12px;color:#525C6B;line-height:1.9}
.psb-ui-layout{display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:16px;align-items:start}
.psb-ui-side{position:sticky;top:46px;display:flex;flex-direction:column;gap:12px}
.psb-ui-card{background:#fff;border:1px solid #D9DEE5;border-radius:8px;margin:0 0 16px;scroll-margin-top:50px}
.psb-ui-card>header{display:flex;gap:12px;align-items:flex-start;padding:14px 18px;border-bottom:1px solid #EEF1F4}
.psb-ui-card>header>div{flex:1;min-width:0}
.psb-ui-num{flex:none;width:28px;height:28px;border-radius:6px;background:#F3F5F8;color:#14171C;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px}
.psb-ui-card h2{font-size:15px;margin:2px 0 2px;padding:0;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.psb-ui-card>header p{margin:0;font-size:12.5px;color:#525C6B;line-height:1.9}
.psb-ui-card>header .psb-ui-aside{flex:none;padding-top:2px}
.psb-ui-card.is-off>.psb-ui-body{opacity:.6}
.psb-ui-body{padding:14px 18px}
.psb-ui-field,.psb-ui .psb-ui-card .form-table tr{display:grid;grid-template-columns:190px minmax(0,1fr);gap:4px 16px;padding:12px 0;border-top:1px solid #F1F3F6}
.psb-ui-field:first-child,.psb-ui .psb-ui-card .form-table tr:first-child{border-top:0;padding-top:2px}
.psb-ui-lab,.psb-ui .psb-ui-card .form-table th{font-weight:600;font-size:13px;padding:6px 0 0;width:auto;line-height:1.6;text-align:right}
.psb-ui .psb-ui-card .form-table{margin:0;width:100%}
.psb-ui .psb-ui-card .form-table td{padding:0;margin:0;line-height:1.8;font-size:13px}
.psb-ui .psb-ui-card .form-table tbody{display:block}
.psb-ui-help,.psb-ui .description{display:block;font-size:12px!important;color:#525C6B;line-height:1.9;margin-top:4px!important;font-style:normal}
.psb-ui input[type=text],.psb-ui input[type=url],.psb-ui input[type=email],.psb-ui input[type=password],.psb-ui input[type=number],.psb-ui input:not([type]),.psb-ui select,.psb-ui textarea{border:1px solid #D9DEE5;border-radius:6px;min-height:34px;box-shadow:none}
.psb-ui input:focus,.psb-ui select:focus,.psb-ui textarea:focus{border-color:#14171C;box-shadow:0 0 0 1px #14171C;outline:0}
.psb-ui input[type=number],.psb-ui .small-text{width:80px}
.psb-ui .regular-text{width:100%;max-width:420px}
.psb-ui .large-text,.psb-ui .w-full{width:100%;max-width:640px}
.psb-ui textarea.code{font-family:inherit;font-size:13px;line-height:1.9}
.psb-ui select{background-position:left 8px top 55%;padding:0 10px 0 28px;max-width:100%}
.psb-ui .ltr,.psb-ui [dir=ltr]{direction:ltr;text-align:left}
.psb-ui-checks label{display:flex;gap:8px;align-items:flex-start;margin:0 0 8px;font-size:13px;line-height:1.7}
.psb-ui-checks label input{margin-top:3px}
.psb-ui-checks small{display:block;color:#525C6B;font-size:12px}
.psb-ui-inline{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.psb-ui .button{border-radius:6px;min-height:34px;line-height:32px;padding:0 14px;border-color:#D9DEE5;color:#14171C;background:#fff;display:inline-flex;align-items:center;gap:6px}
.psb-ui .button:hover{border-color:#14171C;color:#14171C;background:#F8F9FB}
.psb-ui .button-primary{background:#D60F1A;border-color:#D60F1A;color:#fff}
.psb-ui .button-primary:hover,.psb-ui .button-primary:focus{background:#B30C16;border-color:#B30C16;color:#fff}
.psb-ui-pill{display:inline-flex;align-items:center;gap:5px;font-size:12px;border-radius:999px;padding:2px 10px;background:#F3F5F8;color:#525C6B;white-space:nowrap;font-weight:500;line-height:1.7}
.psb-ui-pill.is-ok{background:#ECFDF3;color:#15803D}.psb-ui-pill.is-bad{background:#FEF2F2;color:#B91C1C}.psb-ui-pill.is-warn{background:#FFF7ED;color:#B45309}
.psb-ui-sw{position:relative;display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;font-weight:600;white-space:nowrap}
.psb-ui-sw input{position:absolute;opacity:0;width:1px;height:1px}
.psb-ui-sw i{width:38px;height:22px;border-radius:999px;background:#C9CFD8;position:relative;transition:background .15s;flex:none}
.psb-ui-sw i:after{content:"";position:absolute;top:3px;right:3px;width:16px;height:16px;border-radius:50%;background:#fff;transition:transform .15s;box-shadow:0 1px 2px rgba(0,0,0,.2)}
.psb-ui-sw input:checked+i{background:#15803D}
.psb-ui-sw input:checked+i:after{transform:translateX(-16px)}
.psb-ui-sw input:focus-visible+i{outline:2px solid #14171C;outline-offset:2px}
.psb-ui-note{display:flex;gap:8px;align-items:flex-start;font-size:12.5px;line-height:1.9;background:#F8F9FB;border-radius:6px;padding:8px 12px;margin:0 0 12px;color:#14171C}
.psb-ui-note .psb-ui-ic{color:#525C6B;margin-top:3px}
.psb-ui-note.is-warn{background:#FFF7ED}.psb-ui-note.is-warn .psb-ui-ic{color:#B45309}
.psb-ui-note.is-bad{background:#FEF2F2}.psb-ui-note.is-bad .psb-ui-ic{color:#B91C1C}
.psb-ui-note.is-ok{background:#ECFDF3}.psb-ui-note.is-ok .psb-ui-ic{color:#15803D}
.psb-ui-tbl{width:100%;border-collapse:collapse;font-size:13px}
.psb-ui-tbl th{text-align:right;font-weight:600;color:#525C6B;font-size:12px;padding:6px 8px;border-bottom:1px solid #D9DEE5}
.psb-ui-tbl td{padding:7px 8px;border-bottom:1px solid #F1F3F6;vertical-align:middle;line-height:1.8}
.psb-ui-tbl tr:last-child td{border-bottom:0}
.psb-ui-tbl .muted,.psb-ui .muted{color:#525C6B}
.psb-ui-sub{font-size:13px;font-weight:700;margin:16px 0 6px}
.psb-ui-sub:first-child{margin-top:0}
.psb-ui-grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px}
.psb-ui-panel{border:1px solid #D9DEE5;border-radius:8px;padding:12px 14px}
.psb-ui-panel h3{display:flex;justify-content:space-between;align-items:center;gap:8px;margin:0 0 8px;font-size:14px}
.psb-ui-box{background:#fff;border:1px solid #D9DEE5;border-radius:8px;padding:14px}
.psb-ui-box h2{font-size:14px;margin:0 0 6px;padding:0}
.psb-ui-box>p{margin:0 0 8px;font-size:12px;color:#525C6B;line-height:1.8}
.psb-ui-save .button-primary{width:100%;justify-content:center;min-height:40px;font-size:14px}
.psb-ui-save .button+.button{margin-top:8px}
.psb-ui-nav{list-style:none;margin:0;padding:0}
.psb-ui-nav li{margin:0}
.psb-ui-nav a{display:flex;align-items:center;gap:8px;padding:6px 8px;border-radius:6px;color:#14171C;text-decoration:none;font-size:13px}
.psb-ui-nav a:hover{background:#F3F5F8}
.psb-ui-nav a em{font-style:normal;width:20px;height:20px;border-radius:4px;background:#F3F5F8;display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex:none}
.psb-ui-nav .psb-ui-dot{margin-inline-start:auto}
.psb-ui-links{margin:0;padding:0;list-style:none;font-size:12.5px;line-height:2}
.psb-ui-links a{text-decoration:none}
.psb-ui-seg{display:inline-flex;border:1px solid #D9DEE5;border-radius:6px;overflow:hidden;background:#fff}
.psb-ui-seg label{position:relative;margin:0;cursor:pointer}
.psb-ui-seg input{position:absolute;opacity:0;width:1px;height:1px}
.psb-ui-seg span{display:block;padding:4px 12px;font-size:12px;line-height:1.9;color:#525C6B;border-inline-start:1px solid #EEF1F4}
.psb-ui-seg label:first-child span{border-inline-start:0}
.psb-ui-seg input:checked+span{background:#14171C;color:#fff}
.psb-ui-seg input:focus-visible+span{outline:2px solid #D60F1A;outline-offset:-2px}
.psb-ui-tabs{display:flex;gap:2px;flex-wrap:wrap;border-bottom:1px solid #D9DEE5;margin:0 0 16px}
.psb-ui-tabs a{display:inline-flex;align-items:center;gap:6px;padding:9px 14px;font-size:13px;font-weight:600;color:#525C6B;text-decoration:none;border-bottom:2px solid transparent;margin-bottom:-1px}
.psb-ui-tabs a:hover{color:#14171C}
.psb-ui-tabs a[aria-current=page]{color:#14171C;border-bottom-color:#D60F1A}
.psb-ui-tabs a b{font-size:11px;min-width:18px;height:18px;padding:0 5px;border-radius:999px;background:#F3F5F8;color:#525C6B;display:inline-flex;align-items:center;justify-content:center}
.psb-ui-tabs a b.is-warn{background:#D60F1A;color:#fff}
.psb-ui code{font-size:12px;background:#F3F5F8;border-radius:4px;padding:1px 5px}
.psb-ui details.psb-ui-how{margin-top:12px;border:1px solid #EEF1F4;border-radius:6px;padding:8px 12px;background:#FAFBFC}
.psb-ui details.psb-ui-how summary{cursor:pointer;font-weight:600;font-size:13px}
.psb-ui details.psb-ui-how ol,.psb-ui details.psb-ui-how ul{margin:8px 0 0;padding-inline-start:20px;font-size:12.5px;line-height:2}
@media (max-width:1180px){.psb-ui-layout{grid-template-columns:1fr}.psb-ui-side{position:static;order:-1}}
@media (max-width:900px){.psb-ui-field,.psb-ui .psb-ui-card .form-table tr{grid-template-columns:1fr}.psb-ui-step{border-inline-start:0;border-top:1px solid #EEF1F4}.psb-ui-head{flex-direction:column}}
</style>';
}

/** Dim a card when its header switch is off. */
function psb_ui_js() {
	return '<script>(function(){document.querySelectorAll(".psb-ui-card [data-ui-card-switch]").forEach(function(t){var c=t.closest(".psb-ui-card");t.addEventListener("change",function(){c.classList.toggle("is-off",!t.checked);});});})();</script>';
}

/** Open a screen: styles, RTL wrapper, title, lead and header actions. */
function psb_ui_open( $title, $lead = '', $actions = '' ) {
	echo psb_ui_css(); // phpcs:ignore
	echo '<div class="wrap psb-ui" dir="rtl"><div class="psb-ui-head"><div><h1>' . esc_html( $title ) . '</h1>' . ( $lead ? '<p>' . $lead . '</p>' : '' ) . '</div>' . ( $actions ? '<div class="psb-ui-head-actions">' . $actions . '</div>' : '' ) . '</div><hr class="wp-header-end">'; // phpcs:ignore
}

function psb_ui_close() {
	echo '</div>' . psb_ui_js(); // phpcs:ignore
}

/**
 * Status tiles.
 *
 * @param array $tiles List of [label, value, state ok|bad|warn|'', sub, url?].
 */
function psb_ui_tiles( $tiles ) {
	echo '<div class="psb-ui-tiles">';
	foreach ( $tiles as $t ) {
		$tag = ! empty( $t[4] ) ? 'a href="' . esc_url( $t[4] ) . '"' : 'div';
		echo '<' . $tag . ' class="psb-ui-tile"><span>' . esc_html( $t[0] ) . '</span><b>' . ( isset( $t[2] ) && null !== $t[2] ? '<i class="psb-ui-dot' . ( $t[2] ? ' is-' . esc_attr( $t[2] ) : '' ) . '"></i>' : '' ) . '<bdi>' . esc_html( $t[1] ) . '</bdi></b>' . ( ! empty( $t[3] ) ? '<small title="' . esc_attr( $t[3] ) . '">' . esc_html( $t[3] ) . '</small>' : '' ) . '</' . ( ! empty( $t[4] ) ? 'a' : 'div' ) . '>'; // phpcs:ignore
	}
	echo '</div>';
}

/** «How it works» steps: list of [title, text]. */
function psb_ui_steps( $steps ) {
	echo '<div class="psb-ui-flow" aria-label="روند کار">';
	foreach ( $steps as $i => $st ) {
		echo '<div class="psb-ui-step"><em>' . esc_html( psb_ui_n( $i + 1 ) ) . '</em><b>' . esc_html( $st[0] ) . '</b><p>' . wp_kses_post( $st[1] ) . '</p></div>';
	}
	echo '</div>';
}

/** Numbered card. $desc may hold <b>, <code>, <a>. $aside = HTML at the header end (switch / pill). */
function psb_ui_card_open( $num, $title, $desc = '', $id = '', $aside = '', $off = false, $badge = '' ) {
	echo '<section class="psb-ui-card' . ( $off ? ' is-off' : '' ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><header>' . ( '' !== (string) $num ? '<span class="psb-ui-num">' . esc_html( psb_ui_n( $num ) ) . '</span>' : '' ) . '<div><h2>' . esc_html( $title ) . $badge . '</h2>' . ( $desc ? '<p>' . wp_kses_post( $desc ) . '</p>' : '' ) . '</div>' . ( $aside ? '<div class="psb-ui-aside">' . $aside . '</div>' : '' ) . '</header><div class="psb-ui-body">'; // phpcs:ignore
}

function psb_ui_card_close() {
	echo '</div></section>';
}

/** One labelled field row. $help may hold <b>, <code>, <a>. */
function psb_ui_field( $label, $html, $help = '' ) {
	echo '<div class="psb-ui-field"><span class="psb-ui-lab">' . esc_html( $label ) . '</span><div>' . $html . ( $help ? '<span class="psb-ui-help">' . wp_kses_post( $help ) . '</span>' : '' ) . '</div></div>'; // phpcs:ignore
}

/** Note box: type '', ok, warn, bad. */
function psb_ui_note( $html, $type = '', $icon = 'chat' ) {
	return '<div class="psb-ui-note' . ( $type ? ' is-' . esc_attr( $type ) : '' ) . '">' . psb_ui_icon( $icon ) . '<span>' . wp_kses_post( $html ) . '</span></div>';
}

function psb_ui_pill( $text, $state = '' ) {
	return '<span class="psb-ui-pill' . ( $state ? ' is-' . esc_attr( $state ) : '' ) . '">' . esc_html( $text ) . '</span>';
}

/** Switch (checkbox, value 1). $card = dims the surrounding card when off. */
function psb_ui_switch( $name, $on, $label = '', $card = false ) {
	return '<label class="psb-ui-sw"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( (bool) $on, true, false ) . ( $card ? ' data-ui-card-switch' : '' ) . '><i></i>' . ( '' !== $label ? '<span>' . esc_html( $label ) . '</span>' : '' ) . '</label>';
}

/**
 * Tab bar of a screen (server side: each tab is its own page load, `?tab=`).
 *
 * @param array  $tabs id => [label, badge count|'' , badge state ''|warn].
 * @param string $cur  Current tab id.
 * @param string $base URL without the tab argument.
 */
function psb_ui_tabs( $tabs, $cur, $base ) {
	echo '<nav class="psb-ui-tabs" aria-label="بخش‌ها">';
	foreach ( $tabs as $id => $t ) {
		$badge = isset( $t[1] ) && '' !== (string) $t[1] ? '<b class="' . esc_attr( $t[2] ?? '' ? 'is-' . $t[2] : '' ) . '">' . esc_html( psb_ui_n( $t[1] ) ) . '</b>' : '';
		echo '<a href="' . esc_url( add_query_arg( 'tab', $id, $base ) ) . '"' . ( $id === $cur ? ' aria-current="page"' : '' ) . '>' . esc_html( $t[0] ) . $badge . '</a>'; // phpcs:ignore
	}
	echo '</nav>';
}

/** Side navigation box: list of [id, label, state|null]. */
function psb_ui_nav( $items, $title = 'بخش‌های این صفحه' ) {
	echo '<div class="psb-ui-box"><h2>' . esc_html( $title ) . '</h2><ul class="psb-ui-nav">';
	foreach ( $items as $i => $it ) {
		echo '<li><a href="#' . esc_attr( $it[0] ) . '"><em>' . esc_html( psb_ui_n( $i + 1 ) ) . '</em>' . esc_html( $it[1] ) . ( isset( $it[2] ) && null !== $it[2] ? '<i class="psb-ui-dot' . ( $it[2] ? ' is-' . esc_attr( $it[2] ) : '' ) . '"></i>' : '' ) . '</a></li>';
	}
	echo '</ul></div>';
}
