<?php
/**
 * Site statistics — dashboard widget and the «پیشخوان ← آمار بازدید» page.
 *
 * Chart: one series (daily page views) as thin bars, today in brand red; hover/focus shows views + visitors.
 * Every number is also in a table, so nothing depends on the chart alone.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** Persian digits + thousands separator. */
function psb_stats_n( $n ) {
	$s = number_format_i18n( (int) $n );
	return function_exists( 'psb_fa_num' ) ? psb_fa_num( $s ) : $s;
}

/** Bar chart HTML (CSS only). */
function psb_stats_chart_html( $series, $height = 140 ) {
	$max  = max( 1, max( wp_list_pluck( $series, 'views' ) ) );
	$last = count( $series ) - 1;
	$out  = '<div class="psb-st-chart" style="height:' . (int) $height . 'px" role="img" aria-label="نمودار بازدید روزانه؛ اعداد در جدول زیر آمده است">';
	foreach ( $series as $i => $d ) {
		$h    = $d['views'] ? max( 2, round( $d['views'] / $max * 100, 1 ) ) : 0;
		$tip  = $d['label'] . ' — ' . psb_stats_n( $d['views'] ) . ' بازدید، ' . psb_stats_n( $d['visitors'] ) . ' بازدیدکننده';
		$out .= '<span class="psb-st-col" tabindex="0" title="' . esc_attr( $tip ) . '"><span class="psb-st-bar' . ( $i === $last ? ' is-today' : '' ) . '" style="height:' . $h . '%"></span><span class="psb-st-tip">' . esc_html( $tip ) . '</span></span>';
	}
	$out .= '</div><div class="psb-st-axis"><span>' . esc_html( $series[0]['label'] ) . '</span><span>بیشینه: ' . psb_stats_n( $max ) . '</span><span>' . esc_html( $series[ $last ]['label'] ) . '</span></div>';
	return $out;
}

/** Shared CSS (design tokens: graphite, muted, borders #D9DEE5, red only for today). */
function psb_stats_css() {
	return '<style>
.psb-st-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin:0 0 14px}
.psb-st-kpi{border:1px solid #D9DEE5;border-radius:6px;padding:10px 12px;background:#fff}
.psb-st-kpi b{display:block;font-size:20px;line-height:1.4;color:#14171C}
.psb-st-kpi span{font-size:12px;color:#525C6B}
.psb-st-kpi small{display:block;font-size:11px;color:#525C6B}
.psb-st-chart{display:flex;align-items:flex-end;gap:2px;direction:ltr;border-bottom:1px solid #D9DEE5;padding-top:6px}
.psb-st-col{flex:1;height:100%;display:flex;align-items:flex-end;position:relative;outline:none;cursor:default}
.psb-st-bar{display:block;width:100%;background:#525C6B;border-radius:4px 4px 0 0;min-height:0}
.psb-st-bar.is-today{background:#D60F1A}
.psb-st-col:hover .psb-st-bar,.psb-st-col:focus .psb-st-bar{background:#14171C}
.psb-st-tip{display:none;position:absolute;bottom:100%;left:50%;transform:translateX(-50%);white-space:nowrap;background:#14171C;color:#fff;font-size:11px;padding:4px 8px;border-radius:4px;direction:rtl;z-index:5;margin-bottom:4px}
.psb-st-col:hover .psb-st-tip,.psb-st-col:focus .psb-st-tip{display:block}
.psb-st-axis{display:flex;justify-content:space-between;font-size:11px;color:#525C6B;margin-top:4px}
.psb-st-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-top:16px}
.psb-st-box{background:#fff;border:1px solid #D9DEE5;border-radius:8px;padding:12px 14px}
.psb-st-box h2,.psb-st-box h3{margin:0 0 8px;font-size:14px}
.psb-st-tbl{width:100%;border-collapse:collapse;font-size:12px}
.psb-st-tbl td{padding:5px 4px;border-top:1px solid #EEF1F4;vertical-align:top}
.psb-st-tbl td:last-child{text-align:left;white-space:nowrap;font-weight:600;color:#14171C}
.psb-st-share{display:block;height:3px;background:#D9DEE5;border-radius:2px;margin-top:3px}
.psb-st-share i{display:block;height:3px;background:#525C6B;border-radius:2px}
@media (max-width:782px){.psb-st-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>';
}

/** KPI tiles. */
function psb_stats_kpis_html( $sum ) {
	$tiles = array(
		'today'     => 'امروز',
		'yesterday' => 'دیروز',
		'week'      => '۷ روز اخیر',
		'month'     => '۳۰ روز اخیر',
	);
	$out = '<div class="psb-st-kpis">';
	foreach ( $tiles as $k => $label ) {
		$out .= '<div class="psb-st-kpi"><span>' . esc_html( $label ) . '</span><b>' . psb_stats_n( $sum[ $k ]['views'] ) . '</b><small>بازدید صفحه · ' . psb_stats_n( $sum[ $k ]['visitors'] ) . ' بازدیدکننده</small></div>';
	}
	return $out . '</div>';
}

/** Ranked list with share bars. */
function psb_stats_list_html( $rows, $total, $link = false ) {
	if ( ! $rows ) {
		return '<p class="description">هنوز داده‌ای ثبت نشده است.</p>';
	}
	$out = '<table class="psb-st-tbl">';
	foreach ( $rows as $r ) {
		$label = isset( $r['label'] ) ? $r['label'] : $r['k'];
		$cell  = $link && ! empty( $r['url'] ) ? '<a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a>' : esc_html( $label );
		$pct   = $total ? min( 100, round( $r['n'] / $total * 100 ) ) : 0;
		$out  .= '<tr><td>' . $cell . '<span class="psb-st-share"><i style="width:' . $pct . '%"></i></span></td><td>' . psb_stats_n( $r['n'] ) . '</td></tr>';
	}
	return $out . '</table>';
}

/* Dashboard widget. */
add_action(
	'wp_dashboard_setup',
	static function () {
		if ( ! current_user_can( psb_stats_cap() ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'psb_site_stats',
			'آمار بازدید سایت',
			static function () {
				$r = psb_stats_report( 14 );
				echo psb_stats_css() . psb_stats_kpis_html( $r['summary'] ); // phpcs:ignore
				echo '<p style="margin:0 0 6px;font-size:12px;color:#525C6B">بازدید روزانه، ۱۴ روز اخیر</p>';
				echo psb_stats_chart_html( $r['series'], 110 ); // phpcs:ignore
				echo '<h3 style="margin:14px 0 6px;font-size:13px">پربازدیدترین صفحه‌ها (۱۴ روز)</h3>';
				echo psb_stats_list_html( array_slice( $r['pages'], 0, 5 ), $r['summary']['range']['views'], true ); // phpcs:ignore
				echo '<p style="margin-top:10px"><a class="button" href="' . esc_url( admin_url( 'index.php?page=psb-stats' ) ) . '">گزارش کامل آمار</a></p>';
			}
		);
		// Move to the top of the first column.
		global $wp_meta_boxes;
		$normal = $wp_meta_boxes['dashboard']['normal']['core'] ?? array();
		if ( isset( $normal['psb_site_stats'] ) ) {
			$w = array( 'psb_site_stats' => $normal['psb_site_stats'] );
			unset( $normal['psb_site_stats'] );
			$wp_meta_boxes['dashboard']['normal']['core'] = $w + $normal; // phpcs:ignore
		}
	}
);

/* Full page. */
add_action(
	'admin_menu',
	static function () {
		add_submenu_page( 'index.php', 'آمار بازدید سایت', 'آمار بازدید', psb_stats_cap(), 'psb-stats', 'psb_stats_page' );
	}
);

function psb_stats_page() {
	$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30; // phpcs:ignore
	$days = in_array( $days, array( 7, 30, 90, 365 ), true ) ? $days : 30;
	$r    = psb_stats_report( $days );
	$tot  = $r['summary']['range'];
	echo '<div class="wrap"><h1>آمار بازدید سایت</h1>' . psb_stats_css(); // phpcs:ignore
	echo '<p class="description">شمارش اختصاصی سایت، بدون کوکی و سرویس خارجی. بازدید مدیران واردشده، ربات‌ها و خزنده‌ها شمرده نمی‌شود. «بازدیدکننده» هر مرورگر در هر روز یک بار شمرده می‌شود (جمع روزانه).' . ( $r['since'] ? ' شروع ثبت آمار: ' . esc_html( psb_stats_jday( $r['since'] ) ) . '.' : '' ) . '</p>';
	echo psb_stats_kpis_html( $r['summary'] ); // phpcs:ignore
	echo '<p>';
	foreach ( array( 7 => '۷ روز', 30 => '۳۰ روز', 90 => '۹۰ روز', 365 => 'یک سال' ) as $d => $label ) {
		echo '<a class="button' . ( $d === $days ? ' button-primary' : '' ) . '" style="margin-left:4px" href="' . esc_url( admin_url( 'index.php?page=psb-stats&days=' . $d ) ) . '">' . esc_html( $label ) . '</a>';
	}
	echo '</p><div class="psb-st-box"><h2>بازدید روزانه — ' . esc_html( psb_stats_n( $days ) ) . ' روز اخیر: ' . psb_stats_n( $tot['views'] ) . ' بازدید، ' . psb_stats_n( $tot['visitors'] ) . ' بازدیدکننده</h2>' . psb_stats_chart_html( $r['series'], 180 ) . '</div>'; // phpcs:ignore

	echo '<div class="psb-st-grid">';
	echo '<div class="psb-st-box"><h2>پربازدیدترین صفحه‌ها</h2>' . psb_stats_list_html( $r['pages'], $tot['views'], true ) . '</div>'; // phpcs:ignore
	$src_total = array_sum( wp_list_pluck( $r['sources'], 'n' ) );
	echo '<div class="psb-st-box"><h2>منبع ورود بازدیدکنندگان</h2>' . psb_stats_list_html( $r['sources'], $src_total ) . '<h3 style="margin-top:14px">سایت‌های ارجاع‌دهنده</h3>' . psb_stats_list_html( $r['refs'], $src_total ) . '</div>'; // phpcs:ignore
	$dev_total = array_sum( wp_list_pluck( $r['devices'], 'n' ) );
	echo '<div class="psb-st-box"><h2>دستگاه</h2>' . psb_stats_list_html( $r['devices'], $dev_total ); // phpcs:ignore
	echo '<h3 style="margin-top:14px">صفحه‌های پیدانشده (۴۰۴)</h3>' . psb_stats_list_html( $r['notfound'], 0 ) . '</div>'; // phpcs:ignore
	echo '</div>';

	// Daily table (the chart's data).
	echo '<div class="psb-st-box" style="margin-top:16px"><h2>جدول روزانه</h2><table class="psb-st-tbl"><tr><td><b>روز</b></td><td><b>بازدید</b></td><td><b>بازدیدکننده</b></td></tr>';
	foreach ( array_reverse( $r['series'] ) as $d ) {
		echo '<tr><td>' . esc_html( psb_stats_jday( $d['day'], true ) ) . '</td><td>' . psb_stats_n( $d['views'] ) . '</td><td>' . psb_stats_n( $d['visitors'] ) . '</td></tr>'; // phpcs:ignore
	}
	echo '</table></div></div>';
}
