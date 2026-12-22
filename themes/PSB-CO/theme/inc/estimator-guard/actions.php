<?php
/**
 * Estimator guard — management actions shared by the dashboard (admin.php) and the mobile panel (panel.php).
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/**
 * One management action (dashboard form or mobile panel). $in: the request's fields (unslashed). $who: the WP user's
 * name, $via: «داشبورد» / «پنل». Returns [type ok|bad|warn, plain text, data] — data: code / links for «کد اتصال»
 * and «کد ورود».
 */
function psb_eg_do( $a, $in, $who, $via ) {
	$a   = sanitize_key( $a );
	$by  = $who . ' (' . $via . ')';
	$dev = sanitize_text_field( ( $in['device'] ?? '' ) );
	$uid = sanitize_key( ( $in['user'] ?? '' ) );
	$txt = static function ( $k, $max = 60 ) use ( $in ) {
		return psb_eg_clean( ( $in[ $k ] ?? '' ), $max );
	};
	switch ( $a ) {
		case 'mode':
			$m = sanitize_key( ( $in['mode'] ?? '' ) );
			if ( psb_eg_set_mode( $m, $by ) ) {
				psb_eg_notify_admins( '🛡 وضعیت سیستم امنیت برنامهٔ برآورد: ' . psb_eg_mode_label( $m ) . ' (' . $who . ')' );
				return array( 'ok', 'وضعیت سیستم: ' . psb_eg_mode_label( $m ) );
			}
			return array( 'bad', 'وضعیت نامعتبر.' );
		case 'approve':
			$d = psb_eg_device( $dev );
			$r = psb_eg_approve( $dev, 'new' === $uid ? '' : $uid, $by, $txt( 'new_name' ) );
			if ( $r[0] && $d ) {
				$d = psb_eg_device( $dev );
				psb_eg_close_request( $d, '✅ تأیید شد در ' . $via . ' توسط ' . $who . ' برای ' . psb_eg_user_name( $d['user'] ) );
				psb_eg_notify_user( $d['user'], '✅ دستگاه «' . $d['name'] . '» برای برنامهٔ برآورد تأیید شد.' );
			}
			return array( $r[0] ? 'ok' : 'bad', $r[1] );
		case 'reject':
		case 'revoke':
		case 'pending':
			$d = psb_eg_device( $dev );
			$r = psb_eg_set_status( $dev, 'reject' === $a ? 'rejected' : ( 'revoke' === $a ? 'revoked' : 'pending' ), $by );
			if ( $r[0] && 'reject' === $a && $d ) {
				psb_eg_close_request( $d, '❌ رد شد در ' . $via . ' توسط ' . $who );
			}
			return array( $r[0] ? 'ok' : 'bad', $r[1] );
		case 'rename':
			$r = psb_eg_rename_device( $dev, $txt( 'name', 40 ), $by );
			return array( $r[0] ? 'ok' : 'bad', $r[1] );
		case 'assign':
			$r = psb_eg_assign_device( $dev, $uid, $by );
			return array( $r[0] ? 'ok' : 'bad', $r[1] );
		case 'delete':
			$d = psb_eg_device( $dev );
			if ( $d ) {
				psb_eg_change(
					'psb_eg_devices',
					static function ( $all ) use ( $dev ) {
						unset( $all[ $dev ] );
						return $all;
					}
				);
				psb_eg_log( 'delete', 'حذف دستگاه «' . $d['name'] . '» (' . $by . ')' );
				return array( 'ok', 'دستگاه حذف شد. اگر برنامه روی آن دوباره باز شود، درخواست تازه می‌فرستد.' );
			}
			return array( 'bad', 'دستگاه پیدا نشد.' );
		case 'add_user':
			$id = psb_eg_add_user( $txt( 'name' ), sanitize_key( ( $in['role'] ?? 'user' ) ) );
			return $id ? array( 'ok', 'کاربر ثبت شد. برای وصل‌کردن بات، «کد اتصال» را بزنید.' ) : array( 'bad', 'اسم را وارد کنید.' );
		case 'role':
			$u = psb_eg_update_user(
				$uid,
				static function ( $u ) {
					$u['role'] = 'admin' === $u['role'] ? 'user' : 'admin';
					return $u;
				}
			);
			if ( $u ) {
				psb_eg_log( 'user', $u['name'] . ' ← ' . ( 'admin' === $u['role'] ? 'مدیر' : 'کاربر' ) . ' (' . $by . ')' );
				return array( 'ok', 'نقش ' . $u['name'] . ' عوض شد.' );
			}
			return array( 'bad', 'کاربر پیدا نشد.' );
		case 'del_user':
			$u = psb_eg_user( $uid );
			if ( ! $u ) {
				return array( 'bad', 'کاربر پیدا نشد.' );
			}
			foreach ( psb_eg_user_devices( $uid, null ) as $d ) {
				if ( 'active' === $d['status'] ) {
					psb_eg_set_status( $d['id'], 'revoked', $by );
				}
			}
			psb_eg_update_user( $uid, '__return_null' );
			psb_eg_log( 'user', 'حذف کاربر ' . $u['name'] . ' (' . $by . ')' );
			return array( 'ok', 'کاربر حذف شد و دستگاه‌هایش قطع شدند.' );
		case 'link':
			if ( ! psb_eg_user( $uid ) ) {
				return array( 'bad', 'کاربر پیدا نشد.' );
			}
			$code  = psb_eg_link_code( $uid );
			$links = array();
			foreach ( array( 'bale' => 'https://ble.ir/', 'telegram' => 'https://t.me/' ) as $ch => $base ) {
				$name = psb_eg_bot_cfg( $ch ) ? psb_eg_bot_username( $ch ) : '';
				if ( $name ) {
					$links[ $ch ] = $base . $name . '?start=' . $code;
				}
			}
			return array( 'ok', 'کد اتصال ' . psb_eg_user_name( $uid ) . ': ' . $code . ' (دو روز اعتبار دارد). همین کد را در بات بله یا تلگرام بفرستید.', array( 'code' => $code, 'links' => $links ) );
		case 'unlink':
			$ch = sanitize_key( ( $in['ch'] ?? '' ) );
			$u  = isset( PSB_EG_CHANNELS[ $ch ] ) ? psb_eg_update_user(
				$uid,
				static function ( $u ) use ( $ch ) {
					$u['chats'][ $ch ] = '';
					return $u;
				}
			) : null;
			if ( $u ) {
				psb_eg_log( 'link', 'قطع اتصال ' . $u['name'] . ' از ' . PSB_EG_CHANNELS[ $ch ] . ' (' . $by . ')' );
				return array( 'ok', 'اتصال بات برداشته شد.' );
			}
			return array( 'bad', 'پیدا نشد.' );
		case 'code':
			if ( ! psb_eg_user( $uid ) ) {
				return array( 'bad', 'کاربر پیدا نشد.' );
			}
			$code = psb_eg_make_code( $uid );
			$sent = psb_eg_notify_user( $uid, '🔑 کد ورود برنامهٔ برآورد: ' . $code . "\nاین کد ۱۰ دقیقه اعتبار دارد." );
			return array( 'ok', 'کد ورود ' . psb_eg_user_name( $uid ) . ': ' . $code . ' (۱۰ دقیقه)' . ( $sent ? ' — به بات او هم فرستاده شد.' : '' ), array( 'code' => $code ) );
		case 'settings':
			// one card at a time: only the fields of the part that was sent are changed
			$part = sanitize_key( (string) ( $in['part'] ?? '' ) );
			$s    = array();
			if ( 'general' === $part ) {
				$s = array(
					'offline_days' => max( 1, min( 60, (int) ( $in['offline_days'] ?? 7 ) ) ),
					'max_devices'  => max( 1, min( 10, (int) ( $in['max_devices'] ?? 3 ) ) ),
					'beat_min'     => max( 1, min( 30, (int) ( $in['beat_min'] ?? 10 ) ) ),
				);
			} elseif ( 'report' === $part ) {
				$s = array(
					'report'      => empty( $in['report'] ) ? 0 : 1,
					'report_hour' => max( 0, min( 23, (int) ( $in['report_hour'] ?? 21 ) ) ),
				);
			} elseif ( 'bots' === $part ) {
				$ch = (array) ( $in['channels'] ?? array() );
				$s  = array(
					'inbound'  => 'poll' === ( $in['inbound'] ?? '' ) ? 'poll' : 'webhook',
					'channels' => array( 'bale' => empty( $ch['bale'] ) ? 0 : 1, 'telegram' => empty( $ch['telegram'] ) ? 0 : 1 ),
				);
				$bin = isset( $in['bots'] ) && is_array( $in['bots'] ) ? $in['bots'] : array();
				foreach ( array_keys( PSB_EG_CHANNELS ) as $c ) {
					$b = isset( $bin[ $c ] ) && is_array( $bin[ $c ] ) ? $bin[ $c ] : array();
					if ( 'own' === ( $b['mode'] ?? '' ) ) {
						$tok  = preg_replace( '/\s+/', '', (string) ( $b['token'] ?? '' ) );
						$tok  = '' !== $tok && preg_match( '/^[A-Za-z0-9:_\-]{20,200}$/', $tok ) ? $tok : psb_eg_own_bots()[ $c ]['token'];
						$base = esc_url_raw( trim( (string) ( $b['base'] ?? '' ) ), array( 'https', 'http' ) );
						if ( '' !== $tok ) {
							psb_eg_save_own_bot( $c, $tok, $base ? untrailingslashit( $base ) : '' );
						}
					} elseif ( isset( $b['mode'] ) ) {
						psb_eg_save_own_bot( $c, '', '' );
					}
				}
			} else {
				return array( 'bad', 'بخش تنظیمات نامعتبر.' );
			}
			psb_eg_save_settings( $s );
			psb_eg_log( 'settings', 'تنظیمات ' . array( 'general' => 'عمومی', 'report' => 'گزارش روزانه', 'bots' => 'بات‌ها' )[ $part ] . ' ذخیره شد (' . $by . ')' );
			return array( 'ok', 'ذخیره شد.' );
		case 'hook_on':
		case 'hook_off':
			$ch = sanitize_key( ( $in['ch'] ?? '' ) );
			if ( ! isset( PSB_EG_CHANNELS[ $ch ] ) ) {
				return array( 'bad', 'کانال نامعتبر.' );
			}
			$r = psb_eg_set_hook( $ch, 'hook_on' === $a );
			delete_transient( 'psb_eg_hooked_' . $ch );
			return array( $r[0] ? 'ok' : 'bad', PSB_EG_CHANNELS[ $ch ] . ': ' . $r[1] );
		case 'poll':
			foreach ( array_keys( PSB_EG_CHANNELS ) as $ch ) {
				delete_transient( 'psb_eg_poll_' . $ch );
			}
			psb_eg_poll();
			return array( 'ok', 'پیام‌های تازهٔ بات خوانده شد.' );
		case 'report_now':
			$sent = psb_eg_notify_admins( psb_eg_report_text( psb_eg_today() ) );
			return $sent ? array( 'ok', 'گزارش امروز به ' . psb_eg_fa( count( $sent ) ) . ' چت فرستاده شد.' ) : array( 'bad', 'هیچ مدیری به بات وصل نیست (یا بات تنظیم نشده است).' );
		case 'renew_keys':
			psb_eg_keys( true );
			return array( 'warn', 'کلید امضای تازه ساخته شد. هر برنامه در اولین اتصال مجوز تازه می‌گیرد.' );
	}
	return array( 'bad', 'کار نامعتبر.' );
}
