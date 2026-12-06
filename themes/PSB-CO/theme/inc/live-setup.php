<?php
/**
 * One-time live data setup (things the remote MCP API cannot do).
 *
 * Runs once, on the live site only (psb.co.ir), the first time an administrator opens wp-admin
 * after deploy. Every step is idempotent; the run is versioned by the option `psb_live_setup`.
 * The report is stored in `psb_live_setup_report` and shown once as an admin notice.
 *
 * Steps:
 *  1. Publish reviewed drafts (products, services, certificates, type tests, confirmations) by live ID,
 *     only when the post exists, is a draft and has the expected post type.
 *  2. Page templates (FAQ) + the «سوابق اجرایی» page (/project-references/).
 *  3. Products: copy public meta psb_rfq_type → protected _psb_rfq_type.
 *  4. Article series: terms + term meta + _series_order (inc/live-setup-series.json).
 *  6. RFQ notification channels (non-secret parts only: enabled flags, channel ids, e-mail recipient).
 *     Bot tokens never live in git: they come from wp-config constants PSB_RFQ_BALE_TOKEN /
 *     PSB_RFQ_TELEGRAM_TOKEN or the RFQ settings screen.
 *  5. Project references import (inc/project-records/data/projects-public.csv; restricted rows are
 *     filtered by the importer again).
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

const PSB_LIVE_SETUP_VERSION = 3;

function psb_live_setup_is_live() {
	return 'psb.co.ir' === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
}

function psb_live_setup_maybe_run() {
		if ( ! psb_live_setup_is_live() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( (int) get_option( 'psb_live_setup', 0 ) >= PSB_LIVE_SETUP_VERSION ) {
			return;
		}
		if ( get_transient( 'psb_live_setup_lock' ) ) {
			return;
		}
		set_transient( 'psb_live_setup_lock', 1, 10 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$report = psb_live_setup_run();
		update_option( 'psb_live_setup_report', $report, false );
		if ( empty( $report['incomplete'] ) ) {
			update_option( 'psb_live_setup', PSB_LIVE_SETUP_VERSION, false );
		}
		delete_transient( 'psb_live_setup_lock' );
		flush_rewrite_rules( false );
}

// First wp-admin visit by an administrator…
add_action(
	'admin_init',
	static function () {
		if ( ! wp_doing_ajax() ) {
			psb_live_setup_maybe_run();
		}
	},
	99
);
// …or the first authenticated administrator REST/API call (e.g. the remote management connector).
add_filter(
	'rest_pre_dispatch',
	static function ( $result ) {
		psb_live_setup_maybe_run();
		return $result;
	},
	1
);

add_action(
	'admin_notices',
	static function () {
		$report = get_option( 'psb_live_setup_report' );
		if ( ! $report || ! current_user_can( 'manage_options' ) || get_option( 'psb_live_setup_report_seen' ) ) {
			return;
		}
		update_option( 'psb_live_setup_report_seen', 1, false );
		echo '<div class="notice notice-success"><p><strong>راه‌اندازی داده‌های سایت انجام شد.</strong></p><pre style="white-space:pre-wrap;direction:ltr;text-align:left">'
			. esc_html( wp_json_encode( $report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ) . '</pre></div>';
	}
);

function psb_live_setup_run() {
	$r = array(
		'published'  => array(),
		'skipped'    => array(),
		'templates'  => array(),
		'rfq_meta'   => 0,
		'series'     => array(),
		'projects'   => null,
		'incomplete' => false,
	);

	// 1. Publish reviewed drafts (NIOPDC 1861 and NIOEC 1863 approved by the owner on 2026-11-26).
	$publish = array(
		'product'      => array( 1891, 1896, 1897, 1898, 1899, 1900, 1901, 1902, 1903, 1904, 1905 ),
		'services'     => array( 1892, 1893, 1894, 1895 ),
		'certificates' => array( 1845, 1847, 1849, 1851, 1853, 1855 ),
		'type-test'    => array( 1857, 1859 ),
		'confirmation' => array( 1861, 1863, 1865, 1867, 1869, 1871, 1873, 1875, 1877, 1879, 1881, 1883 ),
	);
	foreach ( $publish as $type => $ids ) {
		foreach ( $ids as $id ) {
			$p = get_post( $id );
			if ( ! $p || $p->post_type !== $type || 'draft' !== $p->post_status ) {
				$r['skipped'][] = $id . ':' . ( $p ? $p->post_type . '/' . $p->post_status : 'missing' );
				continue;
			}
			$res = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
			$r['published'][] = is_wp_error( $res ) ? $id . ':error' : $id;
		}
	}

	// 2. Page templates + project references page.
	$faq = get_page_by_path( 'faq' );
	if ( $faq ) {
		update_post_meta( $faq->ID, '_wp_page_template', 'faq.php' );
		$r['templates'][] = 'faq:' . $faq->ID;
	}
	$refs = get_page_by_path( 'project-references' );
	if ( ! $refs ) {
		$id = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'سوابق اجرایی',
				'post_name'   => 'project-references',
			),
			true
		);
		if ( ! is_wp_error( $id ) ) {
			update_post_meta( $id, '_wp_page_template', 'page-project-references.php' );
			$r['templates'][] = 'project-references:' . $id . ' (created)';
		}
	} else {
		update_post_meta( $refs->ID, '_wp_page_template', 'page-project-references.php' );
		$r['templates'][] = 'project-references:' . $refs->ID;
	}

	// 3. Products: protected RFQ type meta.
	foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $pid ) {
		$t = get_post_meta( $pid, 'psb_rfq_type', true );
		if ( $t && get_post_meta( $pid, '_psb_rfq_type', true ) !== $t ) {
			update_post_meta( $pid, '_psb_rfq_type', sanitize_key( $t ) );
			++$r['rfq_meta'];
		}
	}

	// 4. Article series.
	$r['series'] = psb_live_setup_series();

	// 6. RFQ channels (merge; never overwrites a token typed in the settings screen).
	if ( function_exists( 'psb_rfq_save_channels' ) ) {
		$saved = get_option( 'psb_rfq_channels', array() );
		$saved = is_array( $saved ) ? $saved : array();
		$want  = array(
			'bale'     => array( 'enabled' => 1, 'chats' => '@psbrequests', 'parse' => 'html', 'files' => 1 ),
			'telegram' => array( 'enabled' => 1, 'chats' => '@psbrequests', 'parse' => 'html' ),
			'email'    => array( 'enabled' => 1, 'to' => get_option( 'admin_email' ) ),
		);
		foreach ( $want as $ch => $vals ) {
			$saved[ $ch ] = array_merge( isset( $saved[ $ch ] ) && is_array( $saved[ $ch ] ) ? $saved[ $ch ] : array(), $vals );
		}
		psb_rfq_save_channels( $saved );
		$r['rfq_channels'] = 'bale+telegram @psbrequests, email ' . get_option( 'admin_email' )
			. '; tokens: bale ' . ( defined( 'PSB_RFQ_BALE_TOKEN' ) || ! empty( $saved['bale']['token'] ) ? 'ok' : 'missing' )
			. ', telegram ' . ( defined( 'PSB_RFQ_TELEGRAM_TOKEN' ) || ! empty( $saved['telegram']['token'] ) ? 'ok' : 'missing' );
	}

	// 5. Project references.
	$csv = __DIR__ . '/project-records/data/projects-public.csv';
	if ( function_exists( 'psb_pr_import_csv' ) && is_readable( $csv ) ) {
		$res = psb_pr_import_csv( $csv, array( 'mode' => 'skip' ) );
		if ( is_wp_error( $res ) ) {
			$r['projects']   = 'error: ' . $res->get_error_message();
			$r['incomplete'] = true;
		} else {
			$r['projects'] = array_intersect_key( (array) $res, array_flip( array( 'created', 'updated', 'skipped', 'skipped_restricted', 'errors', 'total' ) ) );
		}
	} else {
		$r['projects']   = 'importer unavailable';
		$r['incomplete'] = true;
	}

	return $r;
}

/**
 * Step 4 on its own: article series from live-setup-series.json. Idempotent. Re-runs on its own
 * version (PSB_LIVE_SERIES_VERSION) so new articles join their series without re-running the full setup.
 *
 * @return string[] Per-series report "slug:assigned/listed".
 */
function psb_live_setup_series() {
	$out = array();
	$map = json_decode( (string) file_get_contents( __DIR__ . '/live-setup-series.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( is_array( $map ) && taxonomy_exists( 'series' ) ) {
		$find = static function ( $ref ) {
			if ( is_int( $ref ) ) {
				return get_post( $ref ) ? $ref : 0;
			}
			$p = get_page_by_path( (string) $ref, OBJECT, 'post' );
			return $p ? (int) $p->ID : 0;
		};
		foreach ( $map as $s ) {
			$term = term_exists( $s['slug'], 'series' );
			if ( ! $term ) {
				$term = wp_insert_term( $s['name'], 'series', array( 'slug' => $s['slug'] ) );
			}
			if ( is_wp_error( $term ) ) {
				$out[] = $s['slug'] . ':error';
				continue;
			}
			$tid = (int) $term['term_id'];
			update_term_meta( $tid, '_series_color', $s['color'] );
			update_term_meta( $tid, '_series_icon', $s['icon'] );
			update_term_meta( $tid, '_series_description', $s['description'] );
			$pillar = $find( $s['pillar'] );
			if ( $pillar ) {
				update_term_meta( $tid, '_series_pillar', $pillar );
			}
			$n = 0;
			foreach ( $s['posts'] as $row ) {
				$pid = $find( $row[0] );
				if ( ! $pid ) {
					continue;
				}
				wp_set_object_terms( $pid, $tid, 'series', false );
				update_post_meta( $pid, '_series_order', (int) $row[1] );
				++$n;
			}
			$out[] = $s['slug'] . ':' . $n . '/' . count( $s['posts'] );
		}
	}
	return $out;
}

const PSB_LIVE_SERIES_VERSION = 2; // Bump to 3 after batch 4/5 are scheduled on live (series JSON already lists them).

function psb_live_series_maybe_run() {
	if ( ! psb_live_setup_is_live() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( (int) get_option( 'psb_live_series', 0 ) >= PSB_LIVE_SERIES_VERSION ) {
		return;
	}
	if ( (int) get_option( 'psb_live_setup', 0 ) < PSB_LIVE_SETUP_VERSION || get_transient( 'psb_live_setup_lock' ) ) {
		return; // The full setup (which includes the series step) runs first.
	}
	update_option( 'psb_live_series_report', psb_live_setup_series(), false );
	update_option( 'psb_live_series', PSB_LIVE_SERIES_VERSION, false );
}
add_action(
	'admin_init',
	static function () {
		if ( ! wp_doing_ajax() ) {
			psb_live_series_maybe_run();
		}
	},
	100
);
add_filter(
	'rest_pre_dispatch',
	static function ( $result ) {
		psb_live_series_maybe_run();
		return $result;
	},
	2
);
// Remote (MCP) calls authenticate inside the request, after rest_pre_dispatch: run again once the request is done.
add_filter(
	'rest_post_dispatch',
	static function ( $result ) {
		psb_live_series_maybe_run();
		psb_live_privacy_slug_fix();
		return $result;
	},
	99
);

/**
 * One-time (2026-12-02): the published privacy page (2681) got «privacy-policy-2» because another, unpublished
 * item held «privacy-policy». Rename that holder (no deletion), give 2681 the clean slug and make it the
 * WordPress privacy page. Aborts and reports if the holder is published. Report: option psb_live_privacy_fix.
 */
function psb_live_privacy_slug_fix() {
	if ( ! psb_live_setup_is_live() || ! current_user_can( 'manage_options' ) || get_option( 'psb_live_privacy_fix' ) ) {
		return;
	}
	$page = get_post( 2681 );
	if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
		return;
	}
	global $wpdb;
	$report  = array();
	$holders = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_status FROM {$wpdb->posts} WHERE post_name = %s AND ID <> %d", 'privacy-policy', 2681 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $holders as $h ) {
		if ( 'publish' === $h->post_status ) {
			update_option( 'psb_live_privacy_fix', array( 'aborted' => "published holder {$h->ID} ({$h->post_type})" ), false );
			return;
		}
	}
	foreach ( $holders as $h ) {
		$wpdb->update( $wpdb->posts, array( 'post_name' => 'privacy-policy-old-' . $h->ID ), array( 'ID' => $h->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( (int) $h->ID );
		$report[] = "renamed {$h->ID} ({$h->post_type}/{$h->post_status})";
	}
	wp_update_post( array( 'ID' => 2681, 'post_name' => 'privacy-policy' ) );
	update_option( 'wp_page_for_privacy_policy', 2681 );
	$report[] = '2681 → ' . get_permalink( 2681 );
	update_option( 'psb_live_privacy_fix', $report, false );
	if ( function_exists( 'psb_cache_purge_all' ) ) {
		psb_cache_purge_all();
	} elseif ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
		do_action( 'cache_enabler_clear_complete_cache' );
	}
}

/**
 * One-time (2026-12-06, owner request): (1) the official Bale channel ble.ir/psbco joins the social links
 * (key «bale-channel»; the existing «bale» row stays the messaging contact); (2) the EPIL IP64 test report
 * (L4-70299, IEC 60529, issued 2023-04-04) is added as a published type-test, with the PSB-watermarked scan
 * (inc/live-data/) as featured image and document. Fields and category are copied in form from the IP54 report
 * (1728). Idempotent; report: option psb_live_content_1.
 */
function psb_live_content_1() {
	if ( ! psb_live_setup_is_live() || ! current_user_can( 'manage_options' ) || get_option( 'psb_live_content_1' ) || get_transient( 'psb_live_content_lock' ) ) {
		return;
	}
	set_transient( 'psb_live_content_lock', 1, 5 * MINUTE_IN_SECONDS );
	$r = array();

	// 1. Bale channel.
	if ( function_exists( 'get_field' ) && function_exists( 'update_field' ) ) {
		$rows = get_field( 'Social', 'option' );
		$rows = is_array( $rows ) ? $rows : array();
		$has  = false;
		foreach ( $rows as $row ) {
			$u = is_array( $row['link'] ?? null ) ? ( $row['link']['url'] ?? '' ) : ( $row['link'] ?? '' );
			if ( preg_match( '#ble\.ir/psbco/?$#i', trim( (string) $u ) ) ) {
				$has = true;
			}
		}
		if ( ! $has ) {
			$rows[] = array( 'name' => 'bale-channel', 'link' => array( 'title' => 'کانال بله', 'url' => 'https://ble.ir/psbco', 'target' => '_blank' ) );
			update_field( 'field_6a758b44d9338', $rows, 'option' );
			$r[] = 'bale channel added';
		} else {
			$r[] = 'bale channel exists';
		}
	}

	// 2. IP64 type-test report.
	$exists = get_posts( array( 'post_type' => 'type-test', 'post_status' => 'any', 'name' => 'lv-switchboard-ip64-type-test-epil', 'numberposts' => 1, 'fields' => 'ids' ) );
	if ( $exists ) {
		$r[] = 'ip64 exists: ' . $exists[0];
	} else {
		$src = get_template_directory() . '/inc/live-data/psb-type-test-epil-ip64-report-wm.webp';
		$att = 0;
		if ( is_file( $src ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$tmp = wp_tempnam( 'psb-ip64' );
			copy( $src, $tmp );
			$att = media_handle_sideload( array( 'name' => 'psb-type-test-epil-ip64-report-wm.webp', 'tmp_name' => $tmp ), 0, 'گزارش آزمون درجه حفاظت IP64 تابلو فشار ضعیف پارس سوئیچ بورد — آزمایشگاه EPIL' );
			if ( is_wp_error( $att ) ) {
				$r[] = 'media error: ' . $att->get_error_message();
				$att = 0;
				wp_delete_file( $tmp );
			} else {
				update_post_meta( $att, '_wp_attachment_image_alt', 'صفحه اول گزارش آزمون درجه حفاظت IP64 تابلو فشار ضعیف پارس سوئیچ بورد، صادرشده توسط آزمایشگاه EPIL' );
			}
		}
		$ip54 = get_permalink( 1728 );
		$ip65 = get_permalink( 1732 );
		$body = '<h2>این گزارش چه چیزی را نشان می‌دهد؟</h2>'
			. '<p>این گزارش آزمون توسط شرکت آزمایشگاه‌های صنایع انرژی (EPIL)، آزمایشگاه دارای اعتبارنامه ISO/IEC 17025، صادر شده و به آزمون درجه حفاظت IP64 تابلوی فشار ضعیف (Low-voltage switchgear and controlgear) با تیپ LVP ساخت پارس سوئیچ بورد بر اساس استاندارد IEC 60529 مربوط است. IP64 یعنی حفاظت کامل در برابر ورود گردوغبار و حفاظت در برابر پاشش آب از هر جهت.</p>'
			. '<h3>اطلاعات گزارش</h3><ul>'
			. '<li><strong>آزمایشگاه:</strong> EPIL – شرکت آزمایشگاه‌های صنایع انرژی</li>'
			. '<li><strong>شماره پروژه:</strong> L4-70299</li>'
			. '<li><strong>تجهیز آزمون‌شده:</strong> تابلوی فشار ضعیف (Low-voltage switchgear and controlgear)</li>'
			. '<li><strong>تیپ:</strong> LVP</li>'
			. '<li><strong>درجه حفاظت:</strong> IP64</li>'
			. '<li><strong>استاندارد مرجع:</strong> IEC 60529:2013/COR1:2019</li>'
			. '<li><strong>تاریخ دریافت نمونه و انجام آزمون:</strong> 12-Mar-2023 و 13-Mar-2023</li>'
			. '<li><strong>تاریخ صدور گزارش:</strong> 04-Apr-2023 (۱۳ صفحه)</li>'
			. '<li><strong>سازنده و درخواست‌کننده:</strong> PARS SWITCH BOARD Co.</li>'
			. '</ul>'
			. '<h3>درجه حفاظت IP64 چیست؟</h3>'
			. '<p>درجه حفاظت (IP – Ingress Protection) بر اساس استاندارد IEC 60529 با دو رقم بیان می‌شود. رقم اول (۶) بالاترین سطح حفاظت در برابر ورود گردوغبار و دسترسی به قسمت‌های خطرناک است (Dust-tight) و رقم دوم (۴) حفاظت در برابر پاشش آب از هر جهت را نشان می‌دهد.</p>'
			. '<h3>اهمیت برای خریدار</h3>'
			. '<p>IP64 برای تابلوهایی که در محیط‌های پرگردوغبار مانند کارخانه‌های سیمان، معادن، کارگاه‌های تولیدی و فضاهای در معرض پاشش آب نصب می‌شوند گزینه مناسبی است. وجود گزارش آزمون از آزمایشگاه مستقل به کارفرما و مشاور اطمینان می‌دهد که درجه حفاظت اعلام‌شده بر پایه آزمون واقعی است.'
			. ( $ip54 ? ' گزارش <a href="' . esc_url( $ip54 ) . '">آزمون IP54</a>' : '' )
			. ( $ip65 ? ( $ip54 ? ' و ' : ' گزارش ' ) . '<a href="' . esc_url( $ip65 ) . '">آزمون IP65</a>' : '' )
			. ( $ip54 || $ip65 ? ' نیز در همین بخش منتشر شده است.' : '' ) . '</p>'
			. '<p>فهرست کامل گزارش‌ها در صفحه <a href="' . esc_url( home_url( '/type-test/' ) ) . '">تایپ‌تست‌ها</a> آمده است. برای دریافت مشخصات فنی یا استعلام، از <a href="' . esc_url( home_url( '/contact-us/' ) ) . '">صفحه تماس با شرکت</a> اقدام کنید.</p>';
		$id = wp_insert_post(
			array(
				'post_type'    => 'type-test',
				'post_status'  => 'publish',
				'post_title'   => 'تایپ تست تابلو برق با درجه حفاظت IP64',
				'post_name'    => 'lv-switchboard-ip64-type-test-epil',
				'post_excerpt' => 'گزارش آزمون درجه حفاظت IP64 تابلوی فشار ضعیف پارس سوئیچ بورد (تیپ LVP) از آزمایشگاه EPIL بر اساس IEC 60529، صادرشده در فروردین ۱۴۰۲.',
				'post_content' => $body,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			$r[] = 'insert error: ' . $id->get_error_message();
		} else {
			$fields = array(
				'issuing_body'    => (string) get_post_meta( 1728, 'issuing_body', true ) ?: 'آزمایشگاه EPIL',
				'standard_number' => 'IEC 60529:2013/COR1:2019',
				'validity_date'   => 'تاریخ صدور 04/04/2023',
			);
			if ( $att ) {
				$fields['certificate_file'] = $att;
				set_post_thumbnail( $id, $att );
				wp_update_post( array( 'ID' => $att, 'post_parent' => $id ) );
			}
			foreach ( $fields as $k => $v ) {
				update_post_meta( $id, $k, $v );
				$ref = get_post_meta( 1728, '_' . $k, true );
				if ( ! $ref ) {
					$ref = get_post_meta( 1732, '_' . $k, true );
				}
				if ( $ref ) {
					update_post_meta( $id, '_' . $k, $ref );
				}
			}
			$cats = wp_get_object_terms( 1728, 'type_test_category', array( 'fields' => 'ids' ) );
			if ( $cats && ! is_wp_error( $cats ) ) {
				wp_set_object_terms( $id, $cats, 'type_test_category' );
			}
			update_post_meta( $id, 'rank_math_focus_keyword', 'تست IP64 تابلو برق' );
			update_post_meta( $id, 'rank_math_description', 'گزارش آزمون درجه حفاظت IP64 تابلو فشار ضعیف پارس سوئیچ بورد از آزمایشگاه EPIL بر اساس استاندارد IEC 60529؛ حفاظت کامل در برابر گردوغبار و پاشش آب.' );
			$r[] = 'ip64 created: ' . $id . ' (media ' . $att . ')';
		}
	}

	// 3. Menus: «همکاری با ما» under «درباره شرکت» in Primary; footer columns as editable menus.
	$r = array_merge( $r, psb_live_menus_setup() );

	update_option( 'psb_live_content_1', $r, false );
	delete_transient( 'psb_live_content_lock' );
	if ( function_exists( 'psb_cache_purge_all' ) ) {
		psb_cache_purge_all();
	} elseif ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
		do_action( 'cache_enabler_clear_complete_cache' );
	}
}
add_action(
	'admin_init',
	static function () {
		if ( ! wp_doing_ajax() ) {
			psb_live_content_1();
		}
	},
	101
);
add_filter(
	'rest_post_dispatch',
	static function ( $result ) {
		psb_live_content_1();
		return $result;
	},
	100
);

/**
 * One-time (2026-12-06, owner request): the founder page «زنده‌یاد مهندس محمدجعفر محمدپور رودبارکی»
 * (/about-us/founder/, inc/founder.php; text inc/live-data/founder-bio.html) and its Primary-menu item under
 * «درباره شرکت». Idempotent; report: option psb_live_content_3.
 */
function psb_live_content_3() {
	if ( ! psb_live_setup_is_live() || ! current_user_can( 'manage_options' ) || get_option( 'psb_live_content_3' ) || get_transient( 'psb_live_content_lock' ) || ! function_exists( 'psb_founder_page_ensure' ) ) {
		return;
	}
	set_transient( 'psb_live_content_lock', 1, 5 * MINUTE_IN_SECONDS );
	$r = array( psb_founder_page_ensure(), psb_founder_menu_ensure() );
	update_option( 'psb_live_content_3', $r, false );
	delete_transient( 'psb_live_content_lock' );
	if ( function_exists( 'psb_cache_purge_all' ) ) {
		psb_cache_purge_all();
	} elseif ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
		do_action( 'cache_enabler_clear_complete_cache' );
	}
}
add_action(
	'admin_init',
	static function () {
		if ( ! wp_doing_ajax() ) {
			psb_live_content_3();
		}
	},
	103
);
add_filter(
	'rest_post_dispatch',
	static function ( $result ) {
		psb_live_content_3();
		return $result;
	},
	102
);

/**
 * Menus (idempotent, also safe locally): adds «همکاری با ما» (careers archive) under the top item of the Primary
 * menu that leads to /about-us/, and creates the two footer column menus from today's automatic lists and
 * assigns them to footer-col-1 / footer-col-2 — the footer looks the same, but is now edited in نمایش ← فهرست‌ها.
 *
 * @return string[] Report.
 */
function psb_live_menus_setup() {
	$r    = array();
	$locs = get_nav_menu_locations();
	$path = static function ( $url ) {
		return trim( rawurldecode( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) ), '/' );
	};

	// Primary → «درباره شرکت» → «همکاری با ما».
	if ( ! empty( $locs['menu-1'] ) && post_type_exists( 'psb_job' ) ) {
		$items = (array) wp_get_nav_menu_items( $locs['menu-1'] );
		$top   = 0;
		$has   = false;
		foreach ( $items as $it ) {
			if ( 'careers' === $path( $it->url ) ) {
				$has = true;
			}
		}
		foreach ( $items as $it ) { // Top item that links to about-us, or whose child does.
			if ( ! $it->menu_item_parent && 'about-us' === $path( $it->url ) ) {
				$top = (int) $it->ID;
			}
		}
		if ( ! $top ) {
			foreach ( $items as $it ) {
				if ( $it->menu_item_parent && in_array( $path( $it->url ), array( 'about-us', 'contact-us' ), true ) ) {
					$top = (int) $it->menu_item_parent;
				}
			}
		}
		if ( $has ) {
			$r[] = 'menu: careers exists';
		} elseif ( $top ) {
			$order = 0;
			foreach ( $items as $it ) {
				$order = max( $order, (int) $it->menu_order );
			}
			$id  = wp_update_nav_menu_item(
				$locs['menu-1'],
				0,
				array(
					'menu-item-title'     => 'همکاری با ما',
					'menu-item-type'      => 'post_type_archive',
					'menu-item-object'    => 'psb_job',
					'menu-item-parent-id' => $top,
					'menu-item-position'  => $order + 1,
					'menu-item-status'    => 'publish',
				)
			);
			$r[] = 'menu: careers item ' . ( is_wp_error( $id ) ? 'error ' . $id->get_error_message() : $id );
		} else {
			$r[] = 'menu: about item not found';
		}
	}

	// Footer columns.
	$cols = array(
		'footer-col-1' => array( 'محصولات', array() ),
		'footer-col-2' => array( 'اعتبارنامه‌ها', array() ),
	);
	foreach ( get_posts( array( 'post_type' => 'product', 'posts_per_page' => 6, 'orderby' => 'menu_order', 'order' => 'ASC', 'no_found_rows' => true ) ) as $p ) {
		$cols['footer-col-1'][1][] = array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'product', 'menu-item-object-id' => $p->ID, 'menu-item-title' => $p->post_title );
	}
	$shop = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
	$cols['footer-col-1'][1][] = $shop > 0
		? array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $shop, 'menu-item-title' => 'همه محصولات' )
		: array( 'menu-item-type' => 'custom', 'menu-item-url' => home_url( '/shop/' ), 'menu-item-title' => 'همه محصولات' );
	foreach ( array(
		'confirmation'    => 'تأییدیه‌ها و وندورلیست',
		'type-test'       => 'گزارش‌های آزمون نوعی',
		'certificates'    => 'گواهینامه‌ها',
		'customer_letter' => 'رضایت‌نامه‌ها',
		'about-us'        => 'درباره شرکت',
		'contact-us'      => 'تماس با شرکت',
		'psb_job'         => 'همکاری با ما',
	) as $key => $label ) {
		if ( post_type_exists( $key ) ) {
			if ( 'psb_job' !== $key && ! (int) wp_count_posts( $key )->publish ) {
				continue;
			}
			$cols['footer-col-2'][1][] = array( 'menu-item-type' => 'post_type_archive', 'menu-item-object' => $key, 'menu-item-title' => $label );
		} else {
			$page = get_page_by_path( $key );
			$cols['footer-col-2'][1][] = $page
				? array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $page->ID, 'menu-item-title' => $label )
				: array( 'menu-item-type' => 'custom', 'menu-item-url' => home_url( '/' . $key . '/' ), 'menu-item-title' => $label );
		}
	}
	foreach ( $cols as $loc => $col ) {
		if ( ! empty( $locs[ $loc ] ) ) {
			$r[] = "$loc: already assigned";
			continue;
		}
		$name = 'فوتر — ' . $col[0];
		$menu = wp_get_nav_menu_object( $name );
		$mid  = $menu ? (int) $menu->term_id : wp_create_nav_menu( $name );
		if ( is_wp_error( $mid ) ) {
			$r[] = "$loc: " . $mid->get_error_message();
			continue;
		}
		if ( ! $menu ) {
			foreach ( $col[1] as $i => $item ) {
				wp_update_nav_menu_item( $mid, 0, array_merge( $item, array( 'menu-item-status' => 'publish', 'menu-item-position' => $i + 1 ) ) );
			}
		}
		$locs[ $loc ] = $mid;
		$r[]          = "$loc: menu $mid";
	}
	set_theme_mod( 'nav_menu_locations', $locs );
	return $r;
}

/**
 * One-time (2026-12-06, owner choice): Eitaa account eitaa.com/psbltdco joins the social links (key «eitaa»).
 * Idempotent; report: option psb_live_content_2.
 */
function psb_live_content_2() {
	if ( ! psb_live_setup_is_live() || ! current_user_can( 'manage_options' ) || get_option( 'psb_live_content_2' ) || ! function_exists( 'get_field' ) || ! function_exists( 'update_field' ) ) {
		return;
	}
	$rows = get_field( 'Social', 'option' );
	$rows = is_array( $rows ) ? $rows : array();
	foreach ( $rows as $row ) {
		$u = is_array( $row['link'] ?? null ) ? ( $row['link']['url'] ?? '' ) : ( $row['link'] ?? '' );
		if ( false !== stripos( (string) $u, 'eitaa.com/' ) ) {
			update_option( 'psb_live_content_2', array( 'eitaa exists' ), false );
			return;
		}
	}
	$rows[] = array( 'name' => 'eitaa', 'link' => array( 'title' => 'ایتا', 'url' => 'https://eitaa.com/psbltdco', 'target' => '_blank' ) );
	update_field( 'field_6a758b44d9338', $rows, 'option' );
	update_option( 'psb_live_content_2', array( 'eitaa added' ), false );
	if ( function_exists( 'psb_cache_purge_all' ) ) {
		psb_cache_purge_all();
	} elseif ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
		do_action( 'cache_enabler_clear_complete_cache' );
	}
}
add_action(
	'admin_init',
	static function () {
		if ( ! wp_doing_ajax() ) {
			psb_live_content_2();
		}
	},
	102
);
add_filter(
	'rest_post_dispatch',
	static function ( $result ) {
		psb_live_content_2();
		return $result;
	},
	101
);
