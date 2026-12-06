<?php
/**
 * Founder page («بنیان‌گذار», owner request 2026-12-06): the late Eng. Mohammad-Jafar Mohammadpour Roudbaraki,
 * who founded the company in 1355.
 *
 * - page-founder.php: biography = page content (edited in WP), lead = excerpt, photo = featured image or the
 *   theme photo set «founder» (images/photos/founder-*; the owner's photo, logo/tagline cropped off, graded).
 * - About page teaser: template-parts/global/founder-teaser.php (hidden while no founder page is published).
 * - Schema: Organization.founder → Person; the founder page is a ProfilePage whose mainEntity is that Person.
 * - psb_founder_page_ensure(): creates the page (child of /about-us/, slug «founder») once; idempotent.
 *   Live: step psb_live_content_3 in live-setup.php. Text: inc/live-data/founder-bio.html.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

const PSB_FOUNDER_NAME   = 'محمدجعفر محمدپور رودبارکی';
const PSB_FOUNDER_PREFIX = 'زنده‌یاد مهندس';

/**
 * Published page that uses the founder template (0 when none).
 *
 * @param bool $refresh Drop the per-request cache (after the page was just created).
 */
function psb_founder_page_id( $refresh = false ) {
	static $id = null;
	if ( null === $id || $refresh ) {
		$ids = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'meta_key'         => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'       => 'page-founder.php', // phpcs:ignore WordPress.DB.SlowDBQuery
				'numberposts'      => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		$id  = $ids ? (int) $ids[0] : 0;
	}
	return $id;
}

/**
 * Founder photo: the page's featured image when set, else the theme photo set.
 *
 * @param array $attrs <img> attributes (class, sizes, loading …).
 */
function psb_founder_photo( $attrs = array() ) {
	$attrs = array_merge( array( 'alt' => PSB_FOUNDER_PREFIX . ' ' . PSB_FOUNDER_NAME . '، بنیان‌گذار ' . psb_brand_name() . '، در کنار تابلوهای فشار متوسط ساخت شرکت' ), $attrs );
	$page  = psb_founder_page_id();
	$thumb = $page ? (int) get_post_thumbnail_id( $page ) : 0;
	if ( $thumb ) {
		return psb_image( $thumb, 'large', $attrs );
	}
	return psb_photo_picture( 'founder', $attrs );
}

/** Absolute URL of the founder photo (schema / og:image). */
function psb_founder_photo_url() {
	$page  = psb_founder_page_id();
	$thumb = $page ? (int) get_post_thumbnail_id( $page ) : 0;
	$url   = $thumb ? wp_get_attachment_image_url( $thumb, 'large' ) : '';
	return $url ? $url : get_theme_file_uri( 'images/photos/founder-960.jpg' );
}

/**
 * Person node for schema. Compact (reference) by default; full on the founder page.
 *
 * @param bool $full Add description, image and page link.
 * @return array Empty when there is no founder page.
 */
function psb_founder_person( $full = false ) {
	$page = psb_founder_page_id();
	if ( ! $page ) {
		return array();
	}
	$url    = get_permalink( $page );
	$person = array(
		'@type'           => 'Person',
		'@id'             => $url . '#person',
		'name'            => PSB_FOUNDER_NAME,
		'honorificPrefix' => 'مهندس',
		'url'             => $url,
	);
	if ( $full ) {
		$desc = trim( wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $page ) ) );
		$person += array_filter(
			array(
				'description' => $desc,
				'image'       => psb_founder_photo_url(),
				'jobTitle'    => 'بنیان‌گذار',
				'worksFor'    => array( '@id' => function_exists( 'psb_seo_org_id' ) ? psb_seo_org_id() : home_url( '/#organization' ) ),
				'knowsAbout'  => array( 'تابلو برق فشار ضعیف و فشار متوسط', 'صنعت برق ایران', 'تشکل‌های صنفی صنعت برق' ),
			)
		);
	}
	return $person;
}

/** Founder page: WebPage → ProfilePage with the Person as main entity. Runs after Rank Math and seo.php (120). */
add_filter(
	'rank_math/json_ld',
	static function ( $data ) {
		$page = psb_founder_page_id();
		if ( ! is_array( $data ) || ! $page || ! is_page( $page ) ) {
			return $data;
		}
		$person = psb_founder_person( true );
		foreach ( $data as $key => $node ) {
			if ( is_array( $node ) && in_array( 'WebPage', (array) ( $node['@type'] ?? array() ), true ) ) {
				$data[ $key ]['@type']      = 'ProfilePage';
				$data[ $key ]['mainEntity'] = array( '@id' => $person['@id'] );
			}
		}
		$data['psbFounder'] = $person;
		return $data;
	},
	130
);

/** og:image of the founder page when it has no featured image. */
add_filter(
	'rank_math/opengraph/facebook/image',
	static function ( $image ) {
		$page = psb_founder_page_id();
		return ( $page && is_page( $page ) && ! has_post_thumbnail( $page ) ) ? psb_founder_photo_url() : $image;
	},
	20
);

/**
 * Creates the founder page once (published, child of the about page, slug «founder»). Returns a report line.
 * The page is found by its template, so a renamed or moved page is not created twice.
 */
function psb_founder_page_ensure() {
	$existing = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
			'meta_key'    => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'  => 'page-founder.php', // phpcs:ignore WordPress.DB.SlowDBQuery
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	if ( $existing ) {
		return 'founder page exists: ' . $existing[0];
	}
	$file = get_template_directory() . '/inc/live-data/founder-bio.html';
	if ( ! is_readable( $file ) ) {
		return 'founder page: bio file missing';
	}
	$about = get_page_by_path( 'about-us' );
	$id    = wp_insert_post(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'post_title'     => PSB_FOUNDER_PREFIX . ' ' . PSB_FOUNDER_NAME,
			'post_name'      => 'founder',
			'post_parent'    => $about ? (int) $about->ID : 0,
			'menu_order'     => 1,
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
			'post_excerpt'   => 'بنیان‌گذار شرکت تولیدی و صنعتی ' . psb_brand_name() . ' (سال ' . psb_fa_num( PSB_FOUNDED_JALALI ) . ')؛ کارآفرین، صنعتگر و از پیشگامان تشکل‌گرایی و توسعه صنعت برق ایران.',
			'post_content'   => trim( (string) file_get_contents( $file ) ), // phpcs:ignore -- theme file
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		return 'founder page error: ' . $id->get_error_message();
	}
	update_post_meta( $id, '_wp_page_template', 'page-founder.php' );
	update_post_meta( $id, 'rank_math_title', PSB_FOUNDER_PREFIX . ' ' . PSB_FOUNDER_NAME . '؛ بنیان‌گذار ' . psb_brand_name() );
	update_post_meta( $id, 'rank_math_description', 'زندگینامه حرفه‌ای زنده‌یاد مهندس محمدجعفر محمدپور رودبارکی، بنیان‌گذار پارس سوئیچ بورد و از بنیان‌گذاران انجمن و تعاونی سازندگان تابلو برق، سندیکای صنعت برق و آزمایشگاه‌های صنایع انرژی (EPIL).' );
	update_post_meta( $id, 'rank_math_focus_keyword', 'محمدجعفر محمدپور رودبارکی' );
	return 'founder page created: ' . $id;
}

/**
 * Primary menu: «بنیان‌گذار» under the top item that holds the about page, right after «معرفی شرکت».
 * Idempotent; safe locally. Returns a report line.
 */
function psb_founder_menu_ensure() {
	$page = psb_founder_page_id( true );
	$locs = get_nav_menu_locations();
	if ( ! $page || empty( $locs['menu-1'] ) ) {
		return 'founder menu: skipped';
	}
	$items = (array) wp_get_nav_menu_items( $locs['menu-1'] );
	$about = get_page_by_path( 'about-us' );
	$top   = 0;
	$after = 0;
	foreach ( $items as $it ) {
		if ( 'post_type' === $it->type && (int) $it->object_id === $page ) {
			return 'founder menu exists: ' . $it->ID;
		}
	}
	foreach ( $items as $it ) {
		if ( $about && 'post_type' === $it->type && (int) $it->object_id === (int) $about->ID ) {
			if ( $it->menu_item_parent ) {
				$top   = (int) $it->menu_item_parent;
				$after = (int) $it->menu_order;
			} elseif ( ! $top ) {
				$top = (int) $it->ID;
			}
		}
	}
	if ( ! $top ) {
		return 'founder menu: about item not found';
	}
	$id = wp_update_nav_menu_item(
		$locs['menu-1'],
		0,
		array(
			'menu-item-title'     => 'بنیان‌گذار',
			'menu-item-type'      => 'post_type',
			'menu-item-object'    => 'page',
			'menu-item-object-id' => $page,
			'menu-item-parent-id' => $top,
			'menu-item-position'  => $after ? $after + 1 : 0,
			'menu-item-status'    => 'publish',
		)
	);
	return 'founder menu item ' . ( is_wp_error( $id ) ? 'error ' . $id->get_error_message() : $id );
}
