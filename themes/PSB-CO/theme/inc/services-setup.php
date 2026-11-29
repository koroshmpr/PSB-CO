<?php
/**
 * One-time: align the service pages with the six-step production flow (owner, 2026-11-27).
 * Titles of steps 2 and 5, English slugs, menu_order in process order, and an assembly / wiring section
 * for step 5. WordPress keeps the old slug in _wp_old_slug and 301-redirects old URLs automatically.
 * Live only (psb.co.ir); versioned by psb_services_setup; report in psb_services_setup_report.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

const PSB_SERVICES_SETUP_VERSION = 1;

/** Live service ID => changes (title / slug / order / append HTML). */
function psb_services_setup_map() {
	$assembly = '<!-- psb:assembly -->'
		. '<h2>مونتاژ بدنه و قطعات</h2>'
		. '<p>پس از رنگ‌آمیزی و تأیید آزمایشگاه رنگ، بدنه تابلو به سالن مونتاژ می‌رود. کلیدها، رله‌ها و تجهیزات اندازه‌گیری و حفاظتی مطابق نقشه‌های جانمایی نصب می‌شوند و شینه‌های مسی و سیم‌کشی مدارهای قدرت و فرمان اجرا می‌شود.</p>'
		. '<h3>سیم‌کشی و شماره‌گذاری</h3>'
		. '<p>سیم‌کشی مدارهای قدرت و فرمان و شماره‌گذاری سرسیم‌ها و ترمینال‌ها مطابق نقشه‌های اجرایی انجام می‌شود تا بهره‌برداری، عیب‌یابی و نگهداری تابلو ساده باشد.</p>'
		. '<h3>شینه‌کشی</h3>'
		. '<p>شینه‌های مسی با دستگاه‌های برش، پانچ و خم هیدرولیک NOVO PRESS تا ابعاد ۲۰۰ × ۲۰ میلی‌متر ساخته و نصب می‌شوند.</p>'
		. '<p>هر تابلو پس از مونتاژ برای آزمون روتین به آزمایشگاه برق کارخانه می‌رود.</p>';
	return array(
		1892 => array( 'order' => 1 ),
		1413 => array( 'title' => 'فلزکاری و ساخت بدنه تابلو برق با CNC', 'slug' => 'cnc-sheet-metal-fabrication', 'order' => 2 ),
		1412 => array( 'slug' => 'powder-coating-line', 'order' => 3 ),
		1411 => array( 'slug' => 'paint-testing-laboratory', 'order' => 4 ),
		1893 => array( 'title' => 'مونتاژ، سیم‌کشی و شینه‌کشی تابلو برق', 'slug' => 'panel-assembly-wiring-busbar', 'order' => 5, 'append' => $assembly, 'desc' => 'نصب تجهیزات، سیم‌کشی و شماره‌گذاری مطابق نقشه‌ها و ساخت شینه مسی با پرس هیدرولیک NOVO PRESS', 'features' => "نصب کلیدها، رله‌ها و تجهیزات اندازه‌گیری و حفاظتی مطابق نقشه جانمایی\nسیم‌کشی مدارهای قدرت و فرمان و شماره‌گذاری سرسیم‌ها و ترمینال‌ها\nبرش، پانچ و خم شینه مسی با دستگاه‌های هیدرولیک NOVO PRESS\nشینه مسی تا ابعاد ۲۰۰ × ۲۰ میلی‌متر" ),
		1302 => array( 'slug' => 'electrical-testing-laboratory', 'order' => 6 ),
		1894 => array( 'order' => 7 ),
		1895 => array( 'order' => 8 ),
	);
}

add_action(
	'init',
	function () {
		if ( wp_doing_ajax() || wp_doing_cron() || 'psb.co.ir' !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return;
		}
		if ( (int) get_option( 'psb_services_setup' ) >= PSB_SERVICES_SETUP_VERSION || get_transient( 'psb_services_setup_lock' ) ) {
			return;
		}
		set_transient( 'psb_services_setup_lock', 1, 120 );
		$report = array();
		// Runs on a visitor request: keep the stored HTML exactly as it is (no kses re-filtering on save).
		kses_remove_filters();
		foreach ( psb_services_setup_map() as $id => $c ) {
			$post = get_post( $id );
			if ( ! $post || 'services' !== $post->post_type ) {
				$report[ $id ] = 'missing';
				continue;
			}
			$update = array( 'ID' => $id );
			if ( isset( $c['title'] ) && $post->post_title !== $c['title'] ) {
				$update['post_title'] = $c['title'];
			}
			if ( isset( $c['slug'] ) && urldecode( $post->post_name ) !== $c['slug'] ) {
				$update['post_name'] = $c['slug']; // wp_check_for_changed_slugs() stores the old one → 301.
			}
			if ( isset( $c['order'] ) && (int) $post->menu_order !== (int) $c['order'] ) {
				$update['menu_order'] = (int) $c['order'];
			}
			if ( ! empty( $c['append'] ) && false === strpos( $post->post_content, '<!-- psb:assembly -->' ) ) {
				$update['post_content'] = rtrim( $post->post_content ) . "\n\n" . $c['append'];
			}
			$done = count( $update ) > 1 ? wp_update_post( wp_slash( $update ), true ) : 0;
			if ( function_exists( 'update_field' ) ) {
				if ( ! empty( $c['desc'] ) ) {
					update_field( 'services_description', $c['desc'], $id );
				}
				if ( ! empty( $c['features'] ) ) {
					update_field( 'technical_features', $c['features'], $id );
				}
			}
			$report[ $id ] = is_wp_error( $done ) ? 'error: ' . $done->get_error_message() : ( $done ? 'updated' : 'unchanged' );
		}
		kses_init_filters();
		update_option( 'psb_services_setup_report', $report, false );
		update_option( 'psb_services_setup', PSB_SERVICES_SETUP_VERSION, false );
		if ( class_exists( '\RankMath\Sitemap\Cache' ) && method_exists( '\RankMath\Sitemap\Cache', 'invalidate_storage' ) ) {
			\RankMath\Sitemap\Cache::invalidate_storage();
		}
		if ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
			do_action( 'cache_enabler_clear_complete_cache' );
		}
		delete_transient( 'psb_services_setup_lock' );
	},
	99
);

/*
 * One-time (2026-11-27, later): service texts follow the six owner-defined steps.
 * - Links inside service pages and the services page («خدمات», ID 1299) that still used the old Persian
 *   slugs (301-redirected) now point straight at the English permalinks.
 * - Services page: the «زنجیره خدمات» list is rewritten as the six production steps + after-delivery services.
 * - Assembly service (1893): the «مونتاژ بدنه و قطعات» section moves from the end (after the enquiry CTA)
 *   to before the first <h2>, right after the intro.
 * Live only; versioned by psb_services_content; report in psb_services_content_report.
 */
const PSB_SERVICES_CONTENT_VERSION = 2; // v2 (2026-11-29): step texts add welding/grinding, pretreatment and oven curing, final test.

/** Old (decoded) slug => service ID. */
function psb_services_old_slugs() {
	return array(
		'cnc-ماشین-آلات'               => 1413,
		'خط-رنگ-پودری-الکترواستاتیک'  => 1412,
		'آزمایشگاه-تست-رنگ'            => 1411,
		'آزمایشگاه-تست-تابلو-برق'      => 1302,
	);
}

/** Replace every link to an old service slug (raw or %-encoded, any case) with the current permalink. */
function psb_services_fix_links( $html ) {
	foreach ( psb_services_old_slugs() as $old => $id ) {
		$new = get_permalink( $id );
		if ( ! $new ) {
			continue;
		}
		$forms = array_unique( array( $old, rawurlencode( $old ), strtolower( rawurlencode( $old ) ) ) );
		foreach ( $forms as $f ) {
			$html = preg_replace( '#https?://(?:www\.)?psb\.co\.ir/services/' . preg_quote( $f, '#' ) . '/?#u', $new, $html );
		}
	}
	return $html;
}

/** The services page list: six steps + after-delivery. */
function psb_services_chain_html() {
	$l = function ( $id, $text ) {
		$u = get_permalink( $id );
		return $u ? '<a href="' . esc_url( $u ) . '">' . $text . '</a>' : $text;
	};
	return "\n<p>ساخت هر تابلو در کارخانه پارس سوئیچ بورد شش مرحله دارد و همه آن‌ها زیر یک سقف انجام می‌شود:</p>\n<ol>\n"
		. '<li><strong>' . $l( 1892, 'طراحی مکانیکال و الکتریکال تابلو برق' ) . ':</strong> تهیه نقشه‌های قدرت، فرمان و جانمایی بر اساس نقشه تک‌خطی و مشخصات فنی کارفرما، محاسبات اتصال کوتاه و حرارتی با نرم‌افزارهای EPLAN، E-CODIAL، ABB DOCWin، AutoCAD و SolidWorks.</li>' . "\n"
		. '<li><strong>' . $l( 1413, 'برش، خمکاری و جوشکاری بدنه' ) . ':</strong> برش و پانچ ورق با ماشین‌آلات CNC آمادا ژاپن (قیچی، پرس‌برک و پانچ)، شکل‌دهی با پرس‌برک، جوشکاری آرگون، CO₂ و نقطه‌جوش، سنگ‌زنی و پلیسه‌گیری لبه‌ها.</li>' . "\n"
		. '<li><strong>' . $l( 1412, 'چربی‌گیری و رنگ پودری' ) . ':</strong> آماده‌سازی سطح ورق با چربی‌گیری، فسفاته و آبکشی، رنگ پودری الکترواستاتیک با سیستم Gema سوئیس و پخت در کوره با کنترل دما و زمان؛ ضخامت رنگ حداقل ۶۰ تا ۸۰ میکرون.</li>' . "\n"
		. '<li><strong>' . $l( 1411, 'آزمایشگاه رنگ' ) . ':</strong> تیتراسیون حمام‌های آماده‌سازی و کنترل کیفیت رنگ: چسبندگی، خمش، ضربه، سختی، ضخامت و مه‌نمکی.</li>' . "\n"
		. '<li><strong>' . $l( 1893, 'مونتاژ، شینه‌کشی و سیم‌کشی' ) . ':</strong> نصب تجهیزات، ساخت شینه مسی با دستگاه‌های هیدرولیک NOVO PRESS (تا ۲۰۰ × ۲۰ میلی‌متر) و سیم‌کشی و شماره‌گذاری مطابق نقشه‌ها.</li>' . "\n"
		. '<li><strong>' . $l( 1302, 'آزمایشگاه برق و تست نهایی' ) . ':</strong> کنترل کیفیت، آزمون روتین و آزمون پذیرش کارخانه‌ای (FAT) هر تابلو پیش از تحویل، با امکان حضور نماینده خریدار و تحویل تست‌شیت امضاشده.</li>' . "\n"
		. "</ol>\n<p>پس از تحویل:</p>\n<ul>\n"
		. '<li><strong>ارسال:</strong> ارسال تابلوها به همه شهرهای کشور، با بسته‌بندی مناسب حمل.</li>' . "\n"
		. '<li><strong>' . $l( 1894, 'نصب و راه‌اندازی' ) . ':</strong> در صورت نیاز کارفرما، نصب و راه‌اندازی تابلوها در محل پروژه توسط کارشناسان شرکت.</li>' . "\n"
		. '<li><strong>' . $l( 1895, 'گارانتی و خدمات پس از فروش' ) . ':</strong> ۱۸ ماه گارانتی و ۱۰ سال تضمین تأمین قطعات یدکی و خدمات پس از فروش.</li>' . "\n"
		. "</ul>\n";
}

add_action(
	'init',
	function () {
		if ( wp_doing_ajax() || wp_doing_cron() || 'psb.co.ir' !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return;
		}
		if ( (int) get_option( 'psb_services_setup' ) < PSB_SERVICES_SETUP_VERSION ) {
			return; // slugs first (routine above), so get_permalink() returns the English URLs.
		}
		if ( (int) get_option( 'psb_services_content' ) >= PSB_SERVICES_CONTENT_VERSION || get_transient( 'psb_services_content_lock' ) ) {
			return;
		}
		set_transient( 'psb_services_content_lock', 1, 120 );
		$report = array();
		kses_remove_filters();
		$ids = array_merge( array_keys( psb_services_setup_map() ), array( 1299 ) );
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				$report[ $id ] = 'missing';
				continue;
			}
			$html = psb_services_fix_links( $post->post_content );
			if ( 1299 === $id ) {
				$html = preg_replace( '#(<h2[^>]*>\s*زنجیره خدمات\s*</h2>).*?(?=<h2)#su', '$1' . str_replace( '$', '\$', psb_services_chain_html() ), $html, 1, $n );
				$report['1299_chain'] = (int) $n;
			}
			if ( 1893 === $id ) {
				$pos = strpos( $html, '<!-- psb:assembly -->' );
				$h2  = stripos( $html, '<h2' );
				if ( false !== $pos && false !== $h2 && $h2 < $pos ) {
					$block = rtrim( substr( $html, $pos ) );
					$rest  = rtrim( substr( $html, 0, $pos ) );
					$lab   = get_permalink( 1302 );
					if ( $lab ) {
						$block = str_replace( 'آزمایشگاه برق کارخانه', '<a href="' . esc_url( $lab ) . '">آزمایشگاه برق کارخانه</a>', $block );
					}
					$h2   = stripos( $rest, '<h2' );
					$html = rtrim( substr( $rest, 0, $h2 ) ) . "\n\n" . $block . "\n\n" . substr( $rest, $h2 );
					$report['1893_moved'] = 1;
				}
			}
			if ( $html !== $post->post_content ) {
				$r             = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $html ) ), true );
				$report[ $id ] = is_wp_error( $r ) ? 'error: ' . $r->get_error_message() : 'updated';
			} else {
				$report[ $id ] = 'unchanged';
			}
		}
		kses_init_filters();
		update_option( 'psb_services_content_report', $report, false );
		update_option( 'psb_services_content', PSB_SERVICES_CONTENT_VERSION, false );
		if ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
			do_action( 'cache_enabler_clear_complete_cache' );
		}
		delete_transient( 'psb_services_content_lock' );
	},
	100
);

/*
 * One-time (2026-11-29): the six production steps (home page repeater «روند تولید», home_flow) get the
 * new copy: titles and texts aligned with the shop-floor sequence (cut/bend/weld/grind → degrease/
 * phosphate/powder/oven → assembly & wiring → final test). Only rows whose title is still one of the
 * 2026-11-27 defaults are replaced (the manager's own edits stay); «match» follows the new service titles.
 * Live only; versioned by psb_flow_copy.
 */
const PSB_FLOW_COPY_VERSION = 2; // v2: the factory section lead (home_factory_lead) names welding and the final test.

add_action(
	'init',
	function () {
		if ( wp_doing_ajax() || wp_doing_cron() || 'psb.co.ir' !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return;
		}
		if ( (int) get_option( 'psb_flow_copy' ) >= PSB_FLOW_COPY_VERSION || get_transient( 'psb_flow_copy_lock' ) ) {
			return;
		}
		if ( ! function_exists( 'update_field' ) || ! function_exists( 'psb_pf_rows' ) || ! function_exists( 'psb_pf_registry' ) ) {
			return;
		}
		set_transient( 'psb_flow_copy_lock', 1, 120 );
		$front = (int) get_option( 'page_on_front' );
		$new   = array_values( (array) ( psb_pf_registry()['home_flow'] ?? array() ) );
		$old   = array( 'طراحی مکانیکال و الکتریکال تابلو برق', 'فلزکاری', 'رنگ', 'آزمایشگاه رنگ', 'مونتاژ بدنه و قطعات', 'آزمایشگاه برق' );
		$rows  = $front ? psb_pf_rows( 'home_flow', $front ) : array();
		$n     = 0;
		if ( $rows && 6 === count( $new ) && metadata_exists( 'post', $front, 'home_flow' ) ) {
			foreach ( $rows as &$row ) {
				$i = array_search( trim( (string) ( $row['title'] ?? '' ) ), $old, true );
				if ( false === $i ) {
					continue;
				}
				$row['title']  = $new[ $i ]['title'];
				$row['text']   = $new[ $i ]['text'];
				$row['points'] = $new[ $i ]['points'];
				$row['match']  = $new[ $i ]['match'];
				++$n;
			}
			unset( $row );
			if ( $n ) {
				update_field( 'field_psbpf_home_flow', $rows, $front );
			}
		}
		// Factory section lead: only the old step phrase is swapped, the rest of the manager's text stays.
		$lead_done = 0;
		if ( $front && metadata_exists( 'post', $front, 'home_factory_lead' ) ) {
			$lead = (string) get_post_meta( $front, 'home_factory_lead', true );
			$from = 'برش و خم CNC، رنگ پودری الکترواستاتیک، مونتاژ و آزمون روتین';
			$to   = 'طراحی، برش و خم CNC، جوشکاری، چربی‌گیری و رنگ پودری الکترواستاتیک، مونتاژ و تست نهایی';
			if ( false !== strpos( $lead, $from ) ) {
				update_field( 'home_factory_lead', str_replace( $from, $to, $lead ), $front );
				$lead_done = 1;
			}
		}
		update_option( 'psb_flow_copy_report', array( 'front' => $front, 'rows' => count( $rows ), 'updated' => $n, 'lead' => $lead_done ), false );
		update_option( 'psb_flow_copy', PSB_FLOW_COPY_VERSION, false );
		if ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
			do_action( 'cache_enabler_clear_complete_cache' );
		}
		delete_transient( 'psb_flow_copy_lock' );
	},
	101
);

/*
 * One-time (2026-11-29): the service posts follow the same step names everywhere (H1, cards, menus, flow).
 * - Titles of 1413 / 1412 / 1893 / 1302 (slugs and Rank Math SEO titles are kept).
 * - Card / menu description (services_description) of 1413 / 1412 / 1302.
 * - 1413 body: welding and grinding in the machines list and the body-making process.
 * - Menu items that point at these services with their own label get the new short label.
 * Live only; versioned by psb_services_align; report in psb_services_align_report.
 */
const PSB_SERVICES_ALIGN_VERSION = 2; // v2: menu items that are custom links (matched by URL) too.

/** Service ID => title, short menu label, description. */
function psb_services_align_map() {
	return array(
		1413 => array( 'برش، خمکاری و جوشکاری بدنه تابلو برق', 'برش، خم و جوشکاری بدنه (CNC)', 'برش، پانچ و خم‌کاری ورق با ماشین‌آلات CNC آمادا ژاپن، جوشکاری و سنگ‌زنی بدنه تابلوها' ),
		1412 => array( 'چربی‌گیری و رنگ پودری الکترواستاتیک', 'چربی‌گیری و رنگ پودری', 'چربی‌گیری، فسفاته و رنگ پودری الکترواستاتیک بدنه تابلوها با سیستم Gema و پخت در کوره؛ ضخامت رنگ حداقل ۶۰ تا ۸۰ میکرون' ),
		1893 => array( 'مونتاژ، شینه‌کشی و سیم‌کشی تابلو برق', 'مونتاژ، شینه‌کشی و سیم‌کشی', '' ),
		1302 => array( 'آزمایشگاه برق و تست نهایی تابلو', 'آزمایشگاه برق و تست نهایی', 'کنترل کیفیت، آزمون روتین و تست نهایی هر تابلو پیش از تحویل، با امکان حضور نماینده خریدار و تحویل تست‌شیت امضاشده' ),
	);
}

/** 1413 body: exact phrase => replacement (each applied once, skipped when already done). */
function psb_services_align_1413() {
	return array(
		'<li>برش، پانچ و خم‌کاری قطعات و ساخت و مونتاژ بدنه تابلوها طبق نقشه.</li>' => '<li>برش، پانچ و خم‌کاری قطعات و ساخت بدنه تابلوها طبق نقشه.</li>' . "\n" . '<li>جوشکاری و اتصال مستحکم بدنه و قطعات با جوش آرگون، CO2 و نقطه‌جوش.</li>',
		'<li>رفع نقاط نوک‌تیز و برنده (پلیسه‌گیری) برای ایمنی و آماده‌سازی سطح.</li>' => '<li>سنگ‌زنی محل جوش‌ها و رفع نقاط نوک‌تیز و برنده (پلیسه‌گیری) برای ایمنی و آماده‌سازی سطح.</li>',
		'<li><strong>پرس پانچ CNC آمادا:</strong> ایجاد سوراخ‌ها، شیارها و برش‌های داخلی ورق بر اساس نقشه.</li>' => '<li><strong>پرس پانچ CNC آمادا:</strong> ایجاد سوراخ‌ها، شیارها و برش‌های داخلی ورق بر اساس نقشه.</li>' . "\n" . '<li><strong>تجهیزات جوشکاری:</strong> جوش آرگون، CO2، نقطه‌جوش ورق تا ۴ میلی‌متر و جوش گل‌میخ تا M16 برای اتصال مستحکم بدنه.</li>',
		'>خط رنگ پودری الکترواستاتیک</a>' => '>چربی‌گیری و رنگ پودری الکترواستاتیک</a>',
	);
}

add_action(
	'init',
	function () {
		if ( wp_doing_ajax() || wp_doing_cron() || 'psb.co.ir' !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return;
		}
		if ( (int) get_option( 'psb_services_content' ) < PSB_SERVICES_CONTENT_VERSION ) {
			return; // the services page list first (it links these posts).
		}
		if ( (int) get_option( 'psb_services_align' ) >= PSB_SERVICES_ALIGN_VERSION || get_transient( 'psb_services_align_lock' ) ) {
			return;
		}
		set_transient( 'psb_services_align_lock', 1, 120 );
		$report = array();
		kses_remove_filters();
		foreach ( psb_services_align_map() as $id => $c ) {
			list( $title, $label, $desc ) = $c;
			$post = get_post( $id );
			if ( ! $post || 'services' !== $post->post_type ) {
				$report[ $id ] = 'missing';
				continue;
			}
			$update = array( 'ID' => $id );
			if ( $post->post_title !== $title ) {
				$update['post_title'] = $title;
			}
			if ( 1413 === $id ) {
				$html = $post->post_content;
				foreach ( psb_services_align_1413() as $from => $to ) {
					if ( false === strpos( $html, $to ) ) {
						$html = preg_replace( '#' . preg_quote( $from, '#' ) . '#u', str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $to ), $html, 1 );
					}
				}
				if ( $html !== $post->post_content ) {
					$update['post_content'] = $html;
				}
			}
			$done = count( $update ) > 1 ? wp_update_post( wp_slash( $update ), true ) : 0;
			if ( $desc && function_exists( 'update_field' ) ) {
				update_field( 'services_description', $desc, $id );
			}
			// Menu items pointing at this service that carry their own label.
			$items = get_posts( array( 'post_type' => 'nav_menu_item', 'post_status' => 'any', 'numberposts' => 50, 'fields' => 'ids', 'meta_query' => array( array( 'key' => '_menu_item_object_id', 'value' => (string) $id ), array( 'key' => '_menu_item_object', 'value' => 'services' ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			// Custom-link items: matched by the service path in their URL.
			$paths = array( '/services/' . urldecode( $post->post_name ) . '/' );
			foreach ( psb_services_old_slugs() as $old => $old_id ) {
				if ( $old_id === $id ) {
					$paths[] = '/services/' . $old . '/';
				}
			}
			$items = array_merge( $items, get_posts( array( 'post_type' => 'nav_menu_item', 'post_status' => 'any', 'numberposts' => 300, 'fields' => 'ids', 'meta_query' => array( array( 'key' => '_menu_item_url', 'value' => 'services', 'compare' => 'LIKE' ) ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			$items = array_filter(
				array_unique( $items ),
				function ( $item_id ) use ( $id, $paths ) {
					if ( (int) get_post_meta( $item_id, '_menu_item_object_id', true ) === $id && 'services' === get_post_meta( $item_id, '_menu_item_object', true ) ) {
						return true;
					}
					$url = trailingslashit( (string) wp_parse_url( urldecode( (string) get_post_meta( $item_id, '_menu_item_url', true ) ), PHP_URL_PATH ) );
					return in_array( $url, $paths, true );
				}
			);
			$menus = 0;
			foreach ( $items as $item_id ) {
				$t = (string) get_post_field( 'post_title', $item_id );
				if ( '' !== $t && $t !== $label ) {
					wp_update_post( array( 'ID' => $item_id, 'post_title' => $label ) );
					++$menus;
				}
			}
			$report[ $id ] = ( is_wp_error( $done ) ? 'error: ' . $done->get_error_message() : ( $done ? 'updated' : 'unchanged' ) ) . ', menus ' . $menus;
		}
		kses_init_filters();
		update_option( 'psb_services_align_report', $report, false );
		update_option( 'psb_services_align', PSB_SERVICES_ALIGN_VERSION, false );
		if ( class_exists( '\RankMath\Sitemap\Cache' ) && method_exists( '\RankMath\Sitemap\Cache', 'invalidate_storage' ) ) {
			\RankMath\Sitemap\Cache::invalidate_storage();
		}
		if ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
			do_action( 'cache_enabler_clear_complete_cache' );
		}
		delete_transient( 'psb_services_align_lock' );
	},
	102
);
