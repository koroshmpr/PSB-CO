<?php
/**
 * ONE-TIME on psb.co.ir (owner, 2026-12-12): import the stock list package (data/stock-import.zip) with the
 * dashboard importer: new items PUBLISHED (owner: «تایید انتشار»), texts and brands of the existing rotary items updated; the old one-brand items become private and redirect.
 * Runs once from WP-Cron, then deletes the package; inert afterwards (option psb_eq_stock_import_v2 = log).
 * Remove this file, data/ and the require in a later push.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function () {
		$live = false !== strpos( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'psb.co.ir' );
		if ( $live && ! get_option( 'psb_eq_stock_import_v2' ) && file_exists( __DIR__ . '/data/stock-import.zip' ) && ! wp_next_scheduled( 'psb_eq_stock_import' ) ) {
			wp_schedule_single_event( time() + 240, 'psb_eq_stock_import' );
		}
	},
	99
);

add_action(
	'psb_eq_stock_import',
	static function () {
		$zip = __DIR__ . '/data/stock-import.zip';
		if ( get_option( 'psb_eq_stock_import_v2' ) || ! file_exists( $zip ) || get_transient( 'psb_eq_stock_import_lock' ) ) {
			return;
		}
		set_transient( 'psb_eq_stock_import_lock', 1, 10 * MINUTE_IN_SECONDS ); // a run cut short is repeated later; the importer skips what exists.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}
		$log = psb_eq_import_zip( $zip, 'publish', true );
		if ( count( $log ) > 1 ) {
			update_option( 'psb_eq_stock_import_v2', $log, false );
			wp_delete_file( $zip );
		}
		if ( function_exists( 'psb_search_flush' ) ) {
			psb_search_flush();
		}
		delete_transient( 'psb_eq_stock_import_lock' );
	}
);
