<?php
/**
 * Careers — notifications: e-mail (wp_mail, résumé attached), Bale and Telegram (RFQ bot transport and tokens;
 * HR chat IDs optional, otherwise the RFQ chats). Sent after the HTTP response is flushed; logged per channel.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** Channel labels. */
function psb_jobs_channel_labels() {
	return array(
		'bale'     => 'بات بله',
		'telegram' => 'بات تلگرام',
		'email'    => 'ایمیل',
	);
}

/** Bot config for careers: RFQ token/base + HR chat IDs (fallback: RFQ chats) + résumé switch. */
function psb_jobs_bot_cfg( $ch ) {
	$all = psb_rfq_channels();
	$cfg = isset( $all[ $ch ] ) ? $all[ $ch ] : array();
	$own = trim( (string) psb_jobs_opt( 'bale' === $ch ? 'bale_chats' : 'tg_chats' ) );
	if ( '' !== $own ) {
		$cfg['chats'] = $own;
	}
	$cfg['files'] = (int) psb_jobs_opt( 'send_resume', 1 );
	return $cfg;
}

/** E-mail recipients (fallback: RFQ e-mail recipients, then the admin e-mail). */
function psb_jobs_email_to() {
	$to = array_filter( psb_rfq_lines( psb_jobs_opt( 'email_to' ) ), 'is_email' );
	if ( ! $to ) {
		$all = psb_rfq_channels();
		$to  = array_filter( psb_rfq_lines( isset( $all['email']['to'] ) ? $all['email']['to'] : '' ), 'is_email' );
	}
	if ( ! $to ) {
		$to = array( (string) get_option( 'admin_email' ) );
	}
	return array_values( $to );
}

/** Channels that are on (bots only when a token exists). */
function psb_jobs_enabled_channels() {
	$out = array();
	foreach ( array( 'bale' => 'bale_on', 'telegram' => 'tg_on' ) as $ch => $key ) {
		$cfg = psb_jobs_bot_cfg( $ch );
		if ( psb_jobs_opt( $key ) && ! empty( $cfg['token'] ) && psb_rfq_lines( isset( $cfg['chats'] ) ? $cfg['chats'] : '' ) ) {
			$out[] = $ch;
		}
	}
	if ( psb_jobs_opt( 'email_on' ) ) {
		$out[] = 'email';
	}
	return $out;
}

/** Message lines (RFQ marker format: psb_rfq_b bold, psb_rfq_c code). */
function psb_jobs_message_lines( $post_id, $d ) {
	$f     = $d['fields'];
	$lines = array( psb_rfq_b( '🧑‍💼 درخواست همکاری جدید' ), 'کد پیگیری: ' . psb_rfq_c( $d['code'] ) );
	if ( $d['job_title'] ) {
		$lines[] = 'آگهی: ' . psb_rfq_m( $d['job_title'] );
	}
	if ( $d['position'] ) {
		$lines[] = 'موقعیت: ' . psb_rfq_b( psb_rfq_m( $d['position'] ) );
	}
	$lines[] = '';
	foreach ( psb_jobs_field_labels() as $k => $label ) {
		if ( 'about' === $k || empty( $f[ $k ] ) ) {
			continue;
		}
		$v = psb_jobs_field_value( $k, $f[ $k ] );
		if ( 'mobile' === $k || 'birth' === $k ) {
			$v = psb_rfq_fa( $v );
		}
		if ( '' !== $v ) {
			$lines[] = $label . ': ' . psb_rfq_m( $v );
		}
	}
	if ( ! empty( $f['about'] ) ) {
		$lines[] = '';
		$lines[] = psb_rfq_b( 'خلاصه سوابق:' );
		$lines[] = psb_rfq_m( mb_substr( $f['about'], 0, 1200 ) );
	}
	$lines[] = '';
	$lines[] = ! empty( $d['files'] ) ? '📎 رزومه پیوست شده است.' : 'رزومه پیوست نشده است.';
	if ( $post_id ) {
		$lines[] = 'پنل: ' . psb_job_app_edit_url( $post_id );
	}
	return $lines;
}

/** E-mail (HTML) with the résumé attached. */
function psb_jobs_send_email( $post_id, $d, $lines ) {
	$to      = psb_jobs_email_to();
	$f       = $d['fields'];
	$subject = '[درخواست همکاری] ' . $d['code'] . ' — ' . $f['name'] . ( $d['position'] ? ' — ' . $d['position'] : '' );
	$link    = $post_id ? psb_job_app_edit_url( $post_id ) : admin_url( 'edit.php?post_type=' . PSB_JOB_APP );
	$html    = '<div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;font-size:14px;line-height:1.9;color:#14171C">'
		. nl2br( psb_rfq_render( $lines, 'html' ) )
		. '<p style="margin-top:20px"><a href="' . esc_url( $link ) . '" style="background:#D60F1A;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none">مشاهده درخواست در پیشخوان</a></p></div>';
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( ! empty( $f['email'] ) && is_email( $f['email'] ) ) {
		$headers[] = 'Reply-To: ' . str_replace( array( "\r", "\n", '<', '>', ',' ), '', $f['name'] ) . ' <' . $f['email'] . '>';
	}
	$attach = array();
	foreach ( (array) $d['files'] as $file ) {
		$path = psb_rfq_file_path( $file );
		if ( $path && filesize( $path ) <= 15 * 1048576 ) {
			$attach[ $file['name'] ] = $path;
		}
	}
	$error = '';
	$catch = static function ( $wp_error ) use ( &$error ) {
		$error = $wp_error->get_error_message();
	};
	add_action( 'wp_mail_failed', $catch );
	$sent = wp_mail( $to, $subject, $html, $headers, $attach );
	remove_action( 'wp_mail_failed', $catch );
	if ( $sent ) {
		return array( true, 'ارسال شد به ' . implode( '، ', $to ) . ( $attach ? ' با رزومه پیوست' : '' ) );
	}
	return array( false, 'wp_mail ناموفق: ' . ( $error ? $error : 'تنظیمات ارسال ایمیل سرور (SMTP) را بررسی کنید.' ) );
}

/** One channel. */
function psb_jobs_send_channel( $ch, $post_id, $d ) {
	$lines = psb_jobs_message_lines( $post_id, $d );
	try {
		if ( 'email' === $ch ) {
			return psb_jobs_send_email( $post_id, $d, $lines );
		}
		if ( 'bale' === $ch || 'telegram' === $ch ) {
			$buttons = $post_id ? array( array( array( 'text' => 'مشاهده در پیشخوان', 'url' => psb_job_app_edit_url( $post_id ) ) ) ) : array();
			return psb_rfq_send_bot( $ch, psb_jobs_bot_cfg( $ch ), $lines, $buttons, array_filter( (array) $d['files'] ), $d['code'] );
		}
	} catch ( Throwable $e ) {
		return array( false, 'خطای داخلی: ' . $e->getMessage() );
	}
	return array( false, 'کانال ناشناخته' );
}

/**
 * Send and log.
 *
 * @param int         $post_id Application.
 * @param string|null $only    One channel (resend).
 * @param bool        $force   Ignore the lock (manual resend).
 */
function psb_jobs_dispatch( $post_id, $only = null, $force = false ) {
	$post_id = (int) $post_id;
	if ( PSB_JOB_APP !== get_post_type( $post_id ) ) {
		return;
	}
	if ( ! $force && ! add_post_meta( $post_id, '_psb_job_app_lock', time(), true ) ) {
		return;
	}
	wp_clear_scheduled_hook( 'psb_job_notify', array( $post_id ) );
	ignore_user_abort( true );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 120 ); // phpcs:ignore
	}
	$d   = psb_job_app_get( $post_id );
	$log = get_post_meta( $post_id, '_psb_job_app_log', true );
	$log = is_array( $log ) ? $log : array();
	foreach ( $only ? array( $only ) : psb_jobs_enabled_channels() as $ch ) {
		if ( ! isset( psb_jobs_channel_labels()[ $ch ] ) ) {
			continue;
		}
		if ( $force && 'email' !== $ch ) {
			psb_rfq_reset_breaker( psb_rfq_bot_base( $ch, psb_jobs_bot_cfg( $ch ) ) );
		}
		$r          = psb_jobs_send_channel( $ch, $post_id, $d );
		$log[ $ch ] = array(
			'ok'  => (bool) $r[0],
			'msg' => (string) $r[1],
			't'   => time(),
			'n'   => isset( $log[ $ch ]['n'] ) ? (int) $log[ $ch ]['n'] + 1 : 1,
		);
	}
	update_post_meta( $post_id, '_psb_job_app_log', $log );
}
add_action( 'psb_job_notify', 'psb_jobs_dispatch', 10, 1 );

/** Queue without delaying the response (same pattern as RFQ). */
function psb_jobs_queue_notifications( $post_id ) {
	if ( ! psb_jobs_enabled_channels() ) {
		return;
	}
	if ( ! wp_next_scheduled( 'psb_job_notify', array( (int) $post_id ) ) ) {
		wp_schedule_single_event( time(), 'psb_job_notify', array( (int) $post_id ) );
	}
	add_action(
		'shutdown',
		static function () use ( $post_id ) {
			if ( function_exists( 'fastcgi_finish_request' ) ) {
				fastcgi_finish_request();
				psb_jobs_dispatch( $post_id );
			} elseif ( function_exists( 'litespeed_finish_request' ) ) {
				litespeed_finish_request();
				psb_jobs_dispatch( $post_id );
			} elseif ( function_exists( 'spawn_cron' ) ) {
				spawn_cron();
			}
		},
		1000
	);
}

/** Test message to one channel (settings page). */
function psb_jobs_test_channel( $ch ) {
	$d = array(
		'code'      => 'JOB-' . psb_rfq_jyear() . '-TEST',
		'job'       => 0,
		'job_title' => '',
		'position'  => 'تولید و مونتاژ تابلو › مونتاژکار تابلو برق',
		'fields'    => array(
			'name'      => 'پیام آزمایشی',
			'mobile'    => '09120000000',
			'city'      => 'تهران',
			'education' => 'diploma',
			'exp'       => '2to5',
			'about'     => 'این پیام برای آزمایش اتصال اعلان‌های «همکاری با ما» ارسال شده است.',
		),
		'files'     => array(),
	);
	if ( 'email' !== $ch ) {
		psb_rfq_reset_breaker( psb_rfq_bot_base( $ch, psb_jobs_bot_cfg( $ch ) ) );
	}
	return psb_jobs_send_channel( $ch, 0, $d );
}
