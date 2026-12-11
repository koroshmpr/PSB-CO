<?php
/**
 * ONE-TIME seed of the equipment catalogue on psb.co.ir (2026-12-11). Runs the dashboard importer
 * (psb_eq_import_zip) once from WP-Cron with the package in seed/, products as DRAFTS (published only after the
 * owner's «تایید انتشار»). Remove this file, seed/ and its require in equipment.php after the import.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** Live site only (the local copy already has the products). */
function psb_eq_seed_enabled() {
	return false !== strpos( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'psb.co.ir' ) && file_exists( __DIR__ . '/seed/equipment-import.zip' );
}

add_action(
	'init',
	static function () {
		if ( ! psb_eq_seed_enabled() || get_option( 'psb_eq_seed_done' ) ) {
			return;
		}
		if ( ! wp_next_scheduled( 'psb_eq_seed_import' ) ) {
			wp_schedule_single_event( time() + 60, 'psb_eq_seed_import' );
		}
	},
	30
);

add_action(
	'psb_eq_seed_import',
	static function () {
		if ( ! psb_eq_seed_enabled() || get_option( 'psb_eq_seed_done' ) ) {
			return;
		}
		update_option( 'psb_eq_seed_done', array( 'state' => 'running', 't' => time() ), false ); // never twice, even if this request dies.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore
		}
		$log = psb_eq_import_zip( __DIR__ . '/seed/equipment-import.zip', 'draft' );
		update_option( 'psb_eq_seed_done', array( 'state' => 'done', 't' => time(), 'log' => $log ), false );
	}
);
