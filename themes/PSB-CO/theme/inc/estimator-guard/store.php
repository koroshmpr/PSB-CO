<?php
/**
 * Estimator guard — data: settings, users, devices, activity per day, event log.
 *
 * Options (all autoload no):
 *   psb_eg_settings  mode, offline_days, max_devices, report, report_hour, channels, inbound, beat_min
 *   psb_eg_users     id => {id, name, role admin|user, chats {bale, telegram}, created}
 *   psb_eg_devices   id => {id, user, claimed, name, status pending|active|rejected|revoked, secret (hash), created,
 *                    approved_at, approved_by, last_seen, last_ip, version, platform, project, msgs}
 *   psb_eg_activity  Y-m-d => device => {min, projects {name => min}, est, quote, draw, first, last}  (90 days)
 *   psb_eg_log       newest first, 500 entries: {t, kind, text}
 *
 * Every change of these goes through psb_eg_change() (lock, fresh read, change, write): several processes work at the
 * same time (apps, bot webhook, dashboard, cron), and a bot call can take seconds between a read and a write.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

const PSB_EG_ONLINE    = 1200;  // seconds: a device seen within 20 minutes is online
const PSB_EG_KEEP_DAYS = 90;    // activity (incl. project names) is kept this long

function psb_eg_default_settings() {
	return array(
		'mode'         => 'observe',
		'offline_days' => 7,
		'max_devices'  => 3,
		'report'       => 1,
		'report_hour'  => 21,
		'channels'     => array( 'bale' => 1, 'telegram' => 1 ),
		'inbound'      => 'webhook', // webhook | poll
		'beat_min'     => 5,         // minutes between two heartbeats of an open app
	);
}

function psb_eg_get( $name, $default = array() ) {
	$v = get_option( $name, $default );
	return is_array( $v ) ? $v : $default;
}

function psb_eg_put( $name, $value ) {
	if ( false === get_option( $name, false ) ) {
		add_option( $name, $value, '', 'no' );
	} else {
		update_option( $name, $value, false );
	}
}

/** Forget this process's copy of an option, so the next read comes from the database. */
function psb_eg_refresh( $name ) {
	wp_cache_delete( $name, 'options' );
	$none = wp_cache_get( 'notoptions', 'options' );
	if ( is_array( $none ) && isset( $none[ $name ] ) ) {
		unset( $none[ $name ] );
		wp_cache_set( 'notoptions', $none, 'options' );
	}
}

/**
 * Read-modify-write of one option under a database lock. $fn gets the value as it is in the database now and returns
 * the new one. Never call the bot (HTTP), psb_eg_log() or another psb_eg_change() inside $fn. If the lock is not free
 * within 3 seconds the change is still made on a fresh read. Returns the saved value.
 */
function psb_eg_change( $name, callable $fn ) {
	global $wpdb;
	$lock = 'psb_eg_' . md5( DB_NAME . '|' . $wpdb->prefix . '|' . $name );
	$got  = '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock ) ); // phpcs:ignore WordPress.DB
	try {
		psb_eg_refresh( $name );
		$cur = psb_eg_get( $name );
		$new = $fn( $cur );
		if ( $new !== $cur ) {
			psb_eg_put( $name, $new );
		}
		return $new;
	} finally {
		if ( $got ) {
			$wpdb->query( $wpdb->prepare( 'DO RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB
		}
	}
}

function psb_eg_settings() {
	$s = array_merge( psb_eg_default_settings(), psb_eg_get( 'psb_eg_settings' ) );
	$s['channels'] = array_merge( array( 'bale' => 0, 'telegram' => 0 ), (array) $s['channels'] );
	return $s;
}

function psb_eg_save_settings( $s ) {
	psb_eg_change(
		'psb_eg_settings',
		static function ( $cur ) use ( $s ) {
			return array_merge( psb_eg_default_settings(), $cur, $s );
		}
	);
}

/** Is the emergency switch in wp-config on? */
function psb_eg_forced_off() {
	return defined( 'PSB_EST_GUARD_DISABLE' ) && PSB_EST_GUARD_DISABLE;
}

/** off | observe | enforce — the wp-config constant wins over everything. */
function psb_eg_mode() {
	if ( psb_eg_forced_off() ) {
		return 'off';
	}
	$m = psb_eg_settings()['mode'];
	return in_array( $m, array( 'off', 'observe', 'enforce' ), true ) ? $m : 'observe';
}

function psb_eg_mode_label( $m = null ) {
	$m = null === $m ? psb_eg_mode() : $m;
	return array( 'off' => 'خاموش', 'observe' => 'فقط دیدن (بدون قفل)', 'enforce' => 'قفل فعال' )[ $m ] ?? $m;
}

function psb_eg_set_mode( $mode, $by ) {
	if ( ! in_array( $mode, array( 'off', 'observe', 'enforce' ), true ) ) {
		return false;
	}
	$old = psb_eg_settings()['mode'];
	psb_eg_save_settings( array( 'mode' => $mode ) );
	if ( $old !== $mode ) {
		psb_eg_log( 'mode', 'وضعیت سیستم: ' . psb_eg_mode_label( $old ) . ' ← ' . psb_eg_mode_label( $mode ) . ' (' . $by . ')' );
	}
	return true;
}

/* ---- users ------------------------------------------------------------- */

function psb_eg_users() {
	return psb_eg_get( 'psb_eg_users' );
}

function psb_eg_user( $id ) {
	$u = psb_eg_users();
	return $u[ $id ] ?? null;
}

function psb_eg_add_user( $name, $role = 'user' ) {
	$name = psb_eg_clean( $name, 60 );
	if ( '' === $name ) {
		return '';
	}
	$id  = 'u' . substr( bin2hex( random_bytes( 6 ) ), 0, 10 );
	$old = '';
	psb_eg_change(
		'psb_eg_users',
		static function ( $users ) use ( $id, $name, $role, &$old ) {
			foreach ( $users as $u ) {
				if ( mb_strtolower( $u['name'] ) === mb_strtolower( $name ) ) {
					$old = $u['id'];
					return $users;
				}
			}
			$users[ $id ] = array(
				'id'      => $id,
				'name'    => $name,
				'role'    => 'admin' === $role ? 'admin' : 'user',
				'chats'   => array( 'bale' => '', 'telegram' => '' ),
				'created' => time(),
			);
			return $users;
		}
	);
	if ( '' !== $old ) {
		return $old;
	}
	psb_eg_log( 'user', 'کاربر تازه: ' . $name . ( 'admin' === $role ? ' (مدیر)' : '' ) );
	return $id;
}

/** Change one user ($fn gets and returns the user's array; null removes the user). Returns the user after the change, or null. */
function psb_eg_update_user( $id, callable $fn ) {
	$all = psb_eg_change(
		'psb_eg_users',
		static function ( $users ) use ( $id, $fn ) {
			if ( isset( $users[ $id ] ) ) {
				$users[ $id ] = $fn( $users[ $id ] );
				if ( null === $users[ $id ] ) {
					unset( $users[ $id ] );
				}
			}
			return $users;
		}
	);
	return $all[ $id ] ?? null;
}

function psb_eg_user_name( $id ) {
	$u = psb_eg_user( $id );
	return $u ? $u['name'] : '—';
}

/** Admin users that have at least one linked chat. */
function psb_eg_admins() {
	return array_filter(
		psb_eg_users(),
		static function ( $u ) {
			return 'admin' === $u['role'];
		}
	);
}

/** The user a chat belongs to, or null. */
function psb_eg_user_by_chat( $ch, $chat ) {
	foreach ( psb_eg_users() as $u ) {
		if ( '' !== (string) $chat && (string) ( $u['chats'][ $ch ] ?? '' ) === (string) $chat ) {
			return $u;
		}
	}
	return null;
}

/* ---- devices ----------------------------------------------------------- */

function psb_eg_devices() {
	return psb_eg_get( 'psb_eg_devices' );
}

function psb_eg_device( $id ) {
	$d = psb_eg_devices();
	return $d[ $id ] ?? null;
}

/** A device by the start of its id (bot buttons carry 12 characters). */
function psb_eg_device_by_short( $short ) {
	foreach ( psb_eg_devices() as $id => $d ) {
		if ( '' !== $short && 0 === strpos( $id, $short ) ) {
			return $d;
		}
	}
	return null;
}

/** Change only these fields of a device; returns the device as saved (null = no such device). */
function psb_eg_update_device( $id, $changes ) {
	$all = psb_eg_change(
		'psb_eg_devices',
		static function ( $all ) use ( $id, $changes ) {
			if ( isset( $all[ $id ] ) ) {
				$all[ $id ] = array_merge( $all[ $id ], $changes );
			}
			return $all;
		}
	);
	return $all[ $id ] ?? null;
}

function psb_eg_status_label( $s ) {
	return array( 'pending' => 'در انتظار تأیید', 'active' => 'مجاز', 'rejected' => 'رد شده', 'revoked' => 'قطع شده' )[ $s ] ?? $s;
}

function psb_eg_online( $d ) {
	return ! empty( $d['last_seen'] ) && time() - (int) $d['last_seen'] < PSB_EG_ONLINE;
}

/** Active devices of a user. */
function psb_eg_user_devices( $uid, $status = 'active' ) {
	return array_filter(
		psb_eg_devices(),
		static function ( $d ) use ( $uid, $status ) {
			return $d['user'] === $uid && ( null === $status || $d['status'] === $status );
		}
	);
}

/** How many devices of the list $all are active for a user. */
function psb_eg_count_active( $all, $uid ) {
	return count(
		array_filter(
			$all,
			static function ( $d ) use ( $uid ) {
				return $d['user'] === $uid && 'active' === $d['status'];
			}
		)
	);
}

/**
 * Approve a device for a user (by id; '' with $new_name makes that user). Returns [ok, message].
 *
 * @param string $by Who approved (shown in the log and on the bot messages).
 */
function psb_eg_approve( $device_id, $uid, $by, $new_name = '' ) {
	$d = psb_eg_device( $device_id );
	if ( ! $d ) {
		return array( false, 'دستگاه پیدا نشد.' );
	}
	if ( 'active' === $d['status'] ) {
		return array( true, 'این دستگاه قبلاً تأیید شده بود (' . psb_eg_user_name( $d['user'] ) . ').' );
	}
	if ( '' === $uid ) {
		$uid = psb_eg_add_user( '' !== $new_name ? $new_name : $d['claimed'] );
	}
	if ( ! psb_eg_user( $uid ) ) {
		return array( false, 'کاربر پیدا نشد.' );
	}
	$max = max( 1, (int) psb_eg_settings()['max_devices'] );
	$out = '';
	$all = psb_eg_change( // decided on the fresh list: another admin, or a code, may have answered a moment ago.
		'psb_eg_devices',
		static function ( $all ) use ( $device_id, $uid, $by, $max, &$out ) {
			if ( ! isset( $all[ $device_id ] ) ) {
				$out = 'gone';
			} elseif ( 'active' === $all[ $device_id ]['status'] ) {
				$out = 'active';
			} elseif ( psb_eg_count_active( $all, $uid ) >= $max ) {
				$out = 'max';
			} else {
				$out               = 'ok';
				$all[ $device_id ] = array_merge(
					$all[ $device_id ],
					array(
						'user'        => $uid,
						'status'      => 'active',
						'approved_at' => time(),
						'approved_by' => $by,
					)
				);
			}
			return $all;
		}
	);
	if ( 'gone' === $out ) {
		return array( false, 'دستگاه پیدا نشد.' );
	}
	if ( 'active' === $out ) {
		return array( true, 'این دستگاه قبلاً تأیید شده بود (' . psb_eg_user_name( $all[ $device_id ]['user'] ) . ').' );
	}
	if ( 'max' === $out ) {
		return array( false, psb_eg_user_name( $uid ) . ' همین حالا ' . psb_eg_fa( $max ) . ' دستگاه مجاز دارد؛ اول یکی را قطع کنید.' );
	}
	psb_eg_log( 'approve', 'تأیید دستگاه «' . $d['name'] . '» برای ' . psb_eg_user_name( $uid ) . ' (' . $by . ')' );
	return array( true, 'دستگاه «' . $d['name'] . '» برای ' . psb_eg_user_name( $uid ) . ' تأیید شد.' );
}

function psb_eg_set_status( $device_id, $status, $by ) {
	$d = psb_eg_device( $device_id );
	if ( ! $d || ! in_array( $status, array( 'rejected', 'revoked', 'pending' ), true ) ) {
		return array( false, 'دستگاه پیدا نشد.' );
	}
	$now = null; // «رد» only answers a waiting request: it never cuts off a device another admin has just approved.
	psb_eg_change(
		'psb_eg_devices',
		static function ( $all ) use ( $device_id, $status, &$now ) {
			if ( isset( $all[ $device_id ] ) ) {
				if ( 'rejected' === $status && 'pending' !== $all[ $device_id ]['status'] ) {
					$now = $all[ $device_id ]['status'];
				} else {
					$all[ $device_id ]['status'] = $status;
				}
			}
			return $all;
		}
	);
	if ( null !== $now ) {
		return array( false, 'قبلاً تصمیم گرفته شده: ' . psb_eg_status_label( $now ) );
	}
	$verb = array( 'rejected' => 'رد درخواست', 'revoked' => 'قطع دستگاه', 'pending' => 'برگرداندن به انتظار' )[ $status ];
	psb_eg_log( $status, $verb . ' «' . $d['name'] . '»' . ( $d['user'] ? ' از ' . psb_eg_user_name( $d['user'] ) : '' ) . ' (' . $by . ')' );
	return array( true, $verb . ' «' . $d['name'] . '» انجام شد.' );
}

/**
 * Move a device to another user (kept active / revoked as it is; the device limit counts for an active one). A user
 * left with no device and no linked bot chat (e.g. made from a computer's login name) is removed.
 */
function psb_eg_assign_device( $device_id, $uid, $by ) {
	$d = psb_eg_device( $device_id );
	if ( ! $d || ! psb_eg_user( $uid ) ) {
		return array( false, 'دستگاه یا کاربر پیدا نشد.' );
	}
	if ( $d['user'] === $uid ) {
		return array( true, 'دستگاه همین حالا برای ' . psb_eg_user_name( $uid ) . ' است.' );
	}
	$max  = max( 1, (int) psb_eg_settings()['max_devices'] );
	$full = false;
	psb_eg_change(
		'psb_eg_devices',
		static function ( $all ) use ( $device_id, $uid, $max, &$full ) {
			if ( isset( $all[ $device_id ] ) ) {
				$full = 'active' === $all[ $device_id ]['status'] && psb_eg_count_active( $all, $uid ) >= $max;
				if ( ! $full ) {
					$all[ $device_id ]['user'] = $uid;
				}
			}
			return $all;
		}
	);
	if ( $full ) {
		return array( false, psb_eg_user_name( $uid ) . ' همین حالا ' . psb_eg_fa( $max ) . ' دستگاه مجاز دارد؛ اول یکی را قطع کنید.' );
	}
	$old = $d['user'];
	psb_eg_log( 'assign', 'دستگاه «' . $d['name'] . '»: ' . psb_eg_user_name( $old ) . ' ← ' . psb_eg_user_name( $uid ) . ' (' . $by . ')' );
	$msg  = 'دستگاه «' . $d['name'] . '» به ' . psb_eg_user_name( $uid ) . ' منتقل شد.';
	$prev = psb_eg_user( $old );
	if ( $prev && ! psb_eg_user_devices( $old, null ) && ! array_filter( (array) $prev['chats'] ) ) {
		psb_eg_update_user( $old, '__return_null' );
		psb_eg_log( 'user', 'حذف کاربر بی‌دستگاه ' . $prev['name'] );
		$msg .= ' کاربر «' . $prev['name'] . '» که دستگاه دیگری نداشت حذف شد.';
	}
	return array( true, $msg );
}

function psb_eg_rename_device( $device_id, $name, $by ) {
	$name = psb_eg_clean( $name, 40 );
	$d    = psb_eg_device( $device_id );
	if ( ! $d || '' === $name ) {
		return array( false, 'اسم خالی است.' );
	}
	psb_eg_update_device( $device_id, array( 'name' => $name ) );
	psb_eg_log( 'rename', 'اسم دستگاه «' . $d['name'] . '» ← «' . $name . '» (' . $by . ')' );
	return array( true, 'اسم دستگاه «' . $name . '» شد.' );
}

/* ---- activity ---------------------------------------------------------- */

function psb_eg_today( $ts = null ) {
	return ( new DateTimeImmutable( '@' . ( null === $ts ? time() : (int) $ts ) ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' );
}

/**
 * Add one heartbeat to the day: the minutes since the device's previous beat (at most two beat intervals: a computer
 * that slept does not count), the project open now, and the counters the app sends (estimates, quotes, drawings).
 */
function psb_eg_record( $device_id, $prev_seen, $project, $counts ) {
	$day   = psb_eg_today();
	$gap   = $prev_seen ? time() - (int) $prev_seen : 0;
	$limit = 2 * 60 * max( 1, (int) psb_eg_settings()['beat_min'] );
	$min   = ( $gap > 0 && $gap <= $limit ) ? round( $gap / 60, 1 ) : 0;
	psb_eg_change(
		'psb_eg_activity',
		static function ( $act ) use ( $day, $device_id, $min, $project, $counts ) {
			$a         = $act[ $day ][ $device_id ] ?? array( 'min' => 0, 'projects' => array(), 'est' => 0, 'quote' => 0, 'draw' => 0, 'first' => time(), 'last' => time() );
			$a['min'] += $min;
			if ( '' !== $project ) {
				$a['projects'][ $project ] = ( $a['projects'][ $project ] ?? 0 ) + $min;
			}
			foreach ( array( 'est', 'quote', 'draw' ) as $k ) {
				$a[ $k ] += max( 0, min( 500, (int) ( $counts[ $k ] ?? 0 ) ) );
			}
			$a['last']                 = time();
			$act[ $day ][ $device_id ] = $a;
			$cut                       = psb_eg_today( time() - PSB_EG_KEEP_DAYS * DAY_IN_SECONDS );
			foreach ( array_keys( $act ) as $k ) {
				if ( $k < $cut ) {
					unset( $act[ $k ] );
				}
			}
			return $act;
		}
	);
}

function psb_eg_activity( $day = null ) {
	$act = psb_eg_get( 'psb_eg_activity' );
	return $act[ null === $day ? psb_eg_today() : $day ] ?? array();
}

/* ---- log --------------------------------------------------------------- */

function psb_eg_log( $kind, $text ) {
	psb_eg_change(
		'psb_eg_log',
		static function ( $log ) use ( $kind, $text ) {
			array_unshift( $log, array( 't' => time(), 'kind' => $kind, 'text' => mb_substr( (string) $text, 0, 300 ) ) );
			return array_slice( $log, 0, 500 );
		}
	);
}

/* ---- small helpers ----------------------------------------------------- */

function psb_eg_clean( $s, $max = 80 ) {
	$s = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $s ) ) );
	return mb_substr( $s, 0, $max );
}

function psb_eg_fa( $n ) {
	return function_exists( 'psb_rfq_fa' ) ? psb_rfq_fa( $n ) : (string) $n;
}

/** «۳ دقیقه پیش» / «۲ ساعت پیش» / Jalali date. */
function psb_eg_ago( $ts ) {
	if ( ! $ts ) {
		return 'هرگز';
	}
	$s = time() - (int) $ts;
	if ( $s < 90 ) {
		return 'همین الان';
	}
	if ( $s < 3600 ) {
		return psb_eg_fa( (int) round( $s / 60 ) ) . ' دقیقه پیش';
	}
	if ( $s < 86400 ) {
		return psb_eg_fa( (int) round( $s / 3600 ) ) . ' ساعت پیش';
	}
	return function_exists( 'psb_rfq_jdate' ) ? psb_rfq_jdate( (int) $ts ) : gmdate( 'Y-m-d H:i', (int) $ts );
}

/** «۱ ساعت و ۲۰ دقیقه» from minutes. */
function psb_eg_minutes( $m ) {
	$m = (int) round( $m );
	if ( $m < 60 ) {
		return psb_eg_fa( $m ) . ' دقیقه';
	}
	return psb_eg_fa( intdiv( $m, 60 ) ) . ' ساعت' . ( $m % 60 ? ' و ' . psb_eg_fa( $m % 60 ) . ' دقیقه' : '' );
}
