<?php
/**
 * Estimator guard — the Bale / Telegram bot side (the same bots as the RFQ notifications, option psb_rfq_channels).
 *
 * Out: a new computer asks for access → every admin gets a message with «✅ تأیید» / «❌ رد» buttons; whoever answers
 * first decides, and the message of the others changes to «تأیید شد توسط …». Codes for a user go to that user's chat.
 * In: the bot's updates arrive by webhook (instant; route psb/v1/eg-bot/<channel>/<secret>) or, when a webhook can
 * not be set, by polling getUpdates whenever an app talks to the site, the dashboard opens, or cron runs.
 * Admin commands (buttons under the chat): «دستگاه‌ها», «گزارش امروز», «کد ورود», «وضعیت». A chat is linked to a
 * user once with a link code from the dashboard («/start CODE» or the code alone). Group chats are ignored.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

const PSB_EG_CHANNELS = array( 'bale' => 'بله', 'telegram' => 'تلگرام' );

/**
 * The guard's own bots (option psb_eg_bots, autoload no, never shown in full): per channel a token and an optional
 * API base. Recommended: a separate bot, so approvals and reports never mix with the sales notifications and the
 * webhook never touches the RFQ bot. Empty token = the RFQ bot (استعلام‌ها ← اتصال بات‌ها) is used.
 */
function psb_eg_own_bots() {
	$b = get_option( 'psb_eg_bots', array() );
	$b = is_array( $b ) ? $b : array();
	foreach ( array_keys( PSB_EG_CHANNELS ) as $ch ) {
		$b[ $ch ] = array_merge( array( 'token' => '', 'base' => '' ), isset( $b[ $ch ] ) && is_array( $b[ $ch ] ) ? $b[ $ch ] : array() );
	}
	return $b;
}

function psb_eg_uses_own_bot( $ch ) {
	return '' !== psb_eg_own_bots()[ $ch ]['token'];
}

/** Save a channel's own bot ('' token = back to the RFQ bot). A new bot starts with fresh offsets and name. */
function psb_eg_save_own_bot( $ch, $token, $base ) {
	$bots = psb_eg_own_bots();
	$old  = $bots[ $ch ]['token'];
	$bots[ $ch ] = array( 'token' => $token, 'base' => $base );
	if ( false === get_option( 'psb_eg_bots', false ) ) {
		add_option( 'psb_eg_bots', $bots, '', 'no' );
	} else {
		update_option( 'psb_eg_bots', $bots, false );
	}
	if ( $old !== $token ) {
		psb_eg_change(
			'psb_eg_offsets',
			static function ( $off ) use ( $ch ) {
				unset( $off[ $ch ] );
				return $off;
			}
		);
		delete_transient( 'psb_eg_botname_' . $ch );
		delete_transient( 'psb_eg_hooked_' . $ch );
		psb_eg_log( 'bot', 'بات ' . PSB_EG_CHANNELS[ $ch ] . ': ' . ( '' !== $token ? 'بات جداگانهٔ امنیت' : 'بات استعلام‌ها' ) );
	}
}

/** Bot config of a channel when the guard may use it, else null: the RFQ bot's (base, relay), own token/base if set. */
function psb_eg_bot_cfg( $ch ) {
	if ( ! isset( PSB_EG_CHANNELS[ $ch ] ) || empty( psb_eg_settings()['channels'][ $ch ] ) ) {
		return null;
	}
	$all = psb_rfq_channels();
	$cfg = $all[ $ch ] ?? array();
	$own = psb_eg_own_bots()[ $ch ];
	if ( '' !== $own['token'] ) {
		$cfg['token'] = $own['token'];
		if ( '' !== $own['base'] ) {
			$cfg['base'] = $own['base'];
		}
	}
	return ! empty( $cfg['token'] ) ? $cfg : null;
}

function psb_eg_bot( $ch, $method, $params ) {
	$cfg = psb_eg_bot_cfg( $ch );
	if ( ! $cfg ) {
		return array( false, 'بات ' . ( PSB_EG_CHANNELS[ $ch ] ?? $ch ) . ' تنظیم نشده است.', null, 0 );
	}
	if ( isset( $params['text'] ) && in_array( $method, array( 'sendMessage', 'editMessageText' ), true ) ) {
		$params['text'] = psb_eg_rtl( $params['text'] );
	}
	return psb_rfq_bot_call( $ch, $cfg, $method, $params );
}

/**
 * Right-to-left text for the messengers. They take a line's direction from its first letter, so a line that starts with
 * a Latin name went to the left. An invisible mark (U+200F) opens each line and follows a Latin word before a separator.
 */
function psb_eg_rtl( $text ) {
	$text = preg_replace( '/(?<=[A-Za-z0-9])(?=\s*[—·،؛:(»])/u', "\u{200F}", (string) $text );
	return preg_replace( '/^(?=.)/mu', "\u{200F}", $text );
}

/** Reply keyboard under the chat: the commands of an admin, or of a user. */
function psb_eg_menu( $admin ) {
	$rows = $admin
		? array( array( array( 'text' => 'دستگاه‌ها' ), array( 'text' => 'گزارش امروز' ) ), array( array( 'text' => 'کد ورود' ), array( 'text' => 'وضعیت' ) ) )
		: array( array( array( 'text' => 'دستگاه‌های من' ) ) );
	return array( 'keyboard' => $rows, 'resize_keyboard' => true );
}

/**
 * Send a text. $kb: inline buttons (rows of [text, data]) or a full reply_markup array. Returns the message id or 0.
 */
function psb_eg_send( $ch, $chat, $text, $kb = null ) {
	$p = array(
		'chat_id'                  => $chat,
		'text'                     => mb_substr( $text, 0, 3600 ),
		'disable_web_page_preview' => true,
	);
	if ( $kb ) {
		$p['reply_markup'] = isset( $kb['keyboard'] ) || isset( $kb['inline_keyboard'] ) ? $kb : psb_eg_inline( $kb );
	}
	$r = psb_eg_bot( $ch, 'sendMessage', $p );
	return $r[0] ? (int) ( $r[2]['result']['message_id'] ?? 0 ) : 0;
}

/** [[ [text, data], … ], …] → inline_keyboard. */
function psb_eg_inline( $rows ) {
	$out = array();
	foreach ( $rows as $row ) {
		$out[] = array_map(
			static function ( $b ) {
				return array( 'text' => $b[0], 'callback_data' => $b[1] );
			},
			$row
		);
	}
	return array( 'inline_keyboard' => $out );
}

/** Send to every admin on every channel; returns [[ch, chat, message id], …]. */
function psb_eg_notify_admins( $text, $kb = null ) {
	$sent = array();
	foreach ( psb_eg_admins() as $u ) {
		foreach ( array_keys( PSB_EG_CHANNELS ) as $ch ) {
			$chat = $u['chats'][ $ch ] ?? '';
			if ( '' !== (string) $chat && psb_eg_bot_cfg( $ch ) ) {
				$mid = psb_eg_send( $ch, $chat, $text, $kb );
				if ( $mid ) {
					$sent[] = array( $ch, (string) $chat, $mid );
				}
			}
		}
	}
	return $sent;
}

/** Send to one user on every channel they linked; true when at least one arrived. */
function psb_eg_notify_user( $uid, $text, $kb = null ) {
	$u  = psb_eg_user( $uid );
	$ok = false;
	foreach ( array_keys( PSB_EG_CHANNELS ) as $ch ) {
		$chat = $u['chats'][ $ch ] ?? '';
		if ( '' !== (string) $chat && psb_eg_bot_cfg( $ch ) ) {
			$ok = psb_eg_send( $ch, $chat, $text, $kb ) || $ok;
		}
	}
	return $ok;
}

/* ---- the request of a new computer ----------------------------------------------------------------------- */

function psb_eg_device_lines( $d ) {
	return array(
		'کاربر: ' . ( $d['user'] ? psb_eg_user_name( $d['user'] ) : $d['claimed'] ),
		'دستگاه: ' . $d['name'],
		'سیستم: ' . ( $d['platform'] ?: '—' ) . ' · نسخهٔ برنامه ' . ( $d['version'] ?: '—' ),
		'IP: ' . ( $d['last_ip'] ?: '—' ),
		'زمان: ' . ( function_exists( 'psb_rfq_jdate' ) ? psb_rfq_jdate( (int) $d['created'] ) : '' ),
	);
}

/** Buttons for a waiting device: the user it names (or a new one), the other users, and «رد». */
function psb_eg_approve_buttons( $d ) {
	$short = substr( $d['id'], 0, 12 );
	$rows  = array();
	$match = null;
	foreach ( psb_eg_users() as $u ) {
		if ( mb_strtolower( $u['name'] ) === mb_strtolower( $d['claimed'] ) ) {
			$match = $u;
		}
	}
	if ( $match ) {
		$rows[] = array( array( '✅ تأیید برای ' . $match['name'], 'eg|a|' . $short . '|' . $match['id'] ) );
	} else {
		$rows[] = array( array( '✅ کاربر تازه: ' . mb_substr( $d['claimed'], 0, 24 ), 'eg|a|' . $short . '|n' ) );
		foreach ( array_slice( psb_eg_users(), 0, 6 ) as $u ) {
			$rows[] = array( array( '✅ برای ' . $u['name'], 'eg|a|' . $short . '|' . $u['id'] ) );
		}
	}
	$rows[] = array( array( '❌ رد', 'eg|r|' . $short ) );
	return $rows;
}

/** Tell the admins about a computer that waits for approval (once per device and status). */
function psb_eg_alert_new_device( $d ) {
	$text = "🔐 درخواست دسترسی به برنامهٔ برآورد\n\n" . implode( "\n", psb_eg_device_lines( $d ) )
		. ( 'enforce' === psb_eg_mode() ? "\n\nتا تأیید نشود، برنامه روی این دستگاه باز نمی‌شود." : "\n\n(سیستم در حالت «فقط دیدن» است؛ برنامه قفل نمی‌شود.)" );
	$msgs = psb_eg_notify_admins( $text, psb_eg_approve_buttons( $d ) );
	$now = psb_eg_update_device( $d['id'], array( 'msgs' => $msgs, 'alerted' => time() ) );
	if ( $now && $msgs && 'pending' !== $now['status'] ) { // answered while the other admins were still being told
		psb_eg_close_request( $now, 'تصمیم گرفته شد: ' . psb_eg_status_label( $now['status'] ) );
	}
	return (bool) $msgs;
}

/** After a decision: the request message of every admin shows who decided, without buttons. */
function psb_eg_close_request( $d, $line ) {
	$text = "🔐 درخواست دسترسی به برنامهٔ برآورد\n\n" . implode( "\n", psb_eg_device_lines( $d ) ) . "\n\n" . $line;
	$done = (array) ( $d['msgs'] ?? array() );
	foreach ( $done as $m ) {
		psb_eg_bot(
			$m[0],
			'editMessageText',
			array(
				'chat_id'      => $m[1],
				'message_id'   => (int) $m[2],
				'text'         => $text,
				'reply_markup' => array( 'inline_keyboard' => array() ),
			)
		);
	}
	$id = $d['id'];
	psb_eg_change(
		'psb_eg_devices',
		static function ( $all ) use ( $id, $done ) {
			if ( isset( $all[ $id ] ) ) {
				$all[ $id ]['msgs'] = array_values(
					array_filter(
						(array) ( $all[ $id ]['msgs'] ?? array() ),
						static function ( $m ) use ( $done ) {
							return ! in_array( $m, $done, false ); // phpcs:ignore WordPress.PHP.StrictInArray
						}
					)
				);
			}
			return $all;
		}
	);
}

/* ---- texts of the commands -------------------------------------------------------------------------------- */

/** The devices list (all, or one user's) and its buttons. */
function psb_eg_devices_text( $uid = null ) {
	$by = array();
	$no = array();
	foreach ( psb_eg_devices() as $d ) {
		if ( null !== $uid && $d['user'] !== $uid ) {
			continue;
		}
		if ( 'rejected' === $d['status'] ) {
			if ( null === $uid ) {
				$no[] = $d; // admins see them last, to undo a wrong «رد»
			}
			continue;
		}
		$by[ $d['user'] ? psb_eg_user_name( $d['user'] ) : 'در انتظار تأیید' ][] = $d;
	}
	if ( $no ) {
		$by['درخواست‌های ردشده'] = array_slice( $no, 0, 10 );
	}
	if ( ! $by ) {
		return array( 'هنوز دستگاهی ثبت نشده است.', null );
	}
	$lines = array( '💻 دستگاه‌های برنامهٔ برآورد' );
	$rows  = array();
	foreach ( $by as $who => $list ) {
		$lines[] = '';
		$lines[] = '👤 ' . $who;
		foreach ( $list as $d ) {
			$state   = 'active' === $d['status'] ? ( psb_eg_online( $d ) ? '🟢' : '⚪' ) : ( 'pending' === $d['status'] ? '⏳' : '⛔' );
			$lines[] = $state . ' ' . $d['name'];
			$lines[] = '   ' . ( psb_eg_online( $d ) ? 'آنلاین' : 'آخرین بار ' . psb_eg_ago( $d['last_seen'] ) )
				. ( $d['version'] ? ' · نسخهٔ ' . $d['version'] : '' ) . ( psb_eg_online( $d ) && $d['project'] ? ' · پروژه: ' . $d['project'] : '' )
				. ( 'active' !== $d['status'] ? ' · ' . psb_eg_status_label( $d['status'] ) : '' );
			if ( null === $uid ) {
				$short = substr( $d['id'], 0, 12 );
				$row   = array( array( '✏️ ' . mb_substr( $d['name'], 0, 18 ), 'eg|n|' . $short ) );
				if ( 'active' === $d['status'] ) {
					$row[] = array( '⛔ قطع', 'eg|x|' . $short );
				} elseif ( 'revoked' === $d['status'] ) {
					$row[] = array( '✅ وصل دوباره', 'eg|y|' . $short );
				} elseif ( 'pending' === $d['status'] ) {
					$row[] = array( '✅ / ❌', 'eg|p|' . $short );
				} elseif ( 'rejected' === $d['status'] ) {
					$row[] = array( '↩ بررسی دوباره', 'eg|q|' . $short );
				}
				$rows[] = $row;
			}
		}
	}
	return array( implode( "\n", $lines ), $rows ?: null );
}

function psb_eg_status_text() {
	$devs   = psb_eg_devices();
	$active = count( array_filter( $devs, static function ( $d ) { return 'active' === $d['status']; } ) );
	$wait   = count( array_filter( $devs, static function ( $d ) { return 'pending' === $d['status']; } ) );
	$online = count( array_filter( $devs, 'psb_eg_online' ) );
	$s      = psb_eg_settings();
	return implode(
		"\n",
		array(
			'🛡 امنیت برنامهٔ برآورد',
			'وضعیت: ' . psb_eg_mode_label(),
			'آنلاین: ' . psb_eg_fa( $online ) . ' · مجاز: ' . psb_eg_fa( $active ) . ' · در انتظار: ' . psb_eg_fa( $wait ),
			'مهلت بدون اینترنت: ' . psb_eg_fa( $s['offline_days'] ) . ' روز · سقف دستگاه هر نفر: ' . psb_eg_fa( $s['max_devices'] ),
			defined( 'PSB_EST_GUARD_DISABLE' ) && PSB_EST_GUARD_DISABLE ? '(با کلید اضطراری wp-config خاموش است.)' : '',
		)
	);
}

function psb_eg_mode_buttons() {
	$rows = array();
	foreach ( array( 'off', 'observe', 'enforce' ) as $m ) {
		if ( $m !== psb_eg_mode() ) {
			$rows[] = array( array( '↔ ' . psb_eg_mode_label( $m ), 'eg|m|' . $m ) );
		}
	}
	return $rows;
}

/** A sign-in code for a user: 6 digits, 10 minutes, sent to their chats. Returns the code. */
function psb_eg_make_code( $uid ) {
	$code = (string) random_int( 100000, 999999 );
	set_transient( 'psb_eg_code_' . $code, $uid, 10 * MINUTE_IN_SECONDS );
	psb_eg_log( 'code', 'کد ورود برای ' . psb_eg_user_name( $uid ) );
	return $code;
}

/** A link code that ties a chat to a user (dashboard): 8 characters, 2 days. */
function psb_eg_link_code( $uid ) {
	$code = strtoupper( substr( bin2hex( random_bytes( 4 ) ), 0, 8 ) );
	set_transient( 'psb_eg_link_' . $code, array( 'uid' => $uid, 'used' => array() ), 2 * DAY_IN_SECONDS );
	return $code;
}

/** The bot's username per channel (for t.me / ble.ir links), cached a day. */
function psb_eg_bot_username( $ch ) {
	$k = 'psb_eg_botname_' . $ch;
	$v = get_transient( $k );
	if ( false === $v ) {
		$r = psb_eg_bot( $ch, 'getMe', array() );
		$v = $r[0] ? (string) ( $r[2]['result']['username'] ?? '' ) : '';
		set_transient( $k, $v, $v ? DAY_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	}
	return $v;
}

/* ---- incoming ---------------------------------------------------------------------------------------------- */

/** Remember a chat that wrote to the bot (the RFQ settings' «find Chat ID» helper reads these while a webhook is on). */
function psb_eg_seen_chat( $ch, $chat ) {
	if ( empty( $chat['id'] ) ) {
		return;
	}
	$name = isset( $chat['title'] ) ? $chat['title'] : trim( ( $chat['first_name'] ?? '' ) . ' ' . ( isset( $chat['username'] ) ? '@' . $chat['username'] : '' ) );
	psb_eg_change(
		'psb_eg_seen_chats',
		static function ( $seen ) use ( $ch, $chat, $name ) {
			$seen[ $ch ][ (string) $chat['id'] ] = $chat['id'] . ' — ' . $name . ' (' . ( $chat['type'] ?? '' ) . ')';
			$seen[ $ch ]                         = array_slice( $seen[ $ch ], -20, null, true );
			return $seen;
		}
	);
}

/**
 * With the system switched off, a linked admin can still see the state and switch it on again: «وضعیت» and its
 * buttons. Everything else is dropped as before, and all of it while the wp-config switch is on.
 */
function psb_eg_off_allows( $ch, $u ) {
	if ( psb_eg_forced_off() ) {
		return false;
	}
	$q    = $u['callback_query'] ?? null;
	$chat = (string) ( $q ? ( $q['message']['chat']['id'] ?? $q['from']['id'] ?? '' ) : ( $u['message']['chat']['id'] ?? '' ) );
	$user = psb_eg_user_by_chat( $ch, $chat );
	if ( ! $user || 'admin' !== $user['role'] ) {
		return false;
	}
	return $q ? (bool) preg_match( '/^eg\|(m\||M\||z)/', (string) ( $q['data'] ?? '' ) ) : in_array( trim( (string) ( $u['message']['text'] ?? '' ) ), array( 'وضعیت', '/status', '/start' ), true );
}

/** One update from a bot. */
function psb_eg_handle_update( $ch, $u ) {
	if ( isset( $u['callback_query'] ) ) {
		$q    = $u['callback_query'];
		$chat = (string) ( $q['message']['chat']['id'] ?? $q['from']['id'] ?? '' );
		$ans  = psb_eg_on_button( $ch, $chat, (string) ( $q['data'] ?? '' ), $q );
		psb_eg_bot( $ch, 'answerCallbackQuery', array( 'callback_query_id' => $q['id'], 'text' => mb_substr( $ans, 0, 190 ) ) );
		return;
	}
	$m = $u['message'] ?? $u['edited_message'] ?? $u['channel_post'] ?? $u['my_chat_member'] ?? null;
	if ( ! $m || empty( $m['chat']['id'] ) ) {
		return;
	}
	psb_eg_seen_chat( $ch, $m['chat'] );
	if ( 'private' !== ( $m['chat']['type'] ?? '' ) || ! isset( $m['text'] ) ) {
		return; // groups and channels (the RFQ sales chats) are never answered
	}
	psb_eg_on_text( $ch, (string) $m['chat']['id'], trim( (string) $m['text'] ), $m );
}

function psb_eg_on_text( $ch, $chat, $text, $m ) {
	$user = psb_eg_user_by_chat( $ch, $chat );
	// linking: «/start CODE» or the code alone
	if ( preg_match( '#^(?:/start\s+)?([A-F0-9]{8})$#i', $text, $mm ) ) {
		$key  = 'psb_eg_link_' . strtoupper( $mm[1] );
		$link = get_transient( $key );
		$link = is_array( $link ) ? $link : array( 'uid' => (string) $link, 'used' => array() );
		$uid  = in_array( $ch, $link['used'], true ) ? '' : $link['uid']; // one code links each messenger once (Bale and Telegram)
		if ( $uid && psb_eg_user( $uid ) ) {
			$link['used'][] = $ch;
			if ( count( $link['used'] ) >= count( PSB_EG_CHANNELS ) ) {
				delete_transient( $key );
			} else {
				set_transient( $key, $link, 2 * DAY_IN_SECONDS );
			}
			$u = psb_eg_update_user(
				$uid,
				static function ( $u ) use ( $ch, $chat ) {
					$u['chats'][ $ch ] = $chat;
					return $u;
				}
			);
			psb_eg_log( 'link', psb_eg_user_name( $uid ) . ' به بات ' . PSB_EG_CHANNELS[ $ch ] . ' وصل شد.' );
			$admin = 'admin' === ( $u['role'] ?? '' );
			psb_eg_send( $ch, $chat, 'سلام ' . ( $u['name'] ?? '' ) . "، این چت به برنامهٔ برآورد وصل شد.\n" . ( $admin ? 'درخواست دستگاه‌های تازه و گزارش روزانه همین‌جا می‌آید. دکمه‌های پایین را ببینید.' : 'کد ورود و خبر دستگاه‌هایتان همین‌جا می‌آید.' ), psb_eg_menu( $admin ) );
			return;
		}
		if ( ! $user ) {
			psb_eg_send( $ch, $chat, 'این کد اتصال درست نیست یا تاریخش گذشته است. از مدیر کد تازه بگیرید.' );
			return;
		}
	}
	if ( ! $user ) {
		if ( 0 === strpos( $text, '/start' ) ) {
			psb_eg_send( $ch, $chat, 'برای استفاده از این بات، کد اتصال را از مدیر بگیرید و همین‌جا بفرستید.' );
		}
		return;
	}
	$admin = 'admin' === $user['role'];
	$wait  = get_transient( 'psb_eg_wait_' . $ch . '_' . $chat );
	if ( $wait && $admin && 'rename' === $wait[0] && ! preg_match( '#^/#', $text ) && ! in_array( $text, array( 'دستگاه‌ها', 'گزارش امروز', 'کد ورود', 'وضعیت' ), true ) ) {
		delete_transient( 'psb_eg_wait_' . $ch . '_' . $chat );
		$r = psb_eg_rename_device( $wait[1], $text, $user['name'] );
		psb_eg_send( $ch, $chat, $r[1] );
		return;
	}
	$cmd = array(
		'/devices' => 'devices', 'دستگاه‌ها' => 'devices', 'دستگاه ها' => 'devices', '/report' => 'report', 'گزارش امروز' => 'report',
		'گزارش' => 'report', '/code' => 'code', 'کد ورود' => 'code', '/status' => 'status', 'وضعیت' => 'status',
		'دستگاه‌های من' => 'mine', '/mine' => 'mine', '/start' => 'start',
	)[ $text ] ?? '';
	if ( ! $admin ) {
		if ( 'mine' === $cmd || 'devices' === $cmd ) {
			psb_eg_send( $ch, $chat, psb_eg_devices_text( $user['id'] )[0], psb_eg_menu( false ) );
		} else {
			psb_eg_send( $ch, $chat, 'دستگاه‌هایتان را با «دستگاه‌های من» ببینید. برای دستگاه تازه یا کد ورود به مدیر پیام دهید.', psb_eg_menu( false ) );
		}
		return;
	}
	switch ( $cmd ) {
		case 'devices':
			list( $t, $kb ) = psb_eg_devices_text();
			psb_eg_send( $ch, $chat, $t, $kb );
			return;
		case 'report':
			psb_eg_send( $ch, $chat, psb_eg_report_text( psb_eg_today() ) );
			return;
		case 'code':
			$rows = array();
			foreach ( psb_eg_users() as $u2 ) {
				$rows[] = array( array( '🔑 ' . $u2['name'], 'eg|c|' . $u2['id'] ) );
			}
			psb_eg_send( $ch, $chat, $rows ? 'کد ورود برای چه کسی؟ کد ۱۰ دقیقه اعتبار دارد و به چت خود او هم فرستاده می‌شود.' : 'هنوز کاربری ثبت نشده است.', $rows ?: null );
			return;
		case 'status':
			psb_eg_send( $ch, $chat, psb_eg_status_text(), psb_eg_mode_buttons() );
			return;
		default:
			psb_eg_send( $ch, $chat, psb_eg_status_text(), psb_eg_menu( true ) );
	}
}

/** A pressed inline button; returns the short answer shown on the button press. */
function psb_eg_on_button( $ch, $chat, $data, $q ) {
	$user = psb_eg_user_by_chat( $ch, $chat );
	if ( ! $user || 'admin' !== $user['role'] || 0 !== strpos( $data, 'eg|' ) ) {
		return 'این دکمه برای مدیر است.';
	}
	$p   = explode( '|', $data );
	$act = $p[1] ?? '';
	$by  = $user['name'] . ' (' . PSB_EG_CHANNELS[ $ch ] . ')';
	$d   = isset( $p[2] ) && in_array( $act, array( 'a', 'r', 'x', 'X', 'y', 'n', 'p', 'q' ), true ) ? psb_eg_device_by_short( $p[2] ) : null;
	$mid = (int) ( $q['message']['message_id'] ?? 0 );
	switch ( $act ) {
		case 'a':
			if ( ! $d ) {
				return 'دستگاه پیدا نشد.';
			}
			if ( 'pending' !== $d['status'] ) {
				return 'قبلاً تصمیم گرفته شده: ' . psb_eg_status_label( $d['status'] );
			}
			$r = psb_eg_approve( $d['id'], 'n' === ( $p[3] ?? '' ) ? '' : (string) $p[3], $by );
			if ( $r[0] ) {
				$d = psb_eg_device( $d['id'] );
				psb_eg_close_request( $d, '✅ تأیید شد توسط ' . $user['name'] . ' برای ' . psb_eg_user_name( $d['user'] ) );
				psb_eg_notify_user( $d['user'], '✅ دستگاه «' . $d['name'] . '» برای برنامهٔ برآورد تأیید شد.' );
			} else {
				psb_eg_send( $ch, $chat, $r[1] . "\n\n" . psb_eg_devices_text()[0], psb_eg_devices_text()[1] );
			}
			return $r[1];
		case 'r':
			if ( ! $d || 'pending' !== $d['status'] ) {
				return $d ? 'قبلاً تصمیم گرفته شده: ' . psb_eg_status_label( $d['status'] ) : 'دستگاه پیدا نشد.';
			}
			$r = psb_eg_set_status( $d['id'], 'rejected', $by );
			if ( $r[0] ) {
				psb_eg_close_request( $d, '❌ رد شد توسط ' . $user['name'] );
			}
			return $r[1];
		case 'q': // a rejected request back to «در انتظار», with the approve / reject buttons
			if ( ! $d || 'rejected' !== $d['status'] ) {
				return $d ? 'وضعیت دستگاه: ' . psb_eg_status_label( $d['status'] ) : 'دستگاه پیدا نشد.';
			}
			$r = psb_eg_set_status( $d['id'], 'pending', $by );
			psb_eg_send( $ch, $chat, "🔐 درخواست دسترسی\n\n" . implode( "\n", psb_eg_device_lines( $d ) ), psb_eg_approve_buttons( $d ) );
			return $r[1];
		case 'p':
			if ( $d && 'pending' === $d['status'] ) {
				psb_eg_send( $ch, $chat, "🔐 درخواست دسترسی\n\n" . implode( "\n", psb_eg_device_lines( $d ) ), psb_eg_approve_buttons( $d ) );
			}
			return '';
		case 'x':
			if ( ! $d ) {
				return 'دستگاه پیدا نشد.';
			}
			psb_eg_send( $ch, $chat, 'دستگاه «' . $d['name'] . '» (' . psb_eg_user_name( $d['user'] ) . ') قطع شود؟' . ( 'enforce' === psb_eg_mode() ? ' برنامه روی آن تا ۱۵ دقیقهٔ دیگر قفل می‌شود.' : '' ), array( array( array( '⛔ بله، قطع کن', 'eg|X|' . substr( $d['id'], 0, 12 ) ), array( 'نه', 'eg|z' ) ) ) );
			return '';
		case 'X':
			if ( ! $d ) {
				return 'دستگاه پیدا نشد.';
			}
			$r = psb_eg_set_status( $d['id'], 'revoked', $by );
			psb_eg_notify_admins( '⛔ ' . $r[1] . ' — ' . $user['name'] );
			return $r[1];
		case 'y':
			if ( ! $d ) {
				return 'دستگاه پیدا نشد.';
			}
			$r = psb_eg_approve( $d['id'], (string) $d['user'], $by );
			psb_eg_send( $ch, $chat, $r[1] );
			return $r[1];
		case 'n':
			if ( ! $d ) {
				return 'دستگاه پیدا نشد.';
			}
			set_transient( 'psb_eg_wait_' . $ch . '_' . $chat, array( 'rename', $d['id'] ), 10 * MINUTE_IN_SECONDS );
			psb_eg_send( $ch, $chat, 'اسم تازهٔ دستگاه «' . $d['name'] . '» را بفرستید (مثلاً «لپ‌تاپ کارگاه»).' );
			return '';
		case 'c':
			$uid = (string) ( $p[2] ?? '' );
			if ( ! psb_eg_user( $uid ) ) {
				return 'کاربر پیدا نشد.';
			}
			$code = psb_eg_make_code( $uid );
			$got  = $uid !== $user['id'] && psb_eg_notify_user( $uid, '🔑 کد ورود برنامهٔ برآورد: ' . $code . "\nاین کد ۱۰ دقیقه اعتبار دارد. در برنامه «کد ورود دارم» را بزنید و کد را وارد کنید." );
			psb_eg_send( $ch, $chat, '🔑 کد ورود برای ' . psb_eg_user_name( $uid ) . ': ' . $code . "\n(۱۰ دقیقه اعتبار دارد" . ( $got ? '؛ به چت او هم فرستاده شد' : '' ) . ')' );
			return 'کد ساخته شد';
		case 'm':
			$m = (string) ( $p[2] ?? '' );
			psb_eg_send( $ch, $chat, 'وضعیت سیستم «' . psb_eg_mode_label( $m ) . '» شود؟', array( array( array( 'بله', 'eg|M|' . $m ), array( 'نه', 'eg|z' ) ) ) );
			return '';
		case 'M':
			$m = (string) ( $p[2] ?? '' );
			if ( psb_eg_set_mode( $m, $by ) ) {
				psb_eg_notify_admins( '🛡 وضعیت سیستم امنیت برنامهٔ برآورد: ' . psb_eg_mode_label( $m ) . ' (' . $user['name'] . ')' );
				return 'انجام شد';
			}
			return 'وضعیت نامعتبر';
		case 'z':
			if ( $mid ) {
				psb_eg_bot( $ch, 'editMessageText', array( 'chat_id' => $chat, 'message_id' => $mid, 'text' => 'لغو شد.', 'reply_markup' => array( 'inline_keyboard' => array() ) ) );
			}
			return 'لغو شد';
	}
	return '';
}

/* ---- webhook / polling ------------------------------------------------------------------------------------- */

function psb_eg_hook_secret( $ch ) {
	return substr( hash_hmac( 'sha256', 'eg-bot|' . $ch, wp_salt( 'auth' ) ), 0, 32 );
}

function psb_eg_hook_url( $ch ) {
	return rest_url( 'psb/v1/eg-bot/' . $ch . '/' . psb_eg_hook_secret( $ch ) );
}

/** Set (or remove) the webhook of a channel. [ok, message]. */
function psb_eg_set_hook( $ch, $on ) {
	$r = $on
		? psb_eg_bot( $ch, 'setWebhook', array( 'url' => psb_eg_hook_url( $ch ), 'allowed_updates' => array( 'message', 'callback_query', 'my_chat_member', 'channel_post' ) ) )
		: psb_eg_bot( $ch, 'deleteWebhook', array() );
	psb_eg_log( 'hook', ( $on ? 'وب‌هوک' : 'حذف وب‌هوک' ) . ' ' . PSB_EG_CHANNELS[ $ch ] . ': ' . ( $r[0] ? 'انجام شد' : $r[1] ) );
	return array( $r[0], $r[0] ? 'انجام شد' : $r[1] );
}

/** Webhook state: [set to our URL?, text]. */
function psb_eg_hook_info( $ch ) {
	$r = psb_eg_bot( $ch, 'getWebhookInfo', array() );
	if ( ! $r[0] ) {
		return array( false, $r[1] );
	}
	$url = (string) ( $r[2]['result']['url'] ?? '' );
	$err = (string) ( $r[2]['result']['last_error_message'] ?? '' );
	if ( '' === $url ) {
		return array( false, 'وب‌هوک تنظیم نشده (پیام‌ها با سرکشی دوره‌ای خوانده می‌شوند)' );
	}
	$ours = psb_eg_hook_url( $ch ) === $url;
	return array( $ours, ( $ours ? 'فعال' : 'وب‌هوک به آدرس دیگری است' ) . ( $err ? ' · آخرین خطا: ' . $err : '' ) );
}

/**
 * Read updates by polling (when no webhook is set). At most once per 4 seconds per channel, so an app waiting for
 * approval (it asks every few seconds) gets the answer at once.
 */
function psb_eg_poll() {
	$off = 'off' === psb_eg_mode();
	if ( psb_eg_forced_off() ) {
		return;
	}
	foreach ( array_keys( PSB_EG_CHANNELS ) as $ch ) {
		if ( $off && ! array_filter( psb_eg_admins(), static function ( $u ) use ( $ch ) { return ! empty( $u['chats'][ $ch ] ); } ) ) {
			continue; // switched off and no admin here who could switch it on
		}
		if ( ! psb_eg_bot_cfg( $ch ) || get_transient( 'psb_eg_poll_' . $ch ) || get_transient( 'psb_eg_hooked_' . $ch ) ) {
			continue;
		}
		set_transient( 'psb_eg_poll_' . $ch, 1, 4 );
		$from = (int) ( psb_eg_get( 'psb_eg_offsets' )[ $ch ] ?? 0 );
		$r    = psb_eg_bot( $ch, 'getUpdates', array( 'offset' => $from, 'limit' => 50, 'timeout' => 0 ) );
		if ( ! $r[0] ) {
			if ( false !== stripos( $r[1], 'webhook' ) ) {
				set_transient( 'psb_eg_hooked_' . $ch, 1, 10 * MINUTE_IN_SECONDS ); // a webhook delivers them
			}
			continue;
		}
		foreach ( (array) ( $r[2]['result'] ?? array() ) as $u ) {
			// Taken before handling: an error never repeats an update, and of two polls at the same time one handles it.
			$id   = (int) ( $u['update_id'] ?? 0 );
			$mine = false;
			psb_eg_change(
				'psb_eg_offsets',
				static function ( $all ) use ( $ch, $id, $from, &$mine ) {
					$cur        = (int) ( $all[ $ch ] ?? 0 );
					$mine       = $id >= $cur || $id < $from;
					$all[ $ch ] = max( $cur, $id + 1 );
					return $all;
				}
			);
			if ( ! $mine || ( $off && ! psb_eg_off_allows( $ch, $u ) ) ) {
				if ( $mine && $off && isset( $u['message']['chat'] ) ) {
					psb_eg_seen_chat( $ch, $u['message']['chat'] );
				}
				continue;
			}
			try {
				psb_eg_handle_update( $ch, $u );
			} catch ( Throwable $e ) {
				psb_eg_log( 'error', 'خطای بات: ' . $e->getMessage() );
			}
		}
	}
}
add_action( 'psb_eg_poll_cron', 'psb_eg_poll' );
add_filter(
	'cron_schedules',
	static function ( $s ) {
		$s['psb_eg_2min'] = array( 'interval' => 120, 'display' => 'Every 2 minutes (estimator guard)' );
		return $s;
	}
);
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'psb_eg_poll_cron' ) ) {
			wp_schedule_event( time() + 60, 'psb_eg_2min', 'psb_eg_poll_cron' );
		}
	}
);
