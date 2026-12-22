<?php
/**
 * Stability & server-load guards.
 *
 * The host cannot reach wordpress.org (DNS resolution times out after 10s), and
 * every blocked outbound request stalls a PHP worker. On a CloudLinux/LVE shared
 * host that pile-up shows up as slow pages and intermittent 500/508 errors.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Circuit breaker for outbound HTTP.
 *
 * When a host fails (timeout / DNS / connect error), further requests to it are
 * short-circuited for an hour instead of blocking a worker again and again.
 * Applies only to the allowlisted non-essential hosts below.
 */
const PSB_HTTP_BREAKER_TTL = HOUR_IN_SECONDS;

/**
 * Only non-essential update/licence/telemetry hosts may be short-circuited.
 * Business-critical hosts (SMS gateway, Bale/Telegram, payment, Wordfence) are never skipped.
 */
function psb_http_breaker_applies( $url ) {
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	if ( '' === $host ) {
		return false;
	}
	$hosts = apply_filters(
		'psb_http_breaker_hosts',
		array( 'wordpress.org', 'w.org', 'wp.com', 'woocommerce.com', 'rankmath.com', 'gravityforms.com', 'gravityhelp.com', 'perfmatters.io', 'updraftplus.com', 'teamupdraft.com', 'advancedcustomfields.com', 'wpengine.com' )
	);
	foreach ( $hosts as $h ) {
		if ( $host === $h || substr( $host, -strlen( '.' . $h ) ) === '.' . $h ) {
			return true;
		}
	}
	return false;
}

/**
 * An administrator explicitly installing/updating something (plugins/themes/core screens or
 * their AJAX actions). Those requests are never short-circuited — the breaker only protects
 * visitors and background checks.
 */
function psb_http_breaker_user_action() {
	if ( defined( 'PSB_CLI_UPDATE' ) && PSB_CLI_UPDATE ) {
		return true; // tools/cli-update.php (cron, command line).
	}
	if ( ! is_admin() || ! function_exists( 'current_user_can' ) || ! current_user_can( 'update_plugins' ) ) {
		return false;
	}
	global $pagenow;
	if ( in_array( $pagenow, array( 'update.php', 'update-core.php', 'plugin-install.php', 'theme-install.php' ), true ) ) {
		return true;
	}
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	return wp_doing_ajax() && in_array( $action, array( 'update-plugin', 'install-plugin', 'update-theme', 'install-theme', 'search-install-plugins' ), true );
}

function psb_http_breaker_key( $url ) {
	$host = wp_parse_url( $url, PHP_URL_HOST );
	return $host ? 'psb_http_down_' . md5( strtolower( $host ) ) : '';
}

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		if ( false !== $pre ) {
			return $pre;
		}
		if ( ! psb_http_breaker_applies( $url ) ) {
			return $pre;
		}
		$key = psb_http_breaker_key( $url );
		if ( psb_http_breaker_user_action() ) {
			// Manual update/install: always try for real, and start from a clean slate.
			if ( $key ) {
				delete_transient( $key );
				delete_transient( $key . '_n' );
			}
			return $pre;
		}
		if ( $key && get_transient( $key ) ) {
			return new WP_Error( 'psb_http_breaker', 'Host temporarily skipped after a recent connection failure.' );
		}
		return $pre;
	},
	1,
	3
);

add_action(
	'http_api_debug',
	static function ( $response, $context, $class, $args, $url ) {
		if ( ! is_wp_error( $response ) || 'psb_http_breaker' === $response->get_error_code() ) {
			return;
		}
		$msg = strtolower( $response->get_error_message() );
		if ( preg_match( '/timed out|resolv|could not connect|connection refused|operation timed|curl error (6|7|28)/', $msg ) ) {
			$key = psb_http_breaker_key( $url );
			if ( $key && psb_http_breaker_applies( $url ) ) {
				// Trip only after 2 failures within 10 minutes.
				$strikes = (int) get_transient( $key . '_n' ) + 1;
				set_transient( $key . '_n', $strikes, 10 * MINUTE_IN_SECONDS );
				if ( $strikes >= 2 ) {
					set_transient( $key, 1, PSB_HTTP_BREAKER_TTL );
					delete_transient( $key . '_n' );
				}
			}
		}
	},
	10,
	5
);

/**
 * Never let a single outbound request hold a worker for long: 8 seconds, except a file upload to a Bale / Telegram bot
 * (sendPhoto, sendDocument: photo and résumé / drawing files), which may take up to 30 when the caller asks for it.
 */
add_filter(
	'http_request_args',
	static function ( $args, $url = '' ) {
		// File downloads (plugin/theme/core packages stream to disk) and manual updates keep their own timeout.
		if ( ! empty( $args['stream'] ) || ! empty( $args['filename'] ) || psb_http_breaker_user_action() ) {
			return $args;
		}
		$max = preg_match( '#/bot[^/]+/send(Photo|Document)$#', (string) $url ) ? 30 : 8;
		if ( empty( $args['timeout'] ) || $args['timeout'] > $max ) {
			$args['timeout'] = empty( $args['timeout'] ) ? 8 : $max;
		}
		return $args;
	},
	99,
	2
);

/**
 * DNS pinning for update servers.
 *
 * The host's DNS resolver regularly times out on wordpress.org names («cURL error 28: Resolving timed out
 * after 10000 milliseconds»), so core/plugin/theme updates from the dashboard fail before the download starts.
 * For the update hosts below the address is looked up over DNS-over-HTTPS (Cloudflare / Google, called by IP, so
 * the broken resolver is never used), cached, and handed to cURL with CURLOPT_RESOLVE. Nothing else changes:
 * TLS still checks the real host name. If DoH is unreachable too, the request goes out as before.
 * Kill switch: PSB_DNS_PIN_DISABLE.
 */
function psb_dns_pin_applies( $host ) {
	$host = strtolower( (string) $host );
	$list = apply_filters(
		'psb_dns_pin_hosts',
		array( 'wordpress.org', 'w.org', 'advancedcustomfields.com', 'gravityapi.com', 'gravityforms.com', 'rankmath.com', 'wordfence.com', 'updraftplus.com', 'teamupdraft.com' )
	);
	foreach ( $list as $h ) {
		if ( $host === $h || substr( $host, -strlen( '.' . $h ) ) === '.' . $h ) {
			return true;
		}
	}
	return false;
}

/** IPv4 address of a host via DNS-over-HTTPS (cached 6 h; a failed lookup is remembered for 10 min). */
function psb_doh_ip( $host ) {
	$key = 'psb_doh_' . md5( strtolower( $host ) );
	$hit = get_transient( $key );
	if ( false !== $hit ) {
		return 'x' === $hit ? '' : $hit;
	}
	$ip = '';
	if ( function_exists( 'curl_init' ) ) {
		$urls = array(
			'https://1.1.1.1/dns-query?type=A&name=' . rawurlencode( $host ),
			'https://8.8.8.8/resolve?type=A&name=' . rawurlencode( $host ),
			'https://1.0.0.1/dns-query?type=A&name=' . rawurlencode( $host ),
		);
		foreach ( $urls as $u ) {
			$ch = curl_init( $u ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- plain cURL: must not re-enter the WP HTTP hooks.
			curl_setopt_array( // phpcs:ignore WordPress.WP.AlternativeFunctions
				$ch,
				array(
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_CONNECTTIMEOUT => 3,
					CURLOPT_TIMEOUT        => 5,
					CURLOPT_HTTPHEADER     => array( 'Accept: application/dns-json' ),
				)
			);
			$body = curl_exec( $ch ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			curl_close( $ch ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$json = is_string( $body ) ? json_decode( $body, true ) : null;
			foreach ( (array) ( $json['Answer'] ?? array() ) as $a ) {
				if ( 1 === (int) ( $a['type'] ?? 0 ) && filter_var( $a['data'] ?? '', FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
					$ip = $a['data'];
					break 2;
				}
			}
		}
	}
	set_transient( $key, $ip ? $ip : 'x', $ip ? 6 * HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	return $ip;
}

add_action(
	'http_api_curl',
	static function ( $handle, $args, $url ) {
		if ( defined( 'PSB_DNS_PIN_DISABLE' ) && PSB_DNS_PIN_DISABLE ) {
			return;
		}
		$p    = wp_parse_url( $url );
		$host = $p['host'] ?? '';
		if ( ! $host || filter_var( $host, FILTER_VALIDATE_IP ) || ! psb_dns_pin_applies( $host ) ) {
			return;
		}
		$ip = psb_doh_ip( $host );
		if ( ! $ip ) {
			return;
		}
		$port = isset( $p['port'] ) ? (int) $p['port'] : ( 'http' === ( $p['scheme'] ?? 'https' ) ? 80 : 443 );
		curl_setopt( $handle, CURLOPT_RESOLVE, array( $host . ':' . $port . ':' . $ip ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		curl_setopt( $handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	},
	10,
	3
);

/**
 * Heartbeat: off on the front end, slowed down in the admin.
 */
add_action(
	'init',
	static function () {
		if ( ! is_admin() ) {
			wp_deregister_script( 'heartbeat' );
		}
	},
	1
);
add_filter(
	'heartbeat_settings',
	static function ( $settings ) {
		$settings['interval'] = 60;
		return $settings;
	}
);

/**
 * Fewer revisions = smaller posts table and faster saves.
 */
add_filter(
	'wp_revisions_to_keep',
	static function ( $num ) {
		return ( $num < 0 || $num > 15 ) ? 15 : $num;
	}
);

/**
 * Page-cache exclusions (Cache Enabler honours DONOTCACHEPAGE).
 * WooCommerce already flags cart/checkout/my-account itself.
 */
add_action(
	'template_redirect',
	static function () {
		$nocache = is_user_logged_in()
			|| is_search()
			|| is_page_template( array( 'login.php', 'page-compare.php' ) )
			|| is_page( array( 'login', 'compare' ) )
			|| ( function_exists( 'is_account_page' ) && ( is_account_page() || is_cart() || is_checkout() ) );
		if ( $nocache && ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	},
	0
);

/**
 * WP-Cron: a real server cron hits wp-cron.php every 5 minutes (cPanel).
 * While that heartbeat is fresh, stop spawning cron on visitor requests.
 * If the server cron stops (no hit for 15 minutes), spawning resumes automatically,
 * so scheduled posts are never missed.
 */
if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
	$psb_last = (int) get_option( 'psb_real_cron_seen', 0 );
	if ( time() - $psb_last > 120 ) {
		update_option( 'psb_real_cron_seen', time(), false );
	}
} elseif ( ! defined( 'DISABLE_WP_CRON' ) && time() - (int) get_option( 'psb_real_cron_seen', 0 ) < 15 * MINUTE_IN_SECONDS ) {
	remove_action( 'init', 'wp_cron' );
	remove_action( 'wp_loaded', '_wp_cron' );
}

/**
 * Purge the page cache after a theme deploy.
 *
 * A deploy changes built assets (style.css / js/script.min.js) but Cache Enabler keeps serving the old HTML
 * (with old asset versions). On any uncached request — the 5-minute server cron, wp-admin, REST, logged-in
 * visits — compare a fingerprint of the deployed build and clear the complete cache once when it changed.
 */
add_action(
	'init',
	static function () {
		$dir   = get_template_directory();
		$print = '';
		foreach ( array( '/style.css', '/js/script.min.js', '/functions.php', '/build-id.php' ) as $f ) {
			$print .= (string) @filemtime( $dir . $f ) . (string) @filesize( $dir . $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$print = md5( $print );
		if ( get_option( 'psb_build_fingerprint' ) === $print ) {
			return;
		}
		update_option( 'psb_build_fingerprint', $print, true );
		if ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
			do_action( 'cache_enabler_clear_complete_cache' );
		}
	},
	99
);
