<?php
/**
 * Careers — lists, settings (option psb_jobs_settings, no secrets), seed positions, Jalali helpers.
 *
 * Bot tokens are NOT stored here: Bale / Telegram use the RFQ channel config (psb_rfq_channels); this module only
 * keeps its own on/off switches and optional HR chat IDs / e-mail recipients.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** Kind of employment (job ads + applicant preference). */
function psb_jobs_types() {
	return array(
		'full_time'  => 'تمام‌وقت',
		'part_time'  => 'پاره‌وقت',
		'contract'   => 'پروژه‌ای / قراردادی',
		'internship' => 'کارآموزی',
	);
}

/** Education levels. 'any' is only offered on ads («مهم نیست»). */
function psb_jobs_education( $with_any = false ) {
	$list = array(
		'under_diploma' => 'زیر دیپلم',
		'diploma'       => 'دیپلم',
		'associate'     => 'کاردانی',
		'bachelor'      => 'کارشناسی',
		'master'        => 'کارشناسی ارشد',
		'phd'           => 'دکتری',
	);
	return $with_any ? array_merge( array( 'any' => 'مهم نیست' ), $list ) : $list;
}

/** Applicant experience bands. */
function psb_jobs_experience() {
	return array(
		'none'  => 'بدون سابقه کار',
		'lt2'   => 'کمتر از ۲ سال',
		'2to5'  => '۲ تا ۵ سال',
		'5to10' => '۵ تا ۱۰ سال',
		'gt10'  => 'بیش از ۱۰ سال',
	);
}

/** Military service status (optional field). */
function psb_jobs_military() {
	return array(
		'done'     => 'پایان خدمت',
		'exempt'   => 'معافیت دائم',
		'edu'      => 'معافیت تحصیلی',
		'pending'  => 'مشمول',
		'na'       => 'موضوعیت ندارد',
	);
}

/** When the applicant can start. */
function psb_jobs_start() {
	return array(
		'now'   => 'بلافاصله',
		'month' => 'تا یک ماه آینده',
		'later' => 'بیش از یک ماه دیگر',
	);
}

/** Application statuses (meta _psb_job_app_status). */
function psb_jobs_app_statuses() {
	return array(
		'new'       => 'جدید',
		'review'    => 'در حال بررسی',
		'interview' => 'دعوت به مصاحبه',
		'pool'      => 'بانک استعدادها',
		'hired'     => 'جذب شد',
		'rejected'  => 'رد شد',
	);
}

/** Résumé file types (all have a magic-byte check in psb_rfq_magic_ok()). */
function psb_jobs_resume_ext() {
	return array( 'pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png' );
}

/** Max résumé size in bytes (setting max_mb, capped by the server limit). */
function psb_jobs_max_bytes() {
	$mb  = max( 1, min( 20, (int) psb_jobs_opt( 'max_mb', 5 ) ) );
	$cap = wp_max_upload_size();
	return $cap ? min( $mb * 1048576, $cap ) : $mb * 1048576;
}

/**
 * Seed positions: department => positions. Inserted once (and only names that do not exist yet);
 * the list is then edited in «همکاری با ما ← موقعیت‌های شغلی».
 */
function psb_jobs_seed_positions() {
	return array(
		'تولید و مونتاژ تابلو'         => array( 'مونتاژکار تابلو برق', 'سیم‌کش (وایرمن) تابلو برق', 'تکنسین باسبار (برش و خم شینه)', 'برقکار صنعتی', 'کارگر تولید' ),
		'ساخت بدنه و رنگ'             => array( 'اپراتور CNC پانچ', 'اپراتور پرس‌برک (خم‌کاری ورق)', 'جوشکار', 'اپراتور رنگ پودری الکترواستاتیک' ),
		'طراحی و مهندسی'               => array( 'کارشناس طراحی تابلو برق', 'نقشه‌کش برق (AutoCAD / EPLAN)', 'کارشناس برق قدرت', 'کارشناس PLC و اتوماسیون', 'کارشناس برآورد و پیش‌فاکتور' ),
		'کنترل کیفیت و تست'            => array( 'کارشناس کنترل کیفیت (QC)', 'تکنسین تست تابلو', 'کارشناس تضمین کیفیت (QA)' ),
		'نصب، راه‌اندازی و خدمات'       => array( 'تکنسین نصب و راه‌اندازی', 'کارشناس خدمات پس از فروش' ),
		'فروش و بازرگانی'              => array( 'کارشناس فروش فنی', 'کارشناس بازرگانی و خرید', 'کارشناس کنترل پروژه و پیگیری سفارش' ),
		'برنامه‌ریزی و انبار'           => array( 'کارشناس برنامه‌ریزی و کنترل تولید', 'انباردار' ),
		'مالی و اداری'                 => array( 'حسابدار', 'کارشناس اداری و منابع انسانی', 'مسئول دفتر' ),
		'پشتیبانی'                    => array( 'راننده', 'نگهبان', 'خدمات' ),
		'کارآموزی'                    => array( 'کارآموز برق', 'کارآموز مکانیک' ),
	);
}

/** Default settings. Text fields are shown as they are (formal tone, no «ما»). */
function psb_jobs_default_settings() {
	$founded = defined( 'PSB_FOUNDED_JALALI' ) ? PSB_FOUNDED_JALALI : 1355;
	$fa      = function_exists( 'psb_fa_num' ) ? 'psb_fa_num' : 'strval';
	return array(
		'title'       => 'فرصت‌های شغلی پارس سوئیچ بورد',
		'lead'        => 'پارس سوئیچ بورد از سال ' . $fa( $founded ) . ' در طراحی و ساخت تابلوهای برق فشار متوسط، فشار ضعیف و فرمان و کنترل فعالیت می‌کند. فرصت‌های شغلی کارخانه و دفتر مرکزی در این صفحه منتشر می‌شوند؛ برای هر موقعیت می‌توانید مستقیم درخواست بفرستید یا رزومه خود را برای بانک استعدادها ثبت کنید.',
		'why'         => "سابقه‌ای از سال " . $fa( $founded ) . " | فعالیت مستمر در طراحی و ساخت تابلوهای برق صنعتی و ساختمانی.\nپروژه‌های صنعتی | ساخت تابلو برای پالایشگاه، پتروشیمی، بیمارستان، صنایع غذایی و مجتمع‌های ساختمانی.\nاستانداردهای کیفیت | تولید زیر نظام مدیریت کیفیت ISO 9001، همراه با گزارش‌های آزمون نوعی از آزمایشگاه‌های معتبر.",
		'steps'       => "ارسال درخواست | فرم را تکمیل کنید و در صورت تمایل رزومه را پیوست کنید.\nبررسی سوابق | درخواست توسط واحد منابع انسانی و مدیر واحد مربوط بررسی می‌شود.\nمصاحبه | در صورت تطابق سوابق، برای مصاحبه و در مشاغل فنی برای آزمون عملی دعوت می‌شوید.\nشروع همکاری | پس از توافق نهایی، تاریخ شروع و شرایط همکاری اعلام می‌شود.",
		'empty'       => 'در حال حاضر آگهی فعالی منتشر نشده است. رزومه خود را برای موقعیت مورد نظر ثبت کنید تا در صورت نیاز با شما تماس گرفته شود.',
		'success'     => 'درخواست شما ثبت شد. واحد منابع انسانی سوابق را بررسی می‌کند و در صورت تطابق با شرایط، از طریق شماره موبایل ثبت‌شده با شما تماس می‌گیرد.',
		'privacy'     => 'اطلاعات و رزومه شما فقط برای فرایند جذب نیرو در پارس سوئیچ بورد استفاده می‌شود و در اختیار شخص یا سازمان دیگری قرار نمی‌گیرد.',
		'show_closed' => 0,
		'max_mb'      => 5,
		'email_on'    => 1,
		'email_to'    => '',
		'bale_on'     => 1,
		'bale_chats'  => '',
		'tg_on'       => 1,
		'tg_chats'    => '',
		'send_resume' => 1,
	);
}

/** Merged settings. */
function psb_jobs_settings( $refresh = false ) {
	static $cache = null;
	if ( null === $cache || $refresh ) {
		$saved = get_option( 'psb_jobs_settings', array() );
		$cache = array_merge( psb_jobs_default_settings(), is_array( $saved ) ? $saved : array() );
	}
	return $cache;
}

/** One setting. */
function psb_jobs_opt( $key, $default = '' ) {
	$s = psb_jobs_settings();
	return isset( $s[ $key ] ) ? $s[ $key ] : $default;
}

/**
 * "Title | text" lines → list of array( title, text ).
 *
 * @param string $key Setting key (why | steps).
 */
function psb_jobs_pairs( $key ) {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) psb_jobs_opt( $key ) ) as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}
		$parts = array_map( 'trim', explode( '|', $line, 2 ) );
		$out[] = array( $parts[0], isset( $parts[1] ) ? $parts[1] : '' );
	}
	return $out;
}

/* -------------------------------------------------------------------------
 * Jalali dates (deadline is typed in Jalali, stored as Gregorian Y-m-d)
 * ---------------------------------------------------------------------- */

/** Jalali → Gregorian. */
function psb_jobs_j2g( $jy, $jm, $jd ) {
	$jy  += 1595;
	$days = -355668 + ( 365 * $jy ) + ( intdiv( $jy, 33 ) * 8 ) + intdiv( ( $jy % 33 ) + 3, 4 ) + $jd + ( ( $jm < 7 ) ? ( $jm - 1 ) * 31 : ( ( $jm - 7 ) * 30 ) + 186 );
	$gy   = 400 * intdiv( $days, 146097 );
	$days = $days % 146097;
	if ( $days > 36524 ) {
		$gy  += 100 * intdiv( --$days, 36524 );
		$days = $days % 36524;
		if ( $days >= 365 ) {
			$days++;
		}
	}
	$gy  += 4 * intdiv( $days, 1461 );
	$days = $days % 1461;
	if ( $days > 365 ) {
		$gy  += intdiv( $days - 1, 365 );
		$days = ( $days - 1 ) % 365;
	}
	$gd   = $days + 1;
	$leap = ( 0 === $gy % 4 && 0 !== $gy % 100 ) || 0 === $gy % 400;
	$ml   = array( 0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 );
	for ( $gm = 0; $gm < 13 && $gd > $ml[ $gm ]; $gm++ ) {
		$gd -= $ml[ $gm ];
	}
	return array( $gy, $gm, $gd );
}

/**
 * Parse a typed date: Jalali «۱۴۰۵/۱۱/۳۰» (also 1405-11-30) or Gregorian 2027-02-19 → 'Y-m-d' (Gregorian), or ''.
 */
function psb_jobs_parse_date( $raw ) {
	$raw = trim( psb_rfq_latin( (string) $raw ) );
	if ( ! preg_match( '#^(\d{4})[/.-](\d{1,2})[/.-](\d{1,2})$#', $raw, $m ) ) {
		return '';
	}
	list( , $y, $mo, $d ) = array_map( 'intval', $m );
	if ( $y < 1700 ) {
		if ( $mo < 1 || $mo > 12 || $d < 1 || $d > 31 || ( $mo > 6 && $d > 30 ) ) {
			return '';
		}
		list( $y, $mo, $d ) = psb_jobs_j2g( $y, $mo, $d );
	}
	return checkdate( $mo, $d, $y ) ? sprintf( '%04d-%02d-%02d', $y, $mo, $d ) : '';
}

/** Gregorian 'Y-m-d' → Jalali «۱۴۰۵/۱۱/۳۰» (or Latin digits). */
function psb_jobs_jdate( $ymd, $fa = true ) {
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $ymd, $m ) ) {
		return '';
	}
	list( $y, $mo, $d ) = psb_rfq_g2j( (int) $m[1], (int) $m[2], (int) $m[3] );
	$out                 = sprintf( '%04d/%02d/%02d', $y, $mo, $d );
	return $fa ? psb_rfq_fa( $out ) : $out;
}

/** Jalali date in words: «۳۰ بهمن ۱۴۰۵». */
function psb_jobs_jdate_words( $ymd ) {
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $ymd, $m ) ) {
		return '';
	}
	list( $y, $mo, $d ) = psb_rfq_g2j( (int) $m[1], (int) $m[2], (int) $m[3] );
	$months              = array( 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند' );
	return psb_rfq_fa( $d ) . ' ' . $months[ $mo - 1 ] . ' ' . psb_rfq_fa( $y );
}

/** Today in the site timezone, 'Y-m-d' (no wp_date(): Persian plugins filter it to Jalali). */
function psb_jobs_today() {
	return ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
}
