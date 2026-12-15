<?php
/**
 * RFQ — read API for the local estimating app («برنامه برآورد»).
 *
 * REST namespace psb/v1/estimator (all routes need the API key):
 *   GET  /ping                       auth check → site name, API version
 *   GET  /rfqs                       list (filters: since = ISO date or post id, status, per_page ≤ 100, page)
 *   GET  /rfqs/<id>                  one request: items, project, notes, file list (no server paths)
 *   GET  /rfqs/<id>/files/<index>    streams one file of that request
 *   POST /rfqs/<id>/status           { "status": "review" } → status change + note «از برنامه برآورد»
 *
 * Auth: one dedicated key (not a user password), made in the dashboard and shown once. Only an HMAC of it is
 * stored, in option `psb_estimator_api` (autoload no). Sent as `Authorization: Bearer <key>` or, when the host
 * strips that header, `X-PSB-Key: <key>`. Plain HTTP is refused except on a local site. Failed attempts are
 * limited per IP (10 in 10 minutes → 429). Responses are never cached and carry noindex.
 *
 * Data minimisation: contact name, company, position, mobile, city and preferred channel only. Never IP, user
 * agent, e-mail, messenger ids, referrer/UTM, internal notes, notification log or tokens. See RFQ.md.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

const PSB_EST_API_VERSION = '1.0';
const PSB_EST_OPTION      = 'psb_estimator_api';
const PSB_EST_NS          = 'psb/v1';
const PSB_EST_BASE        = '/estimator';

/* -------------------------------------------------------------------------
 * Key storage
 * ---------------------------------------------------------------------- */

/** Stored key record: hash, hint, created, last_used, last_ip ('' when there is no key). */
function psb_est_key_record() {
	$v = get_option( PSB_EST_OPTION, array() );
	$v = is_array( $v ) ? $v : array();
	return array_merge( array( 'hash' => '', 'hint' => '', 'created' => 0, 'last_used' => 0, 'last_ip' => '' ), $v );
}

/** HMAC of a key with a site-specific secret (the plain key is never stored). */
function psb_est_hash( $key ) {
	return hash_hmac( 'sha256', (string) $key, wp_salt( 'auth' ) . '|psb-estimator' );
}

/** Make a new key, replacing the old one. Returns the plain key (show it once, never store it). */
function psb_est_new_key() {
	$key = psb_rfq_b64e( random_bytes( 32 ) );
	update_option(
		PSB_EST_OPTION,
		array(
			'hash'      => psb_est_hash( $key ),
			'hint'      => substr( $key, 0, 4 ),
			'created'   => time(),
			'last_used' => 0,
			'last_ip'   => '',
		),
		false
	);
	return $key;
}

function psb_est_revoke_key() {
	delete_option( PSB_EST_OPTION );
}

/** API base URL to paste into the app. */
function psb_est_base_url() {
	return rest_url( PSB_EST_NS . PSB_EST_BASE );
}

/* -------------------------------------------------------------------------
 * Auth
 * ---------------------------------------------------------------------- */

/** Is plain HTTP acceptable here (local site only)? */
function psb_est_http_ok() {
	if ( is_ssl() ) {
		return true;
	}
	if ( function_exists( 'wp_get_environment_type' ) && 'local' === wp_get_environment_type() ) {
		return true;
	}
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$ok   = in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) || ( is_string( $host ) && preg_match( '/\.(local|test|localhost)$/', $host ) );
	return (bool) apply_filters( 'psb_estimator_allow_http', $ok );
}

/** Key sent by the client: Bearer header (incl. the CGI/LiteSpeed fallbacks) or X-PSB-Key. */
function psb_est_sent_key( WP_REST_Request $request ) {
	$auth = (string) $request->get_header( 'authorization' );
	if ( '' === $auth ) {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $k ) {
			if ( ! empty( $_SERVER[ $k ] ) ) {
				$auth = sanitize_text_field( wp_unslash( $_SERVER[ $k ] ) );
				break;
			}
		}
	}
	if ( preg_match( '/^\s*Bearer\s+([A-Za-z0-9_-]{20,})\s*$/', $auth, $m ) ) {
		return array( $m[1], 'bearer' );
	}
	$x = trim( (string) $request->get_header( 'x_psb_key' ) );
	if ( preg_match( '/^[A-Za-z0-9_-]{20,}$/', $x ) ) {
		return array( $x, 'x-psb-key' );
	}
	return array( '', '' );
}

/** permission_callback of every estimator route. */
function psb_est_auth( WP_REST_Request $request ) {
	// WP runs permission callbacks again for the `Allow` header: decide once per HTTP request, count a failure once.
	static $done = null;
	if ( null === $done ) {
		$done = psb_est_auth_check( $request );
	}
	if ( true === $done ) {
		$request->set_param( '_psb_est_via', $GLOBALS['psb_est_via'] ?? '' );
	}
	return $done;
}

function psb_est_auth_check( WP_REST_Request $request ) {
	if ( ! psb_est_http_ok() ) {
		return new WP_Error( 'psb_est_https', 'این API فقط روی HTTPS پاسخ می‌دهد.', array( 'status' => 403 ) );
	}
	if ( ! psb_rfq_rate( 'est_auth', 10, 600, false ) ) {
		return new WP_Error( 'psb_est_locked', 'تلاش‌های ناموفق زیاد بود. ۱۰ دقیقه دیگر دوباره تلاش کنید.', array( 'status' => 429 ) );
	}
	$rec               = psb_est_key_record();
	list( $key, $via ) = psb_est_sent_key( $request );
	if ( '' === $rec['hash'] || '' === $key || ! hash_equals( $rec['hash'], psb_est_hash( $key ) ) ) {
		psb_rfq_rate( 'est_auth', 10, 600, true );
		return new WP_Error(
			'psb_est_auth',
			'' === $rec['hash'] ? 'کلید API در سایت ساخته نشده است.' : ( '' === $key ? 'کلید API ارسال نشده است.' : 'کلید API نامعتبر است.' ),
			array( 'status' => 401 )
		);
	}
	// Record use (at most once a minute, to avoid a DB write per call).
	$ip = psb_rfq_ip();
	if ( time() - (int) $rec['last_used'] > 60 || $rec['last_ip'] !== $ip ) {
		$rec['last_used'] = time();
		$rec['last_ip']   = $ip;
		update_option( PSB_EST_OPTION, $rec, false );
	}
	$GLOBALS['psb_est_via'] = $via;
	return true;
}

/* -------------------------------------------------------------------------
 * Routes
 * ---------------------------------------------------------------------- */

add_action(
	'rest_api_init',
	static function () {
		$perm = 'psb_est_auth';
		register_rest_route(
			PSB_EST_NS,
			PSB_EST_BASE . '/ping',
			array(
				'methods'             => 'GET',
				'callback'            => 'psb_est_rest_ping',
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			PSB_EST_NS,
			PSB_EST_BASE . '/rfqs',
			array(
				'methods'             => 'GET',
				'callback'            => 'psb_est_rest_list',
				'permission_callback' => $perm,
				'args'                => array(
					'since'    => array( 'type' => 'string', 'default' => '' ),
					'status'   => array( 'type' => 'string', 'default' => '' ),
					'per_page' => array( 'type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 100 ),
					'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
				),
			)
		);
		register_rest_route(
			PSB_EST_NS,
			PSB_EST_BASE . '/rfqs/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => 'psb_est_rest_get',
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			PSB_EST_NS,
			PSB_EST_BASE . '/rfqs/(?P<id>\d+)/files/(?P<index>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => 'psb_est_rest_file',
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			PSB_EST_NS,
			PSB_EST_BASE . '/rfqs/(?P<id>\d+)/status',
			array(
				'methods'             => 'POST',
				'callback'            => 'psb_est_rest_status',
				'permission_callback' => $perm,
				'args'                => array(
					'status' => array( 'type' => 'string', 'required' => true ),
				),
			)
		);
	}
);

/** No caching, noindex, on every estimator response (incl. auth errors). */
add_filter(
	'rest_post_dispatch',
	static function ( $response, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/' . PSB_EST_NS . PSB_EST_BASE ) && $response instanceof WP_HTTP_Response ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
			$response->header( 'X-Robots-Tag', 'noindex' );
		}
		return $response;
	},
	10,
	3
);

/** A live request post, or null. */
function psb_est_post( $id ) {
	$post = get_post( (int) $id );
	if ( ! $post || PSB_RFQ_CPT !== $post->post_type || 'publish' !== $post->post_status ) {
		return null;
	}
	return $post;
}

function psb_est_not_found() {
	return new WP_Error( 'psb_est_not_found', 'درخواست یا فایل پیدا نشد.', array( 'status' => 404 ) );
}

/** ISO + Jalali (Latin digits) date of a request. */
function psb_est_dates( $post ) {
	$ts = (int) get_post_time( 'U', true, $post );
	return array(
		'date'        => psb_rfq_local_dt( $ts )->format( 'c' ),
		'date_jalali' => psb_rfq_jdate( $ts, true, false ),
	);
}

/** Files of a request without server paths: index, name, size, type (extension), available. */
function psb_est_files( $post_id ) {
	$files = get_post_meta( $post_id, '_psb_rfq_files', true );
	$out   = array();
	foreach ( is_array( $files ) ? $files : array() as $i => $f ) {
		$name  = ! empty( $f['name'] ) ? (string) $f['name'] : (string) ( $f['file'] ?? '' );
		$out[] = array(
			'index'     => (int) $i,
			'name'      => $name,
			'size'      => (int) ( $f['size'] ?? 0 ),
			'type'      => strtolower( pathinfo( (string) ( $f['file'] ?? $name ), PATHINFO_EXTENSION ) ),
			'available' => '' !== psb_rfq_file_path( $f ),
		);
	}
	return $out;
}

/** Summary row of one request (list + detail). */
function psb_est_summary( $post ) {
	$d     = psb_rfq_get( $post->ID );
	$types = array();
	foreach ( (array) $d['items'] as $it ) {
		$k = (string) ( $it['type'] ?? '' );
		if ( '' !== $k && ! isset( $types[ $k ] ) ) {
			$types[ $k ] = psb_rfq_type_label( $k );
		}
	}
	$status = psb_rfq_status( $post->ID );
	$all    = psb_rfq_statuses();
	$files  = get_post_meta( $post->ID, '_psb_rfq_files', true );
	return array_merge(
		array(
			'id'   => (int) $post->ID,
			'code' => (string) $d['code'],
		),
		psb_est_dates( $post ),
		array(
			'status'       => $status,
			'status_label' => $all[ $status ]['label'],
			'mode'         => 'quick' === $d['mode'] ? 'quick' : 'full',
			'company'      => (string) get_post_meta( $post->ID, '_psb_rfq_company', true ),
			'city'         => (string) get_post_meta( $post->ID, '_psb_rfq_city', true ),
			'name'         => (string) get_post_meta( $post->ID, '_psb_rfq_name', true ),
			'project_name' => (string) ( $d['project']['name'] ?? '' ),
			'types'        => array_map(
				static function ( $k, $l ) {
					return array( 'key' => $k, 'label' => $l );
				},
				array_keys( $types ),
				array_values( $types )
			),
			'items_summary' => psb_rfq_items_summary( $d['items'] ),
			'items_count'   => count( (array) $d['items'] ),
			'files_count'   => is_array( $files ) ? count( $files ) : 0,
			'modified'      => psb_rfq_local_dt( (int) get_post_modified_time( 'U', true, $post ) )->format( 'c' ),
		)
	);
}

/** GET /estimator/ping */
function psb_est_rest_ping( WP_REST_Request $request ) {
	return new WP_REST_Response(
		array(
			'ok'          => true,
			'site'        => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'url'         => home_url( '/' ),
			'api_version' => PSB_EST_API_VERSION,
			'auth'        => (string) $request->get_param( '_psb_est_via' ),
			'time'        => psb_rfq_local_dt( time() )->format( 'c' ),
			'statuses'    => array_map(
				static function ( $s ) {
					return $s['label'];
				},
				psb_rfq_statuses()
			),
		),
		200
	);
}

/** GET /estimator/rfqs */
function psb_est_rest_list( WP_REST_Request $request ) {
	$per  = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
	$page = max( 1, (int) $request->get_param( 'page' ) );
	$args = array(
		'post_type'           => PSB_RFQ_CPT,
		'post_status'         => 'publish',
		'posts_per_page'      => $per,
		'paged'               => $page,
		'orderby'             => 'ID',
		'order'               => 'DESC',
		'ignore_sticky_posts' => true,
		'no_found_rows'       => false,
	);

	$since = trim( (string) $request->get_param( 'since' ) );
	if ( '' !== $since ) {
		if ( ctype_digit( $since ) ) {
			// Ids grow with time: «everything after the last id I have».
			add_filter( 'posts_where', $where = static function ( $w ) use ( $since ) {
				global $wpdb;
				return $w . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", (int) $since );
			} );
		} else {
			try {
				$dt = new DateTimeImmutable( $since, wp_timezone() );
			} catch ( Exception $e ) {
				return new WP_Error( 'psb_est_since', 'مقدار since باید تاریخ ISO یا شناسه درخواست باشد.', array( 'status' => 400 ) );
			}
			$args['date_query'] = array(
				array(
					'column'    => 'post_date_gmt',
					'after'     => $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
					'inclusive' => false,
				),
			);
		}
	}

	$status = sanitize_key( (string) $request->get_param( 'status' ) );
	if ( '' !== $status ) {
		if ( ! isset( psb_rfq_statuses()[ $status ] ) ) {
			return new WP_Error( 'psb_est_status', 'وضعیت نامعتبر است.', array( 'status' => 400 ) );
		}
		// Old requests may have no status meta: they count as «new».
		$args['meta_query'] = 'new' === $status
			? array(
				'relation' => 'OR',
				array( 'key' => '_psb_rfq_status', 'value' => 'new' ),
				array( 'key' => '_psb_rfq_status', 'compare' => 'NOT EXISTS' ),
			)
			: array( array( 'key' => '_psb_rfq_status', 'value' => $status ) );
	}

	$q = new WP_Query( $args );
	if ( isset( $where ) ) {
		remove_filter( 'posts_where', $where );
	}
	$items = array();
	foreach ( $q->posts as $post ) {
		$items[] = psb_est_summary( $post );
	}
	$res = new WP_REST_Response(
		array(
			'ok'       => true,
			'total'    => (int) $q->found_posts,
			'pages'    => (int) $q->max_num_pages,
			'page'     => $page,
			'per_page' => $per,
			'items'    => $items,
		),
		200
	);
	$res->header( 'X-WP-Total', (string) (int) $q->found_posts );
	$res->header( 'X-WP-TotalPages', (string) (int) $q->max_num_pages );
	return $res;
}

/** GET /estimator/rfqs/<id> */
function psb_est_rest_get( WP_REST_Request $request ) {
	$post = psb_est_post( $request['id'] );
	if ( ! $post ) {
		return psb_est_not_found();
	}
	$d     = psb_rfq_get( $post->ID );
	$types = psb_rfq_types();
	$chs   = psb_rfq_contact_channels();

	$items = array();
	foreach ( (array) $d['items'] as $i => $it ) {
		$type = (string) ( $it['type'] ?? '' );
		$row  = array(
			'index'      => (int) $i,
			'type'       => $type,
			'type_label' => psb_rfq_type_label( $type ),
			'group'      => isset( $types[ $type ] ) ? $types[ $type ]['group'] : 'other',
			'label'      => psb_rfq_item_label( $it ),
			'qty'        => (int) ( $it['qty'] ?? 1 ),
			'specs'      => (array) ( $it['specs'] ?? array() ),
			'spec_rows'  => array(),
		);
		foreach ( psb_rfq_item_spec_rows( $it ) as $label => $value ) {
			$row['spec_rows'][] = array( 'label' => (string) $label, 'value' => (string) $value );
		}
		if ( ! empty( $it['part'] ) && is_array( $it['part'] ) ) {
			$p           = $it['part'];
			$row['part'] = array(
				'title' => (string) ( $p['title'] ?? '' ),
				'label' => (string) ( $p['label'] ?? '' ),
				'code'  => (string) ( $p['code'] ?? '' ),
				'url'   => (string) ( $p['url'] ?? '' ),
			);
		}
		$items[] = $row;
	}

	$project = array();
	$rows    = array();
	foreach ( psb_rfq_field_defs() as $key => $def ) {
		if ( 0 !== strpos( $key, 'project.' ) ) {
			continue;
		}
		$name = substr( $key, 8 );
		$v    = $d['project'][ $name ] ?? '';
		if ( '' === $v || null === $v ) {
			continue;
		}
		$project[ $name ] = $v;
		$rows[]           = array( 'key' => $name, 'label' => $def['label'], 'value' => (string) psb_rfq_field_display( $key, $v ) );
	}

	$c       = (array) $d['contact'];
	$channel = (string) ( $c['channel'] ?? '' );
	$out     = psb_est_summary( $post );

	$out['contact'] = array(
		'name'          => (string) ( $c['name'] ?? '' ),
		'company'       => (string) ( $c['company'] ?? '' ),
		'position'      => (string) ( $c['position'] ?? '' ),
		'mobile'        => (string) ( $c['mobile'] ?? '' ),
		'channel'       => $channel,
		'channel_label' => '' !== $channel && isset( $chs[ $channel ] ) ? $chs[ $channel ] : '',
	);
	$out['project']      = $project;
	$out['project_rows'] = $rows;
	$out['notes']        = (string) ( $d['project']['description'] ?? '' );
	$out['items']        = $items;
	$out['files']        = psb_est_files( $post->ID );
	$out['product']      = (string) ( $d['source']['product'] ?? '' );
	return new WP_REST_Response( array( 'ok' => true, 'rfq' => $out ), 200 );
}

/** GET /estimator/rfqs/<id>/files/<index> — streams the file and exits. */
function psb_est_rest_file( WP_REST_Request $request ) {
	$post = psb_est_post( $request['id'] );
	if ( ! $post ) {
		return psb_est_not_found();
	}
	$files = get_post_meta( $post->ID, '_psb_rfq_files', true );
	$i     = (int) $request['index'];
	$f     = is_array( $files ) && isset( $files[ $i ] ) && is_array( $files[ $i ] ) ? $files[ $i ] : null;
	$path  = $f ? psb_rfq_file_path( $f ) : '';
	if ( ! $path ) {
		return psb_est_not_found();
	}
	$name  = ! empty( $f['name'] ) ? (string) $f['name'] : (string) $f['file'];
	$ext   = strtolower( pathinfo( (string) $f['file'], PATHINFO_EXTENSION ) );
	$types = array(
		'pdf'  => 'application/pdf',
		'png'  => 'image/png',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'webp' => 'image/webp',
		'zip'  => 'application/zip',
		'rar'  => 'application/vnd.rar',
		'7z'   => 'application/x-7z-compressed',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'xls'  => 'application/vnd.ms-excel',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'doc'  => 'application/msword',
		'dwg'  => 'application/acad',
		'dxf'  => 'application/dxf',
	);
	$ascii = preg_replace( '/[^A-Za-z0-9._-]+/', '_', $name );
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	status_header( 200 );
	header( 'Content-Type: ' . ( $types[ $ext ] ?? 'application/octet-stream' ) );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Length: ' . filesize( $path ) );
	header( "Content-Disposition: attachment; filename=\"{$ascii}\"; filename*=UTF-8''" . rawurlencode( $name ) );
	header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
	header( 'X-Robots-Tag: noindex' );
	readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}

/** POST /estimator/rfqs/<id>/status */
function psb_est_rest_status( WP_REST_Request $request ) {
	$post = psb_est_post( $request['id'] );
	if ( ! $post ) {
		return psb_est_not_found();
	}
	$new = sanitize_key( (string) $request->get_param( 'status' ) );
	$all = psb_rfq_statuses();
	if ( ! isset( $all[ $new ] ) ) {
		return new WP_Error( 'psb_est_status', 'وضعیت نامعتبر است. مقادیر مجاز: ' . implode( ', ', array_keys( $all ) ), array( 'status' => 400 ) );
	}
	$old = psb_rfq_status( $post->ID );
	if ( $old !== $new ) {
		update_post_meta( $post->ID, '_psb_rfq_status', $new );
		// Same note format as inc/rfq/admin.php (not loaded on REST calls), marked as coming from the app.
		$notes   = get_post_meta( $post->ID, '_psb_rfq_notes', true );
		$notes   = is_array( $notes ) ? $notes : array();
		$notes[] = array(
			't'   => time(),
			'u'   => 'برنامه برآورد',
			'txt' => 'وضعیت: ' . $all[ $old ]['label'] . ' ← ' . $all[ $new ]['label'] . ' (از برنامه برآورد)',
			'sys' => true,
		);
		update_post_meta( $post->ID, '_psb_rfq_notes', $notes );
		do_action( 'psb_rfq_status_changed', $post->ID, $new, $old );
	}
	return new WP_REST_Response(
		array(
			'ok'           => true,
			'id'           => (int) $post->ID,
			'status'       => $new,
			'status_label' => $all[ $new ]['label'],
			'changed'      => $old !== $new,
		),
		200
	);
}

/* -------------------------------------------------------------------------
 * Dashboard: «استعلام‌ها و سفارش‌ها ← برنامه برآورد»
 * ---------------------------------------------------------------------- */

if ( is_admin() ) {
	add_action(
		'admin_menu',
		static function () {
			add_submenu_page( 'edit.php?post_type=' . PSB_RFQ_CPT, 'اتصال برنامه برآورد', 'برنامه برآورد', 'manage_options', 'psb-rfq-estimator', 'psb_est_settings_page' );
		},
		20
	);
}

/** Settings screen. Key actions are handled here (POST + nonce) so the new key is printed once and never stored. */
function psb_est_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$new_key = '';
	$msg     = array();
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['psb_est_action'] ) ) {
		check_admin_referer( 'psb_est_key' );
		$action = sanitize_key( wp_unslash( $_POST['psb_est_action'] ) );
		if ( 'new' === $action ) {
			$new_key = psb_est_new_key();
			$msg     = array( 'ok', 'کلید تازه ساخته شد. آن را همین حالا کپی کنید؛ پس از ترک این صفحه دیگر نمایش داده نمی‌شود. کلید قبلی (اگر بود) دیگر کار نمی‌کند.' );
		} elseif ( 'revoke' === $action ) {
			psb_est_revoke_key();
			$msg = array( 'warn', 'کلید حذف شد. برنامه برآورد تا ساخت کلید تازه به سایت دسترسی ندارد.' );
		}
	}

	$rec  = psb_est_key_record();
	$has  = '' !== $rec['hash'];
	$base = psb_est_base_url();
	$jd   = static function ( $ts ) {
		return $ts ? psb_rfq_jdate( (int) $ts ) : '—';
	};

	psb_ui_open(
		'اتصال برنامه برآورد',
		'درخواست‌های استعلام سایت در برنامه برآورد داخلی شرکت دیده می‌شوند و با یک کلیک به پروژه برآورد تبدیل می‌شوند. اتصال فقط با یک کلید اختصاصی کار می‌کند، نه با رمز کاربران سایت.',
		'<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . PSB_RFQ_CPT ) ) . '">' . psb_ui_icon( 'doc' ) . 'همه درخواست‌ها</a>'
	);
	if ( $msg ) {
		echo psb_ui_note( esc_html( $msg[1] ), $msg[0], 'ok' === $msg[0] ? 'check' : 'clock' ); // phpcs:ignore
	}
	psb_ui_tiles(
		array(
			array( 'وضعیت کلید', $has ? 'فعال' : 'ساخته نشده', $has ? 'ok' : 'warn', $has ? 'شروع کلید: ' . "\u{2066}" . $rec['hint'] . '…' . "\u{2069}" : 'برای اتصال یک کلید بسازید' ),
			array( 'تاریخ ساخت', $has ? $jd( $rec['created'] ) : '—', null ),
			array( 'آخرین استفاده', $has && $rec['last_used'] ? $jd( $rec['last_used'] ) : 'هنوز استفاده نشده', null, $has && $rec['last_ip'] ? 'از IP ' . "\u{2066}" . $rec['last_ip'] . "\u{2069}" : '' ),
		)
	);
	psb_ui_steps(
		array(
			array( 'ساخت کلید', 'در همین صفحه «ساخت کلید جدید» را بزنید و کلید را کپی کنید.' ),
			array( 'تنظیم برنامه', 'در برنامه برآورد: «تنظیمات برنامه ← اتصال به سایت»، آدرس و کلید را وارد و «بررسی اتصال» را بزنید.' ),
			array( 'دریافت درخواست‌ها', 'صفحه «درخواست‌های سایت» در برنامه فهرست را می‌گیرد و از هر درخواست پروژه برآورد می‌سازد.' ),
		)
	);

	echo '<div class="psb-ui-layout"><div class="psb-ui-main">';

	psb_ui_card_open( 1, 'کلید API', 'کلید فقط یک بار هنگام ساخت نمایش داده می‌شود و در سایت فقط اثر رمزنگاری‌شده آن نگه داشته می‌شود. اگر کلید گم شد یا به دست دیگری افتاد، کلید جدید بسازید؛ کلید قبلی بلافاصله از کار می‌افتد.', 'est-key', $has ? psb_ui_pill( 'فعال', 'ok' ) : psb_ui_pill( 'بدون کلید', 'warn' ) );
	if ( $new_key ) {
		psb_ui_field(
			'کلید تازه',
			'<input type="text" readonly class="w-full code" dir="ltr" value="' . esc_attr( $new_key ) . '" onclick="this.select()" id="psb-est-key"> <button type="button" class="button" onclick="var i=document.getElementById(\'psb-est-key\');i.select();navigator.clipboard&&navigator.clipboard.writeText(i.value);this.textContent=\'کپی شد\'">کپی</button>',
			'این کلید را مانند رمز عبور نگه دارید و فقط در برنامه برآورد وارد کنید. در پیام‌رسان یا ایمیل نفرستید.'
		);
	}
	psb_ui_field( 'آدرس اتصال', '<input type="text" readonly class="w-full code" dir="ltr" value="' . esc_attr( $base ) . '" onclick="this.select()">', 'این آدرس را در برنامه برآورد، کادر «آدرس سایت» وارد کنید (آدرس اصلی سایت هم پذیرفته می‌شود).' );
	echo '<form method="post" class="psb-ui-inline" style="margin-top:12px">';
	wp_nonce_field( 'psb_est_key' );
	echo '<button type="submit" name="psb_est_action" value="new" class="button button-primary"' . ( $has ? ' onclick="return confirm(\'کلید فعلی از کار می‌افتد و برنامه برآورد باید با کلید تازه تنظیم شود. ادامه می‌دهید؟\')"' : '' ) . '>ساخت کلید جدید</button>';
	if ( $has ) {
		echo ' <button type="submit" name="psb_est_action" value="revoke" class="button" onclick="return confirm(\'کلید حذف شود؟ برنامه برآورد تا ساخت کلید تازه به سایت دسترسی ندارد.\')">حذف کلید</button>';
	}
	echo '</form>';
	psb_ui_card_close();

	psb_ui_card_open( 2, 'برنامه برآورد چه می‌بیند؟', 'برنامه فقط خواندن درخواست‌ها و در صورت نیاز تغییر وضعیت آن‌ها را انجام می‌دهد. هر تغییر وضعیت در «یادداشت‌های داخلی و تاریخچه» با عنوان «از برنامه برآورد» ثبت می‌شود.', 'est-data' );
	echo psb_ui_note( 'ارسال می‌شود: کد پیگیری، تاریخ، وضعیت، نام، شرکت، سمت، شماره موبایل، شهر، راه ارتباط ترجیحی، اقلام و مشخصات فنی، اطلاعات پروژه، توضیحات و فایل‌های پیوست.<br>ارسال نمی‌شود: IP و مرورگر مشتری، ایمیل و آیدی پیام‌رسان‌ها، صفحه ارجاع و UTM، یادداشت‌های داخلی، نتیجه اعلان‌ها و هیچ توکنی.', '', 'shield' ); // phpcs:ignore
	psb_ui_card_close();

	psb_ui_card_open( 3, 'اگر اتصال برقرار نشد', 'برخی هاست‌ها هدر <code>Authorization</code> را حذف می‌کنند. برنامه برآورد کلید را در هدر <code>X-PSB-Key</code> هم می‌فرستد، پس معمولاً تنظیم دیگری لازم نیست. این API فقط روی HTTPS پاسخ می‌دهد و پس از ۱۰ تلاش ناموفق در ۱۰ دقیقه، آن اتصال موقتاً مسدود می‌شود.', 'est-help' );
	psb_ui_field( 'بررسی دستی', '<code dir="ltr" style="display:block;white-space:pre-wrap">curl -H "X-PSB-Key: &lt;key&gt;" ' . esc_html( $base . '/ping' ) . '</code>' );
	psb_ui_card_close();

	echo '</div><aside class="psb-ui-side">';
	psb_ui_nav(
		array(
			array( 'est-key', 'کلید API', $has ? 'ok' : 'warn' ),
			array( 'est-data', 'داده‌های ارسالی' ),
			array( 'est-help', 'رفع اشکال' ),
		)
	);
	echo '</aside></div>';
	psb_ui_close();
}
