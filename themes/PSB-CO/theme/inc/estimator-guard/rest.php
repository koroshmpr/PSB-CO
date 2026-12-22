<?php
/**
 * Estimator guard — what the app calls (REST, key-protected like the rest of psb/v1/estimator/*).
 *
 *   POST /estimator/guard/hello   {device, secret, user, name, version, platform}   on start (and while it waits)
 *   POST /estimator/guard/beat    {device, secret, version, project, counts{est,quote,draw}}   every few minutes
 *   POST /estimator/guard/redeem  {device, secret, code}                              a 6-digit code from the bot
 *
 * Every answer: {mode, status, user, name, license, pk, offline_days, beat_sec, message}. With mode «off» the answer
 * is only {mode:"off"} and nothing is recorded: the app then runs as before. `device` is the app's machine id (hex),
 * `secret` a random string the app made on first run; the site keeps only its hash, so a copied install on another
 * computer is a new device (other machine id), and a forged id without the secret is refused.
 *
 * The bot's webhook is here too: POST /eg-bot/<channel>/<secret> (no key; the path secret is the check).
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	static function () {
		foreach ( array( 'hello', 'beat', 'redeem' ) as $r ) {
			register_rest_route(
				PSB_EST_NS,
				PSB_EST_BASE . '/guard/' . $r,
				array(
					'methods'             => 'POST',
					'callback'            => 'psb_eg_rest_' . $r,
					'permission_callback' => 'psb_est_auth',
				)
			);
		}
		register_rest_route(
			PSB_EST_NS,
			'/eg-bot/(?P<ch>bale|telegram)/(?P<secret>[a-f0-9]{32})',
			array(
				'methods'             => 'POST',
				'callback'            => 'psb_eg_rest_hook',
				'permission_callback' => '__return_true',
			)
		);
	}
);

function psb_eg_secret_hash( $secret ) {
	return hash_hmac( 'sha256', 'eg-device|' . $secret, wp_salt( 'auth' ) );
}

/** The answer the app gets for a device. */
function psb_eg_answer( $d, $message = '' ) {
	$s = psb_eg_settings();
	return array(
		'mode'         => psb_eg_mode(),
		'status'       => $d['status'],
		'user'         => $d['user'] ? psb_eg_user_name( $d['user'] ) : '',
		'name'         => $d['name'],
		'license'      => psb_eg_license( $d ),
		'pk'           => psb_eg_public_key(),
		'offline_days' => (int) $s['offline_days'],
		'beat_sec'     => 60 * max( 1, (int) $s['beat_min'] ),
		'message'      => $message,
	);
}

/**
 * Read device + secret and check them. Returns [device|null, WP_Error|null, id, secret]. A new id gives null device.
 */
function psb_eg_req_device( WP_REST_Request $req ) {
	$id     = strtolower( (string) $req->get_param( 'device' ) );
	$secret = (string) $req->get_param( 'secret' );
	if ( ! preg_match( '/^[a-f0-9]{24,64}$/', $id ) || ! preg_match( '/^[A-Za-z0-9_-]{32,128}$/', $secret ) ) {
		return array( null, new WP_Error( 'psb_eg_bad', 'شناسهٔ دستگاه نامعتبر است.', array( 'status' => 400 ) ), $id, $secret );
	}
	$d = psb_eg_device( $id );
	if ( $d && ! hash_equals( (string) $d['secret'], psb_eg_secret_hash( $secret ) ) ) {
		psb_rfq_rate( 'eg_forged', 20, 600 ) && psb_eg_log( 'forged', 'اتصال با نام دستگاه «' . $d['name'] . '» رد شد: رمز ثبت‌شدهٔ دستگاه را نداشت (IP ' . psb_rfq_ip() . ')' );
		return array( null, new WP_Error( 'psb_eg_secret', 'این دستگاه با رمز دیگری ثبت شده است.', array( 'status' => 403 ) ), $id, $secret );
	}
	return array( $d, null, $id, $secret );
}

/**
 * Limits of hello and beat: per device (a waiting app asks every 30 seconds, an open one sends a beat every few minutes)
 * and a loose one per IP, because the computers of an office share one IP. Returns a WP_Error or null.
 */
function psb_eg_too_many( $what, $id = '' ) {
	$ok = '' === $id ? psb_rfq_rate( 'eg_' . $what, 1200, 600 ) : psb_rfq_rate( 'eg_' . $what . '_' . substr( $id, 0, 24 ), 60, 600 );
	return $ok ? null : new WP_Error( 'psb_eg_rate', 'درخواست زیاد است؛ کمی بعد دوباره تلاش کنید.', array( 'status' => 429 ) );
}

/** Fields every call refreshes. */
function psb_eg_touch_fields( WP_REST_Request $req ) {
	$f = array( 'last_ip' => psb_rfq_ip() );
	foreach ( array( 'version' => 20, 'platform' => 60 ) as $k => $max ) {
		$v = psb_eg_clean( $req->get_param( $k ), $max );
		if ( '' !== $v ) {
			$f[ $k ] = $v;
		}
	}
	return $f;
}

function psb_eg_rest_hello( WP_REST_Request $req ) {
	if ( 'off' === psb_eg_mode() ) {
		return array( 'mode' => 'off' );
	}
	$busy = psb_eg_too_many( 'hello' );
	if ( $busy ) {
		return $busy;
	}
	list( $d, $err, $id, $secret ) = psb_eg_req_device( $req );
	$err = $err ? $err : psb_eg_too_many( 'hello', $id );
	if ( $err ) {
		return $err;
	}
	$fields = psb_eg_touch_fields( $req );
	if ( ! $d ) {
		$claimed = psb_eg_clean( $req->get_param( 'user' ), 60 );
		$name    = psb_eg_clean( $req->get_param( 'name' ), 40 );
		$new     = array_merge(
			array(
				'id'          => $id,
				'user'        => '',
				'claimed'     => '' !== $claimed ? $claimed : 'بی‌نام',
				'name'        => '' !== $name ? $name : 'دستگاه ' . substr( $id, 0, 6 ),
				'status'      => 'pending',
				'secret'      => psb_eg_secret_hash( $secret ),
				'created'     => time(),
				'approved_at' => 0,
				'approved_by' => '',
				'last_seen'   => time(),
				'last_ip'     => '',
				'version'     => '',
				'platform'    => '',
				'project'     => '',
				'msgs'        => array(),
				'alerted'     => 0,
			),
			$fields
		);
		$added = false;
		$all   = psb_eg_change(
			'psb_eg_devices',
			static function ( $all ) use ( $id, $new, &$added ) {
				if ( ! isset( $all[ $id ] ) && count( $all ) < 200 ) {
					$all[ $id ] = $new;
					$added      = true;
				}
				return $all;
			}
		);
		if ( ! isset( $all[ $id ] ) ) {
			return new WP_Error( 'psb_eg_full', 'فهرست دستگاه‌ها پر است؛ با مدیر تماس بگیرید.', array( 'status' => 429 ) );
		}
		if ( ! $added ) { // the same device said hello twice at the same moment: the other call registered it.
			if ( ! hash_equals( (string) $all[ $id ]['secret'], psb_eg_secret_hash( $secret ) ) ) {
				return new WP_Error( 'psb_eg_secret', 'این دستگاه با رمز دیگری ثبت شده است.', array( 'status' => 403 ) );
			}
			return psb_eg_answer( $all[ $id ], psb_eg_status_message( $all[ $id ] ) );
		}
		$d = $all[ $id ];
		psb_eg_log( 'new', 'دستگاه تازه «' . $d['name'] . '» از ' . $d['claimed'] . ' (' . ( $d['platform'] ?: '—' ) . ')' );
		psb_eg_alert_new_device( $d );
		$d = psb_eg_device( $id ) ?? $d; // an admin may have answered while the messages were being sent
	} else {
		$d = psb_eg_update_device( $id, $fields + array( 'last_seen' => time() ) ) ?? $d;
		if ( 'pending' === $d['status'] ) {
			psb_eg_poll(); // an admin may have answered in the bot a moment ago
			psb_eg_refresh( 'psb_eg_devices' );
			$d = psb_eg_device( $id ) ?? $d;
			if ( 'pending' === $d['status'] && empty( $d['msgs'] ) && time() - (int) $d['alerted'] > HOUR_IN_SECONDS ) {
				psb_eg_alert_new_device( $d ); // nobody got it (no admin linked then) — try again, at most hourly
			}
		}
	}
	return psb_eg_answer( $d, psb_eg_status_message( $d ) );
}

function psb_eg_status_message( $d ) {
	switch ( $d['status'] ) {
		case 'pending':
			return 'درخواست دسترسی این دستگاه برای مدیر فرستاده شد. پس از تأیید، برنامه خودکار باز می‌شود. اگر کد ورود دارید، آن را وارد کنید.';
		case 'rejected':
			return 'درخواست دسترسی این دستگاه رد شده است.';
		case 'revoked':
			return 'دسترسی این دستگاه قطع شده است.';
	}
	return '';
}

function psb_eg_rest_beat( WP_REST_Request $req ) {
	if ( 'off' === psb_eg_mode() ) {
		return array( 'mode' => 'off' );
	}
	$busy = psb_eg_too_many( 'beat' );
	if ( $busy ) {
		return $busy;
	}
	list( $d, $err, $id ) = psb_eg_req_device( $req );
	$err = $err ? $err : psb_eg_too_many( 'beat', $id );
	if ( $err ) {
		return $err;
	}
	if ( ! $d ) {
		return psb_eg_rest_hello( $req ); // never said hello (or was deleted in the dashboard): register now
	}
	$project = psb_eg_clean( $req->get_param( 'project' ), 80 );
	$counts  = (array) $req->get_param( 'counts' );
	if ( 'active' === $d['status'] ) {
		psb_eg_record( $d['id'], (int) $d['last_seen'], $project, $counts );
	}
	$d = psb_eg_update_device( $d['id'], psb_eg_touch_fields( $req ) + array( 'last_seen' => time(), 'project' => $project ) ) ?? $d;
	if ( 'pending' === $d['status'] ) {
		psb_eg_poll();
		psb_eg_refresh( 'psb_eg_devices' );
		$d = psb_eg_device( $id ) ?? $d;
	}
	return psb_eg_answer( $d, psb_eg_status_message( $d ) );
}

function psb_eg_rest_redeem( WP_REST_Request $req ) {
	if ( 'off' === psb_eg_mode() ) {
		return array( 'mode' => 'off' );
	}
	if ( ! psb_rfq_rate( 'eg_redeem', 6, 900, false ) ) {
		return new WP_Error( 'psb_eg_rate', 'تلاش نادرست زیاد بود؛ ۱۵ دقیقه دیگر دوباره امتحان کنید.', array( 'status' => 429 ) );
	}
	list( $d, $err ) = psb_eg_req_device( $req );
	if ( $err ) {
		return $err;
	}
	if ( ! $d ) {
		return new WP_Error( 'psb_eg_unknown', 'این دستگاه هنوز ثبت نشده است؛ برنامه را دوباره باز کنید.', array( 'status' => 404 ) );
	}
	$code = preg_replace( '/\D/', '', strtr( (string) $req->get_param( 'code' ), array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY ), str_split( '0123456789' ) ) ) );
	$uid  = 6 === strlen( $code ) ? get_transient( 'psb_eg_code_' . $code ) : false;
	if ( ! $uid || ! psb_eg_user( $uid ) ) {
		psb_rfq_rate( 'eg_redeem', 6, 900, true );
		return new WP_Error( 'psb_eg_code', 'کد ورود نادرست است یا تاریخش گذشته است.', array( 'status' => 403 ) );
	}
	if ( 'active' === $d['status'] && $d['user'] && $d['user'] !== $uid ) {
		return new WP_Error( 'psb_eg_other', 'این دستگاه برای کاربر دیگری تأیید شده است.', array( 'status' => 409 ) );
	}
	$r = psb_eg_approve( $d['id'], $uid, 'کد ورود' );
	if ( ! $r[0] ) { // e.g. the user has the most devices allowed: the code stays valid for its 10 minutes.
		return new WP_Error( 'psb_eg_max', $r[1], array( 'status' => 409 ) );
	}
	delete_transient( 'psb_eg_code_' . $code );
	$d = psb_eg_device( $d['id'] );
	if ( ! empty( $d['msgs'] ) ) {
		psb_eg_close_request( $d, '✅ با کد ورود برای ' . psb_eg_user_name( $uid ) . ' تأیید شد' );
	}
	psb_eg_notify_admins( '🔑 دستگاه «' . $d['name'] . '» با کد ورود برای ' . psb_eg_user_name( $uid ) . ' فعال شد.' );
	return psb_eg_answer( $d, $r[1] );
}

/** Bot webhook. Always answers 200 so the bot never retries an update forever. */
function psb_eg_rest_hook( WP_REST_Request $req ) {
	$ch = (string) $req['ch'];
	if ( ! hash_equals( psb_eg_hook_secret( $ch ), (string) $req['secret'] ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 404 );
	}
	set_transient( 'psb_eg_hooked_' . $ch, 1, 10 * MINUTE_IN_SECONDS );
	$u = json_decode( (string) $req->get_body(), true );
	if ( is_array( $u ) && ( 'off' !== psb_eg_mode() || psb_eg_off_allows( $ch, $u ) ) ) {
		$seen = get_transient( 'psb_eg_upd_' . $ch ) ?: array();
		$uid  = (int) ( $u['update_id'] ?? 0 );
		if ( ! in_array( $uid, $seen, true ) ) {
			$seen[] = $uid;
			set_transient( 'psb_eg_upd_' . $ch, array_slice( $seen, -50 ), HOUR_IN_SECONDS );
			try {
				psb_eg_handle_update( $ch, $u );
			} catch ( Throwable $e ) {
				psb_eg_log( 'error', 'خطای بات: ' . $e->getMessage() );
			}
		}
	} elseif ( is_array( $u ) && isset( $u['message']['chat'] ) ) {
		psb_eg_seen_chat( $ch, $u['message']['chat'] );
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}
