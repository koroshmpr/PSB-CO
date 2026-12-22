<?php
/**
 * Estimator guard — the daily report to the admins (bot), and the text the bot's «گزارش امروز» and the dashboard use.
 *
 * An hourly cron sends the report once a day, in the first run at or after the set hour (site time zone). A day is done
 * only when a message arrived (option psb_eg_report_day); a failed one is tried again in the next hourly runs, also
 * after midnight, PSB_EG_REPORT_TRIES times at most.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

const PSB_EG_REPORT_TRIES = 6;

/** Rows of a day: per user → per device {name, min, projects, est, quote, draw, first, last}. */
function psb_eg_report_rows( $day ) {
	$rows = array();
	foreach ( psb_eg_activity( $day ) as $dev_id => $a ) {
		$d   = psb_eg_device( $dev_id );
		$who = $d && $d['user'] ? psb_eg_user_name( $d['user'] ) : '—';
		$rows[ $who ][] = $a + array( 'device' => $d ? $d['name'] : substr( $dev_id, 0, 8 ) );
	}
	ksort( $rows );
	return $rows;
}

/** A Jalali date for a Y-m-d day. */
function psb_eg_day_label( $day ) {
	$ts = ( new DateTimeImmutable( $day . ' 12:00', wp_timezone() ) )->getTimestamp();
	return function_exists( 'psb_rfq_jdate' ) ? psb_rfq_jdate( $ts, false ) : $day;
}

/**
 * The report as plain text. Every line starts with a Persian word or a mark, a name that may be Latin (computer, user)
 * closes its line or is followed by a colon, so the text reads right to left in the bots, the dashboard and the panel.
 */
function psb_eg_report_text( $day ) {
	$rows  = psb_eg_report_rows( $day );
	$lines = array( '📊 گزارش روزانهٔ برنامهٔ برآورد', 'تاریخ: ' . psb_eg_day_label( $day ), '' );
	if ( ! $rows ) {
		$lines[] = ( psb_eg_today() === $day ? 'امروز' : 'در این روز' ) . ' برنامه روی هیچ دستگاه مجازی باز نبوده است.';
	} else {
		$all     = array_merge( ...array_values( $rows ) );
		$lines[] = 'جمع کارکرد: ' . psb_eg_minutes( array_sum( array_column( $all, 'min' ) ) );
		$lines[] = psb_eg_fa( count( $rows ) ) . ' کاربر، ' . psb_eg_fa( count( $all ) ) . ' دستگاه';
	}
	foreach ( $rows as $who => $list ) {
		$lines[] = '';
		$lines[] = '👤 کاربر: ' . ( '—' === (string) $who ? 'نامشخص' : $who );
		if ( count( $list ) > 1 ) {
			$lines[] = 'جمع: ' . psb_eg_minutes( array_sum( array_column( $list, 'min' ) ) );
		}
		foreach ( $list as $a ) {
			$lines[] = '💻 دستگاه: ' . $a['device'];
			$lines[] = '   ▫️ زمان: ' . psb_eg_minutes( $a['min'] );
			arsort( $a['projects'] );
			$one = 1 === count( $a['projects'] );
			foreach ( array_slice( $a['projects'], 0, 5, true ) as $p => $m ) {
				// one project all the time: its minutes are the line above
				$same    = $one && abs( $m - $a['min'] ) < 1;
				$lines[] = '   ▫️ پروژه: ' . $p . ( $same || $m < 1 ? '' : '، ' . psb_eg_minutes( $m ) );
			}
			if ( count( $a['projects'] ) > 5 ) {
				$lines[] = '   ▫️ و ' . psb_eg_fa( count( $a['projects'] ) - 5 ) . ' پروژهٔ دیگر';
			}
			$counts = array();
			foreach ( array( 'est' => 'برآورد', 'quote' => 'پیش‌فاکتور', 'draw' => 'نقشه' ) as $k => $label ) {
				if ( ! empty( $a[ $k ] ) ) {
					$counts[] = psb_eg_fa( $a[ $k ] ) . ' ' . $label;
				}
			}
			if ( $counts ) {
				$lines[] = '   ▫️ خروجی گرفته‌شده: ' . implode( '، ', $counts );
			}
		}
	}
	$wait = array_filter( psb_eg_devices(), static function ( $d ) { return 'pending' === $d['status']; } );
	if ( $wait ) {
		$lines[] = '';
		$lines[] = '⏳ ' . psb_eg_fa( count( $wait ) ) . ' دستگاه منتظر تأیید شماست؛ دکمهٔ «دستگاه‌ها» را بزنید.';
	}
	return implode( "\n", array_merge( $lines, psb_eg_report_refused( $day ) ) );
}

/** The refused connections of a day, in plain words: which computer, how often, what it means and what to do. */
function psb_eg_report_refused( $day ) {
	$by = array();
	foreach ( psb_eg_get( 'psb_eg_log' ) as $e ) {
		if ( 'forged' === $e['kind'] && psb_eg_today( $e['t'] ) === $day ) {
			$name        = preg_match( '/«(.*?)»/u', $e['text'], $m ) ? $m[1] : 'نامشخص';
			$by[ $name ] = ( $by[ $name ] ?? 0 ) + 1;
		}
	}
	if ( ! $by ) {
		return array();
	}
	$lines = array( '', '⚠️ اتصال ردشده' );
	foreach ( $by as $name => $n ) {
		$lines[] = 'دستگاه: ' . $name;
		$lines[] = 'تعداد: ' . psb_eg_fa( $n ) . ' بار';
	}
	$lines[] = 'یعنی برنامه‌ای خود را این دستگاه معرفی کرد، ولی رمز ثبت‌شدهٔ آن را نداشت. سایت آن را نپذیرفت و دسترسی نداد.';
	$lines[] = 'علت معمول: نصب دوباره یا اجرای نسخهٔ دیگری از برنامه روی همان کامپیوتر.';
	$lines[] = 'اگر چنین کاری نشده، زمان و IP را در پیشخوان سایت، «امنیت برنامه برآورد ← رویدادها» ببینید.';
	return $lines;
}

function psb_eg_report_cron() {
	$s = psb_eg_settings();
	if ( 'off' === psb_eg_mode() || empty( $s['report'] ) ) {
		return;
	}
	$now = new DateTimeImmutable( 'now', wp_timezone() );
	$day  = $now->format( 'Y-m-d' );
	$done = (string) get_option( 'psb_eg_report_day', '' );
	$try  = psb_eg_get( 'psb_eg_report_try' ) + array( 'day' => '', 'n' => 0 );
	if ( (int) $now->format( 'G' ) < (int) $s['report_hour'] ) {
		// Before today's hour: only yesterday's report, when it failed or its last hour was missed (the day before was sent).
		$day = $now->modify( '-1 day' )->format( 'Y-m-d' );
		if ( $try['day'] !== $day && $done !== $now->modify( '-2 days' )->format( 'Y-m-d' ) ) {
			return;
		}
	}
	if ( $done >= $day ) {
		return;
	}
	$linked = false;
	foreach ( psb_eg_admins() as $u ) {
		foreach ( array_keys( PSB_EG_CHANNELS ) as $ch ) {
			$linked = $linked || ( ! empty( $u['chats'][ $ch ] ) && psb_eg_bot_cfg( $ch ) );
		}
	}
	$n = ( $try['day'] === $day ? (int) $try['n'] : 0 ) + 1;
	psb_eg_put( 'psb_eg_report_try', array( 'day' => $day, 'n' => $n ) );
	$sent = $linked ? psb_eg_notify_admins( psb_eg_report_text( $day ) ) : array();
	if ( $sent || ! $linked || $n >= PSB_EG_REPORT_TRIES ) {
		update_option( 'psb_eg_report_day', $day, false );
	}
	if ( $sent ) {
		$text = 'فرستاده شد (' . psb_eg_fa( count( $sent ) ) . ' چت)';
	} elseif ( ! $linked ) {
		$text = 'فرستاده نشد: هیچ مدیری به بات وصل نیست';
	} else {
		$text = 'فرستاده نشد: بات پاسخ نداد' . ( $n < PSB_EG_REPORT_TRIES ? '؛ ساعت بعد دوباره فرستاده می‌شود' : '' );
	}
	psb_eg_log( 'report', 'گزارش روزانه ' . $text );
}
add_action( 'psb_eg_report', 'psb_eg_report_cron' );
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'psb_eg_report' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'psb_eg_report' );
		}
	}
);
