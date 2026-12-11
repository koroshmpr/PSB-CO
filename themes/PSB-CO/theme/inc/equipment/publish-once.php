<?php
/**
 * ONE-TIME on psb.co.ir (owner: «محصولات جدید رو منتشر بکن», 2026-12-11): publish the imported equipment
 * drafts (products with _psb_eq_src), keeping their English slugs. Runs once from WP-Cron (psb_eq_publish_once).
 * Remove this file and its require in equipment.php afterwards.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

function psb_eq_publish_enabled() {
	return false !== strpos( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'psb.co.ir' );
}

add_action(
	'init',
	static function () {
		if ( ! psb_eq_publish_enabled() || get_option( 'psb_eq_published_once' ) ) {
			return;
		}
		if ( ! wp_next_scheduled( 'psb_eq_publish_once' ) ) {
			wp_schedule_single_event( time() + 60, 'psb_eq_publish_once' );
		}
	},
	30
);

add_action(
	'psb_eq_publish_once',
	static function () {
		if ( ! psb_eq_publish_enabled() || get_option( 'psb_eq_published_once' ) ) {
			return;
		}
		update_option( 'psb_eq_published_once', array( 'state' => 'running', 't' => time() ), false );
		$done = array();
		foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'draft', 'numberposts' => 100, 'meta_key' => '_psb_eq_src', 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore
			$slug = sanitize_title( (string) get_post_meta( $id, '_psb_eq_src', true ) );
			$r    = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish', 'post_name' => $slug ), true );
			$done[ $id ] = is_wp_error( $r ) ? $r->get_error_message() : get_post_field( 'post_name', $id );
		}
		if ( function_exists( 'psb_search_flush' ) ) {
			psb_search_flush(); // site search index picks the new items up.
		}
		update_option( 'psb_eq_published_once', array( 'state' => 'done', 't' => time(), 'items' => $done ), false );
	}
);
