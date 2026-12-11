<?php
/**
 * Home page: «تجهیزات و قطعات برق» under the switchboard cards — small cards of 4 random stock items (taken in turn
 * from each equipment category, so the kinds stay mixed) + links to the categories. Mobile: scroll-snap rail.
 *
 * @package PSB-CO
 */

$psb_root = function_exists( 'psb_eq_root_term' ) ? psb_eq_root_term() : null;
$psb_cats = $psb_root ? psb_eq_child_cats() : array();
if ( ! $psb_cats ) {
	return;
}
psb_eq_enqueue();

// Round-robin over the categories so the row shows different kinds of items.
$psb_pools = array();
foreach ( $psb_cats as $psb_c ) {
	$psb_pools[] = get_posts(
		array(
			'post_type'   => 'product',
			'post_status' => 'publish',
			'numberposts' => 4,
			'fields'      => 'ids',
			'orderby'     => 'rand', // owner: a different set on each visit.
			'tax_query'   => array( array( 'taxonomy' => 'product_cat', 'terms' => $psb_c[0]->term_id ) ), // phpcs:ignore
		)
	);
}
$psb_ids = array();
for ( $psb_i = 0; count( $psb_ids ) < 4 && $psb_i < 4; $psb_i++ ) {
	foreach ( $psb_pools as $psb_pool ) {
		if ( isset( $psb_pool[ $psb_i ] ) && count( $psb_ids ) < 4 ) {
			$psb_ids[] = $psb_pool[ $psb_i ];
		}
	}
}
if ( ! $psb_ids ) {
	return;
}
shuffle( $psb_ids ); // still one of each kind, in a random order.
?>
<section class="eq-home" aria-labelledby="eq-home-title">
	<div class="eq-home-head">
		<div>
			<span class="eyebrow"><?php echo esc_html( psb_eq_text( 'band_eyebrow' ) ); ?></span>
			<h3 id="eq-home-title" class="eq-home-title"><?php echo esc_html( $psb_root->name ); ?></h3>
		</div>
		<nav class="eq-home-links" aria-label="دسته‌های تجهیزات">
			<?php foreach ( $psb_cats as $psb_c ) : ?>
				<a class="eq-chip" href="<?php echo esc_url( get_term_link( $psb_c[0] ) ); ?>"><?php echo esc_html( $psb_c[0]->name ); ?></a>
			<?php endforeach; ?>
			<a class="link-arrow" href="<?php echo esc_url( get_term_link( $psb_root ) ); ?>">همه تجهیزات <?php echo psb_icon( 'arrow', 'size-4' ); // phpcs:ignore ?></a>
		</nav>
	</div>
	<ul class="eq-home-grid" role="list">
		<?php foreach ( $psb_ids as $psb_id ) : ?>
			<li><?php get_template_part( 'template-parts/equipment/card', null, array( 'post' => $psb_id, 'compact' => true, 'tag' => 'h4' ) ); ?></li>
		<?php endforeach; ?>
	</ul>
</section>
