<?php
/**
 * Equipment categories («تجهیزات و قطعات برق» and its children): section switch, side column (category list +
 * filter panel: brands, in-stock only), equipment cards, category text. The filter panel is one <dialog>: inline
 * in the side column on desktop, a bottom sheet opened by «فیلتر» on phones. Loaded via template_include.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

get_header();

global $wp_query;
$psb_term = get_queried_object();
$psb_root = psb_eq_root_term();
$psb_desc = trim( (string) $psb_term->description );
$psb_lead = $psb_desc ? psb_eq_sentences( $psb_desc ) : '';

get_template_part(
	'template-parts/global/page-hero',
	null,
	array(
		'title'   => $psb_term->name,
		'eyebrow' => $psb_root && (int) $psb_root->term_id !== (int) $psb_term->term_id ? $psb_root->name : psb_eq_text( 'band_eyebrow' ),
		'lead'    => $psb_lead,
		'class'   => 'page-hero--compact',
	)
);

// Filter data (cards carry data-f-brand / data-f-stock).
$psb_brands = array();
$psb_instock = 0;
if ( have_posts() ) {
	foreach ( $wp_query->posts as $psb_p ) {
		$psb_b = (string) get_post_meta( $psb_p->ID, '_psb_eq_brand', true );
		if ( '' !== $psb_b ) {
			$psb_brands[ $psb_b ] = ( $psb_brands[ $psb_b ] ?? 0 ) + 1;
		}
		$psb_instock += psb_eq_summary( $psb_p->ID )['in'] ? 1 : 0;
	}
	uksort( $psb_brands, static function ( $a, $b ) use ( $psb_brands ) { // most items first, then by name.
		return $psb_brands[ $b ] <=> $psb_brands[ $a ] ?: strnatcasecmp( $a, $b );
	} );
}
$psb_total  = (int) $wp_query->found_posts;
$psb_filter = true; // the sheet also holds the categories on phones.
$psb_cats   = function_exists( 'psb_eq_child_cats' ) ? psb_eq_child_cats() : array();
?>
<section class="container pt-4 pb-section-sm lg:pt-7 lg:pb-section" aria-labelledby="catalogue-title">
	<?php get_template_part( 'template-parts/product/cat-nav', null, array( 'term' => $psb_term, 'part' => 'segments' ) ); ?>
	<div class="grid lg:grid-cols-12 lg:gap-6">
		<div class="eq-side min-w-0 lg:col-span-3 lg:self-start">
			<div class="eq-side-list" data-eq-sidelist hidden>
				<span><?php echo psb_icon( 'quote', 'size-5 shrink-0 text-slate-500' ); // phpcs:ignore ?><b data-eq-bar-text></b></span>
				<span class="eq-bar-acts"><button type="button" class="btn btn-primary btn-sm" data-eq-open>مشاهده و ارسال</button><button type="button" class="eq-clear" data-eq-clear aria-label="خالی کردن لیست استعلام" title="خالی کردن لیست" hidden><?php echo psb_icon( 'close', 'size-4' ); // phpcs:ignore ?></button></span>
			</div>
			<label class="eq-fsearch eq-only-desk eq-side-search"><span class="sr-only">جستجو</span><?php echo psb_icon( 'search', 'size-4' ); // phpcs:ignore ?><input type="search" data-eq-fq placeholder="نام، برند یا کد مدل…" autocomplete="off"><button type="button" class="eq-fsearch-x" data-eq-fqx aria-label="پاک کردن جستجو" hidden>×</button></label>
			<div class="max-lg:hidden"><?php get_template_part( 'template-parts/product/cat-nav', null, array( 'term' => $psb_term ) ); ?></div>
			<?php if ( $psb_filter ) : ?>
				<?php $psb_desk = count( $psb_brands ) > 0 || ( $psb_instock && $psb_instock < $psb_total ); // anything to filter on desktop? ?>
				<dialog class="eq-fsheet<?php echo $psb_desk ? '' : ' eq-fsheet--mobile-only'; ?>" data-eq-fsheet data-unit="کالا" aria-labelledby="eq-filter-title">
					<div class="eq-fsheet-head">
						<h2 id="eq-filter-title" tabindex="-1"><span class="lg:hidden">دسته‌بندی، جستجو و فیلتر</span><span class="max-lg:hidden">فیلتر</span></h2>
						<button type="button" class="eq-freset" data-eq-freset hidden>پاک کردن</button>
						<button type="button" class="eq-drawer-close eq-fsheet-close" data-eq-fclose aria-label="بستن"><?php echo psb_icon( 'close', 'size-5' ); // phpcs:ignore ?></button>
					</div>
					<div class="eq-fsheet-body">
						<label class="eq-fsearch eq-only-mob"><span class="sr-only">جستجو</span><?php echo psb_icon( 'search', 'size-4' ); // phpcs:ignore ?><input type="search" data-eq-fq placeholder="نام، برند یا کد مدل…" autocomplete="off" enterkeyhint="search"><button type="button" class="eq-fsearch-x" data-eq-fqx aria-label="پاک کردن جستجو" hidden>×</button></label>
						<?php if ( $psb_root && $psb_cats ) : ?>
							<section class="eq-fgroup lg:hidden" aria-labelledby="eq-fg-cat">
								<h3 class="eq-fgroup-h" id="eq-fg-cat">دسته‌بندی</h3>
								<ul class="eq-fcats" role="list">
									<?php
									$psb_rows = array_merge( array( array( $psb_root, psb_cat_count( $psb_root ), 'grid', 'همه تجهیزات و قطعات' ) ), array_map( static function ( $c ) { return array( $c[0], $c[1], $c[2], $c[0]->name ); }, $psb_cats ) );
									foreach ( $psb_rows as $psb_r ) :
										$psb_cur = (int) $psb_r[0]->term_id === (int) $psb_term->term_id;
										?>
										<li><a class="eq-fcat" href="<?php echo esc_url( get_term_link( $psb_r[0] ) ); ?>"<?php echo $psb_cur ? ' aria-current="page"' : ''; ?>><span class="eq-fcat-radio" aria-hidden="true"></span><?php echo psb_icon( $psb_r[2], 'size-5 shrink-0' ); // phpcs:ignore ?><span class="eq-fcat-label"><?php echo esc_html( $psb_r[3] ); ?></span><em><?php echo esc_html( psb_fa_num( $psb_r[1] ) ); ?></em></a></li>
									<?php endforeach; ?>
								</ul>
							</section>
						<?php endif; ?>
						<?php if ( $psb_instock && $psb_instock < $psb_total ) : ?>
							<h3 class="eq-fgroup-h">موجودی</h3>
							<label class="eq-fswitch"><input type="checkbox" data-eq-fstock><span class="eq-fswitch-ui" aria-hidden="true"></span><span>فقط کالاهای موجود در انبار</span><em><?php echo esc_html( psb_fa_num( $psb_instock ) ); ?></em></label>
						<?php endif; ?>
						<?php if ( $psb_brands ) : ?>
							<fieldset class="eq-fgroup eq-fbrands">
								<legend class="eq-fgroup-h">برند</legend>
								<?php if ( count( $psb_brands ) > 6 ) : ?>
									<label class="eq-fsearch eq-fsearch--mini"><span class="sr-only">جستجوی برند</span><?php echo psb_icon( 'search', 'size-4' ); // phpcs:ignore ?><input type="search" data-eq-fbq placeholder="جستجوی برند…" autocomplete="off"></label>
								<?php endif; ?>
								<?php foreach ( $psb_brands as $psb_b => $psb_n ) : ?>
									<label class="eq-fcheck"><input type="checkbox" value="<?php echo esc_attr( $psb_b ); ?>" data-eq-fbrand data-eq-fgroup="brand"><span class="eq-fcheck-box" aria-hidden="true"></span><span class="eq-fcheck-label"><?php echo psb_eq_val( $psb_b ); // phpcs:ignore ?></span><em><?php echo esc_html( psb_fa_num( $psb_n ) ); ?></em></label>
								<?php endforeach; ?>
							</fieldset>
						<?php endif; ?>
					</div>
					<div class="eq-fsheet-foot">
						<button type="button" class="btn btn-primary btn-block" data-eq-fclose data-eq-fapply>نمایش <?php echo esc_html( psb_fa_num( $psb_total ) ); ?> کالا</button>
					</div>
				</dialog>
			<?php endif; ?>
		</div>

		<div class="min-w-0 lg:col-span-9">

			<div class="catalogue-head sr-only">
				<h2 id="catalogue-title" class="text-base font-semibold text-foreground"><?php echo esc_html( $psb_term->name ); ?></h2>
			</div>

			<?php if ( $psb_filter ) : ?>
				<div class="eq-ftoolbar">
					<button type="button" class="eq-fbar" data-eq-fopen aria-haspopup="dialog">
						<span class="eq-fbar-icon"><?php echo psb_icon( 'filter', 'size-5' ); // phpcs:ignore ?></span>
						<span class="eq-fbar-text"><small>دسته‌بندی، جستجو و فیلتر</small><b><?php echo esc_html( $psb_term->name ); ?></b></span>
						<b class="eq-fbtn-n" data-eq-fcount hidden></b>
						<span class="eq-fbar-count" data-eq-shown><?php echo esc_html( psb_fa_num( $psb_total ) ); ?> کالا</span>
						<?php echo psb_icon( 'chevron', 'size-4 eq-fbar-chev' ); // phpcs:ignore ?>
					</button>
					<p class="eq-ftoolbar-count" data-eq-shown aria-live="polite"><?php echo esc_html( psb_fa_num( $psb_total ) ); ?> کالا</p>
				</div>
			<?php endif; ?>

			<?php if ( have_posts() ) : ?>
				<ul class="eq-grid" role="list" data-eq-cards>
					<?php
					while ( have_posts() ) :
						the_post();
						?>
						<?php
						$psb_q = array( get_the_title(), get_post_meta( get_the_ID(), '_psb_eq_brand', true ), psb_eq_brand_aliases( get_post_meta( get_the_ID(), '_psb_eq_brand', true ) ), get_post_meta( get_the_ID(), '_psb_eq_series', true ) );
						foreach ( psb_eq_rows( get_the_ID() ) as $psb_r ) {
							$psb_q[] = psb_eq_row_label( psb_eq_kind( get_the_ID() ), $psb_r );
						}
						?>
						<li data-f-brand="<?php echo esc_attr( (string) get_post_meta( get_the_ID(), '_psb_eq_brand', true ) ); ?>" data-f-stock="<?php echo psb_eq_summary( get_the_ID() )['in'] ? '1' : '0'; ?>" data-f-q="<?php echo esc_attr( implode( ' ', array_filter( $psb_q ) ) ); ?>">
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
