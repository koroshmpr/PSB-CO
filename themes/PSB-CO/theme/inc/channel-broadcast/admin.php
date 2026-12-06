<?php
/**
 * Channel broadcast — dashboard: settings screen (نوشته‌ها ← انتشار در کانال‌ها), the «انتشار در کانال‌ها» box on
 * the post editor, and a status column in the posts list.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		add_submenu_page( 'edit.php', 'انتشار در کانال‌های بله و تلگرام', 'انتشار در کانال‌ها', 'manage_options', PSB_BC_PAGE, 'psb_bc_settings_page' );
	}
);

/** Flash message for the next screen. */
function psb_bc_flash( $msg = null, $ok = true ) {
	$key = 'psb_bc_msg_' . get_current_user_id();
	if ( null === $msg ) {
		$m = get_transient( $key );
		delete_transient( $key );
		return $m;
	}
	set_transient( $key, array( $ok, $msg ), 120 );
}

/* -------------------------------------------------------------------------
 * Settings: save + actions
 * ---------------------------------------------------------------------- */

add_action(
	'admin_post_psb_bc_settings',
	static function () {
		check_admin_referer( 'psb_bc_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		$in  = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore
		$in['_form'] = 1;
		$s = psb_bc_sanitize_settings( $in );
		psb_bc_save_settings( $s );
		$bin  = isset( $_POST['bots'] ) && is_array( $_POST['bots'] ) ? wp_unslash( $_POST['bots'] ) : array(); // phpcs:ignore
		$bots = psb_bc_own_bots();
		foreach ( array_keys( psb_bc_networks() ) as $net ) {
			if ( ! isset( $bin[ $net ] ) || ! is_array( $bin[ $net ] ) ) {
				continue;
			}
			$b = $bin[ $net ];
			if ( 'own' === ( $b['mode'] ?? '' ) ) {
				$tok = preg_replace( '/\s+/', '', (string) ( $b['token'] ?? '' ) );
				if ( '' !== $tok && preg_match( '/^[A-Za-z0-9:_\-]{20,200}$/', $tok ) ) {
					$bots[ $net ]['token'] = $tok;
				}
				$base                 = esc_url_raw( trim( (string) ( $b['base'] ?? '' ) ), array( 'https', 'http' ) );
				$bots[ $net ]['base'] = $base ? untrailingslashit( $base ) : '';
			} else {
				$bots[ $net ] = array( 'token' => '', 'base' => '' );
			}
		}
		update_option( 'psb_bc_bots', $bots, false );
		$msg = array( true, 'تنظیمات ذخیره شد.' );

		$do = isset( $_POST['do'] ) ? sanitize_text_field( wp_unslash( $_POST['do'] ) ) : '';
		if ( 0 === strpos( $do, 'bot:' ) && isset( psb_bc_networks()[ substr( $do, 4 ) ] ) ) {
			$net = substr( $do, 4 );
			$cfg = psb_bc_bot_cfg( $net );
			if ( empty( $cfg['token'] ) ) {
				$msg = array( false, 'توکنی برای ربات ' . psb_bc_networks()[ $net ] . ' وجود ندارد.' );
			} else {
				psb_rfq_reset_breaker( psb_rfq_bot_base( $net, $cfg ) );
				$r   = psb_rfq_bot_call( $net, $cfg, 'getMe', array() );
				$msg = $r[0] ? array( true, 'ربات ' . psb_bc_networks()[ $net ] . ' متصل است: @' . ( $r[2]['result']['username'] ?? '?' ) . ( psb_bc_uses_own_bot( $net ) ? ' (ربات جداگانه انتشار)' : ' (ربات استعلام‌ها)' ) ) : array( false, 'ربات پاسخ نداد: ' . $r[1] );
			}
		} elseif ( 0 === strpos( $do, 'check:' ) ) {
			$c   = psb_bc_channel( substr( $do, 6 ) );
			$r   = $c ? psb_bc_check_channel( $c ) : array( false, 'کانال پیدا نشد؛ ابتدا ذخیره کنید.' );
			$msg = array( $r[0], ( $c ? $c['name'] . ': ' : '' ) . $r[1] );
		} elseif ( 0 === strpos( $do, 'preview:' ) ) {
			$net = substr( $do, 8 );
			$pid = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
			$r   = $pid && isset( psb_bc_networks()[ $net ] ) ? psb_bc_preview( $pid, $net ) : array( false, 'یک مقاله انتخاب کنید.' );
			$msg = array( $r[0], $r[1] );
		} elseif ( 'send' === $do ) {
			$pid = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
			$why = $pid ? psb_bc_blocked_reason( $pid ) : 'یک مقاله انتخاب کنید.';
			if ( $why ) {
				$msg = array( false, $why );
			} else {
				$log = psb_bc_dispatch( $pid, null, true );
				$ok  = $log && count( array_filter( wp_list_pluck( $log, 'ok' ) ) ) === count( $log );
				$msg = array( $ok, '«' . get_the_title( $pid ) . '»: ' . implode( ' | ', array_map( static function ( $l ) {
					return ( $l['name'] ?? '' ) . ' ← ' . $l['msg'];
				}, $log ) ) );
			}
		} elseif ( 'q_build' === $do ) {
			$msg = array( true, 'صف ساخته شد: ' . psb_bc_n( psb_bc_backlog_build() ) . ' مقاله منتشرشده که هنوز به کانال‌ها ارسال نشده‌اند. برای شروع ارسال تدریجی، «شروع ارسال تدریجی» را بزنید.' );
		} elseif ( 'q_start' === $do ) {
			if ( ! psb_bc_active_channels() ) {
				$msg = array( false, 'هیچ کانال فعالی با ربات متصل وجود ندارد.' );
			} else {
				if ( ! psb_bc_backlog() ) {
					psb_bc_backlog_build();
				}
				psb_bc_drip_set( true );
				$next = psb_bc_drip_next();
				$msg  = array( true, 'ارسال تدریجی شروع شد. اولین ارسال: ' . ( $next ? psb_bc_when( $next ) : '—' ) );
			}
		} elseif ( 'q_stop' === $do ) {
			psb_bc_drip_set( false );
			$msg = array( true, 'ارسال تدریجی متوقف شد؛ صف باقی است و با «شروع» ادامه می‌یابد.' );
		} elseif ( 'q_clear' === $do ) {
			psb_bc_drip_set( false );
			update_option( 'psb_bc_backlog', array(), false );
			$msg = array( true, 'صف خالی شد.' );
		}
		psb_bc_flash( $msg[1], $msg[0] );
		wp_safe_redirect( psb_bc_settings_url() );
		exit;
	}
);

/** Recent published posts for the «send / preview» select. */
function psb_bc_recent_posts( $n = 30 ) {
	return get_posts(
		array(
			'post_type'      => psb_bc_settings()['types'] ? psb_bc_settings()['types'] : array( 'post' ),
			'post_status'    => 'publish',
			'posts_per_page' => $n,
			'no_found_rows'  => true,
		)
	);
}

/* -------------------------------------------------------------------------
 * Settings screen
 * ---------------------------------------------------------------------- */

function psb_bc_settings_page() {
	$s    = psb_bc_settings( true );
	$nets = psb_bc_networks();
	$rfq  = function_exists( 'psb_rfq_settings_url' ) ? psb_rfq_settings_url( 'psb-rfq-channels' ) : admin_url();
	echo '<div class="wrap"><h1>انتشار خودکار مقاله‌ها در کانال‌های بله و تلگرام</h1>';
	$m = psb_bc_flash();
	if ( $m ) {
		echo '<div class="notice notice-' . ( $m[0] ? 'success' : 'error' ) . '"><p>' . esc_html( $m[1] ) . '</p></div>';
	}
	echo '<p>هر مقاله‌ای که منتشر شود (از جمله مقاله‌های زمان‌بندی‌شده، در لحظه انتشار) با تصویر شاخص، عنوان، دو تا سه پاراگراف و دکمه «مطالعه کامل در سایت» در کانال‌های زیر ارسال می‌شود؛ فقط در ساعت‌های مجاز و با فاصله از ارسال قبلی.</p>';

	echo '<details style="max-width:900px;margin-bottom:12px"><summary><b>راهنمای اتصال کانال</b></summary><ol style="margin-top:8px">'
		. '<li>در تلگرام یا بله وارد تنظیمات کانال شوید و ربات استعلام‌ها (همان رباتی که درخواست‌ها را می‌فرستد) را به‌عنوان <b>مدیر (ادمین)</b> با اجازه «ارسال پیام» اضافه کنید.</li>'
		. '<li>شناسه کانال را وارد کنید: برای کانال عمومی <code dir="ltr">@username</code> یا نشانی آن (<code dir="ltr">t.me/username</code> / <code dir="ltr">ble.ir/username</code>)؛ برای کانال خصوصی شناسه عددی که با <code dir="ltr">-100</code> شروع می‌شود.</li>'
		. '<li>«ذخیره و بررسی اتصال» را بزنید؛ این دکمه چیزی در کانال منتشر نمی‌کند و فقط دسترسی ربات را بررسی می‌کند.</li>'
		. '<li>با «پیش‌نمایش» نمونه پیام یک مقاله را در گروه استعلام‌ها (نه کانال عمومی) ببینید.</li></ol></details>';

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="psb_bc_settings">';
	wp_nonce_field( 'psb_bc_settings' );

	// Bots.
	$own = psb_bc_own_bots();
	echo '<h2>ربات ارسال</h2><table class="widefat striped" style="max-width:1100px"><tbody>';
	foreach ( $nets as $net => $label ) {
		$rfq_cfg = psb_rfq_channels()[ $net ] ?? array();
		$uses    = '' !== $own[ $net ]['token'];
		$n       = 'bots[' . $net . ']';
		echo '<tr><td style="width:150px"><b>ربات ' . esc_html( $label ) . '</b></td><td>';
		echo '<label style="display:block"><input type="radio" name="' . esc_attr( $n ) . '[mode]" value="rfq" ' . checked( ! $uses, true, false ) . '> همان ربات استعلام‌ها ' . ( empty( $rfq_cfg['token'] ) ? '<span style="color:#b91c1c">(توکن آن وارد نشده است — <a href="' . esc_url( $rfq ) . '">اتصال بات‌ها</a>)</span>' : '<span style="color:#525C6B">(' . esc_html( psb_bc_mask( $rfq_cfg['token'] ) ) . ')</span>' ) . '</label>';
		echo '<label style="display:block;margin-top:4px"><input type="radio" name="' . esc_attr( $n ) . '[mode]" value="own" ' . checked( $uses, true, false ) . '> ربات جداگانه برای انتشار مقاله‌ها:</label>';
		echo '<div style="margin:4px 24px 0 0"><input type="password" autocomplete="off" dir="ltr" class="regular-text" name="' . esc_attr( $n ) . '[token]" value="" placeholder="' . esc_attr( $uses ? 'ذخیره‌شده ' . psb_bc_mask( $own[ $net ]['token'] ) . ' — خالی = بدون تغییر' : 'توکن ربات (از BotFather' . ( 'bale' === $net ? ' بله' : '' ) . ')' ) . '"> ';
		echo '<input type="url" dir="ltr" class="regular-text" name="' . esc_attr( $n ) . '[base]" value="' . esc_attr( $own[ $net ]['base'] ) . '" placeholder="نشانی API (اختیاری) — خالی = همان نشانی ربات استعلام‌ها"></div>';
		echo '<p style="margin:6px 0 0"><button class="button button-small" name="do" value="bot:' . esc_attr( $net ) . '">ذخیره و بررسی ربات</button></p>';
		echo '</td></tr>';
	}
	echo '</tbody></table><p class="description">توکن ربات جداگانه فقط در پایگاه‌داده سایت نگه‌داری می‌شود و هیچ‌جا به‌طور کامل نمایش داده نمی‌شود. ربات انتخاب‌شده باید مدیر کانال‌های همان پیام‌رسان باشد.</p>';

	// Channels.
	echo '<h2>کانال‌ها</h2><table class="widefat" id="psb-bc-ch" style="max-width:1100px"><thead><tr><th style="width:60px">فعال</th><th style="width:120px">پیام‌رسان</th><th>شناسه کانال</th><th>نام نمایشی</th><th style="width:260px">آخرین ارسال</th><th style="width:170px"></th></tr></thead><tbody>';
	$rows   = $s['channels'];
	$rows[] = array( 'id' => '', 'net' => 'telegram', 'chat' => '', 'name' => '', 'on' => 1 );
	$rows[] = array( 'id' => '', 'net' => 'bale', 'chat' => '', 'name' => '', 'on' => 1 );
	$last   = array();
	foreach ( psb_bc_recent() as $r ) {
		if ( ! isset( $last[ $r['ch'] ] ) ) {
			$last[ $r['ch'] ] = $r;
		}
	}
	foreach ( $rows as $i => $c ) {
		$n = 's[channels][' . $i . ']';
		echo '<tr><td><input type="hidden" name="' . esc_attr( $n ) . '[id]" value="' . esc_attr( $c['id'] ) . '"><input type="checkbox" name="' . esc_attr( $n ) . '[on]" value="1" ' . checked( ! empty( $c['on'] ), true, false ) . '></td>';
		echo '<td><select name="' . esc_attr( $n ) . '[net]">';
		foreach ( $nets as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $c['net'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td><td><input type="text" dir="ltr" class="regular-text" name="' . esc_attr( $n ) . '[chat]" value="' . esc_attr( $c['chat'] ) . '" placeholder="@channel"></td>';
		echo '<td><input type="text" class="regular-text" name="' . esc_attr( $n ) . '[name]" value="' . esc_attr( $c['name'] ) . '" placeholder="مثلاً کانال پارس سوئیچ بورد"></td><td style="font-size:12px">';
		if ( $c['id'] && isset( $last[ $c['id'] ] ) ) {
			$l = $last[ $c['id'] ];
			echo ( $l['ok'] ? '✓ ' : '✗ ' ) . esc_html( wp_html_excerpt( $l['title'], 40, '…' ) ) . '<br><span style="color:#525C6B">' . esc_html( psb_bc_when( $l['t'] ) ) . '</span>' . ( $l['ok'] ? '' : '<br><span style="color:#b91c1c">' . esc_html( wp_html_excerpt( $l['msg'], 120, '…' ) ) . '</span>' );
		} elseif ( $c['id'] ) {
			echo '—';
		} else {
			echo '<span style="color:#525C6B">ردیف جدید (خالی بماند = نادیده)</span>';
		}
		echo '</td><td>';
		if ( $c['id'] ) {
			echo '<button class="button button-small" name="do" value="check:' . esc_attr( $c['id'] ) . '">ذخیره و بررسی اتصال</button>';
			$url = psb_bc_channel_url( $c );
			if ( $url ) {
				echo ' <a class="button button-small" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">کانال</a>';
			}
		}
		echo '</td></tr>';
	}
	echo '</tbody></table><p class="description">برای حذف یک کانال، شناسه آن را پاک کنید و ذخیره کنید. پس از ذخیره، دو ردیف خالی تازه برای افزودن کانال اضافه می‌شود.</p>';

	// Message + timing.
	$cb  = static function ( $k, $label ) use ( $s ) {
		return '<label style="display:block;margin:2px 0"><input type="checkbox" name="s[' . esc_attr( $k ) . ']" value="1" ' . checked( ! empty( $s[ $k ] ), true, false ) . '> ' . esc_html( $label ) . '</label>';
	};
	$num = static function ( $k, $min, $max ) use ( $s ) {
		return '<input type="number" class="small-text" min="' . (int) $min . '" max="' . (int) $max . '" name="s[' . esc_attr( $k ) . ']" value="' . (int) $s[ $k ] . '">';
	};
	$row = static function ( $label, $html, $help = '' ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $html . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>'; // phpcs:ignore
	};
	echo '<h2>زمان ارسال</h2><table class="form-table" role="presentation">';
	$row( 'ارسال خودکار', $cb( 'auto', 'هر مقاله تازه پس از انتشار به کانال‌ها ارسال شود' ) );
	$types = '';
	foreach ( psb_bc_type_choices() as $t => $label ) {
		$types .= '<label style="margin-left:14px"><input type="checkbox" name="s[types][]" value="' . esc_attr( $t ) . '" ' . checked( in_array( $t, $s['types'], true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
	}
	$row( 'نوع محتوا', $types );
	$row( 'ساعت‌های مجاز ارسال', 'از ساعت ' . $num( 'win_start', 0, 23 ) . ' تا ساعت ' . $num( 'win_end', 1, 24 ) . ' (به وقت تهران)', 'مقاله‌ای که بیرون از این بازه منتشر شود، در ابتدای بازه بعدی ارسال می‌شود.' );
	$row( 'فاصله بین دو ارسال', $num( 'gap', 10, 600 ) . ' دقیقه', 'دو پست کانال هیچ‌وقت پشت سر هم ارسال نمی‌شوند.' );
	$row( 'تأخیر پس از انتشار', $num( 'delay', 0, 120 ) . ' دقیقه', 'فرصتی برای اصلاح آخرین لحظه.' );
	echo '</table>';

	echo '<h2>متن پیام</h2><table class="form-table" role="presentation">';
	$row( 'تعداد پاراگراف', $num( 'paras', 1, 4 ) . ' &nbsp; حداکثر ' . $num( 'max', 300, 3500 ) . ' نویسه', 'پاراگراف اول از «چکیده» مقاله و بقیه از ابتدای متن برداشته می‌شود و در پایان جمله بریده می‌شود. برای هر مقاله می‌توان متن اختصاصی هم نوشت (جعبه «انتشار در کانال‌ها» در صفحه ویرایش مقاله).' );
	$row( 'اجزای پیام', $cb( 'photo', 'تصویر شاخص مقاله همراه پیام ارسال شود' ) . $cb( 'link_line', 'پیوند متنی «ادامه مطلب» زیر متن (برای پیش‌نمایش وب کانال و جست‌وجو)' ) . $cb( 'tags', 'هشتگ سری و دسته مقاله' ) . $cb( 'utm', 'برچسب UTM روی دکمه‌ها (برای دیدن ورودی کانال‌ها در آمار)' ) );
	$row( 'دکمه اصلی', '<input type="text" class="regular-text" name="s[btn]" value="' . esc_attr( $s['btn'] ) . '">' );
	$row( 'دکمه دوم', $cb( 'btn2_on', 'نمایش دکمه دوم' ) . '<input type="text" class="regular-text" name="s[btn2]" value="' . esc_attr( $s['btn2'] ) . '"> <input type="url" dir="ltr" class="regular-text" name="s[btn2_url]" value="' . esc_attr( $s['btn2_url'] ) . '">' );
	$row( 'امضای پایان پیام', '<textarea name="s[footer]" rows="2" class="large-text">' . esc_textarea( $s['footer'] ) . '</textarea>' );
	echo '</table><p class="submit"><button class="button button-primary" name="do" value="save">ذخیره تنظیمات</button></p>';

	// Send / preview one article.
	$posts = psb_bc_recent_posts();
	echo '<h2>ارسال یا پیش‌نمایش یک مقاله</h2><p><select name="post" style="max-width:520px"><option value="">— انتخاب مقاله —</option>';
	foreach ( $posts as $p ) {
		$st = psb_bc_status_labels()[ psb_bc_post_status( $p->ID ) ];
		echo '<option value="' . (int) $p->ID . '">' . esc_html( wp_html_excerpt( get_the_title( $p ), 70, '…' ) . ' — ' . $st ) . '</option>';
	}
	echo '</select></p><p>';
	foreach ( $nets as $net => $label ) {
		echo '<button class="button" name="do" value="preview:' . esc_attr( $net ) . '">پیش‌نمایش در گروه استعلام‌های ' . esc_html( $label ) . '</button> ';
	}
	echo '<button class="button button-primary" name="do" value="send" onclick="return confirm(\'این مقاله همین حالا در همه کانال‌های فعال منتشر شود؟\')">ارسال همین حالا به همه کانال‌ها</button></p>';

	// Gradual queue.
	$q    = psb_bc_backlog();
	$next = psb_bc_drip_next();
	echo '<h2>ارسال تدریجی مقاله‌های قبلی</h2><table class="form-table" role="presentation">';
	$row( 'تعداد در روز', $num( 'drip_day', 1, 12 ), 'مقاله‌های منتشرشده قبلی، یکی‌یکی و با فاصله مساوی در ساعت‌های مجاز ارسال می‌شوند (فاصله فعلی: ' . psb_bc_n( psb_bc_drip_gap() ) . ' دقیقه).' );
	$state = $s['drip_on'] ? '<b style="color:#15803d">در حال اجرا</b>' : '<b>متوقف</b>';
	$row(
		'وضعیت صف',
		$state . ' · ' . psb_bc_n( count( $q ) ) . ' مقاله در صف · ارسال امروز: ' . psb_bc_n( psb_bc_drip_today() ) . ( $next ? ' · ارسال بعدی: ' . esc_html( psb_bc_when( $next ) ) : '' )
		. ( $q ? '<br><span class="description">نفر بعدی صف: ' . esc_html( wp_html_excerpt( get_the_title( $q[0] ), 80, '…' ) ) . '</span>' : '' )
	);
	echo '</table><p><button class="button" name="do" value="q_build">ساخت دوباره صف از مقاله‌های ارسال‌نشده</button> ';
	if ( $s['drip_on'] ) {
		echo '<button class="button" name="do" value="q_stop">توقف ارسال تدریجی</button> ';
	} else {
		echo '<button class="button button-primary" name="do" value="q_start" onclick="return confirm(\'ارسال تدریجی مقاله‌های قبلی به کانال‌ها شروع شود؟\')">شروع ارسال تدریجی</button> ';
	}
	if ( $q ) {
		echo '<button class="button" name="do" value="q_clear">خالی کردن صف</button>';
	}
	echo '</p></form>';

	// Log.
	echo '<h2>آخرین ارسال‌ها</h2><table class="widefat striped" style="max-width:1100px"><thead><tr><th>زمان</th><th>مقاله</th><th>کانال</th><th>نتیجه</th></tr></thead><tbody>';
	$log = psb_bc_recent();
	if ( ! $log ) {
		echo '<tr><td colspan="4">هنوز ارسالی انجام نشده است.</td></tr>';
	}
	foreach ( array_slice( $log, 0, 25 ) as $r ) {
		echo '<tr><td>' . esc_html( psb_bc_when( $r['t'] ) ) . '</td><td><a href="' . esc_url( get_edit_post_link( $r['post'] ) ) . '">' . esc_html( wp_html_excerpt( $r['title'], 60, '…' ) ) . '</a></td><td>' . esc_html( $r['name'] ) . '</td><td>' . ( $r['ok'] ? '<span style="color:#15803d">✓</span> ' : '<span style="color:#b91c1c">✗</span> ' ) . esc_html( $r['msg'] ) . ( $r['url'] ? ' <a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener">مشاهده پیام</a>' : '' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}

/* -------------------------------------------------------------------------
 * Post editor box
 * ---------------------------------------------------------------------- */

add_action(
	'add_meta_boxes',
	static function ( $type ) {
		if ( in_array( $type, psb_bc_settings()['types'], true ) ) {
			add_meta_box( 'psb_bc_box', 'انتشار در کانال‌ها', 'psb_bc_meta_box', $type, 'side', 'default' );
		}
	}
);

function psb_bc_meta_box( $post ) {
	wp_nonce_field( 'psb_bc_box', 'psb_bc_box_nonce' );
	$log   = get_post_meta( $post->ID, '_psb_bc_log', true );
	$log   = is_array( $log ) ? $log : array();
	$state = psb_bc_post_status( $post->ID );
	echo '<p><b>وضعیت:</b> ' . esc_html( psb_bc_status_labels()[ $state ] ) . '</p>';
	foreach ( $log as $id => $l ) {
		$c   = psb_bc_channel( $id );
		$url = $c ? psb_bc_message_url( $c, $l['mid'] ?? 0 ) : '';
		echo '<p style="font-size:12px;margin:4px 0">' . ( $l['ok'] ? '✓ ' : '✗ ' ) . esc_html( $l['name'] ?? $id ) . ' — ' . esc_html( psb_bc_when( $l['t'] ) ) . ( $url ? ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">پیام</a>' : '' ) . ( $l['ok'] ? '' : '<br><span style="color:#b91c1c">' . esc_html( $l['msg'] ) . '</span>' ) . '</p>';
	}
	if ( 'queued' === $state ) {
		$at = wp_next_scheduled( 'psb_bc_send', array( (int) $post->ID ) );
		echo '<p style="font-size:12px">زمان ارسال: ' . esc_html( psb_bc_when( $at ) ) . '</p>';
	}
	if ( ! psb_bc_active_channels() ) {
		echo '<p style="font-size:12px;color:#b45309">هنوز کانال فعالی تعریف نشده است: <a href="' . esc_url( psb_bc_settings_url() ) . '">تنظیمات</a></p>';
	}
	echo '<p><label for="psb-bc-text"><b>متن اختصاصی کانال</b> (اختیاری)</label><textarea id="psb-bc-text" name="psb_bc_text" rows="6" style="width:100%" placeholder="خالی = چکیده و پاراگراف‌های ابتدای مقاله. پاراگراف‌ها را با یک خط خالی جدا کنید.">' . esc_textarea( (string) get_post_meta( $post->ID, '_psb_bc_text', true ) ) . '</textarea></p>';
	echo '<p><label><input type="checkbox" name="psb_bc_skip" value="1" ' . checked( (bool) get_post_meta( $post->ID, '_psb_bc_skip', true ), true, false ) . '> این مقاله به کانال‌ها ارسال نشود</label></p>';
	if ( 'publish' === $post->post_status && psb_bc_active_channels() ) {
		$send = wp_nonce_url( admin_url( 'admin-post.php?action=psb_bc_send_now&post=' . $post->ID ), 'psb_bc_send_' . $post->ID );
		echo '<p><a class="button" href="' . esc_url( $send ) . '" onclick="return confirm(\'همین حالا در همه کانال‌های فعال منتشر شود؟\')">' . ( $log ? 'ارسال دوباره به کانال‌ها' : 'ارسال همین حالا به کانال‌ها' ) . '</a></p>';
	}
}

add_action(
	'save_post',
	static function ( $post_id ) {
		if ( ! isset( $_POST['psb_bc_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['psb_bc_box_nonce'] ) ), 'psb_bc_box' ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$text = isset( $_POST['psb_bc_text'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['psb_bc_text'] ) ) ) : '';
		'' === $text ? delete_post_meta( $post_id, '_psb_bc_text' ) : update_post_meta( $post_id, '_psb_bc_text', mb_substr( $text, 0, 3000 ) );
		empty( $_POST['psb_bc_skip'] ) ? delete_post_meta( $post_id, '_psb_bc_skip' ) : update_post_meta( $post_id, '_psb_bc_skip', 1 );
	}
);

add_action(
	'admin_post_psb_bc_send_now',
	static function () {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'psb_bc_send_' . $post_id );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( 'publish_posts' ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		psb_bc_dispatch( $post_id, null, true );
		wp_safe_redirect( get_edit_post_link( $post_id, 'raw' ) );
		exit;
	}
);

/* Posts list column. */
add_action(
	'admin_init',
	static function () {
		foreach ( psb_bc_settings()['types'] as $type ) {
			add_filter(
				'manage_' . $type . '_posts_columns',
				static function ( $cols ) {
					$cols['psb_bc'] = 'کانال‌ها';
					return $cols;
				}
			);
			add_action(
				'manage_' . $type . '_posts_custom_column',
				static function ( $col, $post_id ) {
					if ( 'psb_bc' !== $col ) {
						return;
					}
					$st  = psb_bc_post_status( $post_id );
					$ico = array( 'sent' => '✓', 'partial' => '◐', 'failed' => '✗', 'queued' => '⏱', 'skip' => '—', 'none' => '' );
					echo '<span title="' . esc_attr( psb_bc_status_labels()[ $st ] ) . '">' . esc_html( $ico[ $st ] . ' ' . ( 'none' === $st ? '' : psb_bc_status_labels()[ $st ] ) ) . '</span>';
				},
				10,
				2
			);
		}
	}
);
