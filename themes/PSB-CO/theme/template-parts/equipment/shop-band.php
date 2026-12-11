<?php
/**
 * Shop (/shop/): «تجهیزات و قطعات برق» band under the switchboard grid — one tile per equipment category.
 *
 * @package PSB-CO
 */

$psb_root = function_exists( 'psb_eq_root_term' ) ? psb_eq_root_term() : null;
$psb_cats = $psb_root ? psb_eq_child_cats() : array();
if ( ! $psb_cats ) {
	return;
}
$psb_statuses = psb_catalogue_statuses();
?>
<section class="eq-band" aria-labelledby="eq-band-title">
	<div class="eq-band-head">
		<div>
			<span class="eyebrow"><?php echo esc_html( psb_eq_text( 'band_eyebrow' ) ); ?></span>
			<h2 id="eq-band-title" class="text-h3 font-bold text-foreground"><?php echo esc_html( $psb_root->name ); ?></h2>
			<?php if ( '' !== trim( (string) $psb_root->description ) ) : ?>
				<p class="mt-2 max-w-2xl text-[0.9375rem] leading-8 text-slate-600"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $psb_root->description ), 40, '…' ) ); ?></p>
			<?php endif; ?>
		</div>
		<a class="link-arrow shrink-0" href="<?php echo esc_url( get_term_link( $psb_root ) ); ?>">همه تجهیزات <?php echo psb_icon( 'arrow', 'size-4' ); // phpcs:ignore ?></a>
	</div>
	<ul class="eq-tiles" role="list">
		<?php
		foreach ( $psb_cats as $psb_c ) :
			list( $psb_t, $psb_n, $psb_icon ) = $psb_c;
			$psb_brands = array();
			foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => $psb_statuses, 'numberposts' => 30, 'fields' => 'ids', 'tax_query' => array( array( 'taxonomy' => 'product_cat', 'terms' => $psb_t->term_id ) ) ) ) as $psb_pid ) { // phpcs:ignore
				$psb_b = (string) get_post_meta( $psb_pid, '_psb_eq_brand', true );
				if ( '' !== $psb_b ) {
					$psb_brands[ $psb_b ] = true;
				}
			}
			$psb_brands = array_keys( $psb_brands );
			?>
			<li>
				<a class="eq-tile" href="<?php echo esc_url( get_term_link( $psb_t ) ); ?>">
					<span class="eq-tile-icon"><?php echo psb_icon( $psb_icon, 'size-7' ); // phpcs:ignore ?></span>
					<span class="eq-tile-body">
						<span class="eq-tile-title"><?php echo esc_html( $psb_t->name ); ?></span>
						<span class="eq-tile-meta"><?php echo esc_html( psb_fa_num( $psb_n ) . ( count( $psb_brands ) > 1 ? ' کالا، ' . psb_fa_num( count( $psb_brands ) ) . ' برند' : ' کالا' ) ); ?></span>
						<?php if ( count( $psb_brands ) > 1 ) : ?>
							<span class="eq-tile-brands"><?php echo psb_lat( implode( '، ', array_slice( $psb_brands, 0, 5 ) ) . ( count( $psb_brands ) > 5 ? '، …' : '' ) ); // phpcs:ignore ?></span>
						<?php endif; ?>
					</span>
					<?php echo psb_icon( 'chevron', 'size-5 shrink-0 text-slate-400 eq-tile-chev' ); // phpcs:ignore ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
