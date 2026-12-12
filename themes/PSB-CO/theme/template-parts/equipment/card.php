<?php
/**
 * Equipment card: line illustration, brand, title, facts (models · current · kA), stock badge, lowest price when set.
 *
 * $args: post (ID), eager (bool), tag (h2|h3|h4), compact (bool: small card, whole card is the link, no button)
 *
 * @package PSB-CO
 */

$psb_id = (int) ( $args['post'] ?? get_the_ID() );
if ( ! $psb_id || ! function_exists( 'psb_eq_is' ) ) {
	return;
}
$psb_url   = get_permalink( $psb_id );
$psb_title = get_the_title( $psb_id );
$psb_tag   = in_array( $args['tag'] ?? 'h3', array( 'h2', 'h3', 'h4' ), true ) ? ( $args['tag'] ?? 'h3' ) : 'h3';
$psb_small = ! empty( $args['compact'] );
$psb_brand = psb_eq_brand_line( $psb_id );
$psb_sum   = psb_eq_summary( $psb_id );
$psb_kind  = psb_eq_kind( $psb_id );
?>
<article class="eq-card<?php echo $psb_small ? ' eq-card--compact' : ''; ?>" data-brand="<?php echo esc_attr( (string) get_post_meta( $psb_id, '_psb_eq_brand', true ) ); ?>" data-kind="<?php echo esc_attr( $psb_kind ); ?>">
	<a class="eq-card-media" href="<?php echo esc_url( $psb_url ); ?>" tabindex="-1" aria-hidden="true">
		<?php if ( $psb_sum['off'] ) : ?>
			<span class="eq-off eq-card-off"><?php echo esc_html( ( $psb_sum['priced'] > 1 ? 'تا ' : '' ) . psb_fa_num( $psb_sum['off'] ) . '٪ تخفیف' ); ?></span>
		<?php endif; ?>
		<?php echo psb_placeholder_img( psb_placeholder_key( $psb_id ), array( 'class' => 'size-full', 'loading' => ! empty( $args['eager'] ) ? 'eager' : 'lazy' ) ); // phpcs:ignore ?>
	</a>
	<div class="eq-card-body">
		<?php if ( $psb_brand ) : ?>
			<p class="eq-card-brand"><?php echo psb_eq_val( $psb_brand ); // phpcs:ignore ?></p>
		<?php endif; ?>
		<<?php echo esc_html( $psb_tag ); ?> class="eq-card-title"><a href="<?php echo esc_url( $psb_url ); ?>"><?php echo psb_lat( $psb_title ); // phpcs:ignore ?></a></<?php echo esc_html( $psb_tag ); ?>>
		<p class="eq-card-facts"><?php foreach ( psb_eq_facts( $psb_id ) as $psb_f ) { echo '<span class="eq-fact">' . $psb_f . '</span>'; } // phpcs:ignore -- escaped in helpers ?></p>
		<div class="eq-card-foot">
			<?php echo psb_eq_stock_badge( $psb_id ); // phpcs:ignore ?>
			<?php if ( $psb_sum['min'] ) : ?>
				<span class="eq-card-price"><?php echo $psb_sum['priced'] > 1 ? 'از ' : ''; ?><?php echo esc_html( psb_eq_price_text( $psb_sum['min'] ) ); ?></span>
			<?php endif; ?>
		</div>
		<?php if ( ! $psb_small ) : ?>
			<a class="btn btn-outline btn-block eq-card-cta" href="<?php echo esc_url( $psb_url . '#models' ); ?>">انتخاب مدل و استعلام</a>
		<?php endif; ?>
	</div>
</article>
