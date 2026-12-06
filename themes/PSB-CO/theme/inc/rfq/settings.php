<?php
/**
 * RFQ — settings pages: «تنظیمات» (form, lists, fields, limits, texts) and «اتصال بات‌ها» (channels + tests).
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		$parent = 'edit.php?post_type=' . PSB_RFQ_CPT;
		add_submenu_page( $parent, 'تنظیمات استعلام قیمت', 'تنظیمات', 'manage_options', 'psb-rfq-settings', 'psb_rfq_settings_page' );
		add_submenu_page( $parent, 'اتصال بات‌ها و اعلان‌ها', 'اتصال بات‌ها', 'manage_options', 'psb-rfq-channels', 'psb_rfq_channels_page' );
	}
);

/** One-shot notice for the current user. */
function psb_rfq_flash( $msg = null, $ok = true ) {
	$key = 'psb_rfq_flash_' . get_current_user_id();
	if ( null === $msg ) {
		$v = get_transient( $key );
		delete_transient( $key );
		return $v;
	}
	$list   = get_transient( $key );
	$list   = is_array( $list ) ? $list : array();
	$list[] = array( $ok, $msg );
	set_transient( $key, $list, 300 );
}

function psb_rfq_print_flash() {
	$list = psb_rfq_flash();
	foreach ( is_array( $list ) ? $list : array() as $n ) {
		printf( '<div class="notice notice-%s is-dismissible"><p style="white-space:pre-wrap">%s</p></div>', $n[0] ? 'success' : 'error', esc_html( $n[1] ) );
	}
}

/* -------------------------------------------------------------------------
 * Page: تنظیمات
 * ---------------------------------------------------------------------- */

function psb_rfq_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s      = psb_rfq_settings( true );
	$vis    = array( 'show' => 'اختیاری', 'required' => 'الزامی', 'hide' => 'پنهان' );
	$srvmax = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : 0;
	$counts = function_exists( 'psb_rfq_status_counts' ) ? psb_rfq_status_counts() : array();
	$list   = admin_url( 'edit.php?post_type=' . PSB_RFQ_CPT );
	$on     = psb_rfq_enabled_channels();
	$labels = psb_rfq_channel_labels();
	$n      = 'psb_ui_n';
	$num    = static function ( $k, $min, $max, $id = '' ) use ( $s ) {
		return '<input type="number"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ' min="' . (int) $min . '" max="' . (int) $max . '" name="s[' . esc_attr( $k ) . ']" value="' . esc_attr( $s[ $k ] ) . '">';
	};
	$txt    = static function ( $k, $class = 'w-full', $ltr = false ) use ( $s ) {
		return '<input type="text" name="s[' . esc_attr( $k ) . ']" class="' . esc_attr( $class ) . '" value="' . esc_attr( $s[ $k ] ) . '"' . ( $ltr ? ' dir="ltr"' : '' ) . '>';
	};
	$area   = static function ( $k, $rows = 2 ) use ( $s ) {
		return '<textarea name="s[' . esc_attr( $k ) . ']" class="w-full" rows="' . (int) $rows . '">' . esc_textarea( $s[ $k ] ) . '</textarea>';
	};

	psb_ui_open(
		'تنظیمات استعلام قیمت و ثبت سفارش',
		'فرم «درخواست استعلام قیمت» سایت از اینجا تنظیم می‌شود: چه فیلدهایی بپرسد، بعد از ثبت چه پیامی ببیند، چه فایل‌هایی بفرستد و جلوی اسپم چطور گرفته شود. اعلان درخواست‌ها به بله، تلگرام و ایمیل در صفحه «اتصال بات‌ها» تنظیم می‌شود.',
		'<a class="button" href="' . esc_url( home_url( '/request-quote/' ) ) . '" target="_blank" rel="noopener">' . psb_ui_icon( 'external' ) . 'دیدن فرم</a><a class="button" href="' . esc_url( psb_rfq_settings_url( 'psb-rfq-channels' ) ) . '">' . psb_ui_icon( 'chat' ) . 'اتصال بات‌ها</a>'
	);
	psb_rfq_print_flash();

	psb_ui_tiles(
		array(
			array( 'درخواست‌های جدید', $n( $counts['new'] ?? 0 ), ( $counts['new'] ?? 0 ) ? 'warn' : 'ok', ( $counts['new'] ?? 0 ) ? 'منتظر بررسی' : 'همه بررسی شده‌اند', add_query_arg( 'psb_status', 'new', $list ) ),
			array( 'کل درخواست‌ها', $n( array_sum( $counts ) ), null, 'برنده: ' . $n( $counts['won'] ?? 0 ) . ' · پیش‌فاکتور: ' . $n( $counts['quoted'] ?? 0 ), $list ),
			array( 'اعلان درخواست‌ها', $on ? $n( count( $on ) ) . ' مسیر روشن' : 'خاموش', $on ? 'ok' : 'bad', $on ? implode( '، ', array_map( static function ( $c ) use ( $labels ) {
				return $labels[ $c ];
			}, $on ) ) : 'هیچ اعلانی ارسال نمی‌شود', psb_rfq_settings_url( 'psb-rfq-channels' ) ),
			array( 'حجم فایل‌های مشتریان', function_exists( 'psb_rfq_storage_used' ) ? size_format( psb_rfq_storage_used() ) : '—', null, 'سقف: ' . $n( $s['upload_total_mb'] ) . ' مگابایت' ),
		)
	);
	psb_ui_steps(
		array(
			array( 'مشتری فرم را پر می‌کند', 'در صفحه «درخواست استعلام قیمت» یا دکمه استعلام هر محصول؛ مرحله‌به‌مرحله: نوع تابلو، مشخصات، مدارک، تماس.' ),
			array( 'درخواست ذخیره می‌شود', 'با کد پیگیری (مثلاً ' . esc_html( strtoupper( $s['prefix'] ) . '-' . psb_rfq_jyear() ) . '-0012) در «استعلام‌ها و سفارش‌ها».' ),
			array( 'تیم فروش باخبر می‌شود', 'اعلان در بله، تلگرام یا ایمیل (صفحه اتصال بات‌ها).' ),
			array( 'مشتری پیام تأیید می‌بیند', 'پیام موفقیت همین صفحه و در صورت تنظیم، پیامک کد پیگیری.' ),
		)
	);
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="psb_rfq_save">
		<input type="hidden" name="tab" value="settings">
		<?php wp_nonce_field( 'psb_rfq_save' ); ?>
		<div class="psb-ui-layout"><div class="psb-ui-main">
		<?php
		/* 1 */
		psb_ui_card_open( 1, 'کد پیگیری و تماس با فروش', 'این اطلاعات در صفحه «درخواست شما ثبت شد» به مشتری نشان داده می‌شود تا در صورت عجله مستقیم تماس بگیرد.', 'rfq-contact' );
		psb_ui_field( 'پیشوند کد پیگیری', $txt( 'prefix', 'small-text', true ), 'نمونه کد: <code dir="ltr">' . esc_html( strtoupper( $s['prefix'] ) . '-' . psb_rfq_jyear() . '-0012' ) . '</code> — فقط حروف و عدد انگلیسی.' );
		psb_ui_field( 'تلفن فروش', $txt( 'sales_phone', 'regular-text', true ), 'برای دکمه «تماس با فروش».' );
		psb_ui_field( 'واتساپ فروش', $txt( 'sales_whatsapp', 'regular-text', true ), 'برای دکمه «پیام در واتساپ». خالی = دکمه نمایش داده نمی‌شود.' );
		psb_ui_card_close();

		/* 2 */
		psb_ui_card_open( 2, 'پیام‌های فرم', 'متن‌هایی که مشتری هنگام پر کردن فرم و بعد از ثبت می‌بیند.', 'rfq-texts' );
		psb_ui_field( 'عنوان پیام موفقیت', $txt( 'success_title' ) );
		psb_ui_field( 'متن پیام موفقیت', $area( 'success_message' ) );
		psb_ui_field( 'زمان پاسخ‌گویی', $area( 'response_time' ), 'مثلاً «پیش‌فاکتور معمولاً ظرف ۲ روز کاری ارسال می‌شود». فقط قولی بنویسید که تیم فروش واقعاً عملی می‌کند.' );
		psb_ui_field( 'متن حریم خصوصی', $area( 'privacy_note' ), 'زیر دکمه ثبت نمایش داده می‌شود.' );
		psb_ui_card_close();

		/* 3 */
		psb_ui_card_open( 3, 'فیلدهای فرم', 'برای هر فیلد انتخاب کنید: <b>اختیاری</b> (نمایش، بدون اجبار)، <b>الزامی</b> یا <b>پنهان</b>. هرچه فرم کوتاه‌تر باشد، مشتری‌های بیشتری آن را تمام می‌کنند. مرحله‌ای که همه فیلدهایش پنهان باشد حذف می‌شود.', 'rfq-fields' );
		$rows = array();
		foreach ( psb_rfq_spec_defs() as $k => $def ) {
			$rows[ 'spec.' . $k ] = array( 'مشخصات فنی', $def['label'] );
		}
		$step_labels = array( 'project' => 'پروژه', 'files' => 'مدارک', 'contact' => 'تماس' );
		foreach ( psb_rfq_field_defs() as $k => $def ) {
			$rows[ $k ] = array( $step_labels[ $def['step'] ], $def['label'], ! empty( $def['locked'] ) );
		}
		echo '<table class="psb-ui-tbl"><thead><tr><th style="width:110px">مرحله</th><th>فیلد</th><th style="width:240px">وضعیت</th></tr></thead><tbody>';
		$prev = '';
		foreach ( $rows as $key => $r ) {
			$cur = psb_rfq_vis( $key );
			echo '<tr><td class="muted">' . ( $prev !== $r[0] ? esc_html( $r[0] ) : '' ) . '</td><td>' . esc_html( $r[1] ) . '</td><td>';
			$prev = $r[0];
			if ( ! empty( $r[2] ) ) {
				echo psb_ui_pill( 'همیشه الزامی' ); // phpcs:ignore
			} else {
				echo '<span class="psb-ui-seg" role="radiogroup" aria-label="' . esc_attr( $r[1] ) . '">';
				foreach ( $vis as $vk => $vl ) {
					echo '<label><input type="radio" name="s[fields][' . esc_attr( $key ) . ']" value="' . esc_attr( $vk ) . '" ' . checked( $cur, $vk, false ) . '><span>' . esc_html( $vl ) . '</span></label>';
				}
				echo '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		psb_ui_card_close();

		/* 4 */
		psb_ui_card_open( 4, 'فهرست گزینه‌ها', 'گزینه‌های منوهای کشویی فرم. هر گزینه در یک خط با قالب <code>کلید|عنوان</code>. کلید (انگلیسی و بدون فاصله) در داده‌ها ذخیره می‌شود؛ پس از ثبت اولین درخواست‌ها کلید را عوض نکنید و فقط عنوان را ویرایش کنید. کادر خالی = بازگشت به فهرست پیش‌فرض.', 'rfq-lists' );
		foreach ( psb_rfq_list_defs() as $name => $def ) {
			psb_ui_field( $def[0], '<textarea name="s[lists][' . esc_attr( $name ) . ']" class="w-full code" rows="' . ( 'types' === $name ? 14 : 5 ) . '" dir="auto">' . esc_textarea( $s['lists'][ $name ] ) . '</textarea>', esc_html( $def[1] ) );
		}
		psb_ui_card_close();

		/* 5 */
		psb_ui_card_open( 5, 'بارگذاری فایل', 'مشتری می‌تواند نقشه، دیاگرام تک‌خطی یا لیست تجهیزات را پیوست کند. فایل‌ها در پوشه محافظت‌شده ذخیره می‌شوند و فقط از پیشخوان قابل دانلودند.', 'rfq-files' );
		psb_ui_field( 'حداکثر تعداد فایل', '<div class="psb-ui-inline">' . $num( 'max_files', 1, 10 ) . ' فایل در هر درخواست</div>' );
		$srv_help = $srvmax && $srvmax < (int) $s['max_mb'] * 1048576
			? '<span style="color:#B91C1C">محدودیت سرور فعلاً ' . esc_html( size_format( $srvmax ) ) . ' است و همین مقدار اعمال می‌شود؛ برای فایل بزرگ‌تر، upload_max_filesize و post_max_size را در کنترل‌پنل هاست بالا ببرید.</span>'
			: 'محدودیت سرور: ' . esc_html( $srvmax ? size_format( $srvmax ) : 'نامشخص' );
		psb_ui_field( 'حداکثر حجم هر فایل', '<div class="psb-ui-inline">' . $num( 'max_mb', 1, 200 ) . ' مگابایت</div>', $srv_help );
		psb_ui_field( 'پسوندهای مجاز', $txt( 'ext', 'w-full', true ), 'با کاما جدا کنید. فقط از میان این‌ها: ' . esc_html( implode( '، ', psb_rfq_safe_ext() ) ) . '.' );
		psb_ui_field( 'سقف حجم هر بازدیدکننده', '<div class="psb-ui-inline">' . $num( 'upload_ip_mb', 1, 10000 ) . ' مگابایت در ۲۴ ساعت</div>', 'جلوی پر کردن فضای هاست توسط یک نفر را می‌گیرد.' );
		psb_ui_field( 'سقف کل فایل‌ها', '<div class="psb-ui-inline">' . $num( 'upload_total_mb', 100, 200000 ) . ' مگابایت</div>', 'پیش‌فرض ۲۰۴۸ (۲ گیگابایت). حجم فعلی: ' . esc_html( function_exists( 'psb_rfq_storage_used' ) ? size_format( psb_rfq_storage_used() ) : '—' ) . '.' );
		psb_ui_card_close();

		/* 6 */
		psb_ui_card_open( 6, 'جلوگیری از اسپم', 'بدون کپچا و سرویس خارجی: ربات‌ها معمولاً فرم را خیلی سریع یا خیلی زیاد ارسال می‌کنند و همین‌جا متوقف می‌شوند.', 'rfq-spam' );
		psb_ui_field( 'سقف ثبت از هر IP', '<div class="psb-ui-inline">' . $num( 'rate_limit', 1, 100 ) . ' درخواست در ۱۰ دقیقه</div>' );
		psb_ui_field( 'حداقل زمان پر کردن', '<div class="psb-ui-inline">' . $num( 'min_seconds', 0, 60 ) . ' ثانیه</div>', 'فرمی که سریع‌تر از این پر شود، ربات حساب می‌شود.' );
		psb_ui_field( 'سؤال امنیتی', '<div class="psb-ui-checks"><label><input type="checkbox" name="s[challenge]" value="1" ' . checked( ! empty( $s['challenge'] ), true, false ) . '><span>نمایش یک جمع ساده (مثلاً ۳ + ۴) در مرحله آخر<small>فقط اگر اسپم زیاد شد روشن کنید؛ کمی از راحتی فرم کم می‌کند.</small></span></label></div>' );
		psb_ui_field( 'سقف روزانه پیامک تأیید', '<div class="psb-ui-inline">' . $num( 'sms_daily_cap', 0, 10000 ) . ' پیامک در روز</div>', 'برای کل سایت. ۰ = بدون پیامک. به هر شماره حداکثر یک پیامک در ۲۴ ساعت ارسال می‌شود.' );
		psb_ui_card_close();
		?>
		</div><aside class="psb-ui-side">
			<div class="psb-ui-box psb-ui-save"><button type="submit" class="button button-primary">ذخیره تنظیمات</button></div>
			<?php
			psb_ui_nav(
				array(
					array( 'rfq-contact', 'کد پیگیری و تماس' ),
					array( 'rfq-texts', 'پیام‌های فرم' ),
					array( 'rfq-fields', 'فیلدهای فرم' ),
					array( 'rfq-lists', 'فهرست گزینه‌ها' ),
					array( 'rfq-files', 'بارگذاری فایل' ),
					array( 'rfq-spam', 'جلوگیری از اسپم' ),
				)
			);
			?>
			<div class="psb-ui-box"><h2>فرم کجا نمایش داده می‌شود؟</h2><ul class="psb-ui-links">
				<li>صفحه <a href="<?php echo esc_url( home_url( '/request-quote/' ) ); ?>" target="_blank" rel="noopener" dir="ltr">/request-quote/</a> (قالب «استعلام قیمت»)</li>
				<li>دکمه «استعلام قیمت» در صفحه هر محصول</li>
				<li>شورت‌کد فرم کامل: <code dir="ltr">[psb_rfq]</code></li>
				<li>شورت‌کد فرم کوتاه یک محصول: <code dir="ltr">[psb_rfq_quick product="…"]</code></li>
			</ul></div>
		</aside></div>
	</form>
	<?php
	psb_ui_close();
}

/* -------------------------------------------------------------------------
 * Page: اتصال بات‌ها
 * ---------------------------------------------------------------------- */

/** Masked secret input. */
function psb_rfq_secret_input( $ch, $key, $value, $label ) {
	$fields = psb_rfq_secret_fields();
	$const  = isset( $fields[ $ch ][ $key ] ) ? $fields[ $ch ][ $key ] : '';
	$id     = 'rfq-' . $ch . '-' . $key;
	echo '<tr><th><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
	if ( $const && defined( $const ) && constant( $const ) ) {
		echo '<code>در wp-config.php با ثابت ' . esc_html( $const ) . ' تعریف شده است</code></td></tr>';
		return;
	}
	$saved = '' !== (string) $value;
	printf(
		'<input type="password" id="%1$s" name="c[%2$s][%3$s]" class="regular-text ltr" autocomplete="new-password" value="" placeholder="%4$s">',
		esc_attr( $id ),
		esc_attr( $ch ),
		esc_attr( $key ),
		esc_attr( $saved ? '•••••••• ' . mb_substr( (string) $value, -4 ) . ' (ذخیره شده — برای تغییر مقدار جدید وارد کنید)' : '' )
	);
	if ( $saved ) {
		printf( ' <label><input type="checkbox" name="c[%1$s][%2$s__clear]" value="1"> حذف</label>', esc_attr( $ch ), esc_attr( $key ) );
	}
	if ( $const ) {
		echo '<p class="description">امن‌تر: در wp-config.php تعریف کنید: <code>define( \'' . esc_html( $const ) . '\', \'…\' );</code></p>';
	}
	echo '</td></tr>';
}

/** Plain row helpers. */
function psb_rfq_row_text( $ch, $key, $value, $label, $desc = '', $class = 'regular-text ltr' ) {
	$id = 'rfq-' . $ch . '-' . $key;
	printf( '<tr><th><label for="%1$s">%2$s</label></th><td><input id="%1$s" name="c[%3$s][%4$s]" class="%5$s" value="%6$s">%7$s</td></tr>', esc_attr( $id ), esc_html( $label ), esc_attr( $ch ), esc_attr( $key ), esc_attr( $class ), esc_attr( $value ), $desc ? '<p class="description">' . wp_kses( $desc, array( 'code' => array(), 'br' => array(), 'b' => array() ) ) . '</p>' : '' );
}
function psb_rfq_row_area( $ch, $key, $value, $label, $desc = '', $rows = 3 ) {
	$id = 'rfq-' . $ch . '-' . $key;
	printf( '<tr><th><label for="%1$s">%2$s</label></th><td><textarea id="%1$s" name="c[%3$s][%4$s]" class="large-text code" rows="%5$d" dir="auto">%6$s</textarea>%7$s</td></tr>', esc_attr( $id ), esc_html( $label ), esc_attr( $ch ), esc_attr( $key ), (int) $rows, esc_textarea( $value ), $desc ? '<p class="description">' . wp_kses( $desc, array( 'code' => array(), 'br' => array(), 'b' => array() ) ) . '</p>' : '' );
}
function psb_rfq_row_check( $ch, $key, $value, $label, $text ) {
	printf( '<tr><th>%1$s</th><td><label><input type="checkbox" name="c[%2$s][%3$s]" value="1" %4$s> %5$s</label></td></tr>', esc_html( $label ), esc_attr( $ch ), esc_attr( $key ), checked( ! empty( $value ), true, false ), esc_html( $text ) );
}
function psb_rfq_row_select( $ch, $key, $value, $label, $opts ) {
	$id = 'rfq-' . $ch . '-' . $key;
	echo '<tr><th><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td><select id="' . esc_attr( $id ) . '" name="c[' . esc_attr( $ch ) . '][' . esc_attr( $key ) . ']">';
	foreach ( $opts as $k => $l ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $value, $k, false ), esc_html( $l ) );
	}
	echo '</select></td></tr>';
}

/**
 * Is a channel filled in enough to send? [ready bool, reason].
 */
function psb_rfq_channel_ready( $ch, $c ) {
	switch ( $ch ) {
		case 'bale':
		case 'telegram':
			if ( empty( $c['token'] ) ) {
				return array( false, 'توکن ربات وارد نشده' );
			}
			if ( ! psb_rfq_lines( $c['chats'] ?? '' ) ) {
				return array( false, 'Chat ID وارد نشده' );
			}
			if ( 'telegram' === $ch && false !== strpos( (string) ( $c['base'] ?? '' ), 'api.telegram.org' ) ) {
				return array( true, 'بدون رله؛ از سرور ایران ممکن است وصل نشود' );
			}
			return array( true, psb_ui_n( count( psb_rfq_lines( $c['chats'] ) ) ) . ' چت' );
		case 'whatsapp':
			return ( empty( $c['phone_id'] ) || empty( $c['token'] ) || empty( $c['to'] ) ) ? array( false, 'اطلاعات Cloud API کامل نیست' ) : array( true, psb_ui_n( count( psb_rfq_lines( $c['to'] ) ) ) . ' گیرنده' );
		case 'webhook':
			return empty( $c['url'] ) ? array( false, 'آدرس وارد نشده' ) : array( true, (string) wp_parse_url( $c['url'], PHP_URL_HOST ) );
		case 'email':
			$to = psb_rfq_lines( $c['to'] ?? '' );
			return array( true, $to ? psb_ui_n( count( $to ) ) . ' گیرنده' : 'ایمیل مدیر سایت' );
		case 'sms':
			return empty( $c['url'] ) ? array( false, 'آدرس API وارد نشده' ) : array( true, 'پیامک به مشتری' );
	}
	return array( false, '' );
}

/** Card for one channel: switch in the header, fields, test buttons. */
function psb_rfq_channel_card( $ch, $title, $intro, $cb, $num = '' ) {
	$cfg   = psb_rfq_channels();
	$url   = psb_rfq_channel_url( $ch );
	$open  = psb_rfq_breaker_open( $url );
	$on    = ! empty( $cfg[ $ch ]['enabled'] );
	$ready = psb_rfq_channel_ready( $ch, $cfg[ $ch ] );
	$badge = ' ' . ( $on ? ( $ready[0] ? psb_ui_pill( 'فعال', 'ok' ) : psb_ui_pill( 'ناقص: ' . $ready[1], 'warn' ) ) : psb_ui_pill( 'خاموش' ) );
	psb_ui_card_open( $num, $title, $intro, 'ch-' . $ch, psb_ui_switch( 'c[' . $ch . '][enabled]', $on, 'روشن', true ), ! $on, $badge );
	if ( $open ) {
		echo psb_ui_note( 'اتصال به این سرویس به‌دلیل خطای قبلی موقتاً قطع شده است (تا ۶ ساعت). دکمه «ذخیره و ارسال پیام تست» آن را دوباره امتحان می‌کند.', 'bad', 'clock' ); // phpcs:ignore
	}
	echo '<table class="form-table" role="presentation">';
	call_user_func( $cb, $cfg[ $ch ] );
	echo '</table><div class="psb-ui-inline" style="margin-top:10px">';
	submit_button( 'ذخیره و ارسال پیام تست', 'secondary', 'psb_rfq_test[' . $ch . ']', false );
	if ( in_array( $ch, array( 'bale', 'telegram' ), true ) ) {
		submit_button( 'ذخیره و پیدا کردن Chat ID', 'secondary', 'psb_rfq_updates[' . $ch . ']', false );
	}
	echo '</div>';
	psb_ui_card_close();
}

function psb_rfq_channels_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$cfg    = psb_rfq_channels();
	$parse  = array( 'html' => 'HTML (پیشنهادی)', 'markdown' => 'Markdown', 'plain' => 'متن ساده' );
	$labels = psb_rfq_channel_labels();
	$bg     = function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' );

	psb_ui_open(
		'اتصال بات‌ها و اعلان‌ها',
		'هر درخواست استعلام ابتدا در سایت ذخیره می‌شود و سپس، بدون معطل کردن مشتری، به مسیرهای روشن این صفحه ارسال می‌شود. نتیجه هر مسیر در صفحه همان درخواست ثبت می‌شود و می‌توان آن را دوباره ارسال کرد. ربات‌های بله و تلگرام این صفحه برای «انتشار در کانال‌ها» و «همکاری با ما» هم استفاده می‌شوند.',
		'<a class="button" href="' . esc_url( psb_rfq_settings_url() ) . '">' . psb_ui_icon( 'cog' ) . 'تنظیمات فرم</a>'
	);
	psb_rfq_print_flash();

	$tiles = array();
	$nav   = array();
	foreach ( $labels as $ch => $label ) {
		$on      = ! empty( $cfg[ $ch ]['enabled'] );
		$r       = psb_rfq_channel_ready( $ch, $cfg[ $ch ] );
		$state   = $on ? ( $r[0] ? 'ok' : 'warn' ) : '';
		$tiles[] = array( $label, $on ? ( $r[0] ? 'روشن' : 'ناقص' ) : 'خاموش', $state, $on ? $r[1] : 'ارسالی انجام نمی‌شود', '#ch-' . $ch );
		$nav[]   = array( 'ch-' . $ch, $label, $state );
	}
	psb_ui_tiles( $tiles );
	psb_ui_steps(
		array(
			array( 'مشتری فرم را ثبت می‌کند', 'درخواست با کد پیگیری در «استعلام‌ها و سفارش‌ها» ذخیره می‌شود؛ حتی اگر همه اعلان‌ها خاموش باشند.' ),
			array( 'اعلان ارسال می‌شود', $bg ? 'بلافاصله پس از پاسخ به مشتری، به همه مسیرهای روشن.' : 'از طریق WP-Cron، چند ثانیه تا چند دقیقه بعد.' ),
			array( 'نتیجه ثبت می‌شود', 'در صفحه هر درخواست، موفق یا ناموفق بودن هر مسیر دیده می‌شود.' ),
			array( 'در صورت خطا', 'دکمه «ارسال مجدد» در صفحه درخواست؛ یا اینجا «ارسال پیام تست» برای یافتن مشکل.' ),
		)
	);
	if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON && ! $bg ) {
		echo psb_ui_note( 'DISABLE_WP_CRON فعال است؛ مطمئن شوید کران‌جاب سرور هر ۱ تا ۵ دقیقه wp-cron.php را اجرا می‌کند.', 'warn', 'clock' ); // phpcs:ignore
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="psb_rfq_save">
		<input type="hidden" name="tab" value="channels">
		<?php wp_nonce_field( 'psb_rfq_save' ); ?>
		<?php // Enter in a field = save all (first submit button is the form default). ?>
		<button type="submit" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" tabindex="-1" aria-hidden="true">ذخیره</button>
		<div class="psb-ui-layout"><div class="psb-ui-main">
		<?php
		psb_rfq_channel_card(
			'bale',
			'ربات بله',
			'پیشنهادی؛ از سرور ایران مستقیم در دسترس است. در بله به <b>@botfather</b> پیام دهید، ربات بسازید و توکن را اینجا وارد کنید. ربات را عضو (و ادمین) گروه فروش کنید، یک پیام در گروه بفرستید و «پیدا کردن Chat ID» را بزنید.',
			static function ( $c ) use ( $parse ) {
				psb_rfq_secret_input( 'bale', 'token', $c['token'], 'توکن ربات' );
				psb_rfq_row_area( 'bale', 'chats', $c['chats'], 'Chat IDها', 'هر شناسه در یک خط (کاربر، گروه یا کانال). اعلان برای همه ارسال می‌شود.', 3 );
				psb_rfq_row_select( 'bale', 'parse', $c['parse'], 'قالب متن', $parse );
				psb_rfq_row_check( 'bale', 'files', $c['files'], 'ارسال فایل‌ها', 'مدارک بارگذاری‌شده هم ارسال شود' );
				psb_rfq_row_text( 'bale', 'base', $c['base'], 'آدرس API', 'پیش‌فرض: <code>https://tapi.bale.ai</code> — معمولاً تغییر ندهید.' );
			},
			1
		);
		psb_rfq_channel_card(
			'telegram',
			'ربات تلگرام',
			'سرور سایت در ایران به <code>api.telegram.org</code> دسترسی ندارد؛ پیام‌ها از رله Cloudflare Worker عبور می‌کنند. توکن را از <b>@BotFather</b> بگیرید.',
			static function ( $c ) use ( $parse ) {
				psb_rfq_secret_input( 'telegram', 'token', $c['token'], 'توکن ربات' );
				psb_rfq_row_area( 'telegram', 'chats', $c['chats'], 'Chat IDها', 'هر شناسه در یک خط. گروه‌ها و کانال‌ها معمولاً با <code>-100</code> شروع می‌شوند.', 3 );
				psb_rfq_row_select( 'telegram', 'parse', $c['parse'], 'قالب متن', $parse );
				psb_rfq_row_check( 'telegram', 'files', $c['files'], 'ارسال فایل‌ها', 'مدارک بارگذاری‌شده هم ارسال شود (از طریق رله ممکن است کند باشد)' );
				psb_rfq_row_text( 'telegram', 'base', $c['base'], 'آدرس رله', 'آدرس Worker کلادفلر، مثلاً <code>https://psb-tg-relay.xxxx.workers.dev</code>. پیش‌فرض <code>https://api.telegram.org</code> از ایران کار نمی‌کند.' );
				psb_rfq_row_text( 'telegram', 'relay_header', $c['relay_header'], 'نام هدر رمز رله', 'پیش‌فرض <code>X-Relay-Secret</code>' );
				psb_rfq_secret_input( 'telegram', 'relay_secret', $c['relay_secret'], 'رمز مشترک رله' );
			},
			2
		);
		psb_rfq_channel_card(
			'email',
			'ایمیل',
			'با سیستم ایمیل وردپرس ارسال می‌شود. اگر ایمیل‌ها نمی‌رسند یا به اسپم می‌روند، یک افزونه SMTP تنظیم کنید؛ پیام خطای دقیق در تست نمایش داده می‌شود.',
			static function ( $c ) {
				psb_rfq_row_area( 'email', 'to', $c['to'], 'گیرندگان', 'هر ایمیل در یک خط. خالی = ایمیل مدیر سایت.', 2 );
				psb_rfq_row_check( 'email', 'attach', $c['attach'], 'پیوست فایل‌ها', 'مدارک تا مجموع ۱۵ مگابایت پیوست شود' );
			},
			3
		);
		psb_rfq_channel_card(
			'sms',
			'پیامک تأیید به مشتری',
			'اختیاری. پس از ثبت، یک پیامک با کد پیگیری به موبایل مشتری ارسال می‌شود. با هر سرویس پیامکی که API HTTP دارد کار می‌کند. متغیرها: <code>{name}</code> <code>{code}</code> <code>{mobile}</code> <code>{mobile_intl}</code> <code>{message}</code> <code>{response_time}</code> <code>{api_key}</code>. در URL مقادیر URL-encode و در بدنه JSON، JSON-escape می‌شوند (متغیر را داخل "" بگذارید).',
			static function ( $c ) {
				psb_rfq_row_select( 'sms', 'method', $c['method'], 'روش', array( 'POST' => 'POST', 'GET' => 'GET' ) );
				psb_rfq_row_select( 'sms', 'format', $c['format'], 'نوع بدنه', array( 'json' => 'JSON', 'form' => 'فرم (x-www-form-urlencoded)' ) );
				psb_rfq_row_text( 'sms', 'url', $c['url'], 'آدرس API', 'مثال GET: <code>https://api.example.ir/v1/{api_key}/sms/send.json?receptor={mobile}&amp;message={message}</code>', 'large-text ltr' );
				psb_rfq_row_area( 'sms', 'body', $c['body'], 'بدنه درخواست (POST)', 'مثال JSON: <code>{"to":"{mobile}","text":"{message}"}</code> — مثال فرم: <code>receptor={mobile}&amp;message={message}</code>', 3 );
				psb_rfq_row_area( 'sms', 'headers', $c['headers'], 'هدرها', 'هر هدر در یک خط، مثلاً <code>apikey: {api_key}</code>', 2 );
				psb_rfq_secret_input( 'sms', 'api_key', $c['api_key'], 'کلید API' );
				psb_rfq_row_area( 'sms', 'message', $c['message'], 'متن پیامک', '', 2 );
				psb_rfq_row_text( 'sms', 'test_mobile', $c['test_mobile'], 'شماره موبایل تست', 'پیام تست به این شماره ارسال می‌شود.' );
			},
			4
		);
		psb_rfq_channel_card(
			'whatsapp',
			'واتساپ (WhatsApp Cloud API)',
			'نیاز به حساب Meta Business، شماره ثبت‌شده و توکن دسترسی دارد. پیام متنی آزاد فقط تا ۲۴ ساعت پس از آخرین پیام گیرنده تحویل می‌شود؛ برای اطمینان یک <b>Message Template</b> با ۴ متغیر (کد، نام، موبایل، اقلام) بسازید. برای دسترسی از ایران، آدرس API را روی رله بگذارید.',
			static function ( $c ) {
				psb_rfq_row_text( 'whatsapp', 'phone_id', $c['phone_id'], 'Phone number ID' );
				psb_rfq_secret_input( 'whatsapp', 'token', $c['token'], 'Access token' );
				psb_rfq_row_area( 'whatsapp', 'to', $c['to'], 'شماره‌های گیرنده', 'هر شماره در یک خط، مثلاً <code>0912xxxxxxx</code>', 2 );
				psb_rfq_row_text( 'whatsapp', 'template', $c['template'], 'نام Template', 'اختیاری. خالی = پیام متنی (فقط داخل پنجره ۲۴ ساعته).' );
				psb_rfq_row_text( 'whatsapp', 'lang', $c['lang'], 'زبان Template', '', 'small-text ltr' );
				psb_rfq_row_text( 'whatsapp', 'base', $c['base'], 'آدرس API / رله', 'پیش‌فرض <code>https://graph.facebook.com</code>' );
				psb_rfq_row_text( 'whatsapp', 'version', $c['version'], 'نسخه Graph API', '', 'small-text ltr' );
				psb_rfq_row_text( 'whatsapp', 'relay_header', $c['relay_header'], 'نام هدر رمز رله' );
				psb_rfq_secret_input( 'whatsapp', 'relay_secret', $c['relay_secret'], 'رمز مشترک رله' );
			},
			5
		);
		psb_rfq_channel_card(
			'webhook',
			'وب‌هوک عمومی (n8n، CRM، درگاه‌های دیگر)',
			'برای اتصال به سیستم‌های دیگر. برای هر درخواست یک POST با بدنه JSON (همه فیلدها + متن آماده <code>text</code> و <code>text_wa</code>) به این آدرس ارسال می‌شود. با «رمز امضا»، هدر <code>X-PSB-Signature: sha256=HMAC(body)</code> اضافه می‌شود.',
			static function ( $c ) {
				psb_rfq_row_text( 'webhook', 'url', $c['url'], 'آدرس وب‌هوک', '', 'large-text ltr' );
				psb_rfq_secret_input( 'webhook', 'secret', $c['secret'], 'رمز امضا (اختیاری)' );
				psb_rfq_row_area( 'webhook', 'headers', $c['headers'], 'هدرهای اضافه', 'هر هدر در یک خط: <code>Authorization: Bearer xxx</code>', 2 );
			},
			6
		);
		psb_ui_card_open( 7, 'فایل‌ها در اعلان‌ها', 'فایل‌هایی که مشتری پیوست کرده، تا این حجم همراه اعلان بله و تلگرام ارسال می‌شوند. فایل‌های بزرگ‌تر فقط از صفحه درخواست در پیشخوان قابل دانلودند.', 'ch-files' );
		psb_ui_field( 'حداکثر حجم فایل در بات', '<div class="psb-ui-inline"><input type="number" min="1" max="50" name="c[files_max_mb]" value="' . esc_attr( $cfg['files_max_mb'] ) . '"> مگابایت</div>', 'زمان هر درخواست به سرویس‌ها حداکثر ۸ ثانیه است؛ فایل خیلی بزرگ ممکن است ناقص بماند.' );
		psb_ui_card_close();
		?>
		</div><aside class="psb-ui-side">
			<div class="psb-ui-box psb-ui-save"><button type="submit" class="button button-primary">ذخیره همه تنظیمات</button></div>
			<?php
			$nav_sorted = array();
			foreach ( array( 'bale', 'telegram', 'email', 'sms', 'whatsapp', 'webhook' ) as $ch ) {
				foreach ( $nav as $it ) {
					if ( 'ch-' . $ch === $it[0] ) {
						$nav_sorted[] = $it;
					}
				}
			}
			$nav_sorted[] = array( 'ch-files', 'فایل‌ها در اعلان‌ها', null );
			psb_ui_nav( $nav_sorted );
			?>
			<div class="psb-ui-box"><h2>از همین ربات‌ها استفاده می‌کنند</h2><ul class="psb-ui-links">
				<?php if ( defined( 'PSB_BC_PAGE' ) ) : ?>
					<li><a href="<?php echo esc_url( admin_url( 'edit.php?page=' . PSB_BC_PAGE ) ); ?>">انتشار مقاله‌ها در کانال‌ها</a></li>
				<?php endif; ?>
				<?php if ( defined( 'PSB_JOB_CPT' ) ) : ?>
					<li><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PSB_JOB_CPT . '&page=psb-jobs-settings' ) ); ?>">اعلان رزومه‌های همکاری با ما</a></li>
				<?php endif; ?>
			</ul></div>
			<div class="psb-ui-box"><h2>راهنمای کامل</h2><p style="margin:0">ساخت ربات، رله تلگرام و نمونه تنظیم پیامک در فایل <code dir="ltr">themes/PSB-CO/RFQ.md</code> آمده است.</p></div>
		</aside></div>
	</form>
	<?php
	psb_ui_close();
}

/* -------------------------------------------------------------------------
 * Save + test handler
 * ---------------------------------------------------------------------- */

add_action(
	'admin_post_psb_rfq_save',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		check_admin_referer( 'psb_rfq_save' );
		$tab = isset( $_POST['tab'] ) && 'channels' === $_POST['tab'] ? 'channels' : 'settings';

		if ( 'settings' === $tab ) {
			$in = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore -- sanitised below.
			update_option( 'psb_rfq_settings', psb_rfq_sanitize_settings( $in ), true );
			psb_rfq_flash( 'تنظیمات ذخیره شد.' );
			wp_safe_redirect( psb_rfq_settings_url() );
			exit;
		}

		$in = isset( $_POST['c'] ) && is_array( $_POST['c'] ) ? wp_unslash( $_POST['c'] ) : array(); // phpcs:ignore -- sanitised below.
		psb_rfq_save_channels( psb_rfq_sanitize_channels( $in ) );

		$labels = psb_rfq_channel_labels();
		if ( ! empty( $_POST['psb_rfq_test'] ) && is_array( $_POST['psb_rfq_test'] ) ) {
			$ch = sanitize_key( key( $_POST['psb_rfq_test'] ) );
			if ( isset( $labels[ $ch ] ) ) {
				$r = psb_rfq_test_channel( $ch );
				psb_rfq_flash( $labels[ $ch ] . ' — ' . ( $r[0] ? 'پیام تست ارسال شد: ' : 'ارسال تست ناموفق: ' ) . $r[1], $r[0] );
			}
		} elseif ( ! empty( $_POST['psb_rfq_updates'] ) && is_array( $_POST['psb_rfq_updates'] ) ) {
			$ch = sanitize_key( key( $_POST['psb_rfq_updates'] ) );
			if ( in_array( $ch, array( 'bale', 'telegram' ), true ) ) {
				$cfg = psb_rfq_channels();
				psb_rfq_reset_breaker( psb_rfq_channel_url( $ch ) );
				$r = psb_rfq_bot_updates( $ch, $cfg[ $ch ] );
				psb_rfq_flash( $labels[ $ch ] . ' — ' . $r[1], $r[0] );
			}
		} else {
			psb_rfq_flash( 'تنظیمات کانال‌ها ذخیره شد.' );
		}
		wp_safe_redirect( psb_rfq_settings_url( 'psb-rfq-channels' ) );
		exit;
	}
);

/** Sanitize the general settings. */
function psb_rfq_sanitize_settings( $in ) {
	$def = psb_rfq_default_settings();
	$out = array(
		'max_files'       => min( 10, max( 1, absint( isset( $in['max_files'] ) ? $in['max_files'] : $def['max_files'] ) ) ),
		'max_mb'          => min( 200, max( 1, absint( isset( $in['max_mb'] ) ? $in['max_mb'] : $def['max_mb'] ) ) ),
		'ext'             => implode( ',', array_filter( array_map( 'sanitize_key', explode( ',', strtolower( isset( $in['ext'] ) ? (string) $in['ext'] : '' ) ) ) ) ),
		'rate_limit'      => min( 100, max( 1, absint( isset( $in['rate_limit'] ) ? $in['rate_limit'] : 5 ) ) ),
		'min_seconds'     => min( 60, absint( isset( $in['min_seconds'] ) ? $in['min_seconds'] : 4 ) ),
		'challenge'       => empty( $in['challenge'] ) ? 0 : 1,
		'sms_daily_cap'   => min( 10000, absint( isset( $in['sms_daily_cap'] ) ? $in['sms_daily_cap'] : $def['sms_daily_cap'] ) ),
		'upload_ip_mb'    => min( 10000, max( 1, absint( isset( $in['upload_ip_mb'] ) ? $in['upload_ip_mb'] : $def['upload_ip_mb'] ) ) ),
		'upload_total_mb' => min( 200000, max( 100, absint( isset( $in['upload_total_mb'] ) ? $in['upload_total_mb'] : $def['upload_total_mb'] ) ) ),
		'prefix'          => substr( strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', isset( $in['prefix'] ) ? (string) $in['prefix'] : '' ) ), 0, 8 ),
		'sales_phone'     => psb_rfq_text( isset( $in['sales_phone'] ) ? psb_rfq_latin( $in['sales_phone'] ) : '', 30 ),
		'sales_whatsapp'  => psb_rfq_text( isset( $in['sales_whatsapp'] ) ? psb_rfq_latin( $in['sales_whatsapp'] ) : '', 30 ),
		'success_title'   => psb_rfq_text( isset( $in['success_title'] ) ? $in['success_title'] : '', 120 ),
		'success_message' => psb_rfq_textarea( isset( $in['success_message'] ) ? $in['success_message'] : '', 600 ),
		'response_time'   => psb_rfq_textarea( isset( $in['response_time'] ) ? $in['response_time'] : '', 400 ),
		'privacy_note'    => psb_rfq_textarea( isset( $in['privacy_note'] ) ? $in['privacy_note'] : '', 600 ),
		'lists'           => array(),
		'fields'          => array(),
	);
	foreach ( array( 'ext', 'prefix', 'success_title', 'success_message', 'response_time' ) as $k ) {
		if ( '' === $out[ $k ] ) {
			$out[ $k ] = $def[ $k ];
		}
	}
	foreach ( array_keys( psb_rfq_list_defs() ) as $name ) {
		$v = isset( $in['lists'][ $name ] ) ? trim( sanitize_textarea_field( (string) $in['lists'][ $name ] ) ) : '';
		if ( '' !== $v && $v !== trim( $def['lists'][ $name ] ) ) {
			$out['lists'][ $name ] = $v; // Only store customised lists; empty = default.
		}
	}
	$allowed = array_merge( array_map( static function ( $k ) {
		return 'spec.' . $k;
	}, array_keys( psb_rfq_spec_defs() ) ), array_keys( psb_rfq_field_defs() ) );
	foreach ( $allowed as $key ) {
		$v = isset( $in['fields'][ $key ] ) ? sanitize_key( $in['fields'][ $key ] ) : 'show';
		if ( in_array( $v, array( 'required', 'hide' ), true ) ) {
			$out['fields'][ $key ] = $v;
		}
	}
	return $out;
}

/** Sanitize channel config; empty secret inputs keep the stored value. */
function psb_rfq_sanitize_channels( $in ) {
	$old = get_option( 'psb_rfq_channels', array() );
	$old = is_array( $old ) ? $old : array();
	$def = psb_rfq_default_channels();
	$out = array();
	$url = static function ( $v, $fallback ) {
		$v = esc_url_raw( trim( (string) $v ), array( 'https', 'http' ) );
		return $v ? untrailingslashit( $v ) : $fallback;
	};
	foreach ( $def as $ch => $d ) {
		if ( ! is_array( $d ) ) {
			continue;
		}
		$i   = isset( $in[ $ch ] ) && is_array( $in[ $ch ] ) ? $in[ $ch ] : array();
		$o   = array( 'enabled' => empty( $i['enabled'] ) ? 0 : 1 );
		$get = static function ( $k ) use ( $i ) {
			return isset( $i[ $k ] ) ? (string) $i[ $k ] : '';
		};
		switch ( $ch ) {
			case 'bale':
			case 'telegram':
				$o['chats'] = implode( "\n", array_map( static function ( $v ) {
					return preg_replace( '/[^0-9A-Za-z_@\-]/', '', $v );
				}, psb_rfq_lines( $get( 'chats' ) ) ) );
				$o['parse'] = in_array( $get( 'parse' ), array( 'html', 'markdown', 'plain' ), true ) ? $get( 'parse' ) : 'html';
				$o['files'] = empty( $i['files'] ) ? 0 : 1;
				$o['base']  = $url( $get( 'base' ), $d['base'] );
				if ( 'telegram' === $ch ) {
					$o['relay_header'] = preg_replace( '/[^A-Za-z0-9-]/', '', $get( 'relay_header' ) ) ?: 'X-Relay-Secret';
				}
				break;
			case 'whatsapp':
				$o['phone_id']     = preg_replace( '/\D+/', '', $get( 'phone_id' ) );
				$o['to']           = implode( "\n", array_map( 'psb_rfq_latin', array_map( 'sanitize_text_field', psb_rfq_lines( $get( 'to' ) ) ) ) );
				$o['template']     = preg_replace( '/[^a-z0-9_]/', '', strtolower( $get( 'template' ) ) );
				$o['lang']         = preg_replace( '/[^A-Za-z_]/', '', $get( 'lang' ) ) ?: 'fa';
				$o['base']         = $url( $get( 'base' ), $d['base'] );
				$o['version']      = preg_match( '/^v\d+(\.\d+)?$/', $get( 'version' ) ) ? $get( 'version' ) : $d['version'];
				$o['relay_header'] = preg_replace( '/[^A-Za-z0-9-]/', '', $get( 'relay_header' ) ) ?: 'X-Relay-Secret';
				break;
			case 'webhook':
				$o['url']     = $url( $get( 'url' ), '' );
				$o['headers'] = sanitize_textarea_field( $get( 'headers' ) );
				break;
			case 'email':
				$o['to']     = implode( "\n", array_filter( array_map( 'sanitize_email', psb_rfq_lines( $get( 'to' ) ) ), 'is_email' ) );
				$o['attach'] = empty( $i['attach'] ) ? 0 : 1;
				break;
			case 'sms':
				$o['method']      = 'GET' === strtoupper( $get( 'method' ) ) ? 'GET' : 'POST';
				$o['format']      = 'form' === $get( 'format' ) ? 'form' : 'json';
				$u                = trim( sanitize_text_field( $get( 'url' ) ) );
				$o['url']         = preg_match( '#^https?://#i', $u ) ? $u : '';
				$o['body']        = sanitize_textarea_field( $get( 'body' ) );
				$o['headers']     = sanitize_textarea_field( $get( 'headers' ) );
				$o['message']     = sanitize_textarea_field( $get( 'message' ) ) ?: $d['message'];
				$o['test_mobile'] = psb_rfq_mobile( $get( 'test_mobile' ) );
				break;
		}
		// Secrets: blank = keep, "__clear" = delete.
		$secrets = psb_rfq_secret_fields();
		foreach ( isset( $secrets[ $ch ] ) ? array_keys( $secrets[ $ch ] ) : array() as $sk ) {
			$new = trim( sanitize_text_field( $get( $sk ) ) );
			if ( ! empty( $i[ $sk . '__clear' ] ) ) {
				$o[ $sk ] = '';
			} elseif ( '' !== $new ) {
				$o[ $sk ] = $new;
			} else {
				$o[ $sk ] = isset( $old[ $ch ][ $sk ] ) ? (string) $old[ $ch ][ $sk ] : '';
			}
		}
		$out[ $ch ] = $o;
	}
	$out['files_max_mb'] = min( 50, max( 1, absint( isset( $in['files_max_mb'] ) ? $in['files_max_mb'] : 10 ) ) );
	return $out;
}
