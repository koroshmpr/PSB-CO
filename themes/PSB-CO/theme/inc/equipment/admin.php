<?php
/**
 * Equipment — dashboard. Every product value lives in the database and is edited here:
 * - product edit screen: box «تجهیزات: مشخصات و مدل‌ها» (table type, brand, series, condition, delivery,
 *   illustration, rows with all columns + status + price; add / remove rows);
 * - «محصولات ← تجهیزات و قطعات»: one price/status table for every model, the section texts, and a one-time
 *   import of a package (ZIP: catalog.json + images/*.jpg) built outside the theme (.dev/data/equipment).
 * Nothing about individual products is hard-coded in the theme.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/* ---------------------------------------------------------------- section texts (editable) */

/** Default section texts. */
function psb_eq_text_defaults() {
	return array(
		'models_lead' => 'مدل مورد نیاز را با تعداد به «لیست استعلام» اضافه کنید؛ می‌توانید از چند کالای مختلف انتخاب کنید و همه را یک‌جا بفرستید.',
		'note_priced' => 'قیمت‌ها به تومان است و پیش از صدور پیش‌فاکتور با موجودی روز تأیید می‌شود. مدل‌های بدون قیمت را از راه لیست استعلام بپرسید.',
		'note_sale'   => 'قیمت خط‌خورده، برآورد قیمت روز کالای معادل در بازار است.',
		'note_quote'  => 'قیمت هر مدل پس از بررسی موجودی، در پاسخ به لیست استعلام اعلام می‌شود.',
		'band_eyebrow' => 'کالای نو، موجود در انبار',
		'drawer_lead' => 'کارشناس فروش قیمت و موجودی اقلام لیست را بررسی می‌کند و با شما تماس می‌گیرد.',
		'condition'   => 'نو و استفاده‌نشده، از موجودی انبار',
		'delivery'    => 'پس از تأیید موجودی و صدور پیش‌فاکتور',
	);
}

/** One section text (option psb_eq_texts, defaults above). */
function psb_eq_text( $key ) {
	$saved = get_option( 'psb_eq_texts', array() );
	$def   = psb_eq_text_defaults();
	return isset( $saved[ $key ] ) && '' !== trim( (string) $saved[ $key ] ) ? (string) $saved[ $key ] : ( $def[ $key ] ?? '' );
}

/* ---------------------------------------------------------------- routing of equipment inquiries */

/** Destinations of equipment inquiry lists (empty field = the RFQ default destination). */
function psb_eq_route() {
	// Defaults until the dashboard field is saved (owner, 2026-12-11): Bale → «فروش کالا سایت» (5298938833),
	// Telegram → «فروشگاه سایت PSB» (-1006099391141). Both bots are admins there.
	$def = array( 'bale' => '5298938833', 'telegram' => '-1006099391141', 'email' => '' );
	$r   = get_option( 'psb_eq_route', null );
	return is_array( $r ) ? array_merge( $def, array_intersect_key( $r, $def ) ) : $def;
}

// A request with equipment rows goes to the equipment destinations (same bots, other chats / e-mails).
add_filter(
	'psb_rfq_channel_cfg',
	static function ( $cfg, $d ) {
		$has = false;
		foreach ( (array) ( $d['items'] ?? array() ) as $it ) {
			if ( ! empty( $it['part'] ) ) {
				$has = true;
				break;
			}
		}
		if ( ! $has ) {
			return $cfg;
		}
		$r = psb_eq_route();
		foreach ( array( 'bale', 'telegram' ) as $ch ) {
			if ( '' !== trim( $r[ $ch ] ) && isset( $cfg[ $ch ] ) ) {
				$cfg[ $ch ]['chats'] = $r[ $ch ];
			}
		}
		if ( '' !== trim( $r['email'] ) && isset( $cfg['email'] ) ) {
			$cfg['email']['to'] = $r['email'];
		}
		return $cfg;
	},
	10,
	2
);

/* ---------------------------------------------------------------- import package */

/** Attachment for a package image (reused when the same file name was imported before). */
function psb_eq_attach_file( $file, $name, $title, $parent ) {
	$name  = sanitize_file_name( $name );
	$found = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_psb_eq_img', 'meta_value' => $name, 'fields' => 'ids', 'numberposts' => 1 ) ); // phpcs:ignore
	if ( $found ) {
		return (int) $found[0];
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( $name );
	if ( ! $tmp || ! copy( $file, $tmp ) ) {
		return 0;
	}
	$id = media_handle_sideload( array( 'name' => 'psb-equipment-' . $name, 'tmp_name' => $tmp ), $parent, $title );
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		return 0;
	}
	update_post_meta( $id, '_psb_eq_img', $name );
	update_post_meta( $id, '_wp_attachment_image_alt', $title );
	return (int) $id;
}

/** Sanitise one row from the package / the editor. */
function psb_eq_clean_row( $r, $kind ) {
	$out = array( 'key' => sanitize_key( $r['key'] ?? '' ) );
	if ( '' === $out['key'] ) {
		$out['key'] = 'r' . strtolower( wp_generate_password( 8, false ) );
	}
	foreach ( array_keys( psb_eq_columns( $kind ) ) as $c ) {
		$out[ $c ] = sanitize_text_field( (string) ( $r[ $c ] ?? '' ) );
	}
	if ( 'mcb' === $kind ) {
		$out['poles'] = (string) max( 0, min( 4, (int) psb_eq_latin( $out['poles'] ) ) );
	}
	$out['note']   = sanitize_text_field( (string) ( $r['note'] ?? '' ) );
	$status        = sanitize_key( (string) ( $r['status'] ?? 'in' ) );
	$out['status'] = isset( psb_eq_statuses()[ $status ] ) ? $status : 'in';
	$out['price']  = (int) preg_replace( '/\D+/', '', psb_eq_latin( (string) ( $r['price'] ?? '' ) ) );
	$was           = (int) preg_replace( '/\D+/', '', psb_eq_latin( (string) ( $r['was'] ?? '' ) ) );
	$out['was']    = $out['price'] > 0 && $was > $out['price'] ? $was : 0; // struck price; the discount badge is computed from it.
	$imgs          = $r['images'] ?? array();
	$imgs          = is_array( $imgs ) ? $imgs : explode( ',', (string) $imgs );
	$out['images'] = array_values( array_unique( array_filter( array_map( 'absint', $imgs ), static function ( $id ) {
		return $id && wp_attachment_is_image( $id );
	} ) ) ); // model photos (attachment IDs), shown next to the model in the table.
	return $out;
}

/** Persian / Arabic digits → Latin. */
function psb_eq_latin( $s ) {
	return strtr( (string) $s, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) );
}

/** Woo stock status + regular price (lowest priced row) from the rows. */
function psb_eq_sync_product( $id ) {
	$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
	if ( ! $product ) {
		return;
	}
	$s = psb_eq_summary( $id );
	$product->set_stock_status( $s['in'] ? 'instock' : 'onbackorder' );
	$product->set_regular_price( $s['min'] ? (string) $s['min'] : '' );
	$product->save();
}

/**
 * Import a package (ZIP with catalog.json + images/). New products get $status; existing ones (matched by
 * _psb_eq_src) keep everything already edited in the dashboard: only missing photos are added and rows
 * that do not exist yet are appended. With $update, the price / struck price of models that are in the package
 * are refreshed too, and products / categories marked "update" in catalog.json get the package texts.
 *
 * @return array log lines
 */
function psb_eq_import_zip( $zip_file, $status = 'draft', $update = false ) {
	if ( ! class_exists( 'WC_Product_Simple' ) ) {
		return array( 'ووکامرس فعال نیست.' );
	}
	if ( ! class_exists( 'ZipArchive' ) ) {
		return array( 'افزونه ZipArchive روی سرور فعال نیست.' );
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $zip_file ) ) {
		return array( 'فایل ZIP باز نشد.' );
	}
	$json = $zip->getFromName( 'catalog.json' );
	$data = $json ? json_decode( $json, true ) : null;
	if ( ! is_array( $data ) || empty( $data['products'] ) ) {
		$zip->close();
		return array( 'catalog.json در بسته پیدا نشد یا معتبر نیست.' );
	}
	$tmpdir = trailingslashit( get_temp_dir() ) . 'psb-eq-' . wp_generate_password( 8, false );
	wp_mkdir_p( $tmpdir );

	// Categories.
	$terms = array();
	$cats  = (array) ( $data['cats'] ?? array() );
	foreach ( array_unique( array_merge( array( 'root' ), array_keys( $cats ) ) ) as $k ) { // root first: the others are its children.
		if ( empty( $cats[ $k ] ) ) {
			continue;
		}
		$c      = $data['cats'][ $k ];
		$parent = 'root' === $k ? 0 : ( $terms['root'] ?? 0 );
		$t      = get_term_by( 'slug', sanitize_title( $c['slug'] ), 'product_cat' );
		if ( $t ) {
			$terms[ $k ] = (int) $t->term_id;
			if ( $update && ! empty( $c['update'] ) ) {
				wp_update_term( $terms[ $k ], 'product_cat', array( 'description' => wp_kses_post( $c['description'] ?? '' ) ) );
				psb_eq_import_seo( 'term', $terms[ $k ], $c );
			}
		} else {
			$r           = wp_insert_term( sanitize_text_field( $c['name'] ), 'product_cat', array( 'slug' => sanitize_title( $c['slug'] ), 'parent' => $parent, 'description' => wp_kses_post( $c['description'] ?? '' ) ) );
			$terms[ $k ] = is_wp_error( $r ) ? 0 : (int) $r['term_id'];
			if ( $terms[ $k ] ) { // Rank Math title / description (editable in the category screen afterwards).
				psb_eq_import_seo( 'term', $terms[ $k ], $c );
			}
		}
	}

	$log = array();
	foreach ( $data['products'] as $p ) {
		$kind  = sanitize_key( $p['kind'] ?? 'generic' );
		$cat   = sanitize_key( $p['cat'] ?? $kind );
		$slug  = sanitize_title( $p['slug'] ?? '' );
		$found = $slug ? get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'meta_key' => '_psb_eq_src', 'meta_value' => $slug, 'fields' => 'ids', 'numberposts' => 1 ) ) : array(); // phpcs:ignore
		$new   = ! $found;
		$prod  = $new ? new WC_Product_Simple() : wc_get_product( $found[0] );
		if ( ! $prod ) {
			continue;
		}
		if ( $new ) {
			$prod->set_name( sanitize_text_field( $p['title'] ) );
			$prod->set_slug( $slug );
			$prod->set_status( in_array( $status, array( 'draft', 'publish' ), true ) ? $status : 'draft' );
			$prod->set_short_description( sanitize_text_field( $p['short'] ?? '' ) );
			$prod->set_description( wp_kses_post( $p['content'] ?? '' ) );
			$prod->set_catalog_visibility( 'visible' );
			$prod->set_reviews_allowed( false );
			$prod->set_category_ids( array_values( array_filter( array( $terms['root'] ?? 0, $terms[ $cat ] ?? 0 ) ) ) );
		}
		$texts = ! $new && $update && ! empty( $p['update'] );
		if ( $texts ) {
			$prod->set_name( sanitize_text_field( $p['title'] ) );
			$prod->set_short_description( sanitize_text_field( $p['short'] ?? '' ) );
			$prod->set_description( wp_kses_post( $p['content'] ?? '' ) );
		}
		$id = $prod->save();
		if ( $texts ) {
			update_post_meta( $id, '_psb_eq_series', sanitize_text_field( $p['series'] ?? '' ) );
		}

		$rows = array();
		foreach ( (array) ( $p['rows'] ?? array() ) as $r ) {
			$rows[] = psb_eq_clean_row( $r, $kind );
		}
		if ( $new ) {
			update_post_meta( $id, '_psb_eq_src', $slug );
			update_post_meta( $id, '_psb_eq_kind', $kind );
			update_post_meta( $id, '_psb_eq_brand', sanitize_text_field( $p['brand'] ?? '' ) );
			update_post_meta( $id, '_psb_eq_series', sanitize_text_field( $p['series'] ?? '' ) );
			update_post_meta( $id, '_psb_eq_condition', sanitize_text_field( $p['condition'] ?? '' ) );
			update_post_meta( $id, '_psb_eq_delivery', sanitize_text_field( $p['delivery'] ?? '' ) );
			update_post_meta( $id, '_psb_eq_ill', sanitize_key( $p['illustration'] ?? '' ) );
			update_post_meta( $id, '_psb_eq_rows', $rows );
		} else {
			$old  = psb_eq_rows( $id );
			$have = array_flip( wp_list_pluck( $old, 'key' ) );
			foreach ( $rows as $r ) {
				if ( ! isset( $have[ $r['key'] ] ) ) {
					$old[] = $r;
				} elseif ( $update && $r['price'] > 0 ) {
					$old[ $have[ $r['key'] ] ]['price'] = $r['price'];
					$old[ $have[ $r['key'] ] ]['was']   = $r['was'];
				}
			}
			if ( $texts ) { // package order (poles, then current); models that are not in the package stay at the end.
				$order = array_flip( wp_list_pluck( $rows, 'key' ) );
				usort( $old, static function ( $a, $b ) use ( $order ) {
					return ( $order[ $a['key'] ] ?? PHP_INT_MAX ) <=> ( $order[ $b['key'] ] ?? PHP_INT_MAX );
				} );
			}
			update_post_meta( $id, '_psb_eq_rows', $old );
		}
		if ( $new || $texts ) {
			psb_eq_import_seo( 'post', $id, $p );
			update_post_meta( $id, 'rank_math_focus_keyword', sanitize_text_field( $p['title'] ) );
		}

		// Real warehouse photos: featured (og:image) + gallery («تصاویر واقعی»); only when the product has none yet.
		$photos = array();
		if ( ! get_post_thumbnail_id( $id ) ) {
			foreach ( (array) ( $p['images'] ?? array() ) as $im ) {
				$im  = basename( (string) $im );
				$buf = $zip->getFromName( 'images/' . $im );
				if ( ! $buf ) {
					continue;
				}
				$f = $tmpdir . '/' . sanitize_file_name( $im );
				file_put_contents( $f, $buf ); // phpcs:ignore
				$aid = psb_eq_attach_file( $f, $im, $prod->get_name(), $id );
				if ( $aid ) {
					$photos[] = $aid;
				}
			}
			if ( $photos ) {
				set_post_thumbnail( $id, $photos[0] );
				$prod = wc_get_product( $id );
				$prod->set_gallery_image_ids( array_slice( $photos, 1 ) );
				$prod->save();
			}
		}
		psb_eq_sync_product( $id );
		$log[] = ( $new ? 'ساخته شد: ' : 'موجود بود (فقط ردیف‌ها/عکس‌های تازه اضافه شد): ' ) . $prod->get_name() . ' — ' . psb_fa_num( count( $rows ) ) . ' مدل' . ( $photos ? '، ' . psb_fa_num( count( $photos ) ) . ' عکس' : '' );
	}
	$zip->close();
	foreach ( glob( $tmpdir . '/*' ) as $f ) {
		wp_delete_file( $f );
	}
	@rmdir( $tmpdir ); // phpcs:ignore
	return $log;
}

/** Rank Math title / description from a package entry (object type: post | term). */
function psb_eq_import_seo( $type, $id, $src ) {
	foreach ( array( 'seo_title' => 'rank_math_title', 'seo_desc' => 'rank_math_description' ) as $k => $meta ) {
		if ( $id && ! empty( $src[ $k ] ) ) {
			update_metadata( $type, $id, $meta, sanitize_text_field( $src[ $k ] ) );
		}
	}
}

/* ---------------------------------------------------------------- admin screen */

add_action(
	'admin_menu',
	static function () {
		add_submenu_page( 'edit.php?post_type=product', 'تجهیزات و قطعات', 'تجهیزات و قطعات', 'edit_products', 'psb-equipment', 'psb_eq_admin_page' );
	},
	30
);

/** All equipment products (any status), ordered by kind then title. */
function psb_eq_all_products() {
	return get_posts(
		array(
			'post_type'   => 'product',
			'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
			'numberposts' => -1,
			'meta_key'    => '_psb_eq_kind', // phpcs:ignore
			'orderby'     => array( 'meta_value' => 'ASC', 'title' => 'ASC' ),
		)
	);
}

/** Save posted status/price arrays from the bulk table (eqp[pid][key][status|price|was]); rows that are not posted stay as they are. */
function psb_eq_save_prices( $posted ) {
	$changed = 0;
	foreach ( (array) $posted as $pid => $rows_in ) {
		$pid = absint( $pid );
		if ( ! $pid || ! psb_eq_is( $pid ) || ! current_user_can( 'edit_post', $pid ) ) {
			continue;
		}
		$rows  = psb_eq_rows( $pid );
		$dirty = false;
		foreach ( $rows as &$r ) {
			if ( ! isset( $rows_in[ $r['key'] ] ) ) {
				continue;
			}
			$in     = $rows_in[ $r['key'] ];
			$status = sanitize_key( $in['status'] ?? $r['status'] );
			$status = isset( psb_eq_statuses()[ $status ] ) ? $status : $r['status'];
			$price  = (int) preg_replace( '/\D+/', '', psb_eq_latin( (string) ( $in['price'] ?? '' ) ) );
			$was    = isset( $in['was'] ) ? (int) preg_replace( '/\D+/', '', psb_eq_latin( (string) $in['was'] ) ) : (int) $r['was'];
			$was    = $price > 0 && $was > $price ? $was : 0;
			if ( $status !== $r['status'] || $price !== (int) $r['price'] || $was !== (int) $r['was'] ) {
				$r['status'] = $status;
				$r['price']  = $price;
				$r['was']    = $was;
				$dirty       = true;
				++$changed;
			}
		}
		unset( $r );
		if ( $dirty ) {
			update_post_meta( $pid, '_psb_eq_rows', $rows );
			psb_eq_sync_product( $pid );
		}
	}
	return $changed;
}

function psb_eq_admin_page() {
	if ( ! current_user_can( 'edit_products' ) ) {
		return;
	}
	$msg = '';
	if ( isset( $_POST['psb_eq_action'] ) && check_admin_referer( 'psb_eq_admin' ) ) {
		$act = sanitize_key( wp_unslash( $_POST['psb_eq_action'] ) );
		if ( 'import' === $act && current_user_can( 'manage_woocommerce' ) ) {
			$file = isset( $_FILES['psb_eq_zip']['tmp_name'] ) ? (string) $_FILES['psb_eq_zip']['tmp_name'] : ''; // phpcs:ignore
			if ( $file && is_uploaded_file( $file ) ) {
				$status = isset( $_POST['psb_eq_status'] ) && 'publish' === $_POST['psb_eq_status'] ? 'publish' : 'draft';
				$log    = psb_eq_import_zip( $file, $status, ! empty( $_POST['psb_eq_update'] ) );
				$msg    = psb_ui_note( '<b>درون‌ریزی انجام شد.</b><br>' . implode( '<br>', array_map( 'esc_html', $log ) ), 'ok', 'check' );
			} else {
				$msg = psb_ui_note( 'فایل ZIP انتخاب نشده است.', 'bad' );
			}
		} elseif ( 'save' === $act ) {
			$n   = psb_eq_save_prices( isset( $_POST['eqp'] ) ? wp_unslash( $_POST['eqp'] ) : array() ); // phpcs:ignore -- sanitised per field.
			$msg = psb_ui_note( psb_fa_num( $n ) . ' ردیف به‌روز شد.', 'ok', 'check' );
		} elseif ( 'route' === $act && current_user_can( 'manage_woocommerce' ) ) {
			$in  = isset( $_POST['psb_eq_route'] ) ? (array) wp_unslash( $_POST['psb_eq_route'] ) : array(); // phpcs:ignore
			$out = array();
			foreach ( array( 'bale', 'telegram', 'email' ) as $k ) {
				$lines     = array_filter( array_map( 'trim', preg_split( '/[\r\n,،]+/u', (string) ( $in[ $k ] ?? '' ) ) ), 'strlen' );
				$lines     = 'email' === $k ? array_filter( array_map( 'sanitize_email', $lines ), 'is_email' ) : array_map( static function ( $c ) { return preg_replace( '/[^A-Za-z0-9_@\-]/', '', $c ); }, $lines );
				$out[ $k ] = implode( "\n", $lines );
			}
			update_option( 'psb_eq_route', $out, false );
			$msg = psb_ui_note( 'مقصد استعلام‌های تجهیزات ذخیره شد.', 'ok', 'check' );
		} elseif ( 'texts' === $act && current_user_can( 'manage_woocommerce' ) ) {
			$in  = isset( $_POST['psb_eq_texts'] ) ? (array) wp_unslash( $_POST['psb_eq_texts'] ) : array(); // phpcs:ignore
			$out = array();
			foreach ( array_keys( psb_eq_text_defaults() ) as $k ) {
				$out[ $k ] = sanitize_textarea_field( (string) ( $in[ $k ] ?? '' ) );
			}
			update_option( 'psb_eq_texts', $out, false );
			$msg = psb_ui_note( 'متن‌ها ذخیره شد.', 'ok', 'check' );
		}
	}
	$products = psb_eq_all_products();
	$rows     = 0;
	$in       = 0;
	$priced   = 0;
	$pub      = 0;
	foreach ( $products as $p ) {
		$s       = psb_eq_summary( $p->ID );
		$rows   += $s['rows'];
		$in     += $s['in'];
		$priced += $s['priced'];
		$pub    += 'publish' === $p->post_status ? 1 : 0;
	}
	$root = psb_eq_root_term();

	psb_ui_open( 'تجهیزات و قطعات برق', 'کالاهای موجود در انبار (کلید مینیاتوری، کلید گردان، ترمینال و …). همه اطلاعات هر کالا در صفحه ویرایش همان محصول، در جعبه «تجهیزات: مشخصات و مدل‌ها» قابل تغییر است.', ( $root ? '<a class="button" target="_blank" href="' . esc_url( get_term_link( $root ) ) . '">مشاهده در سایت</a> ' : '' ) . '<a class="button button-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=product&psb_eq=1' ) ) . '">افزودن کالای تازه</a>' );
	echo $msg; // phpcs:ignore
	psb_ui_tiles(
		array(
			array( 'کالاها', psb_fa_num( count( $products ) ), count( $products ) ? 'ok' : 'warn', psb_fa_num( $pub ) . ' منتشرشده' ),
			array( 'مدل‌ها', psb_fa_num( $rows ), '', psb_fa_num( $in ) . ' موجود در انبار' ),
			array( 'قیمت‌دار', psb_fa_num( $priced ), $priced ? 'ok' : '', $priced ? 'ستون قیمت در سایت نمایش داده می‌شود' : 'همه مدل‌ها «استعلامی» هستند' ),
		)
	);
	psb_ui_steps(
		array(
			array( 'افزودن یا ویرایش کالا', 'در «محصولات ← افزودن» یا ویرایش هر کالای این بخش، در جعبه «تجهیزات: مشخصات و مدل‌ها» نوع جدول، برند، تصویر خطی و ردیف مدل‌ها را تنظیم کنید و دسته «تجهیزات و قطعات برق» را بزنید.' ),
			array( 'درج قیمت و وضعیت', 'قیمت هر مدل (تومان) و وضعیت آن را در جدول پایین یا در صفحه همان کالا وارد کنید. مدل بدون قیمت «استعلام قیمت» نشان داده می‌شود.' ),
			array( 'دریافت استعلام', 'لیست استعلام بازدیدکننده با مدل و تعداد دقیق در «استعلام‌ها» ثبت و به بله و تلگرام فروش ارسال می‌شود.' ),
		)
	);

	psb_ui_card_open( 1, 'قیمت و وضعیت همه مدل‌ها', 'قیمت به تومان (ارقام فارسی هم پذیرفته می‌شود). خالی = «استعلام قیمت». اگر «قیمت اصلی» بیشتر از قیمت فروش باشد، در سایت خط‌خورده و با درصد تخفیف نشان داده می‌شود. «ناموجود» مدل را در سایت غیرفعال نشان می‌دهد. برای تغییر مشخصات، «ویرایش» هر کالا را بزنید.' );
	if ( ! $products ) {
		echo psb_ui_note( 'هنوز کالایی در این بخش نیست. یک کالای تازه بسازید یا بسته درون‌ریزی را در بخش ۴ بارگذاری کنید.', 'warn' ); // phpcs:ignore
	} else {
		echo '<form method="post" data-eqp-form>';
		wp_nonce_field( 'psb_eq_admin' );
		echo '<input type="hidden" name="psb_eq_action" value="save">';
		foreach ( $products as $p ) {
			$kind = psb_eq_kind( $p->ID );
			echo '<h3 style="margin:24px 0 8px">' . esc_html( get_the_title( $p ) ) . ' <small style="font-weight:400">(' . esc_html( 'publish' === $p->post_status ? 'منتشرشده' : 'پیش‌نویس' ) . ' · <a href="' . esc_url( get_edit_post_link( $p->ID ) ) . '">ویرایش</a> · <a target="_blank" href="' . esc_url( get_permalink( $p->ID ) ) . '">نمایش</a>)</small></h3>';
			echo '<table class="widefat striped"><thead><tr><th>مدل</th><th style="width:160px">وضعیت</th><th style="width:180px">قیمت اصلی (خط‌خورده)</th><th style="width:180px">قیمت فروش (تومان)</th></tr></thead><tbody>';
			foreach ( psb_eq_rows( $p->ID ) as $r ) {
				$base = 'eqp[' . $p->ID . '][' . $r['key'] . ']';
				echo '<tr><td dir="auto">' . esc_html( psb_eq_row_label( $kind, $r ) ) . '</td><td><select name="' . esc_attr( $base ) . '[status]">';
				foreach ( psb_eq_statuses() as $k => $l ) {
					echo '<option value="' . esc_attr( $k ) . '"' . selected( $r['status'], $k, false ) . '>' . esc_html( $l ) . '</option>';
				}
				echo '</select></td><td><input type="text" inputmode="numeric" dir="ltr" style="width:160px" name="' . esc_attr( $base ) . '[was]" value="' . esc_attr( $r['was'] ? number_format( $r['was'] ) : '' ) . '" placeholder="بدون تخفیف"></td><td><input type="text" inputmode="numeric" dir="ltr" style="width:160px" name="' . esc_attr( $base ) . '[price]" value="' . esc_attr( $r['price'] ? number_format( $r['price'] ) : '' ) . '" placeholder="استعلامی"></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p style="position:sticky;bottom:0;background:#fff;padding:12px 0;margin:0"><button class="button button-primary button-large">ذخیره قیمت‌ها و وضعیت‌ها</button></p></form>';
		// Only edited rows are posted: hundreds of models would pass PHP's max_input_vars (1000) and be cut silently.
		echo '<script>document.querySelector("[data-eqp-form]").addEventListener("submit",function(){this.querySelectorAll("tbody tr").forEach(function(tr){var f=[].slice.call(tr.querySelectorAll("input,select"));if(!f.some(function(i){return i.tagName==="SELECT"?!i.options[i.selectedIndex].defaultSelected:i.value!==i.defaultValue;}))f.forEach(function(i){i.disabled=true;});});});window.addEventListener("pageshow",function(){document.querySelectorAll("[data-eqp-form] :disabled").forEach(function(i){i.disabled=false;});});</script>';
	}
	psb_ui_card_close();

	$route = psb_eq_route();
	$rfq   = function_exists( 'psb_rfq_settings_url' ) ? psb_rfq_settings_url( 'psb-rfq-channels' ) : '';
	psb_ui_card_open( 2, 'مقصد استعلام‌های تجهیزات', 'لیست‌های استعلام این بخش با همان ربات‌های «استعلام‌ها» ارسال می‌شوند، ولی به مقصدهای زیر. هر خط یک مقصد (<code>@username</code> کانال/گروه یا شناسه عددی). خالی = همان مقصد استعلام‌های تابلو. ربات باید در چت مقصد ادمین یا عضو باشد.' . ( $rfq ? ' ربات‌ها و روشن/خاموش بودن هر کانال: <a href="' . esc_url( $rfq ) . '">استعلام‌ها ← اتصال بات‌ها</a>.' : '' ) );
	echo '<form method="post">';
	wp_nonce_field( 'psb_eq_admin' );
	echo '<input type="hidden" name="psb_eq_action" value="route">';
	psb_ui_field( 'بله', '<textarea name="psb_eq_route[bale]" rows="2" dir="ltr" class="regular-text">' . esc_textarea( $route['bale'] ) . '</textarea>' );
	psb_ui_field( 'تلگرام', '<textarea name="psb_eq_route[telegram]" rows="2" dir="ltr" class="regular-text">' . esc_textarea( $route['telegram'] ) . '</textarea>' );
	psb_ui_field( 'ایمیل', '<textarea name="psb_eq_route[email]" rows="2" dir="ltr" class="regular-text" placeholder="خالی = همان ایمیل استعلام‌ها">' . esc_textarea( $route['email'] ) . '</textarea>' );
	echo '<p><button class="button button-primary">ذخیره مقصدها</button></p></form>';
	psb_ui_card_close();

	psb_ui_card_open( 3, 'متن‌های بخش', 'متن‌های ثابتی که در صفحه کالاها، نوار فروشگاه و لیست استعلام نمایش داده می‌شود. متن هر دسته، توضیح همان دسته در «محصولات ← دسته‌ها» است.' );
	echo '<form method="post">';
	wp_nonce_field( 'psb_eq_admin' );
	echo '<input type="hidden" name="psb_eq_action" value="texts">';
	$labels = array(
		'models_lead'  => 'راهنمای بالای جدول مدل‌ها',
		'note_quote'   => 'یادداشت زیر جدول (بدون قیمت)',
		'note_priced'  => 'یادداشت زیر جدول (وقتی قیمت درج شده)',
		'note_sale'    => 'توضیح قیمت خط‌خورده (زیر جدول)',
		'band_eyebrow' => 'برچسب نوار تجهیزات در صفحه محصولات',
		'drawer_lead'  => 'متن فرم لیست استعلام',
		'condition'    => 'وضعیت کالا (پیش‌فرض برای کالای تازه)',
		'delivery'     => 'شرایط تحویل (پیش‌فرض برای کالای تازه)',
	);
	foreach ( $labels as $k => $l ) {
		psb_ui_field( $l, '<textarea name="psb_eq_texts[' . esc_attr( $k ) . ']" rows="2" class="large-text">' . esc_textarea( psb_eq_text( $k ) ) . '</textarea>' );
	}
	echo '<p><button class="button button-primary">ذخیره متن‌ها</button></p></form>';
	psb_ui_card_close();

	psb_ui_card_open( 4, 'درون‌ریزی بسته کالاها (یک‌باره)', 'بسته ZIP شامل <code>catalog.json</code> و پوشه <code>images/</code>. کالاهایی که قبلاً ساخته شده‌اند دست نمی‌خورند؛ فقط ردیف‌ها و عکس‌های تازه به آن‌ها اضافه می‌شود، مگر گزینه «به‌روزرسانی» روشن باشد.' );
	echo '<form method="post" enctype="multipart/form-data">';
	wp_nonce_field( 'psb_eq_admin' );
	echo '<input type="hidden" name="psb_eq_action" value="import">';
	psb_ui_field( 'فایل بسته', '<input type="file" name="psb_eq_zip" accept=".zip,application/zip">' );
	psb_ui_field( 'وضعیت کالاهای تازه', '<label><input type="radio" name="psb_eq_status" value="draft" checked> پیش‌نویس (پیش از انتشار بررسی شود)</label><br><label><input type="radio" name="psb_eq_status" value="publish"> منتشرشده</label>' );
	psb_ui_field( 'به‌روزرسانی', '<label><input type="checkbox" name="psb_eq_update" value="1"> قیمت مدل‌های موجود، و نام و متن کالاها و دسته‌هایی که در بسته علامت خورده‌اند، از بسته خوانده شود</label>' );
	echo '<p><button class="button">بارگذاری و درون‌ریزی</button></p></form>';
	psb_ui_card_close();
	psb_ui_close();
}

/* ---------------------------------------------------------------- product edit box */

add_action(
	'add_meta_boxes_product',
	static function ( $post ) {
		$is = psb_eq_is( $post ) || ( 'auto-draft' === $post->post_status && isset( $_GET['psb_eq'] ) ); // phpcs:ignore
		add_meta_box(
			'psb-eq-box',
			'تجهیزات: مشخصات و مدل‌ها',
			'psb_eq_box',
			'product',
			'normal',
			$is ? 'high' : 'low'
		);
		if ( ! $is ) {
			add_filter( 'postbox_classes_product_psb-eq-box', static function ( $c ) { $c[] = 'closed'; return $c; } );
		}
	}
);

/** Illustration options: eq_* files in images/placeholders (+ «none» = the generic product illustration). */
function psb_eq_illustrations() {
	static $out = null;
	if ( null !== $out ) {
		return $out;
	}
	$out = array();
	foreach ( (array) glob( get_template_directory() . '/images/placeholders/eq_*.svg' ) as $f ) {
		$k = basename( $f, '.svg' );
		if ( '-notext' === substr( $k, -7 ) ) {
			continue;
		}
		$head      = (string) file_get_contents( $f, false, null, 0, 600 ); // phpcs:ignore
		$out[ $k ] = preg_match( '/aria-label="تصویر نمایشی: ([^"]+)"/u', $head, $m ) ? html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) : $k;
	}
	asort( $out );
	return $out;
}

function psb_eq_box( $post ) {
	wp_nonce_field( 'psb_eq_box', 'psb_eq_box_nonce' );
	wp_enqueue_media();
	$is    = psb_eq_is( $post );
	$kind  = $is ? psb_eq_kind( $post->ID ) : 'mcb';
	$rows  = $is ? psb_eq_rows( $post->ID ) : array();
	$kinds = psb_eq_kinds();
	$meta  = static function ( $k, $def = '' ) use ( $post, $is ) {
		$v = (string) get_post_meta( $post->ID, '_psb_eq_' . $k, true );
		return $is ? $v : $def;
	};
	?>
	<style>
	.psb-eqb label.top{display:flex;gap:8px;align-items:center;font-weight:600;margin-bottom:12px}
	.psb-eqb .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin:12px 0}
	.psb-eqb .grid label{display:grid;gap:4px;font-weight:600}
	.psb-eqb table input[type=text]{width:100%;min-width:70px}
	.psb-eqb table td{vertical-align:middle}
	.psb-eqb .rm{color:#b32d2e}
	.psb-eqb[data-off] .body{display:none}
	.psb-eqb .kindcols [data-k]{display:none}
	</style>
	<div class="psb-eqb" dir="rtl" <?php echo $is ? '' : 'data-off'; ?>>
		<label class="top"><input type="checkbox" name="psb_eq_on" value="1" <?php checked( $is || isset( $_GET['psb_eq'] ) ); // phpcs:ignore ?> onchange="this.closest('.psb-eqb').toggleAttribute('data-off',!this.checked)"> این محصول یک کالای «تجهیزات و قطعات برق» است (صفحه با جدول مدل‌ها و لیست استعلام)</label>
		<div class="body">
			<p class="description">دسته «تجهیزات و قطعات برق» و زیر‌دسته مناسب را هم در جعبه «دسته‌ها» بزنید. عنوان، معرفی کوتاه و توضیح کامل همان فیلدهای معمول محصول‌اند.</p>
			<div class="grid">
				<label>نوع جدول
					<select name="psb_eq[kind]" data-eq-kind>
						<?php foreach ( $kinds as $k => $l ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $kind, $k ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label>برند <input type="text" name="psb_eq[brand]" value="<?php echo esc_attr( $meta( 'brand' ) ); ?>" dir="auto"></label>
				<label>سری <input type="text" name="psb_eq[series]" value="<?php echo esc_attr( $meta( 'series' ) ); ?>" dir="auto"></label>
				<label>تصویر خطی
					<select name="psb_eq[ill]">
						<option value="">تصویر عمومی</option>
						<?php foreach ( psb_eq_illustrations() as $k => $l ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $meta( 'ill' ), $k ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label>وضعیت کالا <input type="text" name="psb_eq[condition]" value="<?php echo esc_attr( $meta( 'condition', psb_eq_text( 'condition' ) ) ); ?>"></label>
				<label>شرایط تحویل <input type="text" name="psb_eq[delivery]" value="<?php echo esc_attr( $meta( 'delivery', psb_eq_text( 'delivery' ) ) ); ?>"></label>
			</div>
			<p class="description">عکس‌های واقعی کالا: «تصویر شاخص» و «گالری تصاویر محصول». در صفحه کالا، بالای صفحه تصویر خطی و پایین آن «تصاویر واقعی» نمایش داده می‌شود.</p>
			<h4 style="margin:18px 0 6px">مدل‌ها</h4>
			<table class="widefat striped kindcols" data-eq-rows>
				<thead><tr>
					<?php foreach ( psb_eq_all_columns() as $c => $l ) : ?>
						<th data-k="<?php echo esc_attr( implode( ' ', psb_eq_column_kinds( $c ) ) ); ?>"><?php echo esc_html( $l ); ?></th>
					<?php endforeach; ?>
					<th>توضیح</th><th style="width:150px">عکس مدل</th><th style="width:140px">وضعیت</th><th style="width:120px">قیمت اصلی (خط‌خورده)</th><th style="width:120px">قیمت فروش (تومان)</th><th style="width:40px"></th>
				</tr></thead>
				<tbody>
					<?php
					foreach ( $rows ? $rows : array( array( 'key' => '', 'status' => 'in', 'price' => 0 ) ) as $i => $r ) {
						psb_eq_box_row( $i, $r );
					}
					?>
				</tbody>
			</table>
			<template data-eq-tpl><?php psb_eq_box_row( '__i__', array( 'key' => '', 'status' => 'in', 'price' => 0 ) ); ?></template>
			<p><button type="button" class="button" data-eq-addrow>+ افزودن مدل</button></p>
		</div>
	</div>
	<script>
	(function(){
		var box=document.querySelector('.psb-eqb'); if(!box) return;
		var sel=box.querySelector('[data-eq-kind]'), table=box.querySelector('[data-eq-rows]'), n=table.tBodies[0].rows.length+1;
		function cols(){var k=sel.value;table.querySelectorAll('[data-k]').forEach(function(c){c.style.display=(' '+c.getAttribute('data-k')+' ').indexOf(' '+k+' ')>-1?'table-cell':'none';});}
		sel.addEventListener('change',cols); cols();
		box.querySelector('[data-eq-addrow]').addEventListener('click',function(){var t=box.querySelector('[data-eq-tpl]').innerHTML.replace(/__i__/g,'n'+(n++));table.tBodies[0].insertAdjacentHTML('beforeend',t);cols();});
		table.addEventListener('click',function(e){var b=e.target.closest('[data-eq-rm]');if(b&&confirm('این مدل حذف شود؟'))b.closest('tr').remove();});
		// Model photos: WordPress media library, several images per model.
		table.addEventListener('click',function(e){
			var b=e.target.closest('[data-eq-pick]'); if(!b||!window.wp||!wp.media) return; e.preventDefault();
			var box=b.closest('[data-eq-imgs]'), inp=box.querySelector('input'), th=box.querySelector('[data-eq-thumbs]');
			var f=wp.media({title:'عکس‌های این مدل',button:{text:'ثبت عکس‌ها'},library:{type:'image'},multiple:'add'});
			f.on('open',function(){var sel=f.state().get('selection');(inp.value?inp.value.split(','):[]).forEach(function(id){var a=wp.media.attachment(id);a.fetch();sel.add(a);});});
			f.on('select',function(){var items=f.state().get('selection').toJSON();inp.value=items.map(function(a){return a.id;}).join(',');
				th.innerHTML=items.map(function(a){var u=(a.sizes&&a.sizes.thumbnail?a.sizes.thumbnail.url:a.url);return '<img src="'+u+'" alt="" style="width:32px;height:32px;object-fit:cover;border-radius:4px">';}).join('');
				b.textContent=items.length?'ویرایش':'افزودن عکس';});
			f.open();
		});
	})();
	</script>
	<?php
}

/** Union of columns over all kinds: key => label. */
function psb_eq_all_columns() {
	$all = array();
	foreach ( array_keys( psb_eq_kinds() ) as $k ) {
		foreach ( psb_eq_columns( $k ) as $c => $l ) {
			if ( ! isset( $all[ $c ] ) ) {
				$all[ $c ] = $l;
			}
		}
	}
	return $all;
}

/** Kinds that use a column. */
function psb_eq_column_kinds( $col ) {
	$out = array();
	foreach ( array_keys( psb_eq_kinds() ) as $k ) {
		if ( isset( psb_eq_columns( $k )[ $col ] ) ) {
			$out[] = $k;
		}
	}
	return $out;
}

/** One editable row in the product box. */
function psb_eq_box_row( $i, $r ) {
	$n = 'psb_eq_rows[' . $i . ']';
	echo '<tr><input type="hidden" name="' . esc_attr( $n ) . '[key]" value="' . esc_attr( $r['key'] ?? '' ) . '">';
	foreach ( psb_eq_all_columns() as $c => $l ) {
		echo '<td data-k="' . esc_attr( implode( ' ', psb_eq_column_kinds( $c ) ) ) . '"><input type="text" dir="auto" name="' . esc_attr( $n . '[' . $c . ']' ) . '" value="' . esc_attr( $r[ $c ] ?? '' ) . '"' . ( 'poles' === $c ? ' placeholder="۱ تا ۴"' : '' ) . '></td>';
	}
	$imgs  = array_filter( array_map( 'absint', (array) ( $r['images'] ?? array() ) ) );
	$thumbs = '';
	foreach ( $imgs as $iid ) {
		$thumbs .= wp_get_attachment_image( $iid, array( 40, 40 ), false, array( 'style' => 'width:32px;height:32px;object-fit:cover;border-radius:4px' ) );
	}
	echo '<td><input type="text" dir="auto" name="' . esc_attr( $n ) . '[note]" value="' . esc_attr( $r['note'] ?? '' ) . '"></td>';
	echo '<td><div data-eq-imgs style="display:flex;flex-wrap:wrap;gap:4px;align-items:center"><input type="hidden" name="' . esc_attr( $n ) . '[images]" value="' . esc_attr( implode( ',', $imgs ) ) . '"><span data-eq-thumbs style="display:flex;gap:3px;flex-wrap:wrap">' . $thumbs . '</span><button type="button" class="button button-small" data-eq-pick>' . ( $imgs ? 'ویرایش' : 'افزودن عکس' ) . '</button></div></td>'; // phpcs:ignore -- attachment markup.
	echo '<td><select name="' . esc_attr( $n ) . '[status]">';
	foreach ( psb_eq_statuses() as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $r['status'] ?? 'in', $k, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select></td><td><input type="text" inputmode="numeric" dir="ltr" name="' . esc_attr( $n ) . '[was]" value="' . esc_attr( ! empty( $r['was'] ) ? number_format( (int) $r['was'] ) : '' ) . '" placeholder="بدون تخفیف"></td><td><input type="text" inputmode="numeric" dir="ltr" name="' . esc_attr( $n ) . '[price]" value="' . esc_attr( ! empty( $r['price'] ) ? number_format( (int) $r['price'] ) : '' ) . '" placeholder="استعلامی"></td>';
	echo '<td><button type="button" class="button-link rm" data-eq-rm aria-label="حذف">✕</button></td></tr>';
}

add_action(
	'save_post_product',
	static function ( $post_id ) {
		if ( ! isset( $_POST['psb_eq_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['psb_eq_box_nonce'] ) ), 'psb_eq_box' ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		static $busy = false; // psb_eq_sync_product() saves the product again.
		if ( $busy ) {
			return;
		}
		$busy = true;
		if ( empty( $_POST['psb_eq_on'] ) ) {
			delete_post_meta( $post_id, '_psb_eq_kind' ); // not an equipment item (rows are kept in case it is switched back).
			$busy = false;
			return;
		}
		$in   = isset( $_POST['psb_eq'] ) ? (array) wp_unslash( $_POST['psb_eq'] ) : array(); // phpcs:ignore -- sanitised below.
		$kind = sanitize_key( $in['kind'] ?? 'mcb' );
		$kind = isset( psb_eq_kinds()[ $kind ] ) ? $kind : 'generic';
		update_post_meta( $post_id, '_psb_eq_kind', $kind );
		foreach ( array( 'brand', 'series', 'condition', 'delivery' ) as $k ) {
			update_post_meta( $post_id, '_psb_eq_' . $k, sanitize_text_field( (string) ( $in[ $k ] ?? '' ) ) );
		}
		$ill = sanitize_key( (string) ( $in['ill'] ?? '' ) );
		update_post_meta( $post_id, '_psb_eq_ill', isset( psb_eq_illustrations()[ $ill ] ) ? $ill : '' );
		$rows = array();
		$seen = array();
		foreach ( isset( $_POST['psb_eq_rows'] ) ? (array) wp_unslash( $_POST['psb_eq_rows'] ) : array() as $r ) { // phpcs:ignore -- sanitised in psb_eq_clean_row().
			if ( ! is_array( $r ) ) {
				continue;
			}
			$vals = array_filter( array_map( 'trim', array_intersect_key( $r, psb_eq_columns( $kind ) ) ), 'strlen' );
			if ( ! $vals ) {
				continue; // empty row.
			}
			$row = psb_eq_clean_row( $r, $kind );
			if ( isset( $seen[ $row['key'] ] ) ) {
				$row['key'] = 'r' . strtolower( wp_generate_password( 8, false ) );
			}
			$seen[ $row['key'] ] = true;
			$rows[]              = $row;
		}
		update_post_meta( $post_id, '_psb_eq_rows', $rows );
		psb_eq_sync_product( $post_id );
		$busy = false;
	}
);
