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
	list( $out['price'], $out['was'] ) = psb_eq_clean_price( $r['price'] ?? '', $r['was'] ?? '' );
	$imgs          = $r['images'] ?? array();
	$imgs          = is_array( $imgs ) ? $imgs : explode( ',', (string) $imgs );
	$out['images'] = array_values( array_unique( array_filter( array_map( 'absint', $imgs ), static function ( $id ) {
		return $id && wp_attachment_is_image( $id );
	} ) ) ); // model photos (attachment IDs), shown next to the model in the table.
	return $out;
}

/**
 * Selling price + original price (toman) → [price, was]. `was` is kept only when it is really higher (= a discount);
 * the percent is always computed from the two. Only an original price: that is the selling price.
 */
function psb_eq_clean_price( $price, $was ) {
	$price = (int) preg_replace( '/\D+/', '', psb_eq_latin( (string) $price ) );
	$was   = (int) preg_replace( '/\D+/', '', psb_eq_latin( (string) $was ) );
	if ( ! $price ) {
		return array( $was, 0 );
	}
	return array( $price, $was > $price ? $was : 0 );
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
 * A product with "merge" (slugs of older one-brand items) takes their photos; when it is published the old ones become
 * private and their URLs redirect to it. A row with "photos_of" (old slug) gets that item's photos as model photos.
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

	$by_src    = static function ( $slug ) {
		$f = '' !== (string) $slug ? get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'meta_key' => '_psb_eq_src', 'meta_value' => sanitize_title( $slug ), 'fields' => 'ids', 'numberposts' => 1 ) ) : array(); // phpcs:ignore
		return $f ? (int) $f[0] : 0;
	};
	$photos_of = static function ( $slug ) use ( $by_src ) {
		$pr = wc_get_product( $by_src( $slug ) );
		return $pr ? array_values( array_filter( array_map( 'intval', array_merge( array( $pr->get_image_id() ), $pr->get_gallery_image_ids() ) ) ) ) : array();
	};
	$log = array();
	foreach ( $data['products'] as $p ) {
		$kind  = sanitize_key( $p['kind'] ?? 'generic' );
		$cat   = sanitize_key( $p['cat'] ?? $kind );
		$slug  = sanitize_title( $p['slug'] ?? '' );
		$found = $by_src( $slug );
		$new   = ! $found;
		$prod  = $new ? new WC_Product_Simple() : wc_get_product( $found );
		if ( ! $prod ) {
			continue;
		}
		if ( $new ) {
			$prod->set_name( sanitize_text_field( $p['title'] ) );
			$prod->set_slug( $slug );
			$prod->set_status( 'draft' ); // published at the end, when rows and photos are complete.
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
			update_post_meta( $id, '_psb_eq_brand', sanitize_text_field( $p['brand'] ?? '' ) );
			update_post_meta( $id, '_psb_eq_series', sanitize_text_field( $p['series'] ?? '' ) );
		}

		$rows = array();
		foreach ( (array) ( $p['rows'] ?? array() ) as $r ) {
			if ( ! empty( $r['photos_of'] ) ) {
				$r['images'] = $photos_of( $r['photos_of'] );
			}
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
			foreach ( (array) ( $p['merge'] ?? array() ) as $m ) {
				add_post_meta( $id, '_psb_eq_merge', sanitize_title( $m ) );
			}
		} else {
			$old  = psb_eq_rows( $id );
			$have = array_flip( wp_list_pluck( $old, 'key' ) );
			foreach ( $rows as $r ) {
				if ( ! isset( $have[ $r['key'] ] ) ) {
					$old[] = $r;
				} elseif ( $update ) {
					$o = &$old[ $have[ $r['key'] ] ];
					if ( $r['price'] > 0 ) {
						$o['price'] = $r['price'];
						$o['was']   = $r['was'];
					}
					if ( empty( $o['brand'] ) && ! empty( $r['brand'] ) ) {
						$o['brand'] = $r['brand'];
					}
					unset( $o );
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
			foreach ( (array) ( $p['merge'] ?? array() ) as $m ) {
				$photos = array_merge( $photos, $photos_of( $m ) );
			}
			$photos = array_values( array_unique( $photos ) );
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
		if ( $new && 'publish' === $status ) {
			wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ); // also makes the merged old items private.
		}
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
	$all = get_posts(
		array(
			'post_type'   => 'product',
			'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
			'numberposts' => -1,
			'meta_key'    => '_psb_eq_kind', // phpcs:ignore
			'orderby'     => array( 'meta_value' => 'ASC', 'title' => 'ASC' ),
		)
	);
	return array_values( array_filter( $all, static function ( $p ) { // old one-brand items that were merged into another one are left out.
		return 'publish' === $p->post_status || ! psb_eq_merged_into( (string) get_post_meta( $p->ID, '_psb_eq_src', true ) );
	} ) );
}

/** Save changed models from the list screen: { pid: { key: { status, price, was } } }; everything else stays as it is. */
function psb_eq_save_prices( $posted ) {
	$changed = 0;
	foreach ( (array) $posted as $pid => $rows_in ) {
		$pid = absint( $pid );
		if ( ! $pid || ! is_array( $rows_in ) || ! psb_eq_is( $pid ) || ! current_user_can( 'edit_post', $pid ) ) {
			continue;
		}
		$rows  = psb_eq_rows( $pid );
		$dirty = false;
		foreach ( $rows as &$r ) {
			$in = $rows_in[ $r['key'] ] ?? null;
			if ( ! is_array( $in ) ) {
				continue;
			}
			$status              = sanitize_key( $in['status'] ?? $r['status'] );
			$status              = isset( psb_eq_statuses()[ $status ] ) ? $status : $r['status'];
			list( $price, $was ) = psb_eq_clean_price( $in['price'] ?? '', $in['was'] ?? '' );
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
			$n   = psb_eq_save_prices( json_decode( isset( $_POST['eqa_json'] ) ? (string) wp_unslash( $_POST['eqa_json'] ) : '', true ) ); // phpcs:ignore -- sanitised per field.
			$msg = psb_ui_note( $n ? psb_fa_num( $n ) . ' مدل به‌روز شد.' : 'تغییری برای ذخیره نبود.', $n ? 'ok' : 'warn', 'check' );
		} elseif ( 'publish' === $act && current_user_can( 'publish_products' ) ) {
			$n   = 0;
			$one = absint( $_POST['eqa_pid'] ?? 0 );
			foreach ( psb_eq_all_products() as $p ) {
				if ( 'draft' === $p->post_status && ( ! $one || $one === (int) $p->ID ) ) {
					wp_update_post( array( 'ID' => $p->ID, 'post_status' => 'publish' ) );
					++$n;
				}
			}
			$msg = psb_ui_note( psb_fa_num( $n ) . ' کالا منتشر شد.', 'ok', 'check' );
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
	$sum      = array( 'rows' => 0, 'in' => 0, 'priced' => 0, 'off' => 0, 'pub' => 0 );
	foreach ( $products as $p ) {
		foreach ( psb_eq_rows( $p->ID ) as $r ) {
			++$sum['rows'];
			$sum['in']     += 'in' === $r['status'] ? 1 : 0;
			$sum['priced'] += $r['price'] ? 1 : 0;
			$sum['off']    += $r['was'] ? 1 : 0;
		}
		$sum['pub'] += 'publish' === $p->post_status ? 1 : 0;
	}
	$drafts = count( $products ) - $sum['pub'];
	$root   = psb_eq_root_term();

	psb_ui_open( 'تجهیزات و قطعات برق', 'قیمت، تخفیف و موجودی همه مدل‌ها در یک صفحه. برای تغییر نام، مشخصات و عکس مدل‌ها «ویرایش» هر کالا را بزنید.', ( $root ? '<a class="button" target="_blank" href="' . esc_url( get_term_link( $root ) ) . '">مشاهده در سایت</a> ' : '' ) . '<a class="button button-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=product&psb_eq=1' ) ) . '">افزودن کالای تازه</a>' );
	echo $msg; // phpcs:ignore
	psb_ui_tiles(
		array(
			array( 'کالاها', psb_fa_num( count( $products ) ), count( $products ) ? 'ok' : 'warn', psb_fa_num( $sum['pub'] ) . ' منتشرشده' . ( $drafts ? '، ' . psb_fa_num( $drafts ) . ' پیش‌نویس' : '' ) ),
			array( 'مدل‌ها', psb_fa_num( $sum['rows'] ), '', psb_fa_num( $sum['in'] ) . ' موجود در انبار' ),
			array( 'قیمت‌دار', psb_fa_num( $sum['priced'] ), $sum['priced'] ? 'ok' : '', psb_fa_num( $sum['rows'] - $sum['priced'] ) . ' مدل «استعلام قیمت»' ),
			array( 'تخفیف‌دار', psb_fa_num( $sum['off'] ), '', 'قیمت خط‌خورده و درصد در سایت' ),
		)
	);
	if ( $drafts && current_user_can( 'publish_products' ) ) {
		echo '<form method="post" class="eqa-publish">';
		wp_nonce_field( 'psb_eq_admin' );
		echo '<input type="hidden" name="psb_eq_action" value="publish"><span>' . esc_html( psb_fa_num( $drafts ) . ' کالا پیش‌نویس است و در سایت دیده نمی‌شود.' ) . '</span><button class="button" onclick="return confirm(\'همه پیش‌نویس‌های این بخش منتشر شود؟\')">انتشار همه پیش‌نویس‌ها</button></form>';
	}

	psb_ui_card_open( 1, 'قیمت، تخفیف و موجودی', 'قیمت‌ها به تومان است. با وارد کردن درصد، قیمت فروش محاسبه می‌شود و برعکس. مدل بدون قیمت در سایت «استعلام قیمت» نشان داده می‌شود.' );
	if ( ! $products ) {
		echo psb_ui_note( 'هنوز کالایی در این بخش نیست. یک کالای تازه بسازید یا بسته درون‌ریزی را در بخش ۴ بارگذاری کنید.', 'warn' ); // phpcs:ignore
	} else {
		psb_eq_list( $products );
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
			$is ? 'psb_eq_top' : 'normal', // equipment items: right under the title, before the long description.
			$is ? 'high' : 'low'
		);
		if ( ! $is ) {
			add_filter( 'postbox_classes_product_psb-eq-box', static function ( $c ) { $c[] = 'closed'; return $c; } );
		}
	}
);

add_action(
	'edit_form_after_title',
	static function ( $post ) {
		if ( 'product' === $post->post_type ) {
			do_meta_boxes( null, 'psb_eq_top', $post );
		}
	},
	20
);

// Equipment items: boxes that do not apply (Woo price / stock are set from the models, switchboard taxonomies) are hidden by equipment-admin.css.
add_filter(
	'admin_body_class',
	static function ( $c ) {
		$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $s && 'product' === $s->id && ( isset( $_GET['psb_eq'] ) || psb_eq_is( get_post() ) ) ? $c . ' psb-eq-product' : $c; // phpcs:ignore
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

/* Price / discount / model editor, shared by the product box and the list screen (css|js/equipment-admin.*). */

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		$screen = get_current_screen();
		if ( 'product_page_psb-equipment' !== $hook && ! ( $screen && 'product' === $screen->post_type && 'post' === $screen->base ) ) {
			return;
		}
		list( $css, $cv ) = psb_eq_asset( 'css/equipment-admin.css' );
		list( $js, $jv )  = psb_eq_asset( 'js/equipment-admin.js' );
		wp_enqueue_style( 'psb-eq-admin', $css, array(), $cv );
		wp_enqueue_script( 'psb-eq-admin', $js, array( 'jquery' ), $jv, true );
	}
);

/** «۱۷۵٬۰۰۰ تا ۹۶۰٬۰۰۰ تومان». */
function psb_eq_range_text( $rows ) {
	$p = array_filter( array_column( $rows, 'price' ) );
	if ( ! $p ) {
		return 'استعلام قیمت';
	}
	$f = static function ( $n ) { return psb_fa_num( number_format( $n, 0, '.', '٬' ) ); };
	return ( min( $p ) === max( $p ) ? $f( min( $p ) ) : $f( min( $p ) ) . ' تا ' . $f( max( $p ) ) ) . ' تومان';
}

/** Group tool of one product (or of the whole list): percent → every shown / selected model, remove, status. */
function psb_eq_bulk_bar( $rows, $global = false ) {
	$brands = array_filter( array_unique( array_column( $rows, 'brand' ) ) );
	natcasesort( $brands );
	?>
	<div class="eqa-bar"<?php echo $global ? ' data-eqa-global' : ' data-eqa-tools'; ?>>
		<?php if ( ! $global && count( $rows ) > 5 ) : ?>
			<div class="eqa-find">
				<input type="search" data-eqa-q placeholder="جستجوی مدل…" aria-label="جستجوی مدل">
				<?php if ( count( $brands ) > 1 ) : ?>
					<select data-eqa-brand aria-label="برند"><option value="">همه برندها</option><?php foreach ( $brands as $b ) { echo '<option>' . esc_html( $b ) . '</option>'; } ?></select>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<div class="eqa-bulk">
			<b><?php echo $global ? 'تخفیف گروهی کالاهای نمایش‌داده‌شده' : 'تخفیف کل کالا'; ?></b>
			<span class="eqa-pct"><input type="text" inputmode="numeric" dir="ltr" maxlength="3" data-eqa-pct aria-label="درصد تخفیف" placeholder="۰"><i>٪</i></span>
			<button type="button" class="button" data-eqa-apply>اعمال روی <span data-eqa-scope></span></button>
			<button type="button" class="button-link eqa-del" data-eqa-nooff>حذف تخفیف</button>
			<?php if ( ! $global ) : ?>
				<select data-eqa-setstatus aria-label="تغییر وضعیت گروهی"><option value="">تغییر وضعیت…</option><?php foreach ( psb_eq_statuses() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>'; } ?></select>
			<?php endif; ?>
		</div>
		<p class="eqa-msg" data-eqa-msg role="status" hidden></p>
	</div>
	<?php
}

/** Table of models. $full = with the spec columns (product box); otherwise only status and prices (list screen). */
function psb_eq_rows_table( $kind, $rows, $full ) {
	?>
	<div class="eqa-scroll"><table class="eqa-table">
		<thead><tr>
			<th class="v-price eqa-c-sel"><input type="checkbox" data-eqa-all aria-label="انتخاب همه"></th>
			<th class="v-price">مدل</th>
			<?php if ( $full ) : ?>
				<?php foreach ( psb_eq_all_columns() as $c => $l ) : ?>
					<th class="v-spec" data-k="<?php echo esc_attr( implode( ' ', psb_eq_column_kinds( $c ) ) ); ?>"><?php echo esc_html( $l ); ?></th>
				<?php endforeach; ?>
				<th class="v-spec">توضیح</th><th class="v-spec">عکس</th>
			<?php endif; ?>
			<th class="v-price eqa-c-st">وضعیت</th><th class="v-price eqa-c-pr">قیمت اصلی</th><th class="v-price eqa-c-of">تخفیف</th><th class="v-price eqa-c-pr">قیمت فروش</th>
			<?php if ( $full ) : ?><th class="v-spec"></th><?php endif; ?>
		</tr></thead>
		<tbody>
			<?php
			foreach ( $rows as $r ) {
				psb_eq_row_html( $kind, $r, $full );
			}
			?>
		</tbody>
	</table></div>
	<?php
}

/** One model row. Inputs have no name: equipment-admin.js posts them as JSON. */
function psb_eq_row_html( $kind, $r, $full ) {
	$r     = $r + array( 'key' => '', 'status' => 'in', 'price' => 0, 'was' => 0, 'note' => '', 'brand' => '', 'images' => array() );
	$off   = psb_eq_off( $r );
	$num   = static function ( $n ) { return $n ? number_format( (int) $n ) : ''; };
	$label = psb_eq_row_label( $kind, $r );
	?>
	<tr data-key="<?php echo esc_attr( $r['key'] ); ?>" data-brand="<?php echo esc_attr( $r['brand'] ); ?>" class="<?php echo $off ? 'has-off' : ''; ?>">
		<td class="v-price eqa-c-sel"><input type="checkbox" data-eqa-sel aria-label="انتخاب مدل"></td>
		<td class="v-price eqa-c-name"><b data-eqa-label><?php echo '' !== $label ? psb_eq_val( $label ) : 'مدل تازه'; // phpcs:ignore -- escaped in helper ?></b><?php echo '' !== (string) $r['note'] ? '<small>' . psb_eq_val( $r['note'] ) . '</small>' : ''; // phpcs:ignore ?></td>
		<?php if ( $full ) : ?>
			<?php foreach ( psb_eq_all_columns() as $c => $l ) : ?>
				<td class="v-spec" data-k="<?php echo esc_attr( implode( ' ', psb_eq_column_kinds( $c ) ) ); ?>" data-th="<?php echo esc_attr( $l ); ?>"><input type="text" dir="auto" data-f="<?php echo esc_attr( $c ); ?>" value="<?php echo esc_attr( $r[ $c ] ?? '' ); ?>" aria-label="<?php echo esc_attr( $l ); ?>"<?php echo 'brand' === $c ? ' list="eqa-brands"' : ''; ?><?php echo 'poles' === $c ? ' placeholder="۱ تا ۴"' : ''; ?>></td>
			<?php endforeach; ?>
			<td class="v-spec eqa-c-note" data-th="توضیح"><input type="text" dir="auto" data-f="note" value="<?php echo esc_attr( $r['note'] ); ?>" aria-label="توضیح"></td>
			<td class="v-spec" data-th="عکس">
				<?php $imgs = array_filter( array_map( 'absint', (array) $r['images'] ) ); ?>
				<button type="button" class="eqa-pic" data-eqa-pick title="انتخاب عکس مدل" aria-label="انتخاب عکس مدل"><input type="hidden" data-f="images" value="<?php echo esc_attr( implode( ',', $imgs ) ); ?>"><span data-eqa-thumb><?php echo $imgs ? wp_get_attachment_image( reset( $imgs ), array( 40, 40 ) ) : '+'; // phpcs:ignore ?></span><em data-eqa-nimg<?php echo count( $imgs ) > 1 ? '' : ' hidden'; ?>><?php echo esc_html( psb_fa_num( count( $imgs ) ) ); ?></em></button>
			</td>
		<?php endif; ?>
		<td class="v-price eqa-c-st" data-th="وضعیت"><select data-f="status" aria-label="وضعیت"><?php foreach ( psb_eq_statuses() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $r['status'], $k, false ) . '>' . esc_html( $l ) . '</option>'; } ?></select></td>
		<td class="v-price eqa-c-pr" data-th="قیمت اصلی"><input type="text" inputmode="numeric" dir="ltr" data-p="orig" value="<?php echo esc_attr( $num( $r['was'] ? $r['was'] : $r['price'] ) ); ?>" placeholder="استعلامی" aria-label="قیمت اصلی (تومان)"></td>
		<td class="v-price eqa-c-of" data-th="تخفیف"><span class="eqa-pct"><input type="text" inputmode="numeric" dir="ltr" maxlength="3" data-p="off" value="<?php echo esc_attr( $off ? $off : '' ); ?>" placeholder="۰" aria-label="درصد تخفیف"><i>٪</i></span></td>
		<td class="v-price eqa-c-pr" data-th="قیمت فروش"><input type="text" inputmode="numeric" dir="ltr" data-p="sale" value="<?php echo esc_attr( $num( $r['price'] ) ); ?>" placeholder="استعلامی" aria-label="قیمت فروش (تومان)"></td>
		<?php if ( $full ) : ?>
			<td class="v-spec eqa-c-act"><button type="button" class="button-link" data-eqa-copy>کپی</button><button type="button" class="button-link eqa-del" data-eqa-rm>حذف</button></td>
		<?php endif; ?>
	</tr>
	<?php
}

/** List screen: every item as a collapsible group, with search, category filter and a discount tool for all shown items. */
function psb_eq_list( $products ) {
	$cats = array();
	foreach ( function_exists( 'psb_eq_root_term' ) && psb_eq_root_term() ? get_terms( array( 'taxonomy' => 'product_cat', 'parent' => psb_eq_root_term()->term_id, 'hide_empty' => false ) ) : array() as $t ) {
		$cats[ $t->term_id ] = $t->name;
	}
	echo '<form method="post" class="psb-eqa" data-eqa="list" data-view="price">';
	wp_nonce_field( 'psb_eq_admin' );
	echo '<input type="hidden" name="psb_eq_action" value="save"><input type="hidden" name="eqa_json" data-eqa-json value="">';
	echo '<div class="eqa-filter"><input type="search" data-eqa-pq placeholder="جستجوی کالا، برند یا مدل…" aria-label="جستجو"><select data-eqa-cat aria-label="دسته"><option value="">همه دسته‌ها</option>';
	foreach ( $cats as $id => $n ) {
		echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $n ) . '</option>';
	}
	echo '</select><select data-eqa-only aria-label="نمایش"><option value="">همه کالاها</option><option value="off">تخفیف‌دار</option><option value="nooff">بدون تخفیف</option><option value="noprice">دارای مدل بدون قیمت</option><option value="draft">پیش‌نویس</option></select><span class="eqa-found" data-eqa-found></span></div>';
	psb_eq_bulk_bar( array(), true );
	foreach ( $products as $p ) {
		$rows = psb_eq_rows( $p->ID );
		$kind = psb_eq_kind( $p->ID );
		$pub  = 'publish' === $p->post_status;
		$tids = wp_get_post_terms( $p->ID, 'product_cat', array( 'fields' => 'ids' ) );
		echo '<details class="eqa-item" data-eqa-group data-pid="' . esc_attr( $p->ID ) . '" data-cats="' . esc_attr( implode( ' ', is_wp_error( $tids ) ? array() : $tids ) ) . '" data-draft="' . ( $pub ? '' : '1' ) . '" data-title="' . esc_attr( get_the_title( $p ) ) . '"><summary>';
		echo '<img src="' . esc_url( psb_placeholder_url( psb_placeholder_key( $p->ID ), 'webp' ) ) . '" alt="" width="44" height="44" loading="lazy"><span class="eqa-item-t"><b>' . psb_lat( get_the_title( $p ) ) . '</b><small>' . psb_eq_val( psb_eq_brand_line( $p->ID ) ) . '</small></span>'; // phpcs:ignore -- escaped in helpers
		echo '<span class="eqa-item-s" data-eqa-sum></span>' . ( $pub ? '' : psb_ui_pill( 'پیش‌نویس', 'warn' ) ); // phpcs:ignore
		echo '<span class="eqa-item-a"><a href="' . esc_url( get_edit_post_link( $p->ID ) ) . '">ویرایش</a><a target="_blank" href="' . esc_url( $pub ? get_permalink( $p->ID ) : get_preview_post_link( $p->ID ) ) . '">نمایش</a></span></summary><div class="eqa-item-b">';
		psb_eq_bulk_bar( $rows );
		psb_eq_rows_table( $kind, $rows, false );
		echo '</div></details>';
	}
	echo '<p class="eqa-none" data-eqa-none hidden>کالایی با این جستجو پیدا نشد.</p>';
	echo '<div class="eqa-save"><span data-eqa-dirty>تغییری ثبت نشده است.</span><button class="button button-primary" data-eqa-submit disabled>ذخیره تغییرات</button></div></form>';
}

function psb_eq_box( $post ) {
	wp_nonce_field( 'psb_eq_box', 'psb_eq_box_nonce' );
	wp_enqueue_media();
	$is   = psb_eq_is( $post );
	$on   = $is || isset( $_GET['psb_eq'] ); // phpcs:ignore
	$kind = $is ? psb_eq_kind( $post->ID ) : 'generic';
	$rows = $is ? psb_eq_rows( $post->ID ) : array();
	$ill  = $is ? (string) get_post_meta( $post->ID, '_psb_eq_ill', true ) : '';
	$meta = static function ( $k ) use ( $post, $is ) {
		return $is ? (string) get_post_meta( $post->ID, '_psb_eq_' . $k, true ) : psb_eq_text( $k );
	};
	$brands = array();
	foreach ( $on ? psb_eq_all_products() : array() as $p ) {
		$brands = array_merge( $brands, psb_eq_brands( $p->ID ) );
	}
	$brands = array_unique( $brands );
	natcasesort( $brands );
	$draft = 'publish' !== $post->post_status;
	?>
	<div class="psb-eqa psb-eqa--box" dir="rtl" data-eqa="box" data-view="<?php echo $rows ? 'price' : 'spec'; ?>"<?php echo $on ? '' : ' data-off'; ?>>
		<label class="eqa-on"><input type="checkbox" name="psb_eq_on" value="1" <?php checked( $on ); ?> data-eqa-on> این محصول در بخش «تجهیزات و قطعات برق» است (صفحه با جدول مدل‌ها و لیست استعلام)</label>
		<div class="eqa-body">
			<p class="eqa-hint eqa-hint--top">قیمت، تخفیف، موجودی و مشخصات این کالا فقط در همین کادر ویرایش می‌شود و با دکمه «به‌روزرسانی» ذخیره می‌شود. کادر «اطلاعات محصول» ووکامرس برای این کالاها پنهان است، چون صفحه کالا از آن استفاده نمی‌کند؛ در بقیه محصولات (تابلوها) سر جای خودش است.</p>
			<input type="hidden" name="psb_eq_rows_json" data-eqa-json value="">
			<datalist id="eqa-brands"><?php foreach ( $brands as $b ) { echo '<option value="' . esc_attr( $b ) . '">'; } ?></datalist>
			<div class="eqa-top">
				<div class="eqa-tabs" role="tablist">
					<button type="button" role="tab" data-eqa-tab="price">قیمت و تخفیف</button>
					<button type="button" role="tab" data-eqa-tab="spec">مدل‌ها و مشخصات</button>
					<button type="button" role="tab" data-eqa-tab="item">تنظیمات کالا</button>
				</div>
				<span class="eqa-item-s" data-eqa-sum></span>
			</div>
			<div class="v-item eqa-settings">
				<div class="eqa-ill"><span data-eqa-illimg><?php echo $ill ? '<img src="' . esc_url( psb_placeholder_url( $ill, 'webp' ) ) . '" alt="">' : ''; ?></span>
					<label>تصویر خطی کالا
						<select name="psb_eq[ill]" data-eqa-ill data-base="<?php echo esc_url( get_template_directory_uri() . '/images/placeholders/' ); ?>">
							<option value="">تصویر عمومی</option>
							<?php foreach ( psb_eq_illustrations() as $k => $l ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $ill, $k ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				</div>
				<label>نوع جدول مدل‌ها
					<select name="psb_eq[kind]" data-eqa-kind>
						<?php foreach ( psb_eq_kinds() as $k => $l ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $kind, $k ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
					<small>ستون‌های جدول را تعیین می‌کند. با تغییر آن، ستون‌هایی که در نوع تازه نیستند ذخیره نمی‌شوند.</small>
				</label>
				<label class="eqa-wide">معرفی کوتاه (زیر عنوان صفحه و در نتایج جستجو) <textarea name="psb_eq[short]" rows="2"><?php echo esc_textarea( $post->post_excerpt ); ?></textarea></label>
				<label>وضعیت کالا <input type="text" name="psb_eq[condition]" value="<?php echo esc_attr( $meta( 'condition' ) ); ?>"></label>
				<label>شرایط تحویل <input type="text" name="psb_eq[delivery]" value="<?php echo esc_attr( $meta( 'delivery' ) ); ?>"></label>
				<p class="eqa-hint">نام محصول فقط نام کالا باشد، مانند «ترمینال ریلی»؛ برند، سایز و مشخصات در «مدل‌ها و مشخصات» وارد می‌شود. توضیح کامل، «تصویر محصول» و «گالری» همان فیلدهای معمول این صفحه‌اند. دسته مناسب زیر «تجهیزات و قطعات برق» را هم انتخاب کنید.</p>
			</div>
			<div data-eqa-group data-pid="<?php echo esc_attr( $post->ID ); ?>">
				<div class="v-price"><?php psb_eq_bulk_bar( $rows ); ?></div>
				<div class="v-price v-spec"><?php psb_eq_rows_table( $kind, $rows ? $rows : array( array( 'key' => '' ) ), true ); ?></div>
				<template data-eqa-tpl><?php psb_eq_row_html( $kind, array( 'key' => '' ), true ); ?></template>
				<p class="v-spec eqa-add"><button type="button" class="button" data-eqa-addrow>افزودن مدل</button></p>
			</div>
			<div class="eqa-save"><span data-eqa-dirty>تغییری ثبت نشده است.</span><button type="button" class="button button-primary" data-eqa-submit="<?php echo $draft ? '#save-post' : '#publish'; ?>" disabled><?php echo $draft ? 'ذخیره پیش‌نویس' : 'ذخیره تغییرات'; ?></button></div>
		</div>
	</div>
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
		foreach ( array( 'condition', 'delivery' ) as $k ) {
			update_post_meta( $post_id, '_psb_eq_' . $k, sanitize_text_field( (string) ( $in[ $k ] ?? '' ) ) );
		}
		if ( isset( $in['short'] ) && sanitize_textarea_field( $in['short'] ) !== get_post_field( 'post_excerpt', $post_id, 'raw' ) ) {
			wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_excerpt' => sanitize_textarea_field( $in['short'] ) ) ) );
		}
		$ill = sanitize_key( (string) ( $in['ill'] ?? '' ) );
		update_post_meta( $post_id, '_psb_eq_ill', isset( psb_eq_illustrations()[ $ill ] ) ? $ill : '' );
		// All models come as one JSON field (hundreds of inputs would pass PHP's max_input_vars). No JSON = the script did not run: keep the saved models.
		$posted = json_decode( isset( $_POST['psb_eq_rows_json'] ) ? (string) wp_unslash( $_POST['psb_eq_rows_json'] ) : '', true ); // phpcs:ignore -- sanitised in psb_eq_clean_row().
		if ( ! is_array( $posted ) ) {
			psb_eq_sync_product( $post_id );
			$busy = false;
			return;
		}
		$rows = array();
		$seen = array();
		foreach ( $posted as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$vals = array_filter( array_map( 'trim', array_map( 'strval', array_intersect_key( $r, psb_eq_columns( $kind ) + array( 'note' => 1, 'price' => 1, 'was' => 1 ) ) ) ), 'strlen' );
			if ( ! $vals && empty( $r['key'] ) ) {
				continue; // empty new row.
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
