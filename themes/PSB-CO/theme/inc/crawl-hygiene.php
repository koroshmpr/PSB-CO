<?php
/**
 * Crawl hygiene (Search Console clean-up, Dec 2026).
 *
 * - robots.txt: the REST API and the WooCommerce pages that do not exist on this catalogue site are not crawled
 *   (Google found /wp-json/psb/v1/rfq, /wp-json/psb-pwa/v1/stat, /cart/*, /*logout* in page scripts → 404s).
 *   Inserted into the «User-agent: *» group before inc/ai-visibility copies that group for AI crawlers.
 * - Every REST response carries «X-Robots-Tag: noindex».
 * - Rank Math's WebSite SearchAction is dropped: Google retired the sitelinks search box (Nov 2024) and the
 *   «?s={search_term_string}» template was being crawled as a URL.
 * - /llms and /llms/ redirect to /llms.txt.
 *
 * Search result pages stay «noindex, follow» on purpose (Search Console lists them under «Excluded by noindex»).
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** Extra Disallow lines for the «*» group. */
function psb_crawl_disallow() {
	return array( '/wp-json/', '/cart/', '/checkout/', '/my-account/', '/*logout' );
}

add_filter(
	'robots_txt',
	static function ( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}
		$output = (string) $output;
		$lines  = '';
		foreach ( psb_crawl_disallow() as $path ) {
			if ( false === strpos( $output, 'Disallow: ' . $path . "\n" ) ) {
				$lines .= 'Disallow: ' . $path . "\n";
			}
		}
		if ( '' === $lines ) {
			return $output;
		}
		if ( preg_match( '/^User-agent:[ \t]*\*[ \t]*$/mi', $output, $m, PREG_OFFSET_CAPTURE ) ) {
			$at = $m[0][1] + strlen( $m[0][0] );
			return substr( $output, 0, $at ) . "\n" . rtrim( $lines ) . substr( $output, $at );
		}
		return "User-agent: *\n" . $lines . "\n" . $output;
	},
	100,
	2
);

add_filter(
	'rest_post_dispatch',
	static function ( $response ) {
		if ( $response instanceof WP_HTTP_Response ) {
			$response->header( 'X-Robots-Tag', 'noindex' );
		}
		return $response;
	},
	99
);

add_filter( 'rank_math/json_ld/disable_search', '__return_true' );

add_action(
	'template_redirect',
	static function () {
		if ( ! is_404() ) {
			return;
		}
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore
		if ( 'llms' === $path ) {
			wp_safe_redirect( home_url( '/llms.txt' ), 301 );
			exit;
		}
	},
	1
);
