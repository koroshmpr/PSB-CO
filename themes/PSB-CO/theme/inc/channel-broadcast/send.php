<?php
/**
 * Channel broadcast — transport, queue and log.
 *
 * Flow: transition_post_status (→ publish, first time) queues `psb_bc_send` a few minutes later (WP-Cron; the
 * real cron runs every 5 minutes on live). Several posts published together are spaced one minute apart.
 * Each channel's result is stored in post meta `_psb_bc_log` (ok, msg, t, mid, n); a channel that already
 * succeeded is never sent again unless an editor presses «ارسال دوباره». The last 40 sends are kept in
 * the option `psb_bc_recent` for the dashboard and the panel.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Transport
 * ---------------------------------------------------------------------- */

/**
 * sendPhoto with a file upload (multipart). Uploading works even when the bot servers cannot reach the site.
 *
 * @param array  $fields chat_id, caption, parse_mode, reply_markup (array).
 * @param string $path   Image file.
 */
function psb_bc_bot_photo( $net, $cfg, $fields, $path ) {
	$boundary = 'psbbc' . wp_generate_password( 24, false, false );
	$eol      = "\r\n";
	$body     = '';
	foreach ( $fields as $k => $v ) {
		if ( null === $v || '' === $v ) {
			continue;
		}
		$v     = is_array( $v ) ? wp_json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : (string) $v;
		$body .= '--' . $boundary . $eol . 'Content-Disposition: form-data; name="' . $k . '"' . $eol . $eol . $v . $eol;
	}
	$body .= '--' . $boundary . $eol . 'Content-Disposition: form-data; name="photo"; filename="cover.jpg"' . $eol . 'Content-Type: image/jpeg' . $eol . $eol;
	$body .= (string) file_get_contents( $path ) . $eol; // phpcs:ignore WordPress.WP.AlternativeFunctions
	$body .= '--' . $boundary . '--' . $eol;
	return psb_rfq_http(
		psb_rfq_bot_base( $net, $cfg ) . '/bot' . $cfg['token'] . '/sendPhoto',
		array(
			'method'  => 'POST',
			'timeout' => 30, // allowed by inc/stability.php for uploads only.
			'headers' => array_merge( array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ), psb_rfq_relay_headers( $cfg ) ),
			'body'    => $body,
		),
		array( $cfg['token'], isset( $cfg['relay_secret'] ) ? $cfg['relay_secret'] : '' )
	);
}

/**
 * Did a failed call perhaps arrive all the same? The connection was made but no answer came (timeout or cut while
 * sending / waiting, or a gateway timeout of the relay). DNS / connect errors and refusals by the API are certain.
 */
function psb_bc_maybe_sent( $r ) {
	if ( $r[0] ) {
		return false;
	}
	$code = (int) ( $r[3] ?? 0 );
	return $code ? in_array( $code, array( 408, 504, 524 ), true ) : (bool) preg_match( '/operation timed out|curl error (52|55|56)\b/i', (string) $r[1] );
}

/** Message id from a Bot API result. */
function psb_bc_mid( $r ) {
	return isset( $r[2]['result']['message_id'] ) ? (int) $r[2]['result']['message_id'] : 0;
}

/**
 * Send one post to one chat.
 *
 * @param int    $post_id Post.
 * @param string $net     telegram | bale.
 * @param string $chat    Chat id / @username.
 * @return array( ok, msg, mid, maybe ) maybe = no answer to the photo upload: it may be in the channel already.
 */
function psb_bc_send_post_to( $post_id, $net, $chat ) {
	$cfg = psb_bc_bot_cfg( $net );
	if ( empty( $cfg['token'] ) ) {
		return array( false, 'توکن ربات ' . psb_bc_networks()[ $net ] . ' وارد نشده است (استعلام‌ها ← اتصال بات‌ها).', 0 );
	}
	$m     = psb_bc_compose( $post_id, $net );
	$notes = array();
	// Bale ignores parse_mode and shows HTML tags as text; it formats its own Markdown instead.
	$bale = 'bale' === $net;
	if ( $bale ) {
		$m['html'] = $m['md'];
	}
	$r     = null;

	if ( $m['photo'] ) {
		$file = psb_bc_photo_file( $post_id );
		if ( $file ) {
			$fields = array(
				'chat_id'      => $chat,
				'caption'      => $m['html'],
				'parse_mode'   => 'HTML',
				'reply_markup' => array( 'inline_keyboard' => $m['buttons'] ),
			);
			if ( $bale ) {
				unset( $fields['parse_mode'] );
			}
			$r = psb_bc_bot_photo( $net, $cfg, $fields, $file['path'] );
			if ( ! $r[0] && ! empty( $r[3] ) && preg_match( '/button|url|markup|keyboard/i', $r[1] ) ) { // $r[3]: an answer of the API; «cURL error …» is not about the buttons.
				unset( $fields['reply_markup'] );
				$r = psb_bc_bot_photo( $net, $cfg, $fields, $file['path'] );
				if ( $r[0] ) {
					$notes[] = 'دکمه‌ها پذیرفته نشد؛ پیوند در متن هست';
				}
			}
			if ( ! $r[0] && preg_match( '/parse|entit/i', $r[1] ) ) {
				unset( $fields['parse_mode'] );
				$fields['caption'] = mb_substr( $m['plain'], 0, PSB_BC_CAPTION_MAX );
				$r                 = psb_bc_bot_photo( $net, $cfg, $fields, $file['path'] );
			}
			if ( $file['temp'] ) {
				wp_delete_file( $file['path'] );
			}
			if ( psb_bc_maybe_sent( $r ) ) { // a text post now could be the second one in the channel.
				psb_rfq_reset_breaker( psb_rfq_bot_base( $net, $cfg ) );
				return array( false, 'پاسخی از سرور بات نرسید (' . $r[1] . ')؛ ممکن است مطلب در کانال منتشر شده باشد. کانال را ببینید و فقط در صورت نبودن مطلب، دوباره ارسال کنید.', 0, true );
			}
			if ( ! $r[0] ) {
				$notes[] = 'ارسال تصویر ناموفق بود (' . $r[1] . ')؛ متن بدون تصویر ارسال شد';
				psb_rfq_reset_breaker( psb_rfq_bot_base( $net, $cfg ) );
				$r = null;
			}
		}
	}

	if ( null === $r ) {
		$params = array(
			'chat_id'                  => $chat,
			'text'                     => mb_substr( $m['html'], 0, 4000 ),
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => false,
			'reply_markup'             => array( 'inline_keyboard' => $m['buttons'] ),
		);
		if ( $bale ) {
			unset( $params['parse_mode'] );
		}
		$r = psb_rfq_bot_call( $net, $cfg, 'sendMessage', $params );
		if ( ! $r[0] && ! empty( $r[3] ) && preg_match( '/button|url|markup|keyboard/i', $r[1] ) ) {
			unset( $params['reply_markup'] );
			$r = psb_rfq_bot_call( $net, $cfg, 'sendMessage', $params );
			if ( $r[0] ) {
				$notes[] = 'دکمه‌ها پذیرفته نشد؛ پیوند در متن هست';
			}
		}
		if ( ! $r[0] && preg_match( '/parse|entit/i', $r[1] ) ) {
			unset( $params['parse_mode'] );
			$params['text'] = mb_substr( $m['plain'], 0, 4000 );
			$r              = psb_rfq_bot_call( $net, $cfg, 'sendMessage', $params );
		}
	}

	$msg = $r[0] ? 'ارسال شد' : $r[1];
	if ( $notes ) {
		$msg .= ' — ' . implode( '؛ ', $notes );
	}
	return array( (bool) $r[0], $msg, psb_bc_mid( $r ) );
}

/* -------------------------------------------------------------------------
 * Dispatch + log
 * ---------------------------------------------------------------------- */

/** Can this post be broadcast at all? Returns '' or the reason. */
function psb_bc_blocked_reason( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return 'نوشته پیدا نشد.';
	}
	if ( 'publish' !== $post->post_status ) {
		return 'فقط نوشته‌های منتشرشده ارسال می‌شوند.';
	}
	if ( post_password_required( $post ) || '' !== $post->post_password ) {
		return 'نوشته رمزدار است.';
	}
	return '';
}

/**
 * Send a post to the channels and log per channel.
 *
 * @param int         $post_id Post.
 * @param string|null $only    Channel id (manual send to one channel).
 * @param bool        $force   Send again even to channels that already succeeded.
 * @return array Log of this post.
 */
function psb_bc_dispatch( $post_id, $only = null, $force = false ) {
	$post_id = (int) $post_id;
	$log     = get_post_meta( $post_id, '_psb_bc_log', true );
	$log     = is_array( $log ) ? $log : array();
	if ( psb_bc_blocked_reason( $post_id ) ) {
		return $log;
	}
	// Lock: a cron run and a manual press must not post the same article twice.
	$lock = 'psb_bc_lock_' . $post_id;
	if ( get_transient( $lock ) ) {
		return $log;
	}
	set_transient( $lock, 1, 120 );
	ignore_user_abort( true );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 180 ); // phpcs:ignore
	}
	$channels = $only ? array_filter( array( psb_bc_channel( $only ) ) ) : psb_bc_active_channels();
	foreach ( $channels as $c ) {
		if ( ! $force && ( ! empty( $log[ $c['id'] ]['ok'] ) || ! empty( $log[ $c['id'] ]['maybe'] ) ) ) {
			continue; // sent, or perhaps sent (no answer to the upload): only an editor may send it again.
		}
		if ( $force ) {
			psb_rfq_reset_breaker( psb_rfq_bot_base( $c['net'], psb_bc_bot_cfg( $c['net'] ) ) );
		}
		try {
			$r = psb_bc_send_post_to( $post_id, $c['net'], $c['chat'] );
		} catch ( Throwable $e ) {
			$r = array( false, 'خطای داخلی: ' . $e->getMessage(), 0 );
		}
		$log[ $c['id'] ] = array(
			'ok'   => (bool) $r[0],
			'msg'  => (string) $r[1],
			't'    => time(),
			'mid'  => (int) $r[2],
			'n'    => isset( $log[ $c['id'] ]['n'] ) ? (int) $log[ $c['id'] ]['n'] + 1 : 1,
			'name' => $c['name'],
			'net'  => $c['net'],
		);
		if ( ! empty( $r[3] ) ) {
			$log[ $c['id'] ]['maybe'] = 1;
		}
		psb_bc_recent_add( $post_id, $c, $r );
		if ( $r[0] ) {
			update_option( 'psb_bc_last_sent', time(), false );
		}
		update_post_meta( $post_id, '_psb_bc_log', $log );
	}
	delete_transient( $lock );
	// Automatic sends that failed (e.g. the bot is not yet an admin of the channel) are retried an hour later,
	// inside the posting window, up to three attempts per channel.
	if ( ! $force && ! $only ) {
		foreach ( $channels as $c ) {
			$l = $log[ $c['id'] ] ?? null;
			if ( $l && ! $l['ok'] && empty( $l['maybe'] ) && (int) $l['n'] < 3 && ! wp_next_scheduled( 'psb_bc_send', array( $post_id ) ) ) {
				wp_schedule_single_event( psb_bc_window_slot( time() + HOUR_IN_SECONDS ), 'psb_bc_send', array( $post_id ) );
				break;
			}
		}
	}
	return $log;
}
add_action( 'psb_bc_send', 'psb_bc_dispatch', 10, 1 );

/** Recent sends (newest first). */
function psb_bc_recent() {
	$r = get_option( 'psb_bc_recent', array() );
	return is_array( $r ) ? $r : array();
}

/** Add to the recent list. */
function psb_bc_recent_add( $post_id, $c, $r ) {
	$list = psb_bc_recent();
	array_unshift(
		$list,
		array(
			't'     => time(),
			'post'  => (int) $post_id,
			'title' => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ),
			'ch'    => $c['id'],
			'name'  => $c['name'],
			'net'   => $c['net'],
			'ok'    => (bool) $r[0],
			'msg'   => mb_substr( (string) $r[1], 0, 300 ),
			'url'   => psb_bc_message_url( $c, $r[2] ),
		)
	);
	update_option( 'psb_bc_recent', array_slice( $list, 0, 40 ), false );
}

/** Short status of a post: sent / partly / failed / none. */
function psb_bc_post_status( $post_id ) {
	$log = get_post_meta( $post_id, '_psb_bc_log', true );
	if ( ! is_array( $log ) || ! $log ) {
		return get_post_meta( $post_id, '_psb_bc_skip', true ) ? 'skip' : ( wp_next_scheduled( 'psb_bc_send', array( (int) $post_id ) ) ? 'queued' : 'none' );
	}
	$ok = count( array_filter( wp_list_pluck( $log, 'ok' ) ) );
	return $ok === count( $log ) ? 'sent' : ( $ok ? 'partial' : 'failed' );
}

/** Labels for psb_bc_post_status(). */
function psb_bc_status_labels() {
	return array(
		'sent'    => 'ارسال شد',
		'partial' => 'ارسال ناقص',
		'failed'  => 'ناموفق',
		'queued'  => 'در صف ارسال',
		'skip'    => 'ارسال نمی‌شود',
		'none'    => 'ارسال نشده',
	);
}

/* -------------------------------------------------------------------------
 * Automatic queue on publish
 * ---------------------------------------------------------------------- */

/* -------------------------------------------------------------------------
 * Working hours: nothing is posted outside win_start–win_end (Tehran time)
 * ---------------------------------------------------------------------- */

/** Local DateTime of a timestamp. */
function psb_bc_local( $ts ) {
	return ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( wp_timezone() );
}

/** Is a timestamp inside the posting window? */
function psb_bc_in_window( $ts ) {
	$s = psb_bc_settings();
	$h = (int) psb_bc_local( $ts )->format( 'G' );
	return $h >= (int) $s['win_start'] && $h < (int) $s['win_end'];
}

/** The timestamp itself when inside the window, otherwise the next window start (+ a few random minutes). */
function psb_bc_window_slot( $ts ) {
	if ( psb_bc_in_window( $ts ) ) {
		return (int) $ts;
	}
	$s     = psb_bc_settings();
	$local = psb_bc_local( $ts );
	$start = $local->setTime( (int) $s['win_start'], 0 );
	if ( (int) $local->format( 'G' ) >= (int) $s['win_end'] ) {
		$start = $start->modify( '+1 day' );
	}
	return $start->getTimestamp() + wp_rand( 3, 20 ) * 60;
}

/**
 * Queue a post: after the publish delay, inside the window, at least «gap» minutes after the previous queued
 * or sent post (so channel posts never come back to back).
 */
function psb_bc_queue( $post_id, $delay = null ) {
	$post_id = (int) $post_id;
	if ( wp_next_scheduled( 'psb_bc_send', array( $post_id ) ) ) {
		return;
	}
	$s    = psb_bc_settings();
	$gap  = 60 * (int) $s['gap'];
	$at   = time() + 60 * ( null === $delay ? (int) $s['delay'] : (int) $delay );
	$last = max( (int) get_option( 'psb_bc_last_slot', 0 ), (int) get_option( 'psb_bc_last_sent', 0 ) );
	if ( $last && $at < $last + $gap ) {
		$at = $last + $gap;
	}
	$at = psb_bc_window_slot( $at );
	update_option( 'psb_bc_last_slot', $at, false );
	wp_schedule_single_event( $at, 'psb_bc_send', array( $post_id ) );
}

/* -------------------------------------------------------------------------
 * Gradual queue of older articles (off until an admin presses «شروع»)
 * ---------------------------------------------------------------------- */

/** Post ids waiting in the gradual queue. */
function psb_bc_backlog() {
	$q = get_option( 'psb_bc_backlog', array() );
	return is_array( $q ) ? array_values( array_map( 'intval', $q ) ) : array();
}

/** Published posts of the selected types that were never sent (oldest first). */
function psb_bc_backlog_candidates() {
	$s   = psb_bc_settings();
	$ids = get_posts(
		array(
			'post_type'        => $s['types'] ? $s['types'] : array( 'post' ),
			'post_status'      => 'publish',
			'has_password'     => false,
			'posts_per_page'   => 500,
			'orderby'          => 'date',
			'order'            => 'ASC',
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => true,
		)
	);
	return array_values(
		array_filter(
			$ids,
			static function ( $id ) {
				return ! get_post_meta( $id, '_psb_bc_skip', true ) && in_array( psb_bc_post_status( $id ), array( 'none', 'failed' ), true );
			}
		)
	);
}

/** Build (replace) the queue. Returns its length. */
function psb_bc_backlog_build() {
	$ids = psb_bc_backlog_candidates();
	update_option( 'psb_bc_backlog', $ids, false );
	return count( $ids );
}

/** Start / stop the gradual queue. */
function psb_bc_drip_set( $on ) {
	$s            = psb_bc_settings( true );
	$s['drip_on'] = $on ? 1 : 0;
	psb_bc_save_settings( $s );
}

/** Minutes between two queue posts: the window split evenly by «posts per day», never below «gap». */
function psb_bc_drip_gap() {
	$s = psb_bc_settings();
	return max( (int) $s['gap'], (int) floor( ( (int) $s['win_end'] - (int) $s['win_start'] ) * 60 / max( 1, (int) $s['drip_day'] ) ) );
}

/** Sends from the queue today (Tehran day). */
function psb_bc_drip_today() {
	$d = get_option( 'psb_bc_drip_count', array() );
	return is_array( $d ) && ( $d['day'] ?? '' ) === psb_bc_local( time() )->format( 'Y-m-d' ) ? (int) $d['n'] : 0;
}

/** Earliest time the next queue post may go out (for the status line). */
function psb_bc_drip_next() {
	$s = psb_bc_settings();
	if ( ! $s['drip_on'] || ! psb_bc_backlog() ) {
		return 0;
	}
	$at = max( time(), (int) get_option( 'psb_bc_last_sent', 0 ) + 60 * psb_bc_drip_gap() );
	if ( psb_bc_drip_today() >= (int) $s['drip_day'] ) {
		$at = max( $at, psb_bc_local( time() )->setTime( 0, 0 )->modify( '+1 day' )->getTimestamp() );
	}
	return psb_bc_window_slot( $at );
}

/** Every 15 minutes: send one queued article when the window, the spacing and the daily cap allow it. */
function psb_bc_drip_tick() {
	$s = psb_bc_settings( true );
	if ( ! $s['drip_on'] || ! psb_bc_active_channels() || ! psb_bc_in_window( time() ) ) {
		return;
	}
	if ( time() < (int) get_option( 'psb_bc_last_sent', 0 ) + 60 * psb_bc_drip_gap() || psb_bc_drip_today() >= (int) $s['drip_day'] ) {
		return;
	}
	// A new article waiting in its own slot within the next gap takes precedence.
	$next_new = (int) get_option( 'psb_bc_last_slot', 0 );
	if ( $next_new > time() && $next_new < time() + 60 * (int) $s['gap'] ) {
		return;
	}
	$queue = psb_bc_backlog();
	while ( $queue ) {
		$id = array_shift( $queue );
		update_option( 'psb_bc_backlog', $queue, false );
		if ( psb_bc_blocked_reason( $id ) || get_post_meta( $id, '_psb_bc_skip', true ) || in_array( psb_bc_post_status( $id ), array( 'sent', 'partial' ), true ) ) {
			continue;
		}
		psb_bc_dispatch( $id );
		update_option( 'psb_bc_drip_count', array( 'day' => psb_bc_local( time() )->format( 'Y-m-d' ), 'n' => psb_bc_drip_today() + 1 ), false );
		break;
	}
	if ( ! $queue ) {
		psb_bc_drip_set( false );
	}
}
add_action( 'psb_bc_drip', 'psb_bc_drip_tick' );

add_filter(
	'cron_schedules',
	static function ( $s ) {
		$s['psb_15min'] = array( 'interval' => 900, 'display' => 'Every 15 minutes (PSB)' );
		return $s;
	}
);
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'psb_bc_drip' ) ) {
			wp_schedule_event( time() + 300, 'psb_15min', 'psb_bc_drip' );
		}
	}
);

add_action(
	'transition_post_status',
	static function ( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		$s = psb_bc_settings();
		if ( ! $s['auto'] || ! in_array( $post->post_type, $s['types'], true ) || ! psb_bc_active_channels() ) {
			return;
		}
		if ( empty( $s['since'] ) || strtotime( $post->post_date_gmt . ' UTC' ) < (int) $s['since'] - HOUR_IN_SECONDS ) {
			return; // Old articles that are re-published are not sent automatically.
		}
		if ( '' !== $post->post_password || get_post_meta( $post->ID, '_psb_bc_skip', true ) || get_post_meta( $post->ID, '_psb_bc_log', true ) ) {
			return;
		}
		psb_bc_queue( $post->ID );
	},
	20,
	3
);

/* -------------------------------------------------------------------------
 * Checks and previews
 * ---------------------------------------------------------------------- */

/**
 * Check a channel without posting: bot token, chat reachable, bot is an admin that may post.
 *
 * @return array( ok, msg )
 */
function psb_bc_check_channel( $c ) {
	$cfg = psb_bc_bot_cfg( $c['net'] );
	if ( empty( $cfg['token'] ) ) {
		return array( false, 'توکن ربات ' . psb_bc_networks()[ $c['net'] ] . ' وارد نشده است (استعلام‌ها ← اتصال بات‌ها).' );
	}
	psb_rfq_reset_breaker( psb_rfq_bot_base( $c['net'], $cfg ) );
	$me = psb_rfq_bot_call( $c['net'], $cfg, 'getMe', array() );
	if ( ! $me[0] ) {
		return array( false, 'ربات پاسخ نداد: ' . $me[1] );
	}
	$bot  = isset( $me[2]['result']['username'] ) ? '@' . $me[2]['result']['username'] : 'ربات';
	$chat = psb_rfq_bot_call( $c['net'], $cfg, 'getChat', array( 'chat_id' => $c['chat'] ) );
	if ( ! $chat[0] ) {
		return array( false, 'کانال ' . $c['chat'] . ' برای ' . $bot . ' قابل دسترس نیست: ' . $chat[1] . ' — ربات را به‌عنوان مدیر (ادمین) با اجازه ارسال پیام به کانال اضافه کنید.' );
	}
	$title = isset( $chat[2]['result']['title'] ) ? $chat[2]['result']['title'] : $c['chat'];
	if ( isset( $me[2]['result']['id'] ) ) {
		$mem = psb_rfq_bot_call( $c['net'], $cfg, 'getChatMember', array( 'chat_id' => $c['chat'], 'user_id' => $me[2]['result']['id'] ) );
		if ( $mem[0] && isset( $mem[2]['result']['status'] ) ) {
			$st = $mem[2]['result']['status'];
			if ( ! in_array( $st, array( 'administrator', 'creator' ), true ) ) {
				return array( false, '«' . $title . '» پیدا شد اما ' . $bot . ' مدیر کانال نیست (وضعیت: ' . $st . '). ربات را ادمین کانال کنید.' );
			}
			if ( isset( $mem[2]['result']['can_post_messages'] ) && ! $mem[2]['result']['can_post_messages'] ) {
				return array( false, $bot . ' در «' . $title . '» مدیر است اما اجازه ارسال پیام ندارد.' );
			}
		}
	}
	return array( true, 'اتصال برقرار است: ' . $bot . ' به «' . $title . '» دسترسی دارد.' );
}

/**
 * Send a preview of a post to the RFQ chat of a network (staff group), not to the public channels.
 *
 * @return array( ok, msg )
 */
function psb_bc_preview( $post_id, $net ) {
	$cfg   = psb_bc_bot_cfg( $net );
	$chats = psb_rfq_lines( isset( $cfg['chats'] ) ? $cfg['chats'] : '' );
	if ( ! $chats ) {
		return array( false, 'برای پیش‌نمایش، در «اتصال بات‌ها» یک Chat ID برای ' . psb_bc_networks()[ $net ] . ' لازم است.' );
	}
	psb_rfq_reset_breaker( psb_rfq_bot_base( $net, $cfg ) );
	$r = psb_bc_send_post_to( $post_id, $net, $chats[0] );
	return array( $r[0], ( $r[0] ? 'پیش‌نمایش به چت استعلام‌ها (' . $chats[0] . ') ارسال شد' : 'پیش‌نمایش ارسال نشد' ) . ' — ' . $r[1] );
}

/* -------------------------------------------------------------------------
 * Edit Bale messages already sent (fix for the HTML tags shown as text)
 * ---------------------------------------------------------------------- */

/**
 * Edit, in place, every Bale message already sent for a post so it uses Bale's Markdown.
 * Nothing new is posted: editMessageCaption (photo) and then editMessageText are tried on the stored message_id.
 *
 * @return array Per channel: ok, msg.
 */
function psb_bc_bale_edit_post( $post_id ) {
	$log = get_post_meta( $post_id, '_psb_bc_log', true );
	$out = array();
	if ( ! is_array( $log ) ) {
		return $out;
	}
	$cfg = psb_bc_bot_cfg( 'bale' );
	if ( empty( $cfg['token'] ) ) {
		return $out;
	}
	foreach ( $log as $cid => $l ) {
		if ( 'bale' !== ( $l['net'] ?? '' ) || empty( $l['ok'] ) || empty( $l['mid'] ) ) {
			continue;
		}
		$c = psb_bc_channel( $cid );
		if ( ! $c ) {
			$out[ $cid ] = array( false, 'channel not found' );
			continue;
		}
		$m    = psb_bc_compose( $post_id, 'bale' );
		$base = array(
			'chat_id'      => $c['chat'],
			'message_id'   => (int) $l['mid'],
			'reply_markup' => array( 'inline_keyboard' => $m['buttons'] ),
		);
		$r = psb_rfq_bot_call( 'bale', $cfg, 'editMessageCaption', $base + array( 'caption' => mb_substr( $m['md'], 0, 4000 ) ) );
		if ( ! $r[0] ) {
			$r2 = psb_rfq_bot_call( 'bale', $cfg, 'editMessageText', $base + array( 'text' => mb_substr( $m['md'], 0, 4000 ) ) );
			if ( $r2[0] ) {
				$r = $r2;
			} else {
				$r[1] = $r[1] . ' / ' . $r2[1];
			}
		}
		$out[ $cid ] = array( (bool) $r[0], $r[0] ? 'edited' : mb_substr( (string) $r[1], 0, 200 ) );
		usleep( 400000 );
	}
	update_post_meta( $post_id, '_psb_bc_bale_fix', array( 't' => time(), 'r' => $out ) );
	return $out;
}

/** Edit every post already sent to Bale. Result summary in option psb_bc_bale_fix. */
function psb_bc_bale_edit_all() {
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore
	}
	ignore_user_abort( true );
	$ids = get_posts(
		array(
			'post_type'      => 'any',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_psb_bc_log', // phpcs:ignore
		)
	);
	$sum = array( 't' => time(), 'ok' => 0, 'fail' => 0, 'posts' => array() );
	foreach ( $ids as $id ) {
		$done = get_post_meta( $id, '_psb_bc_bale_fix', true );
		if ( is_array( $done ) && $done['r'] && ! in_array( false, wp_list_pluck( $done['r'], 0 ), true ) ) {
			continue; // Already edited.
		}
		foreach ( psb_bc_bale_edit_post( $id ) as $res ) {
			$sum[ $res[0] ? 'ok' : 'fail' ]++;
			$sum['posts'][ $id ] = $res[1];
		}
	}
	update_option( 'psb_bc_bale_fix', $sum, false );
	return $sum;
}
add_action( 'psb_bc_bale_fix', 'psb_bc_bale_edit_all' );

// One-time on live: schedule the edit once (runs on the next real cron tick).
add_action(
	'init',
	static function () {
		if ( 'psb.co.ir' !== wp_parse_url( home_url(), PHP_URL_HOST ) || get_option( 'psb_bc_bale_fix_v1' ) ) {
			return;
		}
		update_option( 'psb_bc_bale_fix_v1', time(), false );
		wp_schedule_single_event( time() + 30, 'psb_bc_bale_fix' );
	},
	30
);
