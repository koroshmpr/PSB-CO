<?php
/**
 * Estimator guard — the daily report to the admins (bot), and the text the bot's «گزارش امروز» and the dashboard use.
 *
 * An hourly cron sends the report once a day, in the first run at or after the set hour (site time zone).
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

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

function psb_eg_report_text( $day ) {
	$rows  = psb_eg_report_rows( $day );
	$lines = array( '📊 گزارش برنامهٔ برآورد — ' . psb_eg_day_label( $day ) );
	if ( ! $rows ) {
		$lines[] = '';
		$lines[] = 'امروز برنامه روی هیچ دستگاه مجازی باز نبوده است.';
	}
	$total = 0;
	foreach ( $rows as $who => $list ) {
		$lines[] = '';
		$lines[] = '👤 ' . $who;
		foreach ( $list as $a ) {
			$total += $a['min'];
			arsort( $a['projects'] );
			$projects = array();
			foreach ( array_slice( $a['projects'], 0, 5, true ) as $p => $m ) {
				$projects[] = $p . ( $m >= 1 ? ' (' . psb_eg_minutes( $m ) . ')' : '' );
			}
			$counts = array();
			foreach ( array( 'est' => 'برآورد', 'quote' => 'پیش‌فاکتور', 'draw' => 'نقشه' ) as $k => $label ) {
				if ( ! empty( $a[ $k ] ) ) {
					$counts[] = psb_eg_fa( $a[ $k ] ) . ' ' . $label;
				}
			}
			$lines[] = '💻 ' . $a['device'] . ' — ' . psb_eg_minutes( $a['min'] );
			if ( $projects ) {
				$lines[] = '   پروژه‌ها: ' . implode( '، ', $projects );
			}
			if ( $counts ) {
				$lines[] = '   ' . implode( ' · ', $counts );
			}
		}
	}
	if ( $rows ) {
		$lines[] = '';
		$lines[] = 'جمع کار: ' . psb_eg_minutes( $total );
	}
	$wait = array_filter( psb_eg_devices(), static function ( $d ) { return 'pending' === $d['status']; } );
	if ( $wait ) {
		$lines[] = '⏳ ' . psb_eg_fa( count( $wait ) ) . ' دستگاه در انتظار تأیید (دکمهٔ «دستگاه‌ها»).';
	}
	$forged = array_filter(
		array_slice( psb_eg_get( 'psb_eg_log' ), 0, 100 ),
		static function ( $e ) use ( $day ) {
			return 'forged' === $e['kind'] && psb_eg_today( $e['t'] ) === $day;
		}
	);
	if ( $forged ) {
		$lines[] = '⚠️ ' . psb_eg_fa( count( $forged ) ) . ' تلاش با شناسهٔ جعلی (جزئیات در داشبورد).';
	}
	return implode( "\n", $lines );
}

function psb_eg_report_cron() {
	$s = psb_eg_settings();
	if ( 'off' === psb_eg_mode() || empty( $s['report'] ) ) {
		return;
	}
	$now = new DateTimeImmutable( 'now', wp_timezone() );
	$day = $now->format( 'Y-m-d' );
	if ( (int) $now->format( 'G' ) < (int) $s['report_hour'] || get_option( 'psb_eg_report_day' ) === $day ) {
		return;
	}
	update_option( 'psb_eg_report_day', $day, false );
	$sent = psb_eg_notify_admins( psb_eg_report_text( $day ) );
	psb_eg_log( 'report', 'گزارش روزانه ' . ( $sent ? 'فرستاده شد (' . psb_eg_fa( count( $sent ) ) . ' چت)' : 'فرستاده نشد: هیچ مدیری به بات وصل نیست' ) );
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
