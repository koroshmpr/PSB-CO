<?php
/**
 * ONE-TIME on psb.co.ir (owner, 2026-12-11): (1) delete the leftovers of the seed import (the import ZIP,
 * seed.php, publish-once.php); (2) put the unit prices (toman) from the owner's Elektra stock sheet on the
 * matching rotary-switch rows (row keys el-<page>-<row>). Runs once from WP-Cron (psb_eq_once); afterwards
 * inert (option psb_eq_once_v1). Remove this file and its require in a later push.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** Unit prices by row key (toman). */
function psb_eq_once_prices() {
	return array(
		'el-1-1' => 3920000,
		'el-1-2' => 3920000,
		'el-1-3' => 3857000,
		'el-1-7' => 5539000,
		'el-1-8' => 5539000,
		'el-1-9' => 5504000,
		'el-1-10' => 4428000,
		'el-1-14' => 5158000,
		'el-1-17' => 4896000,
		'el-1-20' => 5158000,
		'el-1-21' => 6672000,
		'el-1-22' => 6535000,
		'el-1-23' => 4896000,
		'el-1-26' => 5158000,
		'el-1-28' => 6535000,
		'el-1-29' => 4896000,
		'el-2-2' => 1234000,
		'el-2-3' => 1564000,
		'el-2-4' => 1837000,
		'el-2-5' => 1837000,
		'el-2-6' => 2287000,
		'el-2-7' => 1615000,
		'el-2-9' => 3088000,
		'el-2-10' => 1837000,
		'el-2-11' => 4278000,
		'el-2-12' => 4278000,
		'el-2-13' => 4278000,
		'el-2-14' => 1705000,
		'el-2-15' => 1705000,
		'el-2-16' => 2264000,
		'el-2-17' => 2264000,
		'el-2-18' => 2172000,
		'el-2-19' => 4580000,
		'el-2-20' => 3857000,
		'el-2-22' => 5252000,
		'el-2-23' => 5252000,
		'el-2-25' => 3389000,
		'el-2-26' => 4195000,
		'el-2-27' => 4710000,
		'el-2-28' => 5938000,
		'el-2-29' => 7864000,
		'el-2-30' => 8152000,
		'el-2-32' => 11290000,
		'el-2-34' => 11290000,
		'el-2-35' => 16253000,
		'el-2-36' => 16253000,
		'el-2-37' => 20142000,
		'el-2-38' => 25433000,
		'el-2-41' => 37170000,
		'el-2-42' => 11290000,
		'el-2-43' => 11290000,
		'el-2-44' => 16253000,
		'el-3-2' => 1152000,
		'el-3-3' => 1370000,
		'el-3-4' => 1615000,
		'el-3-9' => 2076000,
		'el-3-10' => 3037000,
		'el-3-11' => 1152000,
		'el-3-12' => 1685000,
		'el-3-13' => 2076000,
		'el-3-14' => 3037000,
		'el-3-15' => 2054000,
		'el-3-16' => 3037000,
		'el-3-17' => 3037000,
		'el-3-18' => 2928000,
		'el-3-19' => 1622000,
		'el-3-21' => 1446000,
		'el-3-22' => 1622000,
		'el-3-23' => 1823000,
		'el-3-24' => 1823000,
		'el-3-25' => 1189000,
		'el-3-27' => 1622000,
		'el-3-28' => 2017000,
		'el-3-29' => 2928000,
		'el-3-30' => 1823000,
	);
}

/** Apply the prices to every rotary product; returns the number of rows changed. */
function psb_eq_once_apply_prices() {
	$map = psb_eq_once_prices();
	$n   = 0;
	foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => 100, 'fields' => 'ids', 'meta_key' => '_psb_eq_kind', 'meta_value' => 'rotary' ) ) as $id ) { // phpcs:ignore
		$rows = get_post_meta( $id, '_psb_eq_rows', true );
		if ( ! is_array( $rows ) ) {
			continue;
		}
		$changed = false;
		foreach ( $rows as $i => $r ) {
			$k = isset( $r['key'] ) ? $r['key'] : '';
			if ( isset( $map[ $k ] ) && (int) ( $r['price'] ?? 0 ) !== $map[ $k ] ) {
				$rows[ $i ]['price'] = $map[ $k ];
				$changed             = true;
				++$n;
			}
		}
		if ( $changed ) {
			update_post_meta( $id, '_psb_eq_rows', $rows );
			if ( function_exists( 'psb_eq_sync_product' ) ) {
				psb_eq_sync_product( $id );
			}
		}
	}
	if ( function_exists( 'psb_search_flush' ) ) {
		psb_search_flush();
	}
	return $n;
}

function psb_eq_once_enabled() {
	return false !== strpos( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'psb.co.ir' ) && ! get_option( 'psb_eq_once_v1' );
}

add_action(
	'init',
	static function () {
		if ( psb_eq_once_enabled() && ! wp_next_scheduled( 'psb_eq_once' ) ) {
			wp_schedule_single_event( time() + 30, 'psb_eq_once' );
		}
	},
	30
);

add_action(
	'psb_eq_once',
	static function () {
		if ( ! psb_eq_once_enabled() ) {
			return;
		}
		update_option( 'psb_eq_once_v1', array( 'state' => 'running', 't' => time() ), false );
		$gone = array();
		foreach ( array( 'seed/equipment-import.zip', 'seed.php', 'publish-once.php' ) as $f ) {
			$p = __DIR__ . '/' . $f;
			if ( file_exists( $p ) ) {
				wp_delete_file( $p );
				clearstatcache( true, $p );
				$gone[ $f ] = file_exists( $p ) ? 'failed' : 'deleted';
			}
		}
		if ( is_dir( __DIR__ . '/seed' ) ) {
			@rmdir( __DIR__ . '/seed' ); // phpcs:ignore -- only when empty.
		}
		update_option( 'psb_eq_once_v1', array( 'state' => 'done', 't' => time(), 'files' => $gone, 'prices' => psb_eq_once_apply_prices() ), false );
	}
);
