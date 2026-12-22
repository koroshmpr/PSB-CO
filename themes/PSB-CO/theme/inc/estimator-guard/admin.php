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

/** Handle one dashboard POST; returns [type, html] for the notice. */
function psb_eg_admin_action() {
	check_admin_referer( 'psb_eg' );
	$in = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field is cleaned in psb_eg_do()
	$r  = psb_eg_do( (string) ( $in['eg_action'] ?? '' ), $in, wp_get_current_user()->display_name, 'داشبورد' );
	$h  = esc_html( $r[1] );
	if ( ! empty( $r[2]['code'] ) ) {
		$h = str_replace( esc_html( $r[2]['code'] ), '<code dir="ltr">' . esc_html( $r[2]['code'] ) . '</code>', $h );
	}
	foreach ( $r[2]['links'] ?? array() as $ch => $url ) {
		$h .= ' · <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">باز کردن در ' . esc_html( PSB_EG_CHANNELS[ $ch ] ) . '</a>';
	}
	return array( $r[0], $h );
}

/** A small POST form with hidden fields and one button. */
function psb_eg_btn( $action, $label, $fields = array(), $class = 'button', $confirm = '' ) {
	$h = '<form method="post" class="psb-eg-f">' . wp_nonce_field( 'psb_eg', '_wpnonce', true, false ) . '<input type="hidden" name="eg_action" value="' . esc_attr( $action ) . '">';
	foreach ( $fields as $k => $v ) {
		$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
	}
	return $h . '<button type="submit" class="' . esc_attr( $class ) . '"' . ( $confirm ? ' onclick="return confirm(\'' . esc_js( $confirm ) . '\')"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
}

/** A user <select> (options of every user, $cur selected). */
function psb_eg_user_options( $users, $cur = '', $first = '' ) {
	$o = $first;
	foreach ( $users as $u ) {
		$o .= '<option value="' . esc_attr( $u['id'] ) . '"' . selected( $u['id'], $cur, false ) . '>' . esc_html( $u['name'] ) . '</option>';
	}
	return $o;
}

/** Form opening with nonce and action (posts back to the same tab). */
function psb_eg_form( $action, $fields = array(), $class = 'psb-eg-f' ) {
	$h = '<form method="post" class="' . esc_attr( $class ) . '">' . wp_nonce_field( 'psb_eg', '_wpnonce', true, false ) . '<input type="hidden" name="eg_action" value="' . esc_attr( $action ) . '">';
	foreach ( $fields as $k => $v ) {
		$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
	}
	return $h;
}

/** One device as a row: state, who / which computer, last contact, project; actions on the side. */
function psb_eg_device_row( $d, $users, $pending = false ) {
	$on    = 'active' === $d['status'] && psb_eg_online( $d );
	$state = $pending ? psb_ui_pill( 'در انتظار تأیید', 'warn' ) : psb_ui_pill( $on ? 'آنلاین' : psb_eg_status_label( $d['status'] ), $on ? 'ok' : ( 'active' === $d['status'] ? '' : 'bad' ) );
	$no    = 'rejected' === $d['status'];
	$who   = $pending || $no ? $d['claimed'] : psb_eg_user_name( $d['user'] );
	$meta  = array_filter( array( $d['platform'], $d['version'] ? 'v' . $d['version'] : '', $d['last_ip'] ) );
	echo '<div class="psb-eg-dev' . ( $on ? ' is-on' : '' ) . '"><div class="psb-eg-dev-main">';
	echo '<div class="psb-eg-dev-head"><i class="psb-ui-dot' . ( $on ? ' is-ok' : ( $pending ? ' is-warn' : '' ) ) . '"></i><b>' . esc_html( $d['name'] ) . '</b>' . $state . '</div>'; // phpcs:ignore
	echo '<div class="psb-eg-dev-sub">' . esc_html( ( $pending || $no ? 'نام واردشده: ' : '' ) . $who ) . ' · ' . esc_html( $pending ? 'درخواست ' . psb_eg_ago( $d['created'] ) : 'آخرین خبر ' . psb_eg_ago( $d['last_seen'] ) ) . ( $on && $d['project'] ? ' · پروژه: <b>' . esc_html( $d['project'] ) . '</b>' : '' ) . '</div>';
	echo '<div class="psb-eg-dev-meta" dir="ltr">' . esc_html( implode( ' · ', $meta ) ) . '</div></div><div class="psb-eg-dev-act">';
	if ( $pending || $no ) {
		echo psb_eg_form( 'approve', array( 'device' => $d['id'] ) ) . '<select name="user">' . psb_eg_user_options( $users, '', '<option value="new">کاربر تازه: ' . esc_html( $d['claimed'] ) . '</option>' ) . '</select> <button class="button button-primary">تأیید</button></form>'; // phpcs:ignore
		if ( $no ) {
			echo psb_eg_btn( 'pending', 'برگرداندن به انتظار', array( 'device' => $d['id'] ) ) . psb_eg_btn( 'delete', 'حذف', array( 'device' => $d['id'] ), 'button-link psb-eg-del', 'دستگاه از فهرست حذف شود؟ اگر برنامه روی آن دوباره باز شود، درخواست تازه می‌فرستد.' ); // phpcs:ignore
		} else {
			echo psb_eg_btn( 'reject', 'رد', array( 'device' => $d['id'] ) ); // phpcs:ignore
		}
	} else {
		echo psb_eg_form( 'rename', array( 'device' => $d['id'] ) ) . '<input class="psb-eg-in" name="name" value="' . esc_attr( $d['name'] ) . '" aria-label="اسم دستگاه"> <button class="button">ذخیرهٔ اسم</button></form>'; // phpcs:ignore
		if ( count( $users ) > 1 ) {
			echo psb_eg_form( 'assign', array( 'device' => $d['id'] ) ) . '<select name="user" aria-label="کاربر" onchange="if(confirm(\'دستگاه به کاربر انتخاب‌شده منتقل شود؟\'))this.form.submit();else this.value=\'' . esc_attr( $d['user'] ) . '\'">' . psb_eg_user_options( $users, $d['user'] ) . '</select></form>'; // phpcs:ignore
		}
		echo 'active' === $d['status'] ? psb_eg_btn( 'revoke', 'قطع', array( 'device' => $d['id'] ), 'button', 'دسترسی این دستگاه قطع شود؟' ) : psb_eg_btn( 'approve', 'وصل دوباره', array( 'device' => $d['id'], 'user' => $d['user'] ?: 'new' ) ); // phpcs:ignore
		echo psb_eg_btn( 'delete', 'حذف', array( 'device' => $d['id'] ), 'button-link psb-eg-del', 'دستگاه از فهرست حذف شود؟ اگر برنامه روی آن دوباره باز شود، درخواست تازه می‌فرستد.' ); // phpcs:ignore
	}
	echo '</div></div>';
}

function psb_eg_admin_css() {
	return '<style>
.psb-eg-f{display:inline-flex;gap:6px;align-items:center;margin:0}
.psb-eg-in{width:160px}
.psb-eg-dev{display:flex;justify-content:space-between;gap:16px;align-items:center;padding:12px 0;border-top:1px solid #F1F3F6;flex-wrap:wrap}
.psb-eg-dev:first-child{border-top:0;padding-top:0}
.psb-eg-dev-main{min-width:240px;flex:1}
.psb-eg-dev-head{display:flex;align-items:center;gap:8px;font-size:14px}
.psb-eg-dev-sub{font-size:12.5px;color:#525C6B;margin-top:3px;line-height:1.8}
.psb-eg-dev-meta{font-size:11.5px;color:#9AA3AF;text-align:right}
.psb-eg-dev-act{display:flex;gap:6px;flex-wrap:wrap;align-items:center;justify-content:flex-end}
.psb-ui .psb-eg-del{color:#B91C1C;border:0;background:none;min-height:auto;padding:0 6px}
.psb-eg-modes{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.psb-eg-modes form{display:block}
.psb-eg-mode{width:100%;text-align:right;background:#fff;border:1px solid #D9DEE5;border-radius:8px;padding:10px 12px;cursor:pointer;font:inherit;color:#14171C}
.psb-eg-mode:hover{border-color:#14171C}
.psb-eg-mode b{display:flex;align-items:center;gap:6px;font-size:13.5px}
.psb-eg-mode small{display:block;color:#525C6B;font-size:12px;line-height:1.8;margin-top:3px}
.psb-eg-mode.is-cur{border-color:#14171C;box-shadow:0 0 0 1px #14171C;cursor:default}
.psb-eg-users{width:100%}
.psb-eg-user{display:flex;justify-content:space-between;gap:12px;align-items:center;padding:12px 0;border-top:1px solid #F1F3F6;flex-wrap:wrap}
.psb-eg-user:first-child{border-top:0;padding-top:0}
.psb-eg-user-main b{font-size:14px}
.psb-eg-user-main small{display:block;color:#525C6B;font-size:12px}
.psb-eg-chips{display:flex;gap:4px;align-items:center;flex-wrap:wrap;margin-top:4px}
.psb-eg-report{white-space:pre-wrap;font-family:inherit;background:#F8F9FB;padding:14px;border-radius:6px;margin:0;font-size:13px;line-height:2}
.psb-eg-log{max-height:520px;overflow:auto}
.psb-ui-body form>div.psb-ui-field:first-of-type{border-top:0;padding-top:2px}
.psb-eg-add{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:14px;padding-top:14px;border-top:1px solid #EEF1F4}
@media (max-width:900px){.psb-eg-modes{grid-template-columns:1fr}.psb-eg-dev-act{justify-content:flex-start}}
</style>';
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
	$listed  = array_filter( $devices, static function ( $d ) { return ! in_array( $d['status'], array( 'pending', 'rejected' ), true ); } );
	$no      = array_filter( $devices, static function ( $d ) { return 'rejected' === $d['status']; } );
	$today   = psb_eg_activity();
	$bots    = array_filter( array_keys( PSB_EG_CHANNELS ), 'psb_eg_bot_cfg' );
	$admins  = array_filter( psb_eg_admins(), static function ( $u ) { return array_filter( (array) $u['chats'] ); } );
	$base    = admin_url( 'edit.php?post_type=' . PSB_RFQ_CPT . '&page=psb-est-guard' );
	$tabs    = array(
		'overview' => array( 'نمای کلی', $pending ? count( $pending ) : '', 'warn' ),
		'devices'  => array( 'دستگاه‌ها', count( $listed ) ),
		'users'    => array( 'کاربران و بات', count( $users ) ),
		'report'   => array( 'گزارش کار' ),
		'log'      => array( 'رویدادها' ),
		'settings' => array( 'تنظیمات' ),
	);
	$tab = sanitize_key( wp_unslash( $_GET['tab'] ?? 'overview' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$tab = isset( $tabs[ $tab ] ) ? $tab : 'overview';

	psb_ui_open(
		'امنیت برنامه برآورد',
		'چه کسی، روی کدام کامپیوتر و روی چه پروژه‌ای با برنامه برآورد کار می‌کند. کامپیوتر تازه با تأیید مدیر (در بات یا همین صفحه) مجاز می‌شود و تا ' . psb_eg_fa( $s['offline_days'] ) . ' روز بدون اینترنت هم کار می‌کند.',
		psb_ui_pill( psb_eg_mode_label( $mode ), 'off' === $mode ? 'warn' : 'ok' ) . ' <a class="button" href="' . esc_url( add_query_arg( 'tab', $tab, $base ) ) . '">' . psb_ui_icon( 'clock' ) . 'تازه‌سازی</a>'
	);
	echo psb_eg_admin_css(); // phpcs:ignore
	if ( $msg ) {
		echo psb_ui_note( $msg[1], $msg[0], 'ok' === $msg[0] ? 'check' : 'clock' ); // phpcs:ignore
	}
	if ( $forced ) {
		echo psb_ui_note( 'سیستم با کلید اضطراری <code>PSB_EST_GUARD_DISABLE</code> در wp-config.php خاموش است. تا آن خط برداشته نشود، تغییر وضعیت در این صفحه اثری ندارد.', 'warn', 'clock' ); // phpcs:ignore
	}
	if ( ! $bots ) {
		echo psb_ui_note( 'بات بله یا تلگرام تنظیم نشده است («تنظیمات ← بات‌ها»). تأیید دستگاه‌ها از همین صفحه هم ممکن است.', 'warn', 'chat' ); // phpcs:ignore
	} elseif ( ! $admins && 'off' !== $mode ) {
		echo psb_ui_note( 'هنوز هیچ مدیری به بات وصل نیست؛ درخواست‌ها و گزارش روزانه به جایی فرستاده نمی‌شود («کاربران و بات ← کد اتصال»).', 'warn', 'chat' ); // phpcs:ignore
	}
	psb_ui_tabs( $tabs, $tab, $base );

	switch ( $tab ) {
		case 'overview':
			psb_ui_tiles(
				array(
					array( 'آنلاین الان', psb_eg_fa( count( $online ) ), $online ? 'ok' : null, implode( '، ', array_unique( array_map( static function ( $d ) { return psb_eg_user_name( $d['user'] ); }, $online ) ) ) ),
					array( 'دستگاه‌های مجاز', psb_eg_fa( count( $active ) ), null, '', add_query_arg( 'tab', 'devices', $base ) ),
					array( 'در انتظار تأیید', psb_eg_fa( count( $pending ) ), $pending ? 'warn' : null ),
					array( 'کار امروز', psb_eg_minutes( array_sum( array_column( $today, 'min' ) ) ), null, '', add_query_arg( 'tab', 'report', $base ) ),
				)
			);
			if ( $pending ) {
				psb_ui_card_open( '', 'درخواست‌های تأیید', 'کامپیوترهای تازه‌ای که برنامه روی آن‌ها باز شده است. دستگاه را به کاربر موجود بدهید یا با نام واردشده کاربر تازه بسازید.', 'eg-pending', psb_ui_pill( psb_eg_fa( count( $pending ) ), 'warn' ) );
				foreach ( $pending as $d ) {
					psb_eg_device_row( $d, $users, true );
				}
				psb_ui_card_close();
			}
			psb_ui_card_open( '', 'آنلاین الان', 'دستگاه‌هایی که در ۲۰ دقیقهٔ اخیر خبر داده‌اند، با پروژه‌ای که باز است.', 'eg-online' );
			if ( ! $online ) {
				echo '<p class="muted">الان کسی با برنامه کار نمی‌کند.</p>';
			} else {
				echo '<table class="psb-ui-tbl"><tr><th>کاربر</th><th>دستگاه</th><th>پروژه</th><th>آخرین خبر</th><th>کار امروز</th></tr>';
				foreach ( $online as $d ) {
					echo '<tr><td><b>' . esc_html( psb_eg_user_name( $d['user'] ) ) . '</b></td><td>' . esc_html( $d['name'] ) . '</td><td>' . esc_html( $d['project'] ?: '—' ) . '</td><td>' . esc_html( psb_eg_ago( $d['last_seen'] ) ) . '</td><td>' . esc_html( psb_eg_minutes( $today[ $d['id'] ]['min'] ?? 0 ) ) . '</td></tr>';
				}
				echo '</table>';
			}
			psb_ui_card_close();
			$modes = array(
				'off'     => array( 'خاموش', 'برنامه مثل قبل بدون هیچ بررسی کار می‌کند و چیزی ثبت نمی‌شود.', 'warn' ),
				'observe' => array( 'فقط دیدن', 'دستگاه‌ها، تأیید، آنلاین‌ها و گزارش کار می‌کند؛ برنامه هیچ‌وقت قفل نمی‌شود.', 'ok' ),
				'enforce' => array( 'قفل فعال', 'برنامه روی دستگاه تأییدنشده یا قطع‌شده باز نمی‌شود.', 'bad' ),
			);
			psb_ui_card_open( '', 'وضعیت سیستم', 'همین کار از بات (دکمهٔ «وضعیت») و پنل موبایل هم شدنی است.', 'eg-mode' );
			echo '<div class="psb-eg-modes">';
			foreach ( $modes as $m => $info ) {
				$cur = $m === $s['mode'];
				echo psb_eg_form( 'mode', array( 'mode' => $m ), '' ) . '<button type="submit" class="psb-eg-mode' . ( $cur ? ' is-cur' : '' ) . '"' . ( $cur ? ' disabled' : '' ) . ( 'enforce' === $m && ! $cur ? ' onclick="return confirm(\'با قفل فعال، برنامه روی هر دستگاه تأییدنشده بسته می‌شود. ادامه می‌دهید؟\')"' : '' ) . '><b><i class="psb-ui-dot' . ( $cur ? ' is-' . $info[2] : '' ) . '"></i>' . esc_html( $info[0] ) . ( $cur ? ' ' . psb_ui_pill( 'فعلی' ) : '' ) . '</b><small>' . esc_html( $info[1] ) . '</small></button></form>'; // phpcs:ignore
			}
			echo '</div>';
			echo '<details class="psb-ui-how"><summary>خاموش‌کردن اضطراری وقتی داشبورد باز نمی‌شود</summary><p style="font-size:12.5px;line-height:2">در فایل wp-config.php این خط را اضافه کنید:<br><code dir="ltr">define( \'PSB_EST_GUARD_DISABLE\', true );</code><br>برنامه در اولین اتصال قفل را برمی‌دارد.</p></details>';
			psb_ui_card_close();
			break;

		case 'devices':
			psb_ui_card_open( '', 'دستگاه‌ها', 'هر کاربر حداکثر ' . psb_eg_fa( $s['max_devices'] ) . ' دستگاه مجاز دارد. با فهرست کاربر، دستگاه به کاربر دیگری منتقل می‌شود. «قطع» در حالت قفل، برنامهٔ آن دستگاه را در اتصال بعدی می‌بندد.', 'eg-devices' );
			if ( $pending ) {
				echo psb_ui_note( psb_eg_fa( count( $pending ) ) . ' دستگاه در انتظار تأیید است؛ در «نمای کلی» تأییدش کنید.', 'warn', 'clock' ); // phpcs:ignore
			}
			if ( ! $listed ) {
				echo '<p class="muted">هنوز دستگاهی تأیید نشده است.</p>';
			}
			foreach ( $listed as $d ) {
				psb_eg_device_row( $d, $users );
			}
			psb_ui_card_close();
			if ( $no ) {
				psb_ui_card_open( '', 'درخواست‌های ردشده', 'اگر دستگاهی به‌اشتباه رد شده است، همین‌جا تأییدش کنید یا آن را به فهرست انتظار برگردانید. دستگاه حذف‌شده با باز شدن دوبارهٔ برنامه درخواست تازه می‌فرستد.', 'eg-rejected', psb_ui_pill( psb_eg_fa( count( $no ) ) ) );
				foreach ( $no as $d ) {
					psb_eg_device_row( $d, $users );
				}
				psb_ui_card_close();
			}
			break;

		case 'users':
			psb_ui_card_open( '', 'کاربران', '<b>مدیر</b>: درخواست دستگاه تازه و گزارش روزانه را در بات می‌گیرد و می‌تواند تأیید، قطع، تغییر اسم و تغییر وضعیت کند (چند مدیر هم‌زمان؛ هر کدام زودتر جواب دهد). <b>کاربر</b>: فقط کد ورود و فهرست دستگاه‌های خودش را می‌گیرد.', 'eg-users' );
			echo '<div class="psb-eg-users">';
			foreach ( $users as $u ) {
				$chips = '';
				foreach ( PSB_EG_CHANNELS as $ch => $label ) {
					$chips .= ! empty( $u['chats'][ $ch ] ) ? psb_ui_pill( $label . ' ✓', 'ok' ) . psb_eg_btn( 'unlink', '×', array( 'user' => $u['id'], 'ch' => $ch ), 'button-link', 'اتصال ' . $label . ' برداشته شود؟' ) : psb_ui_pill( $label . ': وصل نیست' );
				}
				echo '<div class="psb-eg-user"><div class="psb-eg-user-main"><b>' . esc_html( $u['name'] ) . '</b> ' . psb_ui_pill( 'admin' === $u['role'] ? 'مدیر' : 'کاربر' ) . '<small>' . esc_html( psb_eg_fa( count( psb_eg_user_devices( $u['id'] ) ) ) ) . ' دستگاه مجاز</small><div class="psb-eg-chips">' . $chips . '</div></div><div class="psb-eg-dev-act">'; // phpcs:ignore
				echo psb_eg_btn( 'link', 'کد اتصال بات', array( 'user' => $u['id'] ) ) . psb_eg_btn( 'code', 'کد ورود', array( 'user' => $u['id'] ) ) . psb_eg_btn( 'role', 'admin' === $u['role'] ? 'کاربر عادی شود' : 'مدیر شود', array( 'user' => $u['id'] ) ) . psb_eg_btn( 'del_user', 'حذف', array( 'user' => $u['id'] ), 'button-link psb-eg-del', 'کاربر حذف و همهٔ دستگاه‌هایش قطع شود؟' ); // phpcs:ignore
				echo '</div></div>';
			}
			if ( ! $users ) {
				echo '<p class="muted">هنوز کاربری ثبت نشده است.</p>';
			}
			echo '</div>';
			echo psb_eg_form( 'add_user', array(), 'psb-eg-add' ) . '<input name="name" placeholder="نام کامل (مثلاً کوروش محمدپور)" required class="regular-text"> <select name="role"><option value="admin">مدیر</option><option value="user">کاربر</option></select> <button class="button button-primary">افزودن کاربر</button></form>'; // phpcs:ignore
			psb_ui_card_close();
			psb_ui_card_open( '', 'وصل‌کردن بات', '', 'eg-link' );
			psb_ui_steps(
				array(
					array( 'کد اتصال', 'جلوی نام کاربر «کد اتصال بات» را بزنید. کد دو روز اعتبار دارد و یک بار در بله و یک بار در تلگرام کار می‌کند.' ),
					array( 'فرستادن در بات', 'همان کد را در بات امنیت بفرستید (یا پیوند «باز کردن در بله / تلگرام» را بزنید).' ),
					array( 'کد ورود', 'برای دستگاه تازه بدون انتظار تأیید: «کد ورود» (۱۰ دقیقه) را در برنامه وارد کنید.' ),
				)
			);
			psb_ui_card_close();
			break;

		case 'report':
			psb_ui_card_open( '', 'گزارش امروز', 'زمان باز بودن برنامه روی دستگاه‌های مجاز، پروژه‌ها و تعداد برآورد، پیش‌فاکتور و نقشه.', 'eg-today', psb_eg_btn( 'report_now', 'فرستادن به بات' ) );
			echo '<pre class="psb-eg-report">' . esc_html( psb_eg_report_text( psb_eg_today() ) ) . '</pre>';
			psb_ui_card_close();
			$all = psb_eg_get( 'psb_eg_activity' );
			krsort( $all );
			unset( $all[ psb_eg_today() ] );
			psb_ui_card_open( '', 'روزهای پیش', 'تا ' . psb_eg_fa( PSB_EG_KEEP_DAYS ) . ' روز نگه داشته می‌شود.', 'eg-days' );
			if ( ! $all ) {
				echo '<p class="muted">هنوز روز دیگری ثبت نشده است.</p>';
			} else {
				echo '<table class="psb-ui-tbl"><tr><th>روز</th><th>کار</th><th>کاربران</th><th>پروژه‌ها</th><th>خروجی‌ها</th></tr>';
				foreach ( array_slice( $all, 0, 30, true ) as $day => $a ) {
					$who = array();
					$pr  = array();
					foreach ( $a as $dev_id => $x ) {
						$dd    = psb_eg_device( $dev_id );
						$who[] = $dd ? psb_eg_user_name( $dd['user'] ) : '—';
						$pr    = array_merge( $pr, array_keys( $x['projects'] ) );
					}
					$outs = psb_eg_fa( array_sum( array_column( $a, 'est' ) ) ) . ' برآورد · ' . psb_eg_fa( array_sum( array_column( $a, 'quote' ) ) ) . ' پیش‌فاکتور · ' . psb_eg_fa( array_sum( array_column( $a, 'draw' ) ) ) . ' نقشه';
					echo '<tr><td>' . esc_html( psb_eg_day_label( $day ) ) . '</td><td>' . esc_html( psb_eg_minutes( array_sum( array_column( $a, 'min' ) ) ) ) . '</td><td>' . esc_html( implode( '، ', array_unique( $who ) ) ) . '</td><td>' . esc_html( implode( '، ', array_slice( array_unique( $pr ), 0, 8 ) ) ) . '</td><td class="muted">' . esc_html( $outs ) . '</td></tr>';
				}
				echo '</table>';
			}
			psb_ui_card_close();
			break;

		case 'log':
			psb_ui_card_open( '', 'رویدادها', 'تأییدها، قطع‌ها، انتقال‌ها، تغییر وضعیت، دستگاه‌های تازه و تلاش‌های جعلی (۵۰۰ رویداد آخر).', 'eg-log' );
			$log = array_slice( psb_eg_get( 'psb_eg_log' ), 0, 200 );
			if ( ! $log ) {
				echo '<p class="muted">هنوز رویدادی ثبت نشده است.</p>';
			} else {
				echo '<div class="psb-eg-log"><table class="psb-ui-tbl">';
				foreach ( $log as $e ) {
					echo '<tr><td style="white-space:nowrap;width:1%" class="muted">' . esc_html( psb_eg_ago( $e['t'] ) ) . '</td><td>' . ( 'forged' === $e['kind'] ? psb_ui_pill( 'رد شد', 'bad' ) . ' ' : '' ) . esc_html( $e['text'] ) . '</td></tr>'; // phpcs:ignore
				}
				echo '</table></div>';
			}
			psb_ui_card_close();
			break;

		case 'settings':
			psb_ui_card_open( 1, 'عمومی', 'دسترسی هر دستگاه و فاصلهٔ خبر برنامه.', 'eg-general' );
			echo psb_eg_form( 'settings', array( 'part' => 'general' ), '' ); // phpcs:ignore
			psb_ui_field( 'مهلت بدون اینترنت', '<input type="number" min="1" max="60" name="offline_days" value="' . (int) $s['offline_days'] . '"> روز', 'دستگاه مجاز تا این مدت بدون اتصال به سایت کار می‌کند؛ بعد یک بار اتصال لازم است.' );
			psb_ui_field( 'سقف دستگاه هر نفر', '<input type="number" min="1" max="10" name="max_devices" value="' . (int) $s['max_devices'] . '">' );
			psb_ui_field( 'فاصلهٔ خبر برنامه', '<input type="number" min="1" max="30" name="beat_min" value="' . (int) $s['beat_min'] . '"> دقیقه', 'برنامهٔ باز هر چند دقیقه یک خبر کوتاه (پروژه و شمار خروجی‌ها) می‌فرستد. پیشنهاد: ۵ تا ۱۰ دقیقه (دستگاهی که ۲۰ دقیقه خبر نداده آنلاین حساب نمی‌شود).' );
			echo '<p><button class="button button-primary">ذخیره</button></p></form>';
			psb_ui_card_close();

			psb_ui_card_open( 2, 'گزارش روزانه', 'گزارش کار هر روز در بات به همهٔ مدیران فرستاده می‌شود.', 'eg-report-set' );
			echo psb_eg_form( 'settings', array( 'part' => 'report' ), '' ); // phpcs:ignore
			psb_ui_field( 'فرستادن گزارش', psb_ui_switch( 'report', $s['report'], 'روشن' ) );
			psb_ui_field( 'ساعت فرستادن', '<input type="number" min="0" max="23" name="report_hour" value="' . (int) $s['report_hour'] . '">', 'به وقت ایران؛ در اولین اجرای زمان‌بند سایت بعد از این ساعت.' );
			echo '<p><button class="button button-primary">ذخیره</button></p></form>';
			psb_ui_card_close();

			psb_ui_card_open( 3, 'بات‌ها', 'بات فقط در چت خصوصی کاربران وصل‌شده کار می‌کند؛ گروه‌ها و کانال‌ها جواب نمی‌گیرند.', 'eg-bots' );
			echo psb_eg_form( 'settings', array( 'part' => 'bots' ), '' ); // phpcs:ignore
			foreach ( PSB_EG_CHANNELS as $ch => $label ) {
				$own = psb_eg_own_bots()[ $ch ];
				$on  = '' !== $own['token'];
				psb_ui_field(
					'بات ' . $label,
					psb_ui_switch( 'channels[' . $ch . ']', ! empty( $s['channels'][ $ch ] ), 'استفاده شود' ) . '<div style="margin-top:8px"><label><input type="radio" name="bots[' . $ch . '][mode]" value="own"' . checked( $on, true, false ) . '> بات جداگانهٔ امنیت (پیشنهادی)</label> &nbsp; <label><input type="radio" name="bots[' . $ch . '][mode]" value="rfq"' . checked( $on, false, false ) . '> همان بات استعلام‌ها</label></div>'
					. '<div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap"><input type="password" autocomplete="off" dir="ltr" class="regular-text" name="bots[' . $ch . '][token]" placeholder="' . esc_attr( $on ? 'ذخیره شده ••••' . substr( $own['token'], -4 ) . ' — برای تغییر، توکن تازه' : 'توکن بات تازه' ) . '"> '
					. '<input type="url" dir="ltr" class="regular-text" name="bots[' . $ch . '][base]" value="' . esc_attr( $own['base'] ) . '" placeholder="API base (اختیاری)"></div>',
					'بات را در ' . ( 'bale' === $ch ? '«BotFather» بله' : '@BotFather تلگرام' ) . ' بسازید. بعد از عوض‌کردن بات، هر کاربر یک بار در بات تازه «شروع» را بزند' . ( 'telegram' === $ch ? '؛ رلهٔ تلگرام از تنظیمات استعلام‌ها استفاده می‌شود' : '' ) . ' و وب‌هوک را دوباره فعال کنید.'
				);
			}
			psb_ui_field( 'دریافت پیام بات', '<span class="psb-ui-seg"><label><input type="radio" name="inbound" value="webhook"' . checked( $s['inbound'], 'webhook', false ) . '><span>وب‌هوک (فوری)</span></label><label><input type="radio" name="inbound" value="poll"' . checked( $s['inbound'], 'poll', false ) . '><span>سرکشی دوره‌ای</span></label></span>', 'با وب‌هوک دکمه‌های بات فوری کار می‌کنند. بدون آن، پیام‌ها هر چند دقیقه و هر بار که برنامه یا این صفحه باز شود خوانده می‌شوند.' );
			echo '<p><button class="button button-primary">ذخیره</button></p></form>';
			if ( $bots ) {
				echo '<div class="psb-ui-sub">وضعیت وب‌هوک</div>';
				foreach ( $bots as $ch ) {
					$info = psb_eg_hook_info( $ch );
					psb_ui_field(
						PSB_EG_CHANNELS[ $ch ],
						'<div class="psb-ui-inline">' . psb_ui_pill( $info[1], $info[0] ? 'ok' : 'warn' ) . ( 'webhook' === $s['inbound'] ? psb_eg_btn( 'hook_on', $info[0] ? 'تنظیم دوباره' : 'فعال‌کردن وب‌هوک', array( 'ch' => $ch ) ) : '' ) . ( $info[0] ? psb_eg_btn( 'hook_off', 'برداشتن', array( 'ch' => $ch ) ) : '' ) . '</div>'
					);
				}
				psb_ui_field( 'خواندن پیام‌ها', psb_eg_btn( 'poll', 'همین حالا بخوان' ) );
			}
			psb_ui_card_close();

			psb_ui_card_open( 4, 'کلید امضای مجوزها', 'برنامه مجوز هر دستگاه را با این کلید عمومی بررسی می‌کند؛ کلید خصوصی فقط روی سایت است.', 'eg-keys' );
			$pk = psb_eg_public_key();
			psb_ui_field( 'کلید عمومی', '<code dir="ltr" style="word-break:break-all">' . esc_html( $pk ?: 'libsodium در دسترس نیست' ) . '</code>' );
			psb_ui_field( 'کلید تازه', psb_eg_btn( 'renew_keys', 'ساخت کلید امضای تازه', array(), 'button', 'همهٔ مجوزهای فعلی بی‌اعتبار می‌شوند و هر برنامه باید یک بار به سایت وصل شود. ادامه؟' ), 'فقط اگر فکر می‌کنید کلید لو رفته است.' );
			psb_ui_card_close();
			break;
	}
	psb_ui_close();
}
