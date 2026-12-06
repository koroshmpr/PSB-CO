<?php
/**
 * Template Name: بنیان‌گذار
 *
 * Founder biography (inc/founder.php): split hero with the founder photo, the biography (page content) beside a
 * sticky contents list built from its H2 headings, then links back to the company story.
 *
 * @package PSB-CO
 */

get_header();

while ( have_posts() ) :
	the_post();
	$psb_body  = apply_filters( 'the_content', get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core hook
	$psb_body  = function_exists( 'psb_lat_content' ) ? psb_lat_content( $psb_body ) : $psb_body;
	$psb_heads = function_exists( 'get_headings' ) ? array_filter( get_headings( $psb_body, array( 2 ) ), static fn( $h ) => '' !== $h['id'] ) : array();
	$psb_about = get_page_by_path( 'about-us' );

	get_template_part(
		'template-parts/global/page-hero',
		null,
		array(
			'variant' => 'split',
			'eyebrow' => 'بنیان‌گذار ' . psb_brand_name(),
			'lead'    => has_excerpt() ? wp_strip_all_tags( get_the_excerpt() ) : '',
			'facts'   => array( 'تأسیس شرکت در سال ' . psb_fa_num( PSB_FOUNDED_JALALI ), 'از بنیان‌گذاران تشکل‌های تخصصی صنعت برق' ),
			'media'   => '<figure class="overflow-hidden rounded-card border border-line bg-slate-100">' . psb_founder_photo(
				array(
					'class'         => 'aspect-[3/2] h-auto w-full object-cover',
					'sizes'         => '(min-width: 64rem) 36rem, 100vw',
					'loading'       => 'eager',
					'fetchpriority' => 'high',
				)
			) . '</figure>',
		)
	);
	?>

	<section class="py-section">
		<div class="container grid items-start gap-10 lg:grid-cols-12 lg:gap-6">
			<article class="article-prose min-w-0 lg:col-span-8 lg:pe-10">
				<?php echo $psb_body; // phpcs:ignore -- the_content output ?>
			</article>

			<aside class="psb-stick-lg grid gap-4 lg:col-span-4" aria-label="فهرست زندگینامه">
				<?php if ( count( $psb_heads ) > 1 ) : ?>
					<nav class="rounded-card border border-line bg-white p-6 max-lg:hidden" aria-labelledby="founder-toc-title">
						<h2 id="founder-toc-title" class="text-base font-bold text-dark">در این صفحه</h2>
						<ol class="mt-4 grid gap-1" role="list">
							<?php foreach ( $psb_heads as $psb_h ) : ?>
								<li><a class="flex min-h-11 items-center justify-between rounded-control px-2 text-sm text-slate-700 hover:bg-slate-50 hover:text-primary-700" href="#<?php echo esc_attr( $psb_h['id'] ); ?>"><?php echo esc_html( $psb_h['name'] ); ?><?php echo psb_icon( 'chevron', 'size-4 text-slate-500' ); // phpcs:ignore ?></a></li>
							<?php endforeach; ?>
						</ol>
					</nav>
				<?php endif; ?>
				<?php if ( $psb_about && 'publish' === $psb_about->post_status ) : ?>
					<div class="rounded-card border border-line bg-slate-50 p-6">
						<p class="text-sm leading-7 text-slate-700">مسیری که در سال <?php echo esc_html( psb_fa_num( PSB_FOUNDED_JALALI ) ); ?> آغاز شد، امروز در کارخانه و تابلوهای <?php echo esc_html( psb_brand_name() ); ?> ادامه دارد.</p>
						<a class="link-arrow mt-3" href="<?php echo esc_url( get_permalink( $psb_about ) ); ?>">معرفی شرکت و تاریخچه <?php echo psb_icon( 'arrow', 'btn-arrow size-4' ); // phpcs:ignore ?></a>
					</div>
				<?php endif; ?>
			</aside>
		</div>
	</section>
	<?php
endwhile;
get_footer();
