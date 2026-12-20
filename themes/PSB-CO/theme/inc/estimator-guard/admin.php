<?php
/**
 * Estimator guard — dashboard: «استعلام‌ها ← امنیت برنامه برآورد».
 *
 * On/off switch (off / observe / enforce), who is online, approvals, users and their bot links, devices, today's
 * report and the last days, event log, settings (offline days, devices per user, report, channels, webhook, keys).
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		$wait = count( array_filter( psb_eg_devices(), static function ( $d ) { return 'pending' === $d['status']; } ) );
		add_submenu_page(
			'edit.php?post_type=' . PSB_RFQ_CPT,
			'امنیت برنامه برآورد',
			'امنیت برنامه برآورد' . ( $wait && 'off' !== psb_eg_mode() ? ' <span class="awaiting-mod">' . (int) $wait . '</span>' : '' ),
			'manage_options',
			'psb-est-guard',
			'psb_eg_admin_page'
		);
	},
	21
);

/** Handle one POST action; returns [type, text] for the notice. */
function psb_eg_admin_action() {
	check_admin_referer( 'psb_eg' );
	$a   = sanitize_key( wp_unslash( $_POST['eg_action'] ?? '' ) );
	$by  = wp_get_current_user()->display_name . ' (داشبورد)';
	$dev = sanitize_text_field( wp_unslash( $_POST['device'] ?? '' ) );
	$uid = sanitize_key( wp_unslash( $_POST['user'] ?? '' ) );
	$txt = static function ( $k, $max = 60 ) {
		return psb_eg_clean( wp_unslash( $_POST[ $k ] ?? '' ), $max );
	};
	switch ( $a ) {
		case 'mode':
			$m = sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) );
			if ( psb_eg_set_mode( $m, $by ) ) {
				psb_eg_notify_admins( '🛡 وضعیت سیستم امنیت برنامهٔ برآورد: ' . psb_eg_mode_label( $m ) . ' (' . wp_get_current_user()->display_name . ')' );
				return array( 'ok', 'وضعیت سیستم: ' . psb_eg_mode_label( $m ) );
			}
			return array( 'bad', 'وضعیت نامعتبر.' );
		case 'approve':
			$d = psb_eg_device( $dev );
			$r = psb_eg_approve( $dev, 'new' === $uid ? '' : $uid, $by, $txt( 'new_name' ) );
			if ( $r[0] && $d ) {
				$d = psb_eg_device( $dev );
				psb_eg_close_request( $d, '✅ تأیید شد در داشبورد توسط ' . wp_get_current_user()->display_name . ' برای ' . psb_eg_user_name( $d['user'] ) );
				psb_eg_notify_user( $d['user'], '✅ دستگاه «' . $d['name'] . '» برای برنامهٔ برآورد تأیید شد.' );
			}
			return array( $r[0] ? 'ok' : 'bad', $r[1] );
		case 'reject':
		case 'revoke':
		case 'pending':
			$d = psb_eg_device( $dev );
			$r = psb_eg_set_status( $dev, 'reject' === $a ? 'rejected' : ( 'revoke' === $a ? 'revoked' : 'pending' ), $by );
			if ( $r[0] && 'reject' === $a ) {
				psb_eg_close_request( $d, '❌ رد شد در داشبورد' );
			}
			return array( $r[0] ? 'ok' : 'bad', $r[1] );
		case 'rename':
			$r = psb_eg_rename_device( $dev, $txt( 'name', 40 ), $by );
			return array( $r[0] ? 'ok' : 'bad', $r[1] );
		case 'delete':
			$all = psb_eg_devices();
			if ( isset( $all[ $dev ] ) ) {
				psb_eg_log( 'delete', 'حذف دستگاه «' . $all[ $dev ]['name'] . '» (' . $by . ')' );
				unset( $all[ $dev ] );
				psb_eg_save_devices( $all );
				return array( 'ok', 'دستگاه حذف شد. اگر برنامه روی آن دوباره باز شود، درخواست تازه می‌فرستد.' );
			}
			return array( 'bad', 'دستگاه پیدا نشد.' );
		case 'add_user':
			$id = psb_eg_add_user( $txt( 'name' ), sanitize_key( wp_unslash( $_POST['role'] ?? 'user' ) ) );
			return $id ? array( 'ok', 'کاربر ثبت شد. برای وصل‌کردن بات، «کد اتصال» را بزنید.' ) : array( 'bad', 'اسم را وارد کنید.' );
		case 'role':
			$users = psb_eg_users();
			if ( isset( $users[ $uid ] ) ) {
				$users[ $uid ]['role'] = 'admin' === $users[ $uid ]['role'] ? 'user' : 'admin';
				psb_eg_save_users( $users );
				psb_eg_log( 'user', $users[ $uid ]['name'] . ' ← ' . ( 'admin' === $users[ $uid ]['role'] ? 'مدیر' : 'کاربر' ) . ' (' . $by . ')' );
				return array( 'ok', 'نقش ' . $users[ $uid ]['name'] . ' عوض شد.' );
			}
			return array( 'bad', 'کاربر پیدا نشد.' );
		case 'del_user':
			$users = psb_eg_users();
			if ( ! isset( $users[ $uid ] ) ) {
				return array( 'bad', 'کاربر پیدا نشد.' );
			}
			foreach ( psb_eg_user_devices( $uid, null ) as $d ) {
				if ( 'active' === $d['status'] ) {
					psb_eg_set_status( $d['id'], 'revoked', $by );
				}
			}
			psb_eg_log( 'user', 'حذف کاربر ' . $users[ $uid ]['name'] . ' (' . $by . ')' );
			unset( $users[ $uid ] );
			psb_eg_save_users( $users );
			return array( 'ok', 'کاربر حذف شد و دستگاه‌هایش قطع شدند.' );
		case 'link':
			if ( ! psb_eg_user( $uid ) ) {
				return array( 'bad', 'کاربر پیدا نشد.' );
			}
			$code  = psb_eg_link_code( $uid );
			$parts = array( 'کد اتصال ' . psb_eg_user_name( $uid ) . ': <code dir="ltr">' . esc_html( $code ) . '</code> (دو روز اعتبار دارد). در بات «بله» یا «تلگرام» شرکت همین کد را بفرستید' );
			foreach ( array( 'bale' => 'https://ble.ir/', 'telegram' => 'https://t.me/' ) as $ch => $base ) {
				$name = psb_eg_bot_cfg( $ch ) ? psb_eg_bot_username( $ch ) : '';
				if ( $name ) {
					$parts[] = '<a href="' . esc_url( $base . $name . '?start=' . $code ) . '" target="_blank" rel="noopener">باز کردن در ' . PSB_EG_CHANNELS[ $ch ] . '</a>';
				}
			}
			return array( 'ok', implode( ' · ', $parts ) . '.' );
		case 'unlink':
			$users = psb_eg_users();
			$ch    = sanitize_key( wp_unslash( $_POST['ch'] ?? '' ) );
			if ( isset( $users[ $uid ], PSB_EG_CHANNELS[ $ch ] ) ) {
				$users[ $uid ]['chats'][ $ch ] = '';
				psb_eg_save_users( $users );
				psb_eg_log( 'link', 'قطع اتصال ' . $users[ $uid ]['name'] . ' از ' . PSB_EG_CHANNELS[ $ch ] . ' (' . $by . ')' );
				return array( 'ok', 'اتصال بات برداشته شد.' );
			}
			return array( 'bad', 'پیدا نشد.' );
		case 'code':
			if ( ! psb_eg_user( $uid ) ) {
				return array( 'bad', 'کاربر پیدا نشد.' );
			}
			$code = psb_eg_make_code( $uid );
			$sent = psb_eg_notify_user( $uid, '🔑 کد ورود برنامهٔ برآورد: ' . $code . "\nاین کد ۱۰ دقیقه اعتبار دارد." );
			return array( 'ok', 'کد ورود ' . psb_eg_user_name( $uid ) . ': <code dir="ltr">' . $code . '</code> (۱۰ دقیقه)' . ( $sent ? ' — به بات او هم فرستاده شد.' : '' ) );
		case 'settings':
			$ch = (array) ( $_POST['channels'] ?? array() );
			psb_eg_save_settings(
				array(
					'offline_days' => max( 1, min( 60, (int) ( $_POST['offline_days'] ?? 7 ) ) ),
					'max_devices'  => max( 1, min( 10, (int) ( $_POST['max_devices'] ?? 3 ) ) ),
					'report'       => empty( $_POST['report'] ) ? 0 : 1,
					'report_hour'  => max( 0, min( 23, (int) ( $_POST['report_hour'] ?? 21 ) ) ),
					'beat_min'     => max( 1, min( 30, (int) ( $_POST['beat_min'] ?? 5 ) ) ),
					'inbound'      => 'poll' === ( $_POST['inbound'] ?? '' ) ? 'poll' : 'webhook',
					'channels'     => array( 'bale' => empty( $ch['bale'] ) ? 0 : 1, 'telegram' => empty( $ch['telegram'] ) ? 0 : 1 ),
				)
			);
			$bin = isset( $_POST['bots'] ) && is_array( $_POST['bots'] ) ? wp_unslash( $_POST['bots'] ) : array(); // phpcs:ignore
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
			psb_eg_log( 'settings', 'تنظیمات ذخیره شد (' . $by . ')' );
			return array( 'ok', 'تنظیمات ذخیره شد.' );
		case 'hook_on':
		case 'hook_off':
			$ch = sanitize_key( wp_unslash( $_POST['ch'] ?? '' ) );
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

/** A small POST form with hidden fields and one button. */
function psb_eg_btn( $action, $label, $fields = array(), $class = 'button', $confirm = '' ) {
	$h = '<form method="post" class="psb-eg-f">' . wp_nonce_field( 'psb_eg', '_wpnonce', true, false ) . '<input type="hidden" name="eg_action" value="' . esc_attr( $action ) . '">';
	foreach ( $fields as $k => $v ) {
		$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
	}
	return $h . '<button type="submit" class="' . esc_attr( $class ) . '"' . ( $confirm ? ' onclick="return confirm(\'' . esc_js( $confirm ) . '\')"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
}

function psb_eg_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$msg = null;
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['eg_action'] ) ) {
		$msg = psb_eg_admin_action();
	} elseif ( 'off' !== psb_eg_mode() ) {
		psb_eg_poll();
	}
	$mode    = psb_eg_mode();
	$forced  = defined( 'PSB_EST_GUARD_DISABLE' ) && PSB_EST_GUARD_DISABLE;
	$s       = psb_eg_settings();
	$users   = psb_eg_users();
	$devices = psb_eg_devices();
	uasort( $devices, static function ( $a, $b ) { return (int) $b['last_seen'] - (int) $a['last_seen']; } );
	$pending = array_filter( $devices, static function ( $d ) { return 'pending' === $d['status']; } );
	$online  = array_filter( $devices, static function ( $d ) { return 'active' === $d['status'] && psb_eg_online( $d ); } );
	$active  = array_filter( $devices, static function ( $d ) { return 'active' === $d['status']; } );
	$today   = psb_eg_activity();
	$mins    = array_sum( array_column( $today, 'min' ) );
	$bots    = array_filter( array_keys( PSB_EG_CHANNELS ), 'psb_eg_bot_cfg' );
	$admins  = array_filter( psb_eg_admins(), static function ( $u ) { return array_filter( (array) $u['chats'] ); } );

	psb_ui_open(
		'امنیت برنامه برآورد',
		'چه کسی، روی کدام کامپیوتر و روی چه پروژه‌ای با برنامه برآورد کار می‌کند. کامپیوتر تازه تا تأیید مدیر (در بات بله/تلگرام یا همین صفحه) منتظر می‌ماند و هر دستگاه تأییدشده تا ' . psb_eg_fa( $s['offline_days'] ) . ' روز بدون اینترنت هم کار می‌کند.',
		'<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . PSB_RFQ_CPT . '&page=psb-est-guard' ) ) . '">' . psb_ui_icon( 'clock' ) . 'تازه‌سازی</a>'
	);
	echo '<style>.psb-eg-f{display:inline-block;margin:0 0 4px 4px}.psb-eg-t{width:100%;border-collapse:collapse;font-size:13px}.psb-eg-t th,.psb-eg-t td{padding:8px 6px;border-bottom:1px solid #D9DEE5;text-align:right;vertical-align:top}.psb-eg-t th{color:#525C6B;font-weight:600}.psb-eg-t small{color:#525C6B;display:block}.psb-eg-modes{display:flex;gap:8px;flex-wrap:wrap}.psb-eg-modes .button-primary{pointer-events:none}.psb-eg-log{max-height:340px;overflow:auto}.psb-eg-in{width:150px}</style>';
	if ( $msg ) {
		echo psb_ui_note( $msg[1], $msg[0], 'ok' === $msg[0] ? 'check' : 'clock' ); // phpcs:ignore
	}
	if ( $forced ) {
		echo psb_ui_note( 'سیستم با کلید اضطراری <code>PSB_EST_GUARD_DISABLE</code> در wp-config.php خاموش است. تا آن خط برداشته نشود، تغییر وضعیت در این صفحه اثری ندارد.', 'warn', 'clock' ); // phpcs:ignore
	}
	if ( ! $bots ) {
		echo psb_ui_note( 'بات بله یا تلگرام تنظیم نشده است (استعلام‌ها ← اتصال بات‌ها). تأیید دستگاه‌ها از همین صفحه هم ممکن است.', 'warn', 'chat' ); // phpcs:ignore
	} elseif ( ! $admins && 'off' !== $mode ) {
		echo psb_ui_note( 'هنوز هیچ مدیری به بات وصل نیست؛ درخواست‌ها و گزارش روزانه به جایی فرستاده نمی‌شود. در بخش «کاربران» کاربر مدیر بسازید و «کد اتصال» را بزنید.', 'warn', 'chat' ); // phpcs:ignore
	}

	psb_ui_tiles(
		array(
			array( 'وضعیت سیستم', psb_eg_mode_label( $mode ), 'off' === $mode ? 'warn' : 'ok' ),
			array( 'آنلاین الان', psb_eg_fa( count( $online ) ), $online ? 'ok' : null, implode( '، ', array_unique( array_map( static function ( $d ) { return psb_eg_user_name( $d['user'] ); }, $online ) ) ) ),
			array( 'دستگاه‌های مجاز', psb_eg_fa( count( $active ) ), null ),
			array( 'در انتظار تأیید', psb_eg_fa( count( $pending ) ), $pending ? 'warn' : null ),
			array( 'کار امروز', psb_eg_minutes( $mins ), null ),
		)
	);

	echo '<div class="psb-ui-layout"><div class="psb-ui-main">';

	/* 1. mode */
	psb_ui_card_open( 1, 'روشن و خاموش', '<b>خاموش</b>: برنامه مثل قبل بدون هیچ بررسی کار می‌کند و چیزی ثبت نمی‌شود. <b>فقط دیدن</b>: دستگاه‌ها، تأیید، آنلاین‌ها و گزارش کار می‌کند ولی برنامه هیچ‌وقت قفل نمی‌شود. <b>قفل فعال</b>: برنامه روی دستگاه تأییدنشده یا قطع‌شده باز نمی‌شود. همین کار از بات هم با دکمهٔ «وضعیت» شدنی است.', 'eg-mode', psb_ui_pill( psb_eg_mode_label( $mode ), 'off' === $mode ? 'warn' : 'ok' ) );
	echo '<div class="psb-eg-modes">';
	foreach ( array( 'off', 'observe', 'enforce' ) as $m ) {
		echo psb_eg_btn( 'mode', psb_eg_mode_label( $m ), array( 'mode' => $m ), $m === $s['mode'] ? 'button button-primary' : 'button', 'enforce' === $m ? 'با قفل فعال، برنامه روی هر دستگاه تأییدنشده بسته می‌شود. ادامه می‌دهید؟' : '' ); // phpcs:ignore
	}
	echo '</div>';
	echo psb_ui_note( 'خاموش‌کردن اضطراری حتی وقتی داشبورد باز نمی‌شود: در فایل wp-config.php این خط را اضافه کنید:<br><code dir="ltr" style="display:inline-block;margin:4px 0">define( \'PSB_EST_GUARD_DISABLE\', true );</code><br>برنامه در اولین اتصال قفل را برمی‌دارد.', '', 'shield' ); // phpcs:ignore
	psb_ui_card_close();

	/* 2. pending */
	psb_ui_card_open( 2, 'درخواست‌های در انتظار', 'کامپیوترهای تازه‌ای که برنامه روی آن‌ها باز شده است. «کاربر» اسمی است که در برنامه وارد شده؛ می‌توانید دستگاه را به کاربر موجود بدهید یا کاربر تازه بسازید.', 'eg-pending', $pending ? psb_ui_pill( psb_eg_fa( count( $pending ) ), 'warn' ) : '' );
	if ( ! $pending ) {
		echo '<p>درخواستی در انتظار نیست.</p>';
	} else {
		echo '<table class="psb-eg-t"><tr><th>دستگاه</th><th>زمان و سیستم</th><th>تأیید</th></tr>';
		foreach ( $pending as $d ) {
			$opts = '<option value="new">کاربر تازه: ' . esc_html( $d['claimed'] ) . '</option>';
			foreach ( $users as $u ) {
				$opts .= '<option value="' . esc_attr( $u['id'] ) . '"' . selected( mb_strtolower( $u['name'] ), mb_strtolower( $d['claimed'] ), false ) . '>' . esc_html( $u['name'] ) . '</option>';
			}
			echo '<tr><td><b>' . esc_html( $d['name'] ) . '</b><small>اسم واردشده: ' . esc_html( $d['claimed'] ) . '</small></td><td>' . esc_html( psb_eg_ago( $d['created'] ) ) . '<small dir="ltr">' . esc_html( $d['platform'] . ' · v' . $d['version'] . ' · ' . $d['last_ip'] ) . '</small></td><td>';
			echo '<form method="post" class="psb-eg-f">' . wp_nonce_field( 'psb_eg', '_wpnonce', true, false ) . '<input type="hidden" name="eg_action" value="approve"><input type="hidden" name="device" value="' . esc_attr( $d['id'] ) . '"><select name="user">' . $opts . '</select> <button class="button button-primary">تأیید</button></form>'; // phpcs:ignore
			echo psb_eg_btn( 'reject', 'رد', array( 'device' => $d['id'] ) ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</table>';
	}
	psb_ui_card_close();

	/* 3. devices */
	psb_ui_card_open( 3, 'دستگاه‌ها و آنلاین‌ها', 'هر کاربر حداکثر ' . psb_eg_fa( $s['max_devices'] ) . ' دستگاه مجاز دارد. دستگاهی که در ۲۰ دقیقهٔ اخیر خبر داده آنلاین است. «قطع» در حالت قفل، برنامهٔ آن دستگاه را در اتصال بعدی می‌بندد.', 'eg-devices' );
	$list = array_filter( $devices, static function ( $d ) { return 'pending' !== $d['status']; } );
	if ( ! $list ) {
		echo '<p>هنوز دستگاهی تأیید نشده است.</p>';
	} else {
		echo '<table class="psb-eg-t"><tr><th>کاربر / دستگاه</th><th>وضعیت</th><th>آخرین خبر</th><th></th></tr>';
		foreach ( $list as $d ) {
			$on = 'active' === $d['status'] && psb_eg_online( $d );
			echo '<tr><td><b>' . esc_html( psb_eg_user_name( $d['user'] ) ) . '</b><small>' . esc_html( $d['name'] ) . '</small></td>';
			echo '<td>' . psb_ui_pill( $on ? 'آنلاین' : psb_eg_status_label( $d['status'] ), $on ? 'ok' : ( 'active' === $d['status'] ? '' : 'bad' ) ) . ( $on && $d['project'] ? '<small>پروژه: ' . esc_html( $d['project'] ) . '</small>' : '' ) . '</td>'; // phpcs:ignore
			echo '<td>' . esc_html( psb_eg_ago( $d['last_seen'] ) ) . '<small dir="ltr">' . esc_html( 'v' . $d['version'] . ' · ' . $d['platform'] . ' · ' . $d['last_ip'] ) . '</small></td><td>';
			echo '<form method="post" class="psb-eg-f">' . wp_nonce_field( 'psb_eg', '_wpnonce', true, false ) . '<input type="hidden" name="eg_action" value="rename"><input type="hidden" name="device" value="' . esc_attr( $d['id'] ) . '"><input class="psb-eg-in" name="name" value="' . esc_attr( $d['name'] ) . '"> <button class="button">اسم</button></form>'; // phpcs:ignore
			if ( 'active' === $d['status'] ) {
				echo psb_eg_btn( 'revoke', 'قطع', array( 'device' => $d['id'] ), 'button', 'دسترسی این دستگاه قطع شود؟' ); // phpcs:ignore
			} else {
				echo psb_eg_btn( 'approve', 'وصل دوباره', array( 'device' => $d['id'], 'user' => $d['user'] ?: 'new' ) ); // phpcs:ignore
			}
			echo psb_eg_btn( 'delete', 'حذف', array( 'device' => $d['id'] ), 'button-link-delete button', 'دستگاه از فهرست حذف شود؟' ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</table>';
	}
	psb_ui_card_close();

	/* 4. users */
	psb_ui_card_open( 4, 'کاربران و بات', '<b>مدیر</b> درخواست دستگاه‌های تازه و گزارش روزانه را در بات می‌گیرد و می‌تواند تأیید، قطع، تغییر اسم و تغییر وضعیت کند (چند مدیر هم‌زمان؛ هر کدام زودتر جواب دهد). <b>کاربر</b> فقط کد ورود و فهرست دستگاه‌های خودش را می‌گیرد. برای وصل‌کردن بات، «کد اتصال» را بزنید و کد را در بات بفرستید.', 'eg-users' );
	if ( $users ) {
		echo '<table class="psb-eg-t"><tr><th>نام</th><th>نقش</th><th>بات</th><th></th></tr>';
		foreach ( $users as $u ) {
			$links = array();
			foreach ( PSB_EG_CHANNELS as $ch => $label ) {
				$links[] = ! empty( $u['chats'][ $ch ] ) ? psb_ui_pill( $label, 'ok' ) . psb_eg_btn( 'unlink', '×', array( 'user' => $u['id'], 'ch' => $ch ), 'button-link', 'اتصال ' . $label . ' برداشته شود؟' ) : psb_ui_pill( $label . ': وصل نیست' );
			}
			echo '<tr><td><b>' . esc_html( $u['name'] ) . '</b><small>' . psb_eg_fa( count( psb_eg_user_devices( $u['id'] ) ) ) . ' دستگاه مجاز</small></td><td>' . ( 'admin' === $u['role'] ? 'مدیر' : 'کاربر' ) . '</td><td>' . implode( ' ', $links ) . '</td><td>'; // phpcs:ignore
			echo psb_eg_btn( 'link', 'کد اتصال', array( 'user' => $u['id'] ) ) . psb_eg_btn( 'code', 'کد ورود', array( 'user' => $u['id'] ) ) . psb_eg_btn( 'role', 'admin' === $u['role'] ? 'کاربر عادی شود' : 'مدیر شود', array( 'user' => $u['id'] ) ) . psb_eg_btn( 'del_user', 'حذف', array( 'user' => $u['id'] ), 'button-link-delete button', 'کاربر حذف و همهٔ دستگاه‌هایش قطع شود؟' ); // phpcs:ignore
			echo '</td></tr>';
		}
		echo '</table>';
	}
	echo '<form method="post" style="margin-top:12px">' . wp_nonce_field( 'psb_eg', '_wpnonce', true, false ) . '<input type="hidden" name="eg_action" value="add_user"><input name="name" placeholder="نام (مثلاً کوروش)" required> <select name="role"><option value="admin">مدیر</option><option value="user">کاربر</option></select> <button class="button button-primary">افزودن کاربر</button></form>'; // phpcs:ignore
	psb_ui_card_close();

	/* 5. report */
	psb_ui_card_open( 5, 'گزارش کار', 'زمان باز بودن برنامه (فقط روی دستگاه‌های مجاز)، پروژه‌ها و شمار برآورد، پیش‌فاکتور و نقشه. داده‌ها ' . psb_eg_fa( PSB_EG_KEEP_DAYS ) . ' روز نگه داشته می‌شود.', 'eg-report', psb_eg_btn( 'report_now', 'فرستادن گزارش امروز به بات' ) );
	echo '<pre style="white-space:pre-wrap;font-family:inherit;background:#F6F7F9;padding:12px;border-radius:6px">' . esc_html( psb_eg_report_text( psb_eg_today() ) ) . '</pre>';
	$days = array();
	foreach ( array_keys( psb_eg_get( 'psb_eg_activity' ) ) as $day ) {
		$days[ $day ] = psb_eg_activity( $day );
	}
	krsort( $days );
	unset( $days[ psb_eg_today() ] );
	if ( $days ) {
		echo '<details><summary>روزهای پیش</summary><table class="psb-eg-t"><tr><th>روز</th><th>کار</th><th>کاربران</th><th>پروژه‌ها</th></tr>';
		foreach ( array_slice( $days, 0, 30, true ) as $day => $a ) {
			$who = array();
			$pr  = array();
			foreach ( $a as $dev_id => $x ) {
				$dd    = psb_eg_device( $dev_id );
				$who[] = $dd ? psb_eg_user_name( $dd['user'] ) : '—';
				$pr    = array_merge( $pr, array_keys( $x['projects'] ) );
			}
			echo '<tr><td>' . esc_html( psb_eg_day_label( $day ) ) . '</td><td>' . esc_html( psb_eg_minutes( array_sum( array_column( $a, 'min' ) ) ) ) . '</td><td>' . esc_html( implode( '، ', array_unique( $who ) ) ) . '</td><td>' . esc_html( implode( '، ', array_slice( array_unique( $pr ), 0, 8 ) ) ) . '</td></tr>';
		}
		echo '</table></details>';
	}
	psb_ui_card_close();

	/* 6. log */
	psb_ui_card_open( 6, 'رویدادها', 'تأییدها، قطع‌ها، تغییر وضعیت، دستگاه‌های تازه و تلاش‌های جعلی (۵۰۰ رویداد آخر).', 'eg-log' );
	$log = array_slice( psb_eg_get( 'psb_eg_log' ), 0, 150 );
	echo $log ? '<div class="psb-eg-log"><table class="psb-eg-t">' : '<p>هنوز رویدادی ثبت نشده است.</p>';
	foreach ( $log as $e ) {
		echo '<tr><td style="white-space:nowrap">' . esc_html( psb_eg_ago( $e['t'] ) ) . '</td><td>' . ( 'forged' === $e['kind'] ? '⚠️ ' : '' ) . esc_html( $e['text'] ) . '</td></tr>';
	}
	echo $log ? '</table></div>' : '';
	psb_ui_card_close();

	/* 7. settings */
	psb_ui_card_open( 7, 'تنظیمات', '', 'eg-settings' );
	echo '<form method="post">' . wp_nonce_field( 'psb_eg', '_wpnonce', true, false ) . '<input type="hidden" name="eg_action" value="settings">'; // phpcs:ignore
	psb_ui_field( 'مهلت بدون اینترنت', '<input type="number" min="1" max="60" name="offline_days" value="' . (int) $s['offline_days'] . '"> روز', 'دستگاه مجاز تا این مدت بدون اتصال به سایت کار می‌کند؛ پس از آن یک بار اتصال لازم است.' );
	psb_ui_field( 'سقف دستگاه هر نفر', '<input type="number" min="1" max="10" name="max_devices" value="' . (int) $s['max_devices'] . '">' );
	psb_ui_field( 'فاصلهٔ خبر برنامه', '<input type="number" min="1" max="30" name="beat_min" value="' . (int) $s['beat_min'] . '"> دقیقه', 'برنامهٔ باز هر چند دقیقه یک خبر کوتاه (پروژه و شمارش‌ها) می‌فرستد.' );
	psb_ui_field( 'گزارش روزانه', psb_ui_switch( 'report', $s['report'], 'فرستادن به مدیران' ) . ' ساعت <input type="number" min="0" max="23" name="report_hour" value="' . (int) $s['report_hour'] . '">' );
	$chs = '';
	foreach ( PSB_EG_CHANNELS as $ch => $label ) {
		$chs .= psb_ui_switch( 'channels[' . $ch . ']', ! empty( $s['channels'][ $ch ] ), $label . ( psb_eg_bot_cfg( $ch ) || empty( $s['channels'][ $ch ] ) ? '' : ' (توکن تنظیم نشده)' ) ) . ' ';
	}
	psb_ui_field( 'بات‌ها', $chs, 'بات فقط در چت خصوصی کاربران وصل‌شده کار می‌کند؛ گروه‌ها و کانال‌ها جواب نمی‌گیرند.' );
	foreach ( PSB_EG_CHANNELS as $ch => $label ) {
		$own = psb_eg_own_bots()[ $ch ];
		$on  = '' !== $own['token'];
		psb_ui_field(
			'بات ' . $label,
			'<label><input type="radio" name="bots[' . $ch . '][mode]" value="own"' . checked( $on, true, false ) . '> بات جداگانهٔ امنیت (پیشنهادی)</label> &nbsp; <label><input type="radio" name="bots[' . $ch . '][mode]" value="rfq"' . checked( $on, false, false ) . '> همان بات استعلام‌ها</label><br>'
			. '<input type="password" autocomplete="off" dir="ltr" class="regular-text" name="bots[' . $ch . '][token]" placeholder="' . esc_attr( $on ? 'ذخیره شده ••••' . substr( $own['token'], -4 ) . ' — برای تغییر، توکن تازه' : 'توکن بات تازه' ) . '"> '
			. '<input type="url" dir="ltr" class="regular-text" name="bots[' . $ch . '][base]" value="' . esc_attr( $own['base'] ) . '" placeholder="API base (اختیاری)">',
			'بات تازه را در ' . ( 'bale' === $ch ? '«BotFather» بله' : '@BotFather تلگرام' ) . ' بسازید و توکن را این‌جا بگذارید. بعد از عوض‌کردن بات، هر کاربر باید یک بار در بات تازه «شروع» را بزند' . ( 'telegram' === $ch ? '؛ رله و رمز رلهٔ تلگرام از تنظیمات استعلام‌ها استفاده می‌شود' : '' ) . ' و وب‌هوک را دوباره فعال کنید.'
		);
	}
	psb_ui_field( 'دریافت پیام بات', '<label><input type="radio" name="inbound" value="webhook"' . checked( $s['inbound'], 'webhook', false ) . '> وب‌هوک (فوری)</label> &nbsp; <label><input type="radio" name="inbound" value="poll"' . checked( $s['inbound'], 'poll', false ) . '> سرکشی دوره‌ای</label>', 'با وب‌هوک، دکمه‌های بات فوری کار می‌کنند. اگر وب‌هوک به سایت نرسد، پیام‌ها هر ۲ دقیقه و هر بار که برنامه یا این صفحه باز شود خوانده می‌شوند.' );
	echo '<p><button class="button button-primary">ذخیرهٔ تنظیمات</button></p></form>';
	foreach ( $bots as $ch ) {
		$info = psb_eg_hook_info( $ch );
		psb_ui_field(
			'وب‌هوک ' . PSB_EG_CHANNELS[ $ch ],
			psb_ui_pill( $info[1], $info[0] ? 'ok' : '' ) . ' ' . ( 'webhook' === $s['inbound'] ? psb_eg_btn( 'hook_on', $info[0] ? 'تنظیم دوباره' : 'فعال‌کردن وب‌هوک', array( 'ch' => $ch ) ) : '' ) . ( $info[0] ? psb_eg_btn( 'hook_off', 'برداشتن وب‌هوک', array( 'ch' => $ch ) ) : '' ),
			'webhook' === $s['inbound'] && ! $info[0] ? 'تا وب‌هوک فعال نشود، سرکشی دوره‌ای کار می‌کند.' : ''
		);
	}
	psb_ui_field( 'خواندن پیام‌ها الان', psb_eg_btn( 'poll', 'بخوان' ) );
	$pk = psb_eg_public_key();
	psb_ui_field( 'کلید عمومی مجوزها', '<code dir="ltr" style="word-break:break-all">' . esc_html( $pk ?: 'libsodium در دسترس نیست' ) . '</code><br>' . psb_eg_btn( 'renew_keys', 'کلید امضای تازه', array(), 'button-link', 'همهٔ مجوزهای فعلی بی‌اعتبار می‌شوند و هر برنامه باید یک بار به سایت وصل شود. ادامه؟' ), 'برنامه امضای مجوز را با این کلید بررسی می‌کند.' );
	psb_ui_card_close();

	echo '</div><aside class="psb-ui-side">';
	psb_ui_nav(
		array(
			array( 'eg-mode', 'روشن و خاموش', 'off' === $mode ? 'warn' : 'ok' ),
			array( 'eg-pending', 'درخواست‌ها', $pending ? 'warn' : null ),
			array( 'eg-devices', 'دستگاه‌ها و آنلاین‌ها' ),
			array( 'eg-users', 'کاربران و بات', $admins ? 'ok' : 'warn' ),
			array( 'eg-report', 'گزارش کار' ),
			array( 'eg-log', 'رویدادها' ),
			array( 'eg-settings', 'تنظیمات' ),
		)
	);
	echo '</aside></div>';
	psb_ui_close();
}
