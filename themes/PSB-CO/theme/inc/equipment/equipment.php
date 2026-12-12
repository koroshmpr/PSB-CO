<?php
/**
 * «تجهیزات و قطعات برق» — stock items (MCBs, rotary switches, terminals) as WooCommerce products with a
 * per-product table of models (rows). Each row: specs + status (in = موجود در انبار، order = تأمین با استعلام)
 * + price (toman, 0 = on request). Visitors collect rows in an «لیست استعلام» and send it through the RFQ
 * system (quick mode, one item per row with a server-resolved `part`).
 *
 * All product data lives in the database (post meta _psb_eq_*), edited in the product's box «تجهیزات: مشخصات و مدل‌ها»
 * and in «محصولات ← تجهیزات و قطعات» (prices, section texts, one-time package import). Nothing per product is in code.
 * Doc: themes/PSB-CO/EQUIPMENT.md
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

define( 'PSB_EQ_VERSION', '1.0.0' );
define( 'PSB_EQ_ROOT', 'electrical-equipment' );

require __DIR__ . '/admin.php';
require __DIR__ . '/frontend.php';
if ( file_exists( __DIR__ . '/stock-import-once.php' ) ) {
	require __DIR__ . '/stock-import-once.php'; // one-time live import of the 2026-12 stock list (remove after use).
}
if ( file_exists( __DIR__ . '/stock-prices-once.php' ) ) {
	require __DIR__ . '/stock-prices-once.php'; // one-time correction of 14 prices (remove after use).
}

/** Table types (kind => label). The columns of each are in psb_eq_columns(). */
function psb_eq_kinds() {
	return array(
		'mcb'      => 'کلید مینیاتوری',
		'rotary'   => 'کلید گردان',
		'terminal' => 'ترمینال',
		'breaker'  => 'کلید اتوماتیک',
		'contactor' => 'کنتاکتور و کنتاکت کمکی',
		'overload' => 'بی‌متال و کلید حرارتی (رنج)',
		'generic'  => 'عمومی (مدل، شرح، مشخصات)',
	);
}

/**
 * Column definitions per kind: key => label. The brand is a column of the models, never part of the product name.
 * On the item page a column that is empty in every row is hidden.
 */
function psb_eq_columns( $kind ) {
	$cols = array(
		'mcb'       => array( 'code' => 'مدل / کد', 'brand' => 'برند', 'poles' => 'قطب', 'current' => 'جریان نامی', 'curve' => 'منحنی', 'ka' => 'قدرت قطع', 'volt' => 'ولتاژ' ),
		'rotary'    => array( 'desc' => 'نوع', 'brand' => 'برند', 'current' => 'جریان', 'code' => 'کد تیپ', 'series' => 'سری' ),
		'terminal'  => array( 'size' => 'سایز', 'brand' => 'برند', 'code' => 'کد' ),
		'breaker'   => array( 'desc' => 'نوع', 'brand' => 'برند', 'current' => 'جریان نامی', 'poles' => 'قطب', 'spec' => 'مشخصات' ),
		'contactor' => array( 'desc' => 'نوع', 'brand' => 'برند', 'power' => 'توان', 'contacts' => 'کنتاکت', 'coil' => 'بوبین' ),
		'overload'  => array( 'range' => 'رنج تنظیم', 'brand' => 'برند', 'desc' => 'نوع' ),
		'generic'   => array( 'code' => 'مدل / کد', 'desc' => 'شرح', 'brand' => 'برند', 'spec' => 'مشخصات' ),
	);
	return isset( $cols[ $kind ] ) ? $cols[ $kind ] : $cols['generic'];
}

/** Statuses. */
function psb_eq_statuses() {
	return array(
		'in'    => 'موجود در انبار',
		'order' => 'تأمین با استعلام',
		'out'   => 'ناموجود',
	);
}

/** Is this product an equipment item? */
function psb_eq_is( $post = null ) {
	$post = get_post( $post );
	return $post && 'product' === $post->post_type && '' !== (string) get_post_meta( $post->ID, '_psb_eq_kind', true );
}

function psb_eq_kind( $id ) {
	return (string) get_post_meta( $id, '_psb_eq_kind', true );
}

/** Rows of a product (normalised). */
function psb_eq_rows( $id ) {
	$rows = get_post_meta( $id, '_psb_eq_rows', true );
	$out  = array();
	foreach ( is_array( $rows ) ? $rows : array() as $r ) {
		if ( empty( $r['key'] ) ) {
			continue;
		}
		$r['status'] = isset( $r['status'], psb_eq_statuses()[ $r['status'] ] ) ? $r['status'] : 'order';
		$r['price']  = isset( $r['price'] ) ? max( 0, (int) $r['price'] ) : 0;
		$r['was']    = isset( $r['was'] ) && $r['price'] > 0 && (int) $r['was'] > $r['price'] ? (int) $r['was'] : 0; // reference price, only when really higher.
		$out[]       = $r;
	}
	return $out;
}

/** Discount of a row in whole percent (0 = none). */
function psb_eq_off( $r ) {
	return ! empty( $r['was'] ) && ! empty( $r['price'] ) && $r['was'] > $r['price'] ? (int) round( 100 - 100 * $r['price'] / $r['was'] ) : 0;
}

/** Price cell: struck reference price + discount badge above the price, or the plain price. */
function psb_eq_price_html( $r ) {
	$off = psb_eq_off( $r );
	$now = esc_html( psb_eq_price_text( $r['price'] ) );
	if ( ! $off ) {
		return $now;
	}
	return '<span class="eq-price"><span class="eq-price-was"><span class="sr-only">قیمت اصلی</span><s>' . esc_html( psb_fa_num( number_format( $r['was'], 0, '.', '٬' ) ) ) . '</s><span class="eq-off"><span class="sr-only">تخفیف</span>' . esc_html( psb_fa_num( $off ) ) . '٪</span></span><span class="eq-price-now"><span class="sr-only">قیمت با تخفیف</span>' . $now . '</span></span>';
}

/** One row by key. */
function psb_eq_row( $id, $key ) {
	foreach ( psb_eq_rows( $id ) as $r ) {
		if ( $r['key'] === $key ) {
			return $r;
		}
	}
	return null;
}

/** Poles label. */
function psb_eq_poles( $n ) {
	$map = array( 1 => 'تک‌پل', 2 => 'دوپل', 3 => 'سه‌پل', 4 => 'چهارپل (3+N)' );
	return isset( $map[ (int) $n ] ) ? $map[ (int) $n ] : (string) $n;
}

/** Plain-text value of one cell. */
function psb_eq_cell( $kind, $row, $col ) {
	$v = isset( $row[ $col ] ) ? (string) $row[ $col ] : '';
	if ( 'poles' === $col && '' !== $v ) {
		return psb_eq_poles( $v );
	}
	if ( 'series' === $col ) {
		return (string) preg_replace( '/^سری\s+/u', '', $v ); // the column is already «سری».
	}
	return $v;
}

/** Short label of a row, e.g. «سه‌پل، 20A، منحنی L، 6kA، AEG» / «سه‌فاز یکطرفه، 25A، TNA 16/3، الکترا». */
function psb_eq_row_label( $kind, $row, $with_brand = true ) {
	$p = array();
	if ( 'mcb' === $kind ) {
		$p[] = psb_eq_poles( $row['poles'] ?? '' );
		$p[] = $row['current'] ?? '';
		if ( ! empty( $row['curve'] ) ) {
			$p[] = 'منحنی ' . $row['curve'];
		}
		$p[] = $row['ka'] ?? '';
		$p[] = $row['code'] ?? '';
	} elseif ( 'rotary' === $kind ) {
		$p[] = $row['desc'] ?? '';
		$p[] = $row['current'] ?? '';
		$p[] = ! empty( $row['code'] ) ? $row['code'] : ( $row['series'] ?? '' );
	} else {
		foreach ( array_keys( psb_eq_columns( $kind ) ) as $c ) {
			if ( 'brand' !== $c ) {
				$p[] = psb_eq_cell( $kind, $row, $c );
			}
		}
	}
	if ( $with_brand ) {
		$p[] = $row['brand'] ?? '';
	}
	return implode( '، ', array_filter( array_map( 'trim', $p ), 'strlen' ) );
}

/** HTML of a value: Latin-only values (codes, 6kA, 240/415V) as one LTR run in the Latin face; others via psb_lat(). */
function psb_eq_val( $v ) {
	$v = html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' );
	if ( false !== strpos( $v, '، ' ) ) { // a list («تک‌پل، 25A، منحنی U، Legrand»): every part on its own, so Latin parts keep their place.
		return implode( '، ', array_map( 'psb_eq_val', array_filter( explode( '، ', $v ), 'strlen' ) ) );
	}
	if ( '' !== $v && ! preg_match( '/[\x{0600}-\x{06FF}]/u', $v ) ) {
		return '<bdi class="lat" dir="ltr">' . esc_html( $v ) . '</bdi>';
	}
	// Persian text with values inside («تک‌پل، 20A», «ولت‌متر آنالوگ 0–500V»): each value is one LTR run too.
	$out = '';
	foreach ( preg_split( '/((?<![\p{L}\p{N}])\d[\d.,\/×–\-]*[A-Za-z][A-Za-z0-9²]*)/u', $v, -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $part ) {
		$out .= $i % 2 ? '<bdi class="lat" dir="ltr">' . esc_html( $part ) . '</bdi>' : ( preg_match( '/^\s/u', $part ) ? ' ' : '' ) . psb_eq_switch_codes( psb_lat( $part ) ) . ( preg_match( '/\S\s$/u', $part ) ? ' ' : '' ); // psb_lat() trims.
	}
	return $out;
}

/** Switch position codes inside Persian text — «(0-I)», «I-0-II», «0-Y-Δ» — as one LTR run with Latin digits. */
function psb_eq_switch_codes( $html ) {
	return (string) preg_replace( '/(?<![\p{L}\p{N}>])(\(?(?:\d+|I{1,3}|Y|Δ)(?:-(?:\d+|I{1,3}|Y|Δ))+\)?)(?![\p{L}\p{N}<])/u', '<bdi class="lat" dir="ltr">$1</bdi>', $html );
}

/** First sentence(s) of a text, at most about $max characters, never cut mid-sentence (hero leads, band). */
function psb_eq_sentences( $text, $max = 230 ) {
	$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}
	$out = '';
	foreach ( preg_split( '/(?<=[.!؟?])\s+/u', $text ) as $s ) {
		if ( '' !== $out && mb_strlen( $out . ' ' . $s ) > $max ) {
			break;
		}
		$out = trim( $out . ' ' . $s );
	}
	if ( mb_strlen( $out ) > $max + 60 ) { // one very long sentence: end at a clause.
		$cut = mb_substr( $out, 0, $max );
		$pos = max( (int) mb_strrpos( $cut, '؛' ), (int) mb_strrpos( $cut, '،' ) );
		$out = $pos > 60 ? mb_substr( $cut, 0, $pos ) . '.' : $cut . '…';
	}
	return $out;
}

/** All brands of an item (product-level brand, if any, + the brands of its models), most models first. */
function psb_eq_brands( $id ) {
	$n = array();
	foreach ( array_merge( array( (string) get_post_meta( $id, '_psb_eq_brand', true ) ), array_column( psb_eq_rows( $id ), 'brand' ) ) as $b ) {
		$b = trim( (string) $b );
		if ( '' !== $b ) {
			$n[ $b ] = ( $n[ $b ] ?? 0 ) + 1;
		}
	}
	uksort( $n, static function ( $a, $b ) use ( $n ) {
		return $n[ $b ] <=> $n[ $a ] ?: strnatcasecmp( $a, $b );
	} );
	return array_map( 'strval', array_keys( $n ) );
}

/** Persian spellings of brand names (search). */
function psb_eq_brand_aliases( $brand ) {
	$map = array(
		'aeg' => 'آ ای جی آاگ', 'legrand' => 'لگراند لوگراند', 'moeller' => 'مولر موئلر', 'merlin gerin' => 'مرلین ژرن مرلین گرین',
		'schrack' => 'شراک', 'busch' => 'بوش بوش یگر', 'goldstar' => 'گلداستار گلد استار ال جی', 'kopp' => 'کوپ', 'neptun' => 'نپتون',
		'eti' => 'ای تی آی اتی', 'ega' => 'ای جی ای', 'unelec' => 'یونلک', 'izlake' => 'ایزلیک', 'f&g' => 'اف اند جی',
		'telemecanique' => 'تله مکانیک', 'schneider electric' => 'اشنایدر', 'siemens' => 'زیمنس', 'omron' => 'امرن', 'iskra' => 'ایسکرا', 'ganz' => 'گانز', 'abb' => 'ا ب ب', 'kaleporselen' => 'کاله پرسلن کالیپرسلن', 'wieland' => 'ویلند', 'الکترا' => 'elektra electra',
	);
	return $map[ strtolower( trim( (string) $brand ) ) ] ?? '';
}

/** Price text: «۱۲٬۵۰۰٬۰۰۰ تومان» or ''. */
function psb_eq_price_text( $toman ) {
	$toman = (int) $toman;
	return $toman > 0 ? psb_fa_num( number_format( $toman, 0, '.', '٬' ) ) . "\u{00A0}تومان" : ''; // NBSP: the digits are an LTR run, a plain space collapses visually.
}

/** Summary numbers of a product: rows, in-stock rows, priced rows, current range, min price. */
function psb_eq_summary( $id ) {
	$rows = psb_eq_rows( $id );
	$amps = array();
	$ka   = array();
	$s    = array( 'rows' => count( $rows ), 'in' => 0, 'priced' => 0, 'min' => 0, 'amps' => '', 'ka' => '', 'off' => 0 );
	foreach ( $rows as $r ) {
		if ( 'in' === $r['status'] ) {
			++$s['in'];
		}
		if ( $r['price'] > 0 ) {
			++$s['priced'];
			$s['off'] = max( $s['off'], psb_eq_off( $r ) );
			$s['min'] = $s['min'] ? min( $s['min'], $r['price'] ) : $r['price'];
		}
		if ( ! empty( $r['current'] ) && preg_match( '/(\d+(?:\.\d+)?)/', $r['current'], $m ) ) {
			$amps[] = (float) $m[1];
		}
		if ( ! empty( $r['ka'] ) && preg_match( '/^(\d+)kA$/', $r['ka'], $m ) ) {
			$ka[] = (int) $m[1];
		}
	}
	if ( $amps ) {
		$lo        = min( $amps );
		$hi        = max( $amps );
		$s['amps'] = psb_fa_num( $lo === $hi ? $lo . ' آمپر' : $lo . ' تا ' . $hi . ' آمپر' );
	}
	if ( $ka ) {
		$ka      = array_unique( $ka );
		sort( $ka );
		$s['ka'] = implode( ' / ', $ka ) . 'kA';
	}
	return $s;
}

/** Root term + child terms (by kind). */
function psb_eq_root_term() {
	$t = get_term_by( 'slug', PSB_EQ_ROOT, 'product_cat' );
	return $t && ! is_wp_error( $t ) ? $t : null;
}

/** Is a product_cat term the root or one of its children? */
function psb_eq_is_term( $term ) {
	$root = psb_eq_root_term();
	if ( ! $root || ! $term || empty( $term->term_id ) ) {
		return false;
	}
	return (int) $term->term_id === (int) $root->term_id || term_is_ancestor_of( $root, $term, 'product_cat' );
}

// Register the eq_* illustrations (theme/images/placeholders/eq_*.svg|webp) with inc/placeholders.php.
add_filter(
	'psb_placeholder_keys',
	static function ( $keys ) {
		return $keys + psb_eq_illustrations();
	}
);

/**
 * Resolve a part sent by the browser ({pid, key}) to authoritative data, or null.
 * Used by the RFQ validator: labels never come from the client.
 */
function psb_eq_resolve_part( $part ) {
	if ( ! is_array( $part ) ) {
		return null;
	}
	$pid = isset( $part['pid'] ) ? absint( $part['pid'] ) : 0;
	$key = isset( $part['key'] ) ? sanitize_key( (string) $part['key'] ) : '';
	if ( $pid && 'publish' !== get_post_status( $pid ) ) { // a list saved before the one-brand items were merged: same model key, new product.
		$pid = psb_eq_merged_into( (string) get_post_meta( $pid, '_psb_eq_src', true ) );
	}
	if ( ! $pid || '' === $key || ! psb_eq_is( $pid ) || 'publish' !== get_post_status( $pid ) ) {
		return null;
	}
	$row = psb_eq_row( $pid, $key );
	if ( ! $row ) {
		return null;
	}
	$kind = psb_eq_kind( $pid );
	return array(
		'pid'    => $pid,
		'key'    => $key,
		'title'  => html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ),
		'label'  => psb_eq_row_label( $kind, $row ),
		'code'   => (string) ( $row['code'] ?? '' ),
		'status' => psb_eq_statuses()[ $row['status'] ],
		'price'  => (int) $row['price'],
		'url'    => get_permalink( $pid ),
	);
}

/** RFQ spec rows for an item that carries a part. */
function psb_eq_part_rows( $part ) {
	$rows = array(); // title + model are already in the item heading (psb_rfq_item_label()).
	if ( '' !== $part['code'] ) {
		$rows['کد'] = $part['code'];
	}
	$rows['وضعیت در سایت'] = $part['status'];
	if ( $part['price'] > 0 ) {
		$rows['قیمت درج‌شده'] = number_format( $part['price'] ) . ' تومان';
	}
	$rows['صفحه'] = urldecode( $part['url'] );
	return $rows;
}

/* ---------------------------------------------------------------- merged items (_psb_eq_merge = slugs of the old products) */

/** Published product that replaced an old one (by its package slug), or 0. */
function psb_eq_merged_into( $slug ) {
	if ( '' === $slug ) {
		return 0;
	}
	$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_psb_eq_merge', 'meta_value' => $slug ) ); // phpcs:ignore
	return $ids ? (int) $ids[0] : 0;
}

/** When the replacement is published, the old one-brand products become private (kept in the dashboard; their URLs redirect to it). */
function psb_eq_apply_merge( $id ) {
	foreach ( (array) get_post_meta( $id, '_psb_eq_merge' ) as $slug ) {
		foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => 5, 'fields' => 'ids', 'exclude' => array( $id ), 'meta_key' => '_psb_eq_src', 'meta_value' => (string) $slug ) ) as $old ) { // phpcs:ignore
			wp_update_post( array( 'ID' => $old, 'post_status' => 'private' ) );
		}
	}
}
add_action(
	'transition_post_status',
	static function ( $new, $old, $post ) {
		if ( 'publish' === $new && 'publish' !== $old && 'product' === $post->post_type ) {
			psb_eq_apply_merge( $post->ID );
		}
	},
	10,
	3
);

// Old one-brand URLs (/product/aeg-elfa-mcb/ …) → the merged item.
add_action(
	'template_redirect',
	static function () {
		$slug = '';
		if ( is_404() ) {
			$slug = sanitize_title( (string) ( get_query_var( 'product' ) ? get_query_var( 'product' ) : get_query_var( 'name' ) ) );
		} elseif ( is_singular( 'product' ) && 'private' === get_post_status() ) { // an admin who is logged in.
			$slug = (string) get_post_meta( get_queried_object_id(), '_psb_eq_src', true );
		}
		$id   = $slug ? psb_eq_merged_into( $slug ) : 0;
		if ( $id ) {
			wp_safe_redirect( get_permalink( $id ), 301 );
			exit;
		}
	},
	5
);
