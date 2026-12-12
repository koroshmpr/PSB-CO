<?php
/**
 * Product catalogue (shop page + product categories). B2B: no prices, ratings, sorting or cart.
 * Light head (H1 = «محصولات» or the category name) · category navigation for the hierarchy
 * «تابلو برق» → children (side list with counts and line icons on desktop, scrollable chips on mobile)
 * · equal-height product cards · pagination · «درباره این دسته» (category description as prose).
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

get_header();

global $wp_query;
$psb_term    = is_product_category() ? get_queried_object() : null;
$psb_default = (int) get_option( 'default_product_cat' );

$psb_eq_root = function_exists( 'psb_eq_root_term' ) ? psb_eq_root_term() : null;
$psb_has_nav = true;

$psb_title = $psb_term ? $psb_term->name : 'محصولات';
$psb_desc  = $psb_term ? trim( (string) $psb_term->description ) : '';
$psb_lead  = $psb_desc ? ( function_exists( 'psb_eq_sentences' ) ? psb_eq_sentences( $psb_desc ) : wp_trim_words( wp_strip_all_tags( $psb_desc ), 34, '…' ) ) : ( ! $psb_term && $psb_eq_root
	? 'تابلوهای برق با طراحی و ساخت سفارشی برای هر پروژه، و تجهیزات و قطعات برق نو از موجودی انبار.'
	: 'طراحی و ساخت سفارشی تابلوهای برق فشار متوسط، فشار ضعیف و فرمان و کنترل بر اساس نقشه تک‌خطی و مشخصات فنی هر پروژه. قیمت هر تابلو پس از بررسی مشخصات پروژه اعلام می‌شود.' );

get_template_part(
	'template-parts/global/page-hero',
	null,
	array(
		'title'   => $psb_title,
		'eyebrow' => $psb_term ? 'محصولات' : 'کاتالوگ محصولات',
		'lead'    => $psb_lead,
		'class'   => 'page-hero--compact',
	)
);

?>
<section class="container pt-4 pb-section-sm lg:pt-7 lg:pb-section" aria-labelledby="catalogue-title">
	<?php get_template_part( 'template-parts/product/cat-nav', null, array( 'term' => $psb_term, 'part' => 'segments' ) ); ?>
	<?php
	// Switchboard categories for the phone sheet («دسته‌بندی»): the section's root + its children with products.
	$psb_sb_root = null;
	foreach ( (array) get_terms( array( 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => false, 'exclude' => array_filter( array( $psb_default, $psb_eq_root ? $psb_eq_root->term_id : 0 ) ) ) ) as $psb_t ) {
		if ( is_object( $psb_t ) && psb_cat_count( $psb_t ) > 0 ) {
			$psb_sb_root = $psb_t;
			break;
		}
	}
	$psb_sb_kids = $psb_sb_root ? array_values( array_filter( (array) get_terms( array( 'taxonomy' => 'product_cat', 'parent' => $psb_sb_root->term_id, 'hide_empty' => false, 'orderby' => 'term_order' ) ), static function ( $k ) { return is_object( $k ) && psb_cat_count( $k ) > 0; } ) ) : array();
	$psb_cur_name = $psb_term ? $psb_term->name : ( $psb_sb_root ? 'همه ' . $psb_sb_root->name : '' );
	?>
	<div class="grid lg:grid-cols-12 lg:gap-6">
		<div class="eq-side min-w-0 lg:col-span-3 lg:self-start">
			<?php if ( $psb_sb_kids ) : ?><label class="eq-fsearch eq-only-desk eq-side-search"><span class="sr-only">جستجو</span><?php echo psb_icon( 'search', 'size-4' ); // phpcs:ignore ?><input type="search" data-eq-fq placeholder="جستجوی نام تابلو…" autocomplete="off"><button type="button" class="eq-fsearch-x" data-eq-fqx aria-label="پاک کردن جستجو" hidden>×</button></label><?php endif; ?>
			<div class="eq-side-panel">
			<div class="<?php echo $psb_sb_kids ? 'max-lg:hidden' : ''; ?>"><?php get_template_part( 'template-parts/product/cat-nav', null, array( 'term' => $psb_term ) ); ?></div>
			<?php if ( $psb_sb_kids ) : ?>
				<dialog class="eq-fsheet eq-fsheet--mobile-only" data-eq-fsheet data-unit="محصول" aria-labelledby="eq-filter-title">
					<div class="eq-fsheet-head">
						<h2 id="eq-filter-title" tabindex="-1"><span class="lg:hidden">دسته‌بندی و جستجو</span><span class="max-lg:hidden">جستجو</span></h2>
						<button type="button" class="eq-drawer-close eq-fsheet-close" data-eq-fclose aria-label="بستن"><?php echo psb_icon( 'close', 'size-5' ); // phpcs:ignore ?></button>
					</div>
					<div class="eq-fsheet-body">
						<label class="eq-fsearch eq-only-mob"><span class="sr-only">جستجو</span><?php echo psb_icon( 'search', 'size-4' ); // phpcs:ignore ?><input type="search" data-eq-fq placeholder="نام تابلو…" autocomplete="off" enterkeyhint="search"><button type="button" class="eq-fsearch-x" data-eq-fqx aria-label="پاک کردن جستجو" hidden>×</button></label>
						<section class="eq-fgroup lg:hidden" aria-label="دسته‌بندی">
						<h3 class="eq-fgroup-h">دسته‌بندی</h3>
						<ul class="eq-fcats" role="list">
							<?php
							$psb_rows = array( array( psb_shop_url(), 'همه ' . $psb_sb_root->name, psb_cat_count( $psb_sb_root ), 'grid', ! $psb_term || (int) $psb_term->term_id === (int) $psb_sb_root->term_id ) );
							foreach ( $psb_sb_kids as $psb_k ) {
								$psb_rows[] = array( get_term_link( $psb_k ), $psb_k->name, psb_cat_count( $psb_k ), psb_cat_icon( $psb_k ), $psb_term && (int) $psb_term->term_id === (int) $psb_k->term_id );
							}
							foreach ( $psb_rows as $psb_r ) :
								?>
								<li><a class="eq-fcat" href="<?php echo esc_url( $psb_r[0] ); ?>"<?php echo $psb_r[4] ? ' aria-current="page"' : ''; ?>><span class="eq-fcat-radio" aria-hidden="true"></span><?php echo psb_icon( $psb_r[3], 'size-5 shrink-0' ); // phpcs:ignore ?><span class="eq-fcat-label"><?php echo esc_html( $psb_r[1] ); ?></span><em class="eq-fnum"><?php echo esc_html( psb_fa_num( $psb_r[2] ) ); ?></em></a></li>
							<?php endforeach; ?>
						</ul>
						</section>
					</div>
					<div class="eq-fsheet-foot">
						<button type="button" class="btn btn-primary btn-block" data-eq-fclose data-eq-fapply>نمایش <?php echo esc_html( psb_fa_num( (int) $wp_query->found_posts ) ); ?> محصول</button>
					</div>
				</dialog>
			<?php endif; ?>
			</div>
		</div>

		<div class="min-w-0 lg:col-span-9">
			<?php if ( $psb_sb_kids ) : ?>
				<div class="eq-ftoolbar">
					<button type="button" class="eq-fbar" data-eq-fopen aria-haspopup="dialog">
						<span class="eq-fbar-icon"><?php echo psb_icon( 'filter', 'size-5' ); // phpcs:ignore ?></span>
						<span class="eq-fbar-text"><small>دسته‌بندی و جستجو</small><b><?php echo esc_html( $psb_cur_name ); ?></b></span>
						<b class="eq-fbtn-n" data-eq-fcount hidden></b>
						<span class="eq-fbar-count" data-eq-shown><?php echo esc_html( psb_fa_num( (int) $wp_query->found_posts ) ); ?> محصول</span>
						<?php echo psb_icon( 'chevron', 'size-4 eq-fbar-chev' ); // phpcs:ignore ?>
					</button>
					<p class="eq-ftoolbar-count" data-eq-shown><?php echo esc_html( psb_fa_num( (int) $wp_query->found_posts ) ); ?> محصول</p>
				</div>
			<?php endif; ?>
			<div class="catalogue-head<?php echo $psb_eq_root ? ' sr-only' : ''; ?>">
				<h2 id="catalogue-title" class="text-base font-semibold text-foreground"><?php echo esc_html( $psb_term ? 'محصولات ' . $psb_term->name : ( $psb_eq_root ? 'تابلو برق — ساخت سفارشی' : 'همه محصولات' ) ); ?></h2>
				<p class="text-sm text-slate-600" data-eq-shown><?php echo esc_html( psb_fa_num( (int) $wp_query->found_posts ) ); ?> محصول</p>
			</div>

			<?php if ( have_posts() ) : ?>
				<ul class="catalogue-grid grid gap-4 sm:grid-cols-2 sm:gap-6 xl:grid-cols-3" role="list" data-eq-cards>
					<?php
					while ( have_posts() ) :
						the_post();
						?>
						<li class="flex" data-f-q="<?php echo esc_attr( get_the_title() . ' ' . ( psb_product_primary_cat( get_the_ID() ) ? psb_product_primary_cat( get_the_ID() )->name : '' ) ); ?>">
							<?php
							get_template_part(
								'template-parts/product/card/product-card',
								null,
								array(
									'post'  => get_the_ID(),
									'eager' => 0 === (int) $wp_query->current_post,
									'class' => 'w-full',
								)
							);
							?>
						</li>
					<?php endwhile; ?>
				</ul>
				<p class="eq-empty" data-eq-empty hidden>محصولی با این جستجو پیدا نشد.</p>
				<?php psb_pagination(); ?>
			<?php else : ?>
				<?php
				get_template_part(
					'template-parts/certificates/empty-state',
					null,
					array(
						'icon'    => $psb_term ? psb_cat_icon( $psb_term ) : 'grid',
						'title'   => 'محصولی در این دسته ثبت نشده است',
						'text'    => 'تابلوهای این گروه به‌صورت سفارشی ساخته می‌شوند. برای دریافت پیشنهاد فنی و قیمت، مشخصات پروژه را ارسال کنید.',
						'actions' => array(
							array( psb_quote_url(), 'ثبت درخواست استعلام', 'btn-primary' ),
							array( psb_shop_url(), 'همه محصولات', 'btn-outline' ),
						),
					)
				);
				?>
			<?php endif; ?>

			<?php
			if ( ! $psb_term && $psb_eq_root ) {
				get_template_part( 'template-parts/equipment/shop-band' );
			}
			?>

			<?php if ( $psb_desc ) : ?>
				<section class="mt-16 border-t-2 border-foreground pt-6" aria-labelledby="cat-about-title">
					<h2 id="cat-about-title" class="text-h3 font-bold text-foreground">درباره <?php echo esc_html( $psb_term->name ); ?></h2>
					<div class="article-prose mt-4" data-clamp><?php echo psb_lat_content( wp_kses_post( wpautop( do_shortcode( $psb_desc ) ) ) ); // phpcs:ignore -- kses'd ?></div>
					<button type="button" class="btn btn-outline mt-4 hidden" data-clamp-toggle aria-expanded="false">ادامه مطلب</button>
					<script>
					(function(){var c=document.querySelector('[data-clamp]'),b=document.querySelector('[data-clamp-toggle]');if(!c||!b||c.scrollHeight<900)return;c.classList.add('is-clamped','is-clamped-sm');b.classList.remove('hidden');b.addEventListener('click',function(){c.classList.remove('is-clamped','is-clamped-sm');b.remove();});})();
					</script>
				</section>
			<?php endif; ?>

			<?php
			$psb_term_content = $psb_term ? psb_field( 'content', '', $psb_term->taxonomy . '_' . $psb_term->term_id ) : '';
			if ( $psb_term_content ) :
				?>
				<div class="article-prose mt-10"><?php echo wp_kses_post( $psb_term_content ); ?></div>
			<?php endif; ?>
		</div>
	</div>
</section>
<?php
get_footer();
