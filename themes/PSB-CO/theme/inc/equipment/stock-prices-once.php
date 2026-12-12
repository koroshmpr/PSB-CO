<?php
/**
 * ONE-TIME on psb.co.ir (owner, 2026-12-12): final market prices of 14 models (signal lamps, analog voltmeters),
 * found after the stock package was built. Runs once from WP-Cron after the stock import (option psb_eq_price_fix_v1 = log).
 * A row is changed only while it still has the imported price, so a price edited in the dashboard stays.
 * Remove this file and its require in a later push.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** @return string[] one line per item. */
function psb_eq_price_fix_run() {
	$fix = array( // item => row key => [ imported price, imported original, final price, final original ] (toman).
		'panel-signal-lamp' => array(
			's4-19' => array( 97500, 244000, 98000, 245000 ),
			's4-20' => array( 244000, 610000, 245000, 612000 ),
			's4-21' => array( 163000, 407000, 163000, 408000 ),
			's4-26' => array( 490000, 1090000, 522000, 1160000 ),
			's4-23' => array( 278000, 696000, 329000, 823000 ),
			's4-24' => array( 545000, 1090000, 580000, 1160000 ),
			's4-25' => array( 909000, 2020000, 549000, 1220000 ),
		),
		'panel-voltmeter'   => array(
			's9-72' => array( 2050000, 4100000, 2160000, 4320000 ),
			's9-63' => array( 1440000, 4100000, 1510000, 4320000 ),
			's9-66' => array( 1040000, 2960000, 1140000, 3260000 ),
			's9-70' => array( 2050000, 4100000, 2160000, 4320000 ),
			's9-73' => array( 2050000, 4100000, 2160000, 4320000 ),
			's9-67' => array( 2050000, 4100000, 2160000, 4320000 ),
			's9-64' => array( 2050000, 4100000, 2160000, 4320000 ),
		),
	);
	$log = array();
	foreach ( $fix as $slug => $want ) {
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'meta_key' => '_psb_eq_src', 'meta_value' => $slug, 'fields' => 'ids', 'numberposts' => 1 ) ); // phpcs:ignore
		$n   = 0;
		if ( $ids ) {
			$rows = psb_eq_rows( $ids[0] );
			foreach ( $rows as &$r ) {
				$w = $want[ $r['key'] ?? '' ] ?? null;
				if ( $w && (int) $r['price'] === $w[0] && (int) $r['was'] === $w[1] ) {
					$r['price'] = $w[2];
					$r['was']   = $w[3];
					++$n;
				}
			}
			unset( $r );
			if ( $n ) {
				update_post_meta( $ids[0], '_psb_eq_rows', $rows );
				clean_post_cache( $ids[0] );
			}
		}
		$log[] = $slug . ': ' . $n . '/' . count( $want );
	}
	return $log;
}

add_action(
	'init',
	static function () {
		$live = false !== strpos( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'psb.co.ir' );
		if ( $live && get_option( 'psb_eq_stock_import_v2' ) && ! get_option( 'psb_eq_price_fix_v1' ) && ! wp_next_scheduled( 'psb_eq_price_fix' ) ) {
			wp_schedule_single_event( time() + 60, 'psb_eq_price_fix' );
		}
	},
	99
);

add_action(
	'psb_eq_price_fix',
	static function () {
		if ( ! get_option( 'psb_eq_price_fix_v1' ) ) {
			update_option( 'psb_eq_price_fix_v1', psb_eq_price_fix_run(), false );
		}
	}
);
