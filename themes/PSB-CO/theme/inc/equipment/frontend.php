<?php
/**
 * Equipment — front end: templates, shop split (panels grid + equipment band), menu entry, assets, inquiry drawer.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** Is the current request an equipment page (single item or one of its categories)? */
function psb_eq_context() {
	static $ctx = null;
	if ( null !== $ctx ) {
		return $ctx;
	}
	$ctx = '';
	if ( is_singular( 'product' ) && psb_eq_is( get_queried_object_id() ) ) {
		$ctx = 'single';
	} elseif ( function_exists( 'is_product_category' ) && is_product_category() && psb_eq_is_term( get_queried_object() ) ) {
		$ctx = 'archive';
	}
	return $ctx;
}

// Own templates for equipment items and categories (stock items ≠ made-to-order switchboards).
add_filter(
	'template_include',
	static function ( $template ) {
		$ctx = psb_eq_context();
		if ( 'single' === $ctx ) {
			$t = locate_template( 'equipment-single.php' );
		} elseif ( 'archive' === $ctx ) {
			$t = locate_template( 'equipment-archive.php' );
		}
		return ! empty( $t ) ? $t : $template;
	},
	20
);

// Shop (/shop/): the main grid lists switchboards only; equipment gets its own band below (template-parts/equipment/shop-band.php).
add_action(
	'pre_get_posts',
	static function ( $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! function_exists( 'is_shop' ) || ! $q->is_post_type_archive( 'product' ) || $q->is_tax() ) {
			return;
		}
		$root = psb_eq_root_term();
		if ( ! $root ) {
			return;
		}
		$tax   = (array) $q->get( 'tax_query' );
		$tax[] = array(
			'taxonomy'         => 'product_cat',
			'terms'            => array( (int) $root->term_id ),
			'operator'         => 'NOT IN',
			'include_children' => true,
		);
		$q->set( 'tax_query', $tax );
	}
);

// On equipment category pages: more items per page, kind then title.
add_action(
	'pre_get_posts',
	static function ( $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! $q->is_tax( 'product_cat' ) ) {
			return;
		}
		$term = get_queried_object();
		if ( ! $term || ! psb_eq_is_term( $term ) ) {
			return;
		}
		$q->set( 'posts_per_page', 120 ); // all on one page: the filters work on the printed cards.
		$q->set( 'meta_key', '_psb_eq_kind' );
		$q->set( 'orderby', array( 'meta_value' => 'ASC', 'title' => 'ASC' ) );
	},
	20
);

/** Child categories of the root with catalogue counts: list of [term, count, icon]. */
function psb_eq_child_cats() {
	$root = psb_eq_root_term();
	if ( ! $root ) {
		return array();
	}
	$out  = array();
	$kids = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => $root->term_id, 'hide_empty' => false ) );
	foreach ( is_wp_error( $kids ) ? array() : $kids as $k ) {
		$n = function_exists( 'psb_cat_count' ) ? psb_cat_count( $k ) : (int) $k->count;
		if ( $n > 0 ) {
			$out[] = array( $k, $n, psb_cat_icon( $k ) );
		}
	}
	$order = array( 'miniature-circuit-breakers' => 1, 'rotary-cam-switches' => 2, 'circuit-breakers' => 3, 'contactors-overload-relays' => 4, 'fuses-fuse-switches' => 5, 'push-buttons-signal-lamps' => 6, 'relays-timers' => 7, 'measuring-instruments' => 8, 'current-voltage-transformers' => 9, 'din-rail-terminals' => 10 );
	usort( $out, static function ( $a, $b ) use ( $order ) {
		return ( $order[ $a[0]->slug ] ?? 99 ) <=> ( $order[ $b[0]->slug ] ?? 99 );
	} );
	return $out;
}

/* ---------------------------------------------------------------- assets */

function psb_eq_asset( $rel ) {
	$path = get_template_directory() . '/' . $rel;
	return array( get_template_directory_uri() . '/' . $rel, PSB_EQ_VERSION . ( file_exists( $path ) ? '.' . filemtime( $path ) : '' ) );
}

/** CSS + JS for equipment pages, the shop band and anywhere the inquiry list is shown. */
function psb_eq_enqueue() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	list( $css, $cv ) = psb_eq_asset( 'css/equipment.css' );
	list( $js, $jv )  = psb_eq_asset( 'js/equipment.js' );
	if ( did_action( 'wp_head' ) && ! doing_action( 'wp_enqueue_scripts' ) ) {
		echo '<link rel="stylesheet" id="psb-eq-css" href="' . esc_url( add_query_arg( 'ver', $cv, $css ) ) . '">' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources
	} else {
		wp_enqueue_style( 'psb-eq', $css, array(), $cv );
	}
	wp_enqueue_script( 'psb-eq', $js, array(), $jv, array( 'in_footer' => true, 'strategy' => 'defer' ) );
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( psb_eq_context() || ( function_exists( 'is_shop' ) && is_shop() ) || ( function_exists( 'is_product_category' ) && is_product_category() ) ) {
			psb_eq_enqueue();
		}
	}
);

// Inquiry bar + drawer (list + quick form in «parts» mode) on equipment pages.
add_action(
	'wp_footer',
	static function () {
		if ( psb_eq_context() ) {
			get_template_part( 'template-parts/equipment/drawer' );
		}
	},
	5
);

/* ---------------------------------------------------------------- helpers for templates */

/** Brand line: «AEG» / «AEG، BCC، Goldstar و ۱۸ برند دیگر». */
function psb_eq_brand_line( $id, $max = 3 ) {
	$b = psb_eq_brands( $id );
	$n = count( $b );
	return $n > $max + 1 ? implode( '، ', array_slice( $b, 0, $max ) ) . ' و ' . psb_fa_num( $n - $max ) . ' برند دیگر' : implode( '، ', $b );
}

/** Facts line of a product: «۳ مدل · 6–20A · 6kA». */
function psb_eq_facts( $id ) {
	$s = psb_eq_summary( $id );
	$f = array( psb_fa_num( $s['rows'] ) . ' مدل' );
	if ( $s['amps'] ) {
		$f[] = esc_html( $s['amps'] );
	}
	if ( $s['ka'] && 'mcb' === psb_eq_kind( $id ) ) {
		$f[] = psb_eq_val( $s['ka'] );
	}
	return $f;
}

/** Stock badge HTML for a product (all rows). */
function psb_eq_stock_badge( $id ) {
	$s = psb_eq_summary( $id );
	if ( $s['in'] ) {
		return '<span class="eq-badge eq-badge--in"><i aria-hidden="true"></i>' . ( $s['in'] === $s['rows'] ? 'موجود در انبار' : psb_fa_num( $s['in'] ) . ' مدل موجود در انبار' ) . '</span>';
	}
	return '<span class="eq-badge eq-badge--order"><i aria-hidden="true"></i>تأمین با استعلام</span>';
}

/**
 * One filter group of the side column / phone sheet: checkbox, label, count badge, one option per row.
 * More than 10 options: the first 8 show, the rest open with «نمایش همه»; more than 12 also get a search box.
 *
 * @param string $key     data-f-<key> of the filtered items.
 * @param string $label   Heading.
 * @param array  $options value => label.
 * @param array  $counts  value => number of items.
 * @param string $unit    «کالا» / «مدل», read with the count by screen readers.
 */
function psb_eq_filter_group( $key, $label, $options, $counts, $unit ) {
	$total = count( $options );
	$long  = $total > 10;
	$i     = 0;
	?>
	<fieldset class="eq-fgroup eq-fopts" data-eq-fopts>
		<legend class="eq-fgroup-h"><?php echo esc_html( $label ); ?></legend>
		<?php if ( $total > 12 ) : ?>
			<label class="eq-fsearch eq-fsearch--mini"><span class="sr-only"><?php echo esc_html( 'جستجوی ' . $label ); ?></span><?php echo psb_icon( 'search', 'size-4' ); // phpcs:ignore ?><input type="search" data-eq-fbq placeholder="<?php echo esc_attr( 'جستجوی ' . $label . '…' ); ?>" autocomplete="off"></label>
		<?php endif; ?>
		<?php foreach ( $options as $v => $l ) : ?>
			<label class="eq-fcheck<?php echo $long && ++$i > 8 ? ' is-extra' : ''; ?>"><input type="checkbox" value="<?php echo esc_attr( $v ); ?>" data-eq-fgroup="<?php echo esc_attr( $key ); ?>"><span class="eq-fcheck-box" aria-hidden="true"></span><span class="eq-fcheck-label"><?php echo psb_eq_val( $l ); // phpcs:ignore ?></span><em class="eq-fnum"><?php echo esc_html( psb_fa_num( $counts[ $v ] ?? 0 ) ); ?><span class="sr-only"> <?php echo esc_html( $unit ); ?></span></em></label>
		<?php endforeach; ?>
		<?php if ( $long ) : ?>
			<p class="eq-fnone" data-eq-fnone hidden>موردی پیدا نشد.</p>
			<button type="button" class="eq-fmore" data-eq-fmore aria-expanded="false"><span data-all>نمایش همه (<?php echo esc_html( psb_fa_num( $total ) ); ?>)</span><span data-less>نمایش کمتر</span><?php echo psb_icon( 'chevron', 'size-4' ); // phpcs:ignore ?></button>
		<?php endif; ?>
	</fieldset>
	<?php
}
