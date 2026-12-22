<?php

/**
 * Strict OTP check (security fix 2026-11-26).
 * The old code compared `$saved != $otp`; with no pending code get_transient() is false
 * and PHP 8 treats false == "" as true, so an empty OTP logged in any user by phone.
 * Now: exact match only, 5 wrong tries per phone burns the code, plus a per-IP cap.
 */
function psb_otp_digits( $v ) {
	return preg_replace( '/\D+/', '', strtr( (string) $v, array( '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9' ) ) );
}

/** Hits of a counter in its current window (transient array( t => window start, n => hits )). */
function psb_otp_hits( $key ) {
	$rec = get_transient( $key );
	return is_array( $rec ) ? (int) $rec['n'] : (int) $rec;
}

/** Count one hit. The window runs from the first hit; later hits do not prolong it. */
function psb_otp_hit( $key, $window ) {
	$now = time();
	$rec = get_transient( $key );
	if ( ! is_array( $rec ) || $now - $rec['t'] >= $window ) {
		$rec = array( 't' => $now, 'n' => is_array( $rec ) ? 0 : (int) $rec );
	}
	++$rec['n'];
	set_transient( $key, $rec, max( 1, $rec['t'] + $window - $now ) );
	return $rec['n'];
}

/** Visitor IP as a key part. */
function psb_otp_ip_key() {
	return md5( isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '' );
}

/** One POST field, unslashed, always a string. */
function psb_otp_post( $k ) {
	return isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? (string) wp_unslash( $_POST[ $k ] ) : ''; // phpcs:ignore WordPress.Security -- nonce checked and value cleaned by the handlers
}

/**
 * The account an SMS code signs in to, or 0. `psb_login_phone` is written only after a correct code, so nobody can put
 * another person's number on their own account. Older accounts: billing_phone with is_phone_verified = 1 (when exactly
 * one has it). A number that was only typed (registration, address form) never matches.
 */
function psb_otp_find_user( $phone ) {
	$ids = get_users( array( 'meta_key' => 'psb_login_phone', 'meta_value' => $phone, 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	if ( $ids ) {
		return (int) $ids[0];
	}
	$ids = get_users(
		array(
			'number'     => 2,
			'orderby'    => 'ID',
			'fields'     => 'ID',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => 'billing_phone', 'value' => $phone ),
				array( 'key' => 'is_phone_verified', 'value' => '1' ),
				array( 'key' => 'psb_login_phone', 'compare' => 'NOT EXISTS' ),
			),
		)
	);
	return 1 === count( $ids ) ? (int) $ids[0] : 0;
}

/** Record a number proved by SMS. The flag comes after billing_phone: changing that clears it (below). */
function psb_otp_save_phone( $user_id, $phone ) {
	update_user_meta( $user_id, 'billing_phone', $phone );
	update_user_meta( $user_id, 'psb_login_phone', $phone );
	update_user_meta( $user_id, 'is_phone_verified', '1' );
}

/** billing_phone changed (address form, profile, import): it is no longer a verified number. psb_login_phone stays. */
function psb_otp_phone_changed( $user_id, $new ) {
	if ( '1' === (string) get_user_meta( $user_id, 'is_phone_verified', true ) && psb_otp_digits( get_user_meta( $user_id, 'billing_phone', true ) ) !== psb_otp_digits( is_scalar( $new ) ? $new : '' ) ) {
		update_user_meta( $user_id, 'is_phone_verified', '0' );
	}
}
add_action( 'update_user_meta', static function ( $mid, $user_id, $key, $value ) {
	if ( 'billing_phone' === $key ) {
		psb_otp_phone_changed( $user_id, $value );
	}
}, 10, 4 );
add_action( 'add_user_meta', static function ( $user_id, $key, $value ) {
	if ( 'billing_phone' === $key ) {
		psb_otp_phone_changed( $user_id, $value );
	}
}, 10, 3 );
add_action( 'delete_user_meta', static function ( $mids, $user_id, $key ) {
	if ( 'billing_phone' === $key ) {
		psb_otp_phone_changed( $user_id, '' );
	}
}, 10, 3 );

/** Sign in to an account. */
function psb_otp_login( $user_id ) {
	clean_user_cache( $user_id );
	wp_clear_auth_cookie();
	wp_set_current_user( $user_id );
	wp_set_auth_cookie( $user_id, true, is_ssl() );
}

/** A free user name made from the wanted one (SMS accounts never need it to sign in). */
function psb_otp_unique_username( $want ) {
	$base = substr( sanitize_user( $want, true ), 0, 50 );
	$base = strlen( $base ) >= 3 ? $base : 'user' . wp_rand( 1000, 9999 );
	$name = $base;
	for ( $i = 2; username_exists( $name ); $i++ ) {
		$name = $base . ( $i < 20 ? $i : wp_rand( 1000, 999999 ) );
	}
	return $name;
}

function psb_otp_verify( $phone, $otp ) {
	$phone = psb_otp_digits( $phone );
	$otp   = psb_otp_digits( $otp );
	if ( ! preg_match( '/^09\d{9}$/', $phone ) || ! preg_match( '/^\d{5}$/', $otp ) ) {
		return false;
	}
	$ip_key = 'otp_vfail_ip_' . psb_otp_ip_key();
	if ( psb_otp_hits( $ip_key ) >= 20 ) {
		return false;
	}
	$saved = get_transient( 'otp_' . $phone );
	if ( false === $saved || '' === (string) $saved || ! hash_equals( (string) $saved, $otp ) ) {
		$fail_key = 'otp_vfail_' . $phone;
		$fails    = psb_otp_hit( $fail_key, 10 * MINUTE_IN_SECONDS );
		psb_otp_hit( $ip_key, HOUR_IN_SECONDS );
		if ( $fails >= 5 ) {
			delete_transient( 'otp_' . $phone );
		}
		return false;
	}
	delete_transient( 'otp_vfail_' . $phone );
	return true;
}

/**
 * Fresh `my-nonce` for forms on page-cached HTML (security review M3). GET admin-ajax.php?action=psb_my_nonce
 * Works for guests (user 0 nonce) and logged-in users (their own session-bound nonce). Never cacheable.
 */
add_action('wp_ajax_psb_my_nonce', 'psb_ajax_my_nonce');
add_action('wp_ajax_nopriv_psb_my_nonce', 'psb_ajax_my_nonce');
function psb_ajax_my_nonce() {
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    nocache_headers();
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private', true);
    header('X-PSB-SW: no-store');
    wp_send_json_success(['nonce' => wp_create_nonce('my-nonce')]);
}

// ==========================================
// PLAN A: ورود و ثبت‌نام پیامکی (OTP)
// ==========================================

// ۱. ارسال OTP (Send OTP)
add_action('wp_ajax_nopriv_kavenegar_send_otp', 'handle_kavenegar_send_otp');
add_action('wp_ajax_kavenegar_send_otp', 'handle_kavenegar_send_otp');
function handle_kavenegar_send_otp() {
    check_ajax_referer('my-nonce', 'security');

    $phone = psb_otp_digits(psb_otp_post('phone'));
    if (!preg_match('/^09\d{9}$/', $phone)) {
        wp_send_json_error(['message' => 'شماره معتبر نیست']);
    }

    // 1. IP Rate Limiting (Max 5 attempts per 10 minutes)
    $ip_key = 'otp_ip_attempts_' . psb_otp_ip_key();
    if (psb_otp_hits($ip_key) >= 5) {
        wp_send_json_error(['message' => 'تعداد درخواست‌های شما از این آی‌پی بیش از حد مجاز است. لطفاً ۱۰ دقیقه دیگر دوباره تلاش کنید.']);
    }

    // 2. Phone Number Rate Limiting (Max 1 attempt per 60 seconds)
    $last_sent = get_transient('otp_sent_time_' . $phone);
    if ($last_sent) {
        wp_send_json_error(['message' => 'لطفاً پس از اتمام زمان تایمر (یک دقیقه) دوباره تلاش کنید.']);
    }

    // Limits are recorded before the request: a gateway that does not answer must not allow endless tries.
    psb_otp_hit($ip_key, 10 * MINUTE_IN_SECONDS);
    set_transient('otp_sent_time_' . $phone, true, 60);

    $otp = random_int(10000, 99999);
    set_transient('otp_' . $phone, $otp, 3 * MINUTE_IN_SECONDS);

    // Get Kavenegar credentials securely from constants or ACF Option page
    $api_key = defined('KAVENEGAR_API_KEY') ? KAVENEGAR_API_KEY : get_field('kavenegar_api_key', 'option');
    $template = defined('KAVENEGAR_TEMPLATE') ? KAVENEGAR_TEMPLATE : get_field('kavenegar_template_name', 'option');

    if (empty($api_key) || $api_key === 'YOUR_KAVENEGAR_API_KEY') {
        $api_key = 'YOUR_KAVENEGAR_API_KEY'; // fallback placeholder
    }
    if (empty($template) || $template === 'YOUR_TEMPLATE_NAME') {
        $template = 'YOUR_TEMPLATE_NAME'; // fallback placeholder
    }

    $url = 'https://api.kavenegar.com/v1/' . rawurlencode($api_key) . '/verify/lookup.json?receptor=' . $phone . '&token=' . $otp . '&template=' . rawurlencode($template);

    $response = wp_remote_get($url);
    if (is_wp_error($response)) {
        // The code stays valid: after a timeout the SMS may still arrive.
        wp_send_json_error(['message' => 'ارتباط با سامانه پیامک برقرار نشد. لطفاً یک دقیقه دیگر دوباره تلاش کنید.']);
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode((string) wp_remote_retrieve_body($response), true);
    $status = (int) ($body['return']['status'] ?? $code);
    if (200 !== $code || 200 !== $status) { // refused: wrong key, no credit, unknown template …
        delete_transient('otp_' . $phone);
        delete_transient('otp_sent_time_' . $phone);
        error_log('PSB OTP: Kavenegar refused the SMS (HTTP ' . $code . ', status ' . $status . ')'); // phpcs:ignore
        wp_send_json_error(['message' => 'ارسال پیامک انجام نشد. لطفاً کمی بعد دوباره تلاش کنید یا با رمز عبور وارد شوید.']);
    }

    wp_send_json_success(['message' => 'کد ارسال شد', 'timer' => 60]);
}

// ۲. بررسی OTP و وضعیت کاربر
add_action('wp_ajax_nopriv_kavenegar_verify_otp', 'handle_kavenegar_verify_otp');
function handle_kavenegar_verify_otp() {
    check_ajax_referer('my-nonce', 'security');

    $phone = psb_otp_digits(psb_otp_post('phone'));
    $otp = psb_otp_digits(psb_otp_post('otp'));

    if (!psb_otp_verify($phone, $otp)) {
        wp_send_json_error(['message' => 'کد تأیید اشتباه است یا منقضی شده.']);
    }

    $user_id = psb_otp_find_user($phone);

    if ($user_id) {
        // کاربر وجود دارد -> لاگین
        if (user_can($user_id, 'manage_options')) {
            wp_send_json_error(['message' => 'ورود پیامکی برای حساب مدیر فعال نیست؛ لطفاً با نام کاربری و رمز وارد شوید.']);
        }

        // شماره با کد پیامکی ثابت شد؛ از این پس ورود پیامکی فقط با همین فیلد انجام می‌شود.
        update_user_meta($user_id, 'psb_login_phone', $phone);
        psb_otp_login($user_id);

        delete_transient('otp_' . $phone);
        wp_send_json_success(['action' => 'logged_in']);
    } else {
        wp_send_json_success(['action' => 'needs_registration']);
    }
}

// ۳. تکمیل ثبت‌نام کاربر جدید با پیامک
add_action('wp_ajax_nopriv_kavenegar_register_user', 'handle_kavenegar_register_user');
function handle_kavenegar_register_user() {
    check_ajax_referer('my-nonce', 'security');

    $phone = psb_otp_digits(psb_otp_post('phone'));
    $otp = psb_otp_digits(psb_otp_post('otp'));

    if (!psb_otp_verify($phone, $otp)) {
        wp_send_json_error(['message' => 'نشست شما منقضی شده است. لطفاً دوباره تلاش کنید.']);
    }

    $user_id = psb_otp_find_user($phone); // registered a moment ago (double press, second tab)
    if ($user_id) {
        if (user_can($user_id, 'manage_options')) {
            wp_send_json_error(['message' => 'ورود پیامکی برای حساب مدیر فعال نیست؛ لطفاً با نام کاربری و رمز وارد شوید.']);
        }
        psb_otp_login($user_id);
        delete_transient('otp_' . $phone);
        wp_send_json_success(['action' => 'logged_in']);
    }

    $name = sanitize_text_field(psb_otp_post('name'));
    $email = sanitize_email(psb_otp_post('email'));

    if ('' === $name || !is_email($email)) {
        wp_send_json_error(['message' => 'نام و ایمیل معتبر را وارد کنید.']);
    }
    if (email_exists($email)) {
        wp_send_json_error(['message' => 'با این ایمیل حسابی ثبت شده است. با رمز عبور وارد شوید و شماره موبایل را در «جزئیات حساب» تأیید کنید، یا ایمیل دیگری بنویسید.']);
    }

    $username = psb_otp_unique_username(psb_otp_post('username'));
    $random_password = wp_generate_password(24);
    $user_id = wp_create_user($username, $random_password, $email);

    if (is_wp_error($user_id)) {
        wp_send_json_error(['message' => $user_id->get_error_message()]);
    }

    $role = class_exists('WooCommerce') ? 'customer' : 'subscriber';
    wp_update_user(['ID' => $user_id, 'display_name' => $name, 'first_name' => $name, 'role' => $role]);

    update_user_meta($user_id, 'shipping_phone', $phone);
    update_user_meta($user_id, 'billing_first_name', $name);
    update_user_meta($user_id, 'shipping_first_name', $name);
    update_user_meta($user_id, 'billing_email', $email);
    psb_otp_save_phone($user_id, $phone);

    psb_otp_login($user_id);

    delete_transient('otp_' . $phone);
    wp_send_json_success(['action' => 'registered_and_logged_in']);
}

// ==========================================
// PLAN B: ورود و ثبت‌نام کلاسیک (با رمز عبور)
// ==========================================

// ۴. ورود با ایمیل/نام کاربری
add_action('wp_ajax_nopriv_classic_login', 'handle_classic_login');
function handle_classic_login() {
    check_ajax_referer('my-nonce', 'security');

    $username = sanitize_text_field(psb_otp_post('username'));
    $password = psb_otp_post('password');
    $wrong = ['message' => 'نام کاربری یا رمز عبور اشتباه است.'];

    $account = get_user_by('login', $username) ?: get_user_by('email', $username);

    // Failed tries in 15 minutes: 10 per account (user name and e-mail count together), 60 per IP (an office shares one).
    $ip_key = 'psb_login_ip_' . psb_otp_ip_key();
    $user_key = 'psb_login_user_' . md5($account ? 'id' . $account->ID : strtolower($username));
    if (psb_otp_hits($ip_key) >= 60 || psb_otp_hits($user_key) >= 10) {
        wp_send_json_error(['message' => 'تعداد تلاش‌های ناموفق زیاد است. لطفاً ۱۵ دقیقه دیگر دوباره تلاش کنید یا رمز عبور را بازیابی کنید.']);
    }

    // Administrators sign in on their own page; the answer is the same as for a wrong password.
    $user = null;
    if ($account && !user_can($account, 'manage_options')) {
        // Until 1405-10 this form stored passwords with ' " \ slashed: accept that once and store the real one.
        if ($password !== wp_slash($password) && !wp_check_password($password, $account->user_pass, $account->ID) && wp_check_password(wp_slash($password), $account->user_pass, $account->ID)) {
            wp_set_password($password, $account->ID);
        }
        $user = wp_signon(['user_login' => $account->user_login, 'user_password' => $password, 'remember' => true], is_ssl());
    }

    if (!$user || is_wp_error($user)) {
        psb_otp_hit($ip_key, 15 * MINUTE_IN_SECONDS);
        psb_otp_hit($user_key, 15 * MINUTE_IN_SECONDS);
        wp_send_json_error($wrong);
    }
    delete_transient($user_key);
    wp_send_json_success(['action' => 'logged_in']);
}

// ۵. ثبت نام با رمز عبور
add_action('wp_ajax_nopriv_classic_register', 'handle_classic_register');
function handle_classic_register() {
    check_ajax_referer('my-nonce', 'security');

    $name = sanitize_text_field(psb_otp_post('name'));
    $username = sanitize_user(psb_otp_post('username'), true);
    $email = sanitize_email(psb_otp_post('email'));
    $password = psb_otp_post('password');
    $phone = psb_otp_digits(psb_otp_post('phone'));

    if ('' === $name) {
        wp_send_json_error(['message' => 'نام و نام خانوادگی را وارد کنید.']);
    }
    if (strlen($username) < 3 || !validate_username($username)) {
        wp_send_json_error(['message' => 'نام کاربری باید دست‌کم ۳ حرف انگلیسی یا عدد باشد.']);
    }
    if (!is_email($email)) {
        wp_send_json_error(['message' => 'ایمیل معتبر نیست.']);
    }
    if (mb_strlen($password) < 8 || strtolower($password) === strtolower($username)) {
        wp_send_json_error(['message' => 'رمز عبور باید دست‌کم ۸ نویسه و متفاوت با نام کاربری باشد.']);
    }
    if (!preg_match('/^09\d{9}$/', $phone)) {
        wp_send_json_error(['message' => 'شماره موبایل نامعتبر است.']);
    }

    // Only a number proved by SMS belongs to an account; one that was just typed must not block its real owner.
    if (psb_otp_find_user($phone)) {
        wp_send_json_error(['message' => 'این شماره موبایل قبلاً در سیستم ثبت شده است. با پیامک وارد شوید.']);
    }

    if (username_exists($username) || email_exists($email)) {
        wp_send_json_error(['message' => 'نام کاربری یا ایمیل از قبل وجود دارد.']);
    }

    $ip_key = 'psb_reg_ip_' . psb_otp_ip_key();
    if (psb_otp_hits($ip_key) >= 10) {
        wp_send_json_error(['message' => 'تعداد ثبت‌نام از این اتصال زیاد است. لطفاً یک ساعت دیگر دوباره تلاش کنید.']);
    }

    $user_id = wp_create_user($username, $password, $email);
    if (is_wp_error($user_id)) {
        wp_send_json_error(['message' => $user_id->get_error_message()]);
    }

    $role = class_exists('WooCommerce') ? 'customer' : 'subscriber';
    wp_update_user(['ID' => $user_id, 'display_name' => $name, 'first_name' => $name, 'role' => $role]);

    update_user_meta($user_id, 'billing_phone', $phone);
    update_user_meta($user_id, 'shipping_phone', $phone);
    update_user_meta($user_id, 'billing_first_name', $name);
    update_user_meta($user_id, 'shipping_first_name', $name);
    update_user_meta($user_id, 'billing_email', $email);

    // **جدید: ثبت وضعیت تأیید نشده چون فقط تایپ شده است**
    update_user_meta($user_id, 'is_phone_verified', '0');
    psb_otp_hit($ip_key, HOUR_IN_SECONDS);

    psb_otp_login($user_id);

    wp_send_json_success(['action' => 'registered_and_logged_in']);
}

// ==========================================
// تنظیمات پنل مدیریت وردپرس
// ==========================================

add_filter('manage_users_columns', 'add_phone_column_to_users_table');
function add_phone_column_to_users_table($columns) {
    $columns['billing_phone'] = 'شماره موبایل';
    return $columns;
}

add_filter('manage_users_custom_column', 'show_phone_data_in_users_table', 10, 3);
function show_phone_data_in_users_table($val, $column_name, $user_id) {
    if ($column_name === 'billing_phone') {
        $phone = get_user_meta($user_id, 'billing_phone', true);
        $is_verified = get_user_meta($user_id, 'is_phone_verified', true);

        if (!$phone) return 'ندارد';

        // نمایش وضعیت تأیید در لیست کاربران ادمین
        $badge = $is_verified === '1'
            ? '<span style="color:green; font-weight:bold; font-size:11px;">(تأیید شده)</span>'
            : '<span style="color:red; font-weight:bold; font-size:11px;">(تأیید نشده)</span>';

        return esc_html($phone) . ' ' . $badge;
    }
    return $val;
}

// ==========================================
// حساب کاربری ووکامرس (آپدیت امن شماره با OTP)
// ==========================================

add_action('wp_ajax_update_user_phone_with_otp', 'handle_update_user_phone_with_otp');
function handle_update_user_phone_with_otp() {
    check_ajax_referer('my-nonce', 'security');

    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'لطفاً ابتدا وارد حساب خود شوید.']);
    }

    $phone = psb_otp_digits(psb_otp_post('phone'));
    $otp = psb_otp_digits(psb_otp_post('otp'));

    if (!psb_otp_verify($phone, $otp)) {
        wp_send_json_error(['message' => 'کد تأیید اشتباه است یا منقضی شده.']);
    }

    $current_user_id = get_current_user_id();
    $owner = psb_otp_find_user($phone);

    if ($owner && $owner !== $current_user_id) {
        wp_send_json_error(['message' => 'این شماره توسط کاربر دیگری ثبت شده است.']);
    }

    update_user_meta($current_user_id, 'shipping_phone', $phone);
    psb_otp_save_phone($current_user_id, $phone);
    delete_transient('otp_' . $phone);

    wp_send_json_success(['message' => 'شماره موبایل با موفقیت به‌روزرسانی و تأیید شد.']);
}

add_action('woocommerce_edit_account_form', 'render_otp_phone_updater_in_my_account');
function render_otp_phone_updater_in_my_account() {
    $user_id = get_current_user_id();
    $current_phone = get_user_meta($user_id, 'billing_phone', true);
    $is_verified = get_user_meta($user_id, 'is_phone_verified', true);

    $display_phone = $current_phone ? $current_phone : 'ثبت نشده';

    // ساخت بج گرافیکی برای کاربر
    $status_html = '';
    if ($current_phone) {
        if ($is_verified === '1') {
            $status_html = '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800 mr-2">تأیید شده</span>';
            $btn_text = 'تغییر شماره';
        } else {
            $status_html = '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800 mr-2">تأیید نشده</span>';
            $btn_text = 'تأیید یا تغییر شماره';
        }
    } else {
        $btn_text = 'ثبت شماره موبایل';
    }
    ?>
    <div x-data="myAccountPhoneUpdater()" class="w-full mt-8 mb-8 p-6 bg-gray-50 border border-gray-200 rounded-xl">
        <h3 class="text-lg font-bold text-gray-800 mb-4">شماره موبایل حساب کاربری</h3>

        <div x-show="!isEditing" class="flex items-center justify-between">
            <div>
                <span class="text-sm text-gray-500 block mb-1">شماره فعلی شما:</span>
                <div class="flex items-center">
                    <span class="font-bold text-lg dir-ltr block text-left" x-text="currentPhoneDisplay"><?php echo esc_html($display_phone); ?></span>
                    <?php echo $status_html; ?>
                </div>
            </div>
            <button type="button" @click="isEditing = true" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700 transition">
                <?php echo $btn_text; ?>
            </button>
        </div>

        <div x-show="isEditing" style="display: none;" class="mt-4 border-t border-gray-200 pt-4">
            <template x-if="message">
                <div :class="isError ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'" class="p-3 rounded-lg text-sm mb-4 text-center" x-text="message"></div>
            </template>

            <div x-show="step === 1">
                <label class="block text-gray-700 text-sm font-bold mb-2">شماره موبایل جدید جهت تأیید</label>
                <div class="flex gap-2">
                    <input type="tel" x-model="newPhone" placeholder="09123456789" class="w-full px-4 py-2 rounded-lg border border-gray-300 text-left dir-ltr focus:ring-2 focus:ring-blue-500">
                    <button type="button" @click="sendUpdateOtp()" :disabled="isLoading" class="whitespace-nowrap px-4 py-2 bg-primary text-white font-bold rounded-lg hover:bg-primary/90 transition disabled:opacity-50">
                        <span x-show="!isLoading">ارسال کد</span>
                        <span x-show="isLoading">لطفاً صبر کنید…</span>
                    </button>
                </div>
                <button type="button" @click="cancelEdit()" class="mt-3 text-sm text-gray-500 hover:text-gray-800">انصراف</button>
            </div>

            <div x-show="step === 2" style="display: none;">
                <label class="block text-gray-700 text-sm font-bold mb-2">کد تأیید پیامک شده</label>
                <input type="text" x-model="otp" autocomplete="one-time-code" inputmode="numeric" placeholder="- - - -" class="w-full px-4 py-3 rounded-lg border border-gray-300 text-center tracking-widest text-xl mb-3 focus:ring-2 focus:ring-blue-500">

                <div class="flex gap-2">
                    <button type="button" @click="verifyUpdateOtp()" :disabled="isLoading" class="w-full px-4 py-3 bg-green-600 text-white font-bold rounded-lg hover:bg-green-700 transition disabled:opacity-50">
                        <span x-show="!isLoading">تأیید و ذخیره</span>
                        <span x-show="isLoading">در حال بررسی...</span>
                    </button>
                    <button type="button" @click="step = 1" class="w-1/3 px-4 py-3 bg-gray-200 text-gray-700 font-bold rounded-lg hover:bg-gray-300 transition">
                        اصلاح شماره
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('myAccountPhoneUpdater', () => ({
                isEditing: false,
                step: 1,
                newPhone: '',
                otp: '',
                isLoading: false,
                message: '',
                isError: false,
                currentPhoneDisplay: '<?php echo esc_js($display_phone); ?>',
                ajaxUrl: '/wp-admin/admin-ajax.php',

                cancelEdit() {
                    this.isEditing = false;
                    this.step = 1;
                    this.newPhone = '';
                    this.message = '';
                },

                digits: v => String(v || '').replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\D/g, ''),

                async sendUpdateOtp() {
                    if (this.isLoading) return;
                    this.newPhone = this.digits(this.newPhone);
                    if (!this.newPhone.match(/^09\d{9}$/)) {
                        this.isError = true;
                        this.message = 'شماره موبایل نامعتبر است.';
                        return;
                    }
                    this.isLoading = true;
                    this.message = '';

                    let formData = new FormData();
                    formData.append('action', 'kavenegar_send_otp');
                    formData.append('phone', this.newPhone);
                    let nonce = (typeof jsData !== 'undefined' && jsData.nonce) ? jsData.nonce : '';
                    if (typeof window.psbFreshNonce === 'function') nonce = await window.psbFreshNonce(nonce);
                    if (nonce) formData.append('security', nonce);

                    try {
                        let response = await fetch(this.ajaxUrl, { method: 'POST', body: formData });
                        let result = await response.json();
                        this.isLoading = false;

                        if (result.success) {
                            this.step = 2;
                            this.isError = false;
                            this.message = 'کد تأیید ارسال شد.';
                        } else {
                            this.isError = true;
                            this.message = result.data.message || 'خطا در ارسال پیامک';
                        }
                    } catch (e) {
                        this.isLoading = false;
                        this.isError = true;
                        this.message = 'خطای شبکه';
                    }
                },

                async verifyUpdateOtp() {
                    if (this.isLoading) return;
                    this.otp = this.digits(this.otp);
                    if (this.otp.length < 4) return;
                    this.isLoading = true;
                    this.message = '';

                    let formData = new FormData();
                    formData.append('action', 'update_user_phone_with_otp');
                    formData.append('phone', this.newPhone);
                    formData.append('otp', this.otp);
                    let nonce = (typeof jsData !== 'undefined' && jsData.nonce) ? jsData.nonce : '';
                    if (typeof window.psbFreshNonce === 'function') nonce = await window.psbFreshNonce(nonce);
                    if (nonce) formData.append('security', nonce);

                    try {
                        let response = await fetch(this.ajaxUrl, { method: 'POST', body: formData });
                        let result = await response.json();
                        this.isLoading = false;

                        if (result.success) {
                            this.isError = false;
                            this.message = result.data.message;
                            // رفرش صفحه برای آپدیت شدن ویژوال وضعیت به "تأیید شده"
                            setTimeout(() => { window.location.reload(); }, 1500);
                        } else {
                            this.isError = true;
                            this.message = result.data.message || 'کد اشتباه است.';
                        }
                    } catch (e) {
                        this.isLoading = false;
                        this.isError = true;
                        this.message = 'خطای شبکه';
                    }
                }
            }))
        })
    </script>
    <?php
}
// ==========================================
// قوانین ریدایرکت برای صفحه ورود اختصاصی
// ==========================================

/** نشانی «حساب کاربری»؛ اگر برگهٔ آن در سایت نباشد (یا منتشر نشده باشد) صفحهٔ اصلی، نه صفحهٔ سفید یا ۴۰۴. */
function psb_account_url() {
    $id = (int) get_option('woocommerce_myaccount_page_id');
    return $id && 'publish' === get_post_status($id) ? get_permalink($id) : home_url('/');
}

/** «فراموشی رمز»: برگهٔ بازیابی ووکامرس زیر «حساب کاربری» است؛ بدون آن برگه، صفحهٔ تماس. */
function psb_lost_password_url() {
    return home_url('/') === psb_account_url() ? home_url('/contact-us/') : wp_lostpassword_url();
}

add_action('template_redirect', 'custom_login_redirect_rules');
function custom_login_redirect_rules() {

    // مطمئن می‌شویم که ووکامرس فعال است تا خطایی رخ ندهد
    if (class_exists('WooCommerce')) {

        // ۱. اگر کاربر لاگین نکرده است و می‌خواهد صفحه حساب کاربری را ببیند -> انتقال به صفحه لاگین شما
        // «فراموشی رمز» و پیوند بازیابی در ایمیل روی همین صفحه‌اند و باید برای مهمان باز بمانند.
        if (is_account_page() && !is_user_logged_in() && !is_wc_endpoint_url('lost-password')) {
            wp_redirect(home_url('/login/'));
            exit;
        }

        // ۲. اگر کاربر لاگین کرده است و می‌خواهد صفحه لاگین را ببیند -> انتقال به حساب کاربری
        // نکته: اگر نامک (Slug) برگه ورود شما چیزی غیر از "login" است، کلمه زیر را تغییر دهید
        if (is_page('login') && is_user_logged_in()) {
            wp_safe_redirect(psb_account_url());
            exit;
        }

    }
}