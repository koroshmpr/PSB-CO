<?php
/**
 * Site statistics — «آمار بازدید سایت».
 *
 * Own, cookie-free page-view counter. A tiny script in the footer (also inside cached pages) sends one beacon per
 * page view to POST /wp-json/psb-stats/v1/hit; logged-in users, bots, previews and speculative prerenders that the
 * visitor never opens are not counted. Nothing personal is stored: a visitor is a daily HMAC of IP + browser that
 * is kept for two days only, to count unique visitors per day.
 *
 * Tables: {prefix}psb_stats (day, kind, k, n) — daily counters; {prefix}psb_stats_seen (day, h) — daily visitor
 * hashes. Kinds: t (views / visitors), p (page path), src (source group), ref (referrer host), dev (device),
 * nf (404 path). Days are Tehran dates (wp_timezone), not wp_date() (that one is filtered to Jalali).
 *
 * Shown in: Dashboard widget + «پیشخوان ← آمار بازدید» (admin.php) and the mobile panel (/panel/stats/).
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

const PSB_STATS_DB = 1;

/** Capability needed to see the statistics. */
function psb_stats_cap() {
	return apply_filters( 'psb_stats_cap', 'edit_others_posts' );
}

function psb_stats_table( $which = '' ) {
	global $wpdb;
	return $wpdb->prefix . ( 'seen' === $which ? 'psb_stats_seen' : 'psb_stats' );
}

/** Create / upgrade tables. */
function psb_stats_install() {
	if ( (int) get_option( 'psb_stats_db', 0 ) >= PSB_STATS_DB ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$cs = $wpdb->get_charset_collate();
	dbDelta(
		'CREATE TABLE ' . psb_stats_table() . " (
  day date NOT NULL,
  kind varchar(8) NOT NULL,
  k varchar(190) NOT NULL,
  n int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,kind,k),
  KEY kind_day (kind,day)
) $cs;"
	);
	dbDelta(
		'CREATE TABLE ' . psb_stats_table( 'seen' ) . " (
  day date NOT NULL,
  h char(16) NOT NULL,
  PRIMARY KEY  (day,h)
) $cs;"
	);
	update_option( 'psb_stats_db', PSB_STATS_DB, true );
}
add_action( 'init', 'psb_stats_install', 5 );

/** Tehran date (Y-m-d), $back days ago. */
function psb_stats_day( $back = 0 ) {
	$d = new DateTimeImmutable( 'now', wp_timezone() );
	return $back ? $d->modify( '-' . (int) $back . ' days' )->format( 'Y-m-d' ) : $d->format( 'Y-m-d' );
}

/* =========================================================================
 * Collect
 * ====================================================================== */

/** Footer beacon (printed for guests only; cached pages are guest pages). */
add_action(
	'wp_footer',
	static function () {
		if ( is_user_logged_in() || is_preview() || is_customize_preview() || is_feed() || is_robots() || is_embed() ) {
			return;
		}
		$url = esc_url_raw( rest_url( 'psb-stats/v1/hit' ) );
		$nf  = is_404() ? 1 : 0;
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo "<script>(function(){try{var d=document,n=navigator;if(n.webdriver||/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|preview/i.test(n.userAgent)||/[?&]preview=/.test(location.search))return;var s=function(){var m=location.search.match(/[?&]utm_source=([^&#]+)/),b=JSON.stringify({p:location.pathname,r:d.referrer||'',u:m?decodeURIComponent(m[1]):'',nf:" . $nf . '});if(!(n.sendBeacon&&n.sendBeacon(' . wp_json_encode( $url ) . ",new Blob([b],{type:'text/plain'}))))fetch(" . wp_json_encode( $url ) . ",{method:'POST',body:b,keepalive:true,credentials:'omit'})};if(d.prerendering)d.addEventListener('prerenderingchange',s,{once:true});else s()}catch(e){}})();</script>\n";
	},
	99
);

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'psb-stats/v1',
			'/hit',
			array(
				'methods'             => 'POST',
				'callback'            => 'psb_stats_hit',
				'permission_callback' => '__return_true',
			)
		);
	}
);

/** Is this user agent a bot? */
function psb_stats_is_bot( $ua ) {
	return '' === $ua || (bool) preg_match( '/bot|crawl|spider|slurp|fetch|scan|headless|lighthouse|pagespeed|python|curl|wget|java\/|go-http|okhttp|axios|node|php|monitor|preview|facebookexternalhit|whatsapp|telegram/i', $ua );
}

/** Device group from the user agent. */
function psb_stats_device( $ua ) {
	if ( preg_match( '/iPad|Tablet|(Android(?!.*Mobile))/i', $ua ) ) {
		return 'tablet';
	}
	return preg_match( '/Mobi|iPhone|Android/i', $ua ) ? 'mobile' : 'desktop';
}

/**
 * Source group of a referrer host (or UTM source).
 *
 * @return string google, bing, … direct, other.
 */
function psb_stats_source( $host, $utm = '' ) {
	$x = strtolower( $utm ? $utm : $host );
	if ( '' === $x ) {
		return 'direct';
	}
	$map = array(
		'google'    => '/(^|\.)google\.|googleusercontent|gemini\.google/',
		'bing'      => '/bing\.com|msn\.com|copilot/',
		'yandex'    => '/yandex\./',
		'duckduckgo'=> '/duckduckgo/',
		'chatgpt'   => '/chatgpt|openai/',
		'ai'        => '/perplexity|claude\.ai|gemini|deepseek|you\.com|poe\.com/',
		'telegram'  => '/^t\.me$|telegram|^tg$/',
		'bale'      => '/ble\.ir|bale/',
		'eitaa'     => '/eitaa/',
		'instagram' => '/instagram/',
		'linkedin'  => '/linkedin|lnkd\.in/',
		'whatsapp'  => '/whatsapp|wa\.me/',
		'torob'     => '/torob|emalls|digikala/',
	);
	foreach ( $map as $k => $re ) {
		if ( preg_match( $re, $x ) ) {
			return $k;
		}
	}
	return 'other';
}

/** Labels of source groups / devices. */
function psb_stats_labels() {
	return array(
		'direct'     => 'ورود مستقیم',
		'google'     => 'گوگل',
		'bing'       => 'بینگ',
		'yandex'     => 'یاندکس',
		'duckduckgo' => 'داک‌داک‌گو',
		'chatgpt'    => 'ChatGPT',
		'ai'         => 'سایر دستیارهای هوش مصنوعی',
		'telegram'   => 'تلگرام',
		'bale'       => 'بله',
		'eitaa'      => 'ایتا',
		'instagram'  => 'اینستاگرام',
		'linkedin'   => 'لینکدین',
		'whatsapp'   => 'واتساپ',
		'torob'      => 'موتورهای خرید',
		'other'      => 'سایر سایت‌ها',
		'mobile'     => 'موبایل',
		'desktop'    => 'رایانه',
		'tablet'     => 'تبلت',
	);
}

/** Abuse limits per day: counted views of one visitor and of one IP (offices and mobile operators share one), new keys per kind. */
const PSB_STATS_MAX_VISITOR = 300;
const PSB_STATS_MAX_IP      = 5000;
const PSB_STATS_MAX_KEYS    = array( 'p' => 3000, 'lp' => 3000, 'nf' => 1000, 'ref' => 1000 );

/** Add 1 to a counter. A kind with free-text keys takes only so many different keys a day (new ones are then dropped). */
function psb_stats_bump( $day, $kind, $k ) {
	global $wpdb;
	$k   = mb_substr( (string) $k, 0, 190 );
	$max = PSB_STATS_MAX_KEYS[ $kind ] ?? 0;
	if ( $max ) {
		if ( $wpdb->query( $wpdb->prepare( 'UPDATE ' . psb_stats_table() . ' SET n = n + 1 WHERE day = %s AND kind = %s AND k = %s', $day, $kind, $k ) ) ) { // phpcs:ignore
			return;
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . psb_stats_table() . ' WHERE day = %s AND kind = %s', $day, $kind ) ) >= $max ) { // phpcs:ignore
			return;
		}
	}
	$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . psb_stats_table() . ' (day, kind, k, n) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE n = n + 1', $day, $kind, $k ) ); // phpcs:ignore
}

/** Count one hit of a visitor / IP hash (kind «cap», removed after 2 days) and return today's number, in one query. */
function psb_stats_cap_hit( $day, $key ) {
	global $wpdb;
	$new = 1 === (int) $wpdb->query( $wpdb->prepare( 'INSERT INTO ' . psb_stats_table() . " (day, kind, k, n) VALUES (%s, 'cap', %s, 1) ON DUPLICATE KEY UPDATE n = LAST_INSERT_ID(n + 1)", $day, $key ) ); // phpcs:ignore
	return $new ? 1 : (int) $wpdb->insert_id;
}

/** REST: one page view. */
function psb_stats_hit( WP_REST_Request $req ) {
	$done = new WP_REST_Response( null, 204 );
	$done->header( 'Cache-Control', 'no-store' );
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 400 ) : '';
	if ( psb_stats_is_bot( $ua ) || ( isset( $_SERVER['HTTP_SEC_PURPOSE'] ) && false !== stripos( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_PURPOSE'] ) ), 'prefetch' ) ) ) {
		return $done;
	}
	$d = json_decode( (string) $req->get_body(), true );
	if ( ! is_array( $d ) || empty( $d['p'] ) || ! is_string( $d['p'] ) ) {
		return $done;
	}
	$path = '/' . ltrim( rawurldecode( (string) wp_parse_url( $d['p'], PHP_URL_PATH ) ), '/' );
	$path = preg_replace( '#/{2,}#', '/', wp_check_invalid_utf8( $path ) );
	if ( '' === trim( $path ) || preg_match( '#^/(wp-admin|wp-json|panel|secret-door)(/|$)#', $path ) || strlen( $path ) > 600 ) {
		return $done;
	}
	$day  = psb_stats_day();
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$hash = substr( hash_hmac( 'sha256', $day . '|' . $ip . '|' . $ua, wp_salt( 'auth' ) ), 0, 16 );

	// Abuse guard, kept in the DB (the host has no persistent object cache). The IP first: a changing user agent makes new visitors.
	$ip_hash = 'ip' . substr( hash_hmac( 'sha256', $day . '|' . $ip, wp_salt( 'auth' ) ), 0, 16 );
	if ( psb_stats_cap_hit( $day, $ip_hash ) > PSB_STATS_MAX_IP || psb_stats_cap_hit( $day, $hash ) > PSB_STATS_MAX_VISITOR ) {
		return $done;
	}

	if ( ! empty( $d['nf'] ) ) { // before «seen»: a visitor whose first page is a 404 still counts on the next page.
		psb_stats_bump( $day, 'nf', $path );
		return $done;
	}
	global $wpdb;
	$new = (int) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . psb_stats_table( 'seen' ) . ' (day, h) VALUES (%s, %s)', $day, $hash ) ); // phpcs:ignore
	psb_stats_bump( $day, 't', 'views' );
	psb_stats_bump( $day, 'p', $path );
	if ( $new ) {
		psb_stats_bump( $day, 't', 'visitors' );
		psb_stats_bump( $day, 'dev', psb_stats_device( $ua ) );
	}
	$ref  = isset( $d['r'] ) && is_string( $d['r'] ) ? $d['r'] : '';
	$host = strtolower( (string) wp_parse_url( $ref, PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', $host );
	$own  = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	$utm  = isset( $d['u'] ) && is_string( $d['u'] ) ? sanitize_key( $d['u'] ) : '';
	if ( $host !== $own || $utm ) { // A landing (not an internal click).
		$src = psb_stats_source( $host, $utm );
		psb_stats_bump( $day, 'src', $src );
		if ( $host && $host !== $own ) {
			psb_stats_bump( $day, 'ref', substr( $host, 0, 100 ) );
		}
		psb_stats_bump( $day, 'lp', $path );
	}
	return $done;
}

/* Daily clean-up: visitor hashes after 2 days; page / referrer rows after 400 days. */
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'psb_stats_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'psb_stats_cleanup' );
		}
	}
);
add_action(
	'psb_stats_cleanup',
	static function () {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . psb_stats_table( 'seen' ) . ' WHERE day < %s', psb_stats_day( 2 ) ) ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . psb_stats_table() . " WHERE kind = 'cap' AND day < %s", psb_stats_day( 2 ) ) ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . psb_stats_table() . " WHERE day < %s AND kind <> 't'", psb_stats_day( 400 ) ) ); // phpcs:ignore
	}
);

/* =========================================================================
 * Read
 * ====================================================================== */

/** Totals (views, visitors) between two days inclusive. */
function psb_stats_totals( $from, $to ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT k, SUM(n) AS n FROM ' . psb_stats_table() . " WHERE kind = 't' AND day BETWEEN %s AND %s GROUP BY k", $from, $to ), ARRAY_A ); // phpcs:ignore
	$out  = array( 'views' => 0, 'visitors' => 0 );
	foreach ( (array) $rows as $r ) {
		$out[ $r['k'] ] = (int) $r['n'];
	}
	return $out;
}

/** Top keys of a kind between two days. */
function psb_stats_top( $kind, $from, $to, $limit = 10 ) {
	global $wpdb;
	return array_map(
		static function ( $r ) {
			return array( 'k' => $r['k'], 'n' => (int) $r['n'] );
		},
		(array) $wpdb->get_results( $wpdb->prepare( 'SELECT k, SUM(n) AS n FROM ' . psb_stats_table() . ' WHERE kind = %s AND day BETWEEN %s AND %s GROUP BY k ORDER BY n DESC LIMIT %d', $kind, $from, $to, $limit ), ARRAY_A ) // phpcs:ignore
	);
}

/** Title of a site path (for the top-pages list). */
function psb_stats_path_title( $path ) {
	if ( '/' === $path ) {
		return 'صفحه اصلی';
	}
	$key = 'psb_stt_' . md5( $path );
	$t   = get_transient( $key );
	if ( false === $t ) {
		$id = url_to_postid( home_url( $path ) );
		$t  = $id ? html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) : '';
		if ( '' === $t ) {
			$t = untrailingslashit( $path );
		}
		set_transient( $key, $t, DAY_IN_SECONDS );
	}
	return $t;
}

/**
 * Jalali text of a local wall-clock time. The site timezone may be a bare offset («+03:30»), which ICU rejects,
 * so the wall time is formatted as UTC.
 *
 * @param string $wall    'Y-m-d H:i:s' in site time.
 * @param string $pattern ICU pattern.
 */
function psb_jalali_format( $wall, $pattern ) {
	if ( class_exists( 'IntlDateFormatter' ) ) {
		try {
			$f = new IntlDateFormatter( 'fa_IR@calendar=persian', IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', IntlDateFormatter::TRADITIONAL, $pattern );
			$s = $f->format( new DateTime( $wall, new DateTimeZone( 'UTC' ) ) );
			if ( $s ) {
				return $s;
			}
		} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		}
	}
	return function_exists( 'psb_fa_num' ) ? psb_fa_num( substr( $wall, 0, 16 ) ) : substr( $wall, 0, 16 );
}

/** Jalali label of a Y-m-d day (short: «۱۵ آذر»). */
function psb_stats_jday( $ymd, $with_weekday = false ) {
	return psb_jalali_format( $ymd . ' 12:00:00', $with_weekday ? 'EEEE d MMMM' : 'd MMMM' );
}

/**
 * Full report for the last $days days (today included).
 *
 * @return array
 */
function psb_stats_report( $days = 30 ) {
	$days  = max( 7, min( 365, (int) $days ) );
	$to    = psb_stats_day();
	$from  = psb_stats_day( $days - 1 );
	global $wpdb;
	$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT day, k, n FROM ' . psb_stats_table() . " WHERE kind = 't' AND day BETWEEN %s AND %s", $from, $to ), ARRAY_A ); // phpcs:ignore
	$byday  = array();
	foreach ( (array) $rows as $r ) {
		$byday[ $r['day'] ][ $r['k'] ] = (int) $r['n'];
	}
	$series = array();
	for ( $i = $days - 1; $i >= 0; $i-- ) {
		$d        = psb_stats_day( $i );
		$series[] = array(
			'day'      => $d,
			'label'    => psb_stats_jday( $d ),
			'views'    => $byday[ $d ]['views'] ?? 0,
			'visitors' => $byday[ $d ]['visitors'] ?? 0,
		);
	}
	$labels = psb_stats_labels();
	$named  = static function ( $list ) use ( $labels ) {
		return array_map(
			static function ( $r ) use ( $labels ) {
				return $r + array( 'label' => $labels[ $r['k'] ] ?? $r['k'] );
			},
			$list
		);
	};
	$pages = array_map(
		static function ( $r ) {
			return $r + array( 'label' => psb_stats_path_title( $r['k'] ), 'url' => home_url( $r['k'] ) );
		},
		psb_stats_top( 'p', $from, $to, 15 )
	);
	return array(
		'days'     => $days,
		'from'     => $from,
		'to'       => $to,
		'summary'  => array(
			'today'     => psb_stats_totals( $to, $to ),
			'yesterday' => psb_stats_totals( psb_stats_day( 1 ), psb_stats_day( 1 ) ),
			'week'      => psb_stats_totals( psb_stats_day( 6 ), $to ),
			'month'     => psb_stats_totals( psb_stats_day( 29 ), $to ),
			'range'     => psb_stats_totals( $from, $to ),
		),
		'series'   => $series,
		'pages'    => $pages,
		'sources'  => $named( psb_stats_top( 'src', $from, $to, 15 ) ),
		'refs'     => psb_stats_top( 'ref', $from, $to, 10 ),
		'devices'  => $named( psb_stats_top( 'dev', $from, $to, 3 ) ),
		'notfound' => psb_stats_top( 'nf', $from, $to, 10 ),
		'since'    => (string) $wpdb->get_var( 'SELECT MIN(day) FROM ' . psb_stats_table() ), // phpcs:ignore
	);
}

if ( is_admin() ) {
	require __DIR__ . '/admin.php';
}
