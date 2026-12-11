<?php
/**
 * Equipment categories («تجهیزات و قطعات برق» and its children): shared category nav, «how to ask for a price»
 * steps, brand / type filter chips, equipment cards, category text. Loaded via template_include.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

get_header();

global $wp_query;
$psb_term = get_queried_object();
$psb_root = psb_eq_root_term();
$psb_desc = trim( (string) $psb_term->description );
$psb_lead = $psb_desc ? wp_trim_words( wp_strip_all_tags( $psb_desc ), 40, '…' ) : '';

get_template_part(
	'template-parts/global/page-hero',
	null,
	array(
		'title'   => $psb_term->name,
		'eyebrow' => $psb_root && (int) $psb_root->term_id !== (int) $psb_term->term_id ? $psb_root->name : psb_eq_text( 'band_eyebrow' ),
		'lead'    => $psb_lead,
	)
);

// Brand filter (cards carry data-brand); shown when the page lists more than one brand.
$psb_brands = array();
if ( have_posts() ) {
	foreach ( $wp_query->posts as $psb_p ) {
		$psb_b = (string) get_post_meta( $psb_p->ID, '_psb_eq_brand', true );
		if ( '' !== $psb_b ) {
			$psb_brands[ $psb_b ] = ( $psb_brands[ $psb_b ] ?? 0 ) + 1;
		}
	}
	ksort( $psb_brands, SORT_NATURAL | SORT_FLAG_CASE );
}
?>
<section class="container py-section-sm lg:py-section" aria-labelledby="catalogue-title">
	<div class="grid gap-8 lg:grid-cols-12 lg:gap-6">
		<?php get_template_part( 'template-parts/product/cat-nav', null, array( 'term' => $psb_term ) ); ?>

		<div class="min-w-0 lg:col-span-9">
			<ol class="eq-how" aria-label="روند استعلام">
				<li><b>۱</b><span>کالا و مدل را انتخاب کنید</span></li>
				<li><b>۲</b><span>تعداد را وارد و به لیست اضافه کنید</span></li>
				<li><b>۳</b><span>لیست را با نام و موبایل بفرستید</span></li>
			</ol>

			<div class="mb-6 flex items-baseline justify-between gap-4 border-b border-line pb-3">
				<h2 id="catalogue-title" class="text-base font-semibold text-foreground"><?php echo esc_html( $psb_term->name ); ?></h2>
				<p class="text-sm text-slate-600" data-eq-shown><?php echo esc_html( psb_fa_num( (int) $wp_query->found_posts ) ); ?> کالا</p>
			</div>

			<?php if ( count( $psb_brands ) > 1 ) : ?>
				<div class="eq-filters" role="group" aria-label="فیلتر برند">
					<div class="eq-filter" data-eq-filter="brand" data-eq-target="cards">
						<span class="eq-filter-label">برند</span>
						<button type="button" class="eq-chip" aria-pressed="true" data-value="">همه</button>
						<?php foreach ( $psb_brands as $psb_b => $psb_n ) : ?>
							<button type="button" class="eq-chip" aria-pressed="false" data-value="<?php echo esc_attr( $psb_b ); ?>"><?php echo psb_eq_val( $psb_b ); // phpcs:ignore ?></button>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( have_posts() ) : ?>
				<ul class="eq-grid" role="list" data-eq-cards>
					<?php
					while ( have_posts() ) :
						the_post();
						?>
						<li data-f-brand="<?php echo esc_attr( (string) get_post_meta( get_the_ID(), '_psb_eq_brand', true ) ); ?>">
							<?php get_template_part( 'template-parts/equipment/card', null, array( 'post' => get_the_ID(), 'eager' => 0 === (int) $wp_query->current_post ) ); ?>
						</li>
					<?php endwhile; ?>
				</ul>
				<p class="eq-empty" data-eq-empty hidden>کالایی با این فیلتر پیدا نشد.</p>
				<?php psb_pagination(); ?>
			<?php else : ?>
				<p class="text-slate-600">کالایی در این دسته ثبت نشده است.</p>
			<?php endif; ?>

			<?php if ( $psb_desc ) : ?>
				<section class="mt-16 border-t-2 border-foreground pt-6" aria-labelledby="cat-about-title">
					<h2 id="cat-about-title" class="text-h3 font-bold text-foreground">درباره <?php echo esc_html( $psb_term->name ); ?></h2>
					<div class="article-prose mt-4"><?php echo psb_lat_content( wp_kses_post( wpautop( $psb_desc ) ) ); // phpcs:ignore -- kses'd ?></div>
				</section>
			<?php endif; ?>
		</div>
	</div>
</section>
<?php
get_footer();
