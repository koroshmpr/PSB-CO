<?php
/**
 * Catalogue category navigation (shop, switchboard categories, equipment categories): one group per top-level
 * category («تابلو برق»، «تجهیزات و قطعات برق») with its children; chips on mobile, side list on desktop.
 * «همه محصولات» = the shop, which lists switchboards (equipment has its own band and pages).
 *
 * $args: term (current product_cat or null)
 *
 * @package PSB-CO
 */

$psb_term    = $args['term'] ?? null;
$psb_default = (int) get_option( 'default_product_cat' );
$psb_tops    = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => false, 'exclude' => array_filter( array( $psb_default ) ) ) );
$psb_groups  = array();
$psb_panels  = 0;
foreach ( is_wp_error( $psb_tops ) ? array() : $psb_tops as $psb_top ) {
	$psb_n = psb_cat_count( $psb_top );
	if ( $psb_n < 1 ) {
		continue;
	}
	$psb_kids     = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => $psb_top->term_id, 'hide_empty' => false, 'orderby' => 'term_order' ) );
	$psb_kids     = array_values( array_filter( is_wp_error( $psb_kids ) ? array() : $psb_kids, static function ( $k ) { return psb_cat_count( $k ) > 0; } ) );
	$psb_is_eq    = function_exists( 'psb_eq_root_term' ) && psb_eq_root_term() && (int) psb_eq_root_term()->term_id === (int) $psb_top->term_id;
	$psb_groups[] = array( $psb_top, $psb_n, $psb_kids, $psb_is_eq );
	if ( ! $psb_is_eq ) {
		$psb_panels += $psb_n;
	}
}
if ( ! $psb_groups ) {
	return;
}
usort( $psb_groups, static function ( $a, $b ) { return (int) $a[3] <=> (int) $b[3]; } ); // switchboards first.

$psb_link = static function ( $url, $label, $count, $icon, $active ) {
	if ( ! $url || is_wp_error( $url ) ) {
		return '';
	}
	return sprintf(
		'<a class="cat-link" href="%1$s"%2$s>%3$s<span class="cat-link-label">%4$s</span><span class="cat-link-count">%5$s</span></a>',
		esc_url( $url ),
		$active ? ' aria-current="page"' : '',
		psb_icon( $icon, 'size-5 shrink-0' ),
		esc_html( $label ),
		esc_html( psb_fa_num( $count ) )
	);
};
$psb_is = static function ( $t ) use ( $psb_term ) {
	return $psb_term && (int) $psb_term->term_id === (int) $t->term_id;
};
$psb_shop = function_exists( 'is_shop' ) && is_shop();
// Active group = the one that holds the current category (shop = switchboards).
$psb_active_g = 0;
foreach ( $psb_groups as $psb_i => $psb_g ) {
	if ( $psb_term && ( $psb_is( $psb_g[0] ) || in_array( (int) $psb_term->term_id, array_map( static function ( $k ) { return (int) $k->term_id; }, $psb_g[2] ), true ) ) ) {
		$psb_active_g = $psb_i;
	}
}
$psb_split = count( $psb_groups ) > 1;

/*
 * part = segments: the two section switches above the content (all screens). Each: icon, name, short line (phones) /
 * description + count (desktop). part = nav (default): side list (desktop) / chip row (phones) of the active section.
 */
if ( 'segments' === ( $args['part'] ?? 'nav' ) ) {
	if ( ! $psb_split ) {
		return;
	}
	?>
	<nav class="cat-segs" aria-label="بخش‌های محصولات">
		<?php
		foreach ( $psb_groups as $psb_i => $psb_g ) :
			list( $psb_top, $psb_n, , $psb_is_eq ) = $psb_g;
			$psb_url = $psb_is_eq ? get_term_link( $psb_top ) : psb_shop_url();
			?>
			<a class="cat-seg" href="<?php echo esc_url( is_wp_error( $psb_url ) ? psb_shop_url() : $psb_url ); ?>"<?php echo $psb_i === $psb_active_g ? ' aria-current="' . ( ( $psb_is_eq ? $psb_is( $psb_top ) : $psb_shop ) ? 'page' : 'true' ) . '"' : ''; ?>>
				<span class="cat-seg-icon"><?php echo psb_icon( $psb_is_eq ? 'breaker' : 'cabinet', 'size-6' ); // phpcs:ignore ?></span>
				<span class="cat-seg-text">
					<b><span class="lg:hidden"><?php echo esc_html( $psb_is_eq ? 'تجهیزات و قطعات' : $psb_top->name ); ?></span><span class="hidden lg:inline"><?php echo esc_html( $psb_top->name ); ?></span></b>
					<small class="cat-seg-sub"><?php echo esc_html( $psb_is_eq ? 'کالای نو، موجود در انبار' : 'ساخت سفارشی' ); ?></small>
					<small class="cat-seg-desc"><?php echo esc_html( $psb_is_eq ? 'کالای نو از موجودی انبار؛ مدل و تعداد را انتخاب کنید و لیست استعلام بفرستید' : 'طراحی و ساخت بر اساس نقشه تک‌خطی و مشخصات هر پروژه' ); ?></small>
				</span>
				<span class="cat-seg-count"><?php echo esc_html( psb_fa_num( $psb_is_eq ? $psb_n : $psb_panels ) ); ?><span class="max-lg:hidden"><?php echo esc_html( $psb_is_eq ? ' کالا' : ' محصول' ); ?></span></span>
			</a>
		<?php endforeach; ?>
	</nav>
	<?php
	return;
}
?>
<nav class="min-w-0 lg:col-span-3" aria-label="دسته‌بندی محصولات">
	<div class="cat-nav lg:sticky" style="top:calc(var(--header-h,4rem) + var(--wp-admin--admin-bar--height,0px) + 1.5rem)">
		<p class="cat-nav-title"><span><?php echo esc_html( $psb_split ? 'دسته‌های ' . $psb_groups[ $psb_active_g ][0]->name : 'دسته‌بندی محصولات' ); ?></span></p>
		<div class="cat-groups">
			<?php
			foreach ( $psb_groups as $psb_i => $psb_g ) :
				if ( $psb_split && $psb_i !== $psb_active_g ) {
					continue; // the other section is one click away in the segments above.
				}
				list( $psb_top, $psb_n, $psb_kids, $psb_is_eq ) = $psb_g;
				// Switchboards: «همه» = the shop (it lists switchboards only); equipment: its root category page.
				$psb_all_url    = $psb_is_eq ? get_term_link( $psb_top ) : psb_shop_url();
				$psb_all_active = $psb_is_eq ? $psb_is( $psb_top ) : ( $psb_shop || $psb_is( $psb_top ) );
				?>
				<section class="cat-group" aria-label="<?php echo esc_attr( $psb_top->name ); ?>">
					<ul class="cat-list" role="list">
						<li><?php echo $psb_link( $psb_all_url, 'همه ' . $psb_top->name, $psb_is_eq ? $psb_n : $psb_panels, 'grid', $psb_all_active ); // phpcs:ignore ?></li>
						<?php foreach ( $psb_kids as $psb_kid ) : ?>
							<li><?php echo $psb_link( get_term_link( $psb_kid ), $psb_kid->name, psb_cat_count( $psb_kid ), psb_cat_icon( $psb_kid ), $psb_is( $psb_kid ) ); // phpcs:ignore ?></li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endforeach; ?>
		</div>
	</div>
</nav>
