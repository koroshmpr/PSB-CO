<?php
/**
 * Founder teaser (about page): photo, name, excerpt and a link to the founder page (inc/founder.php).
 * Prints nothing while no founder page is published. Text is edited on the founder page itself.
 *
 * $args: class — extra section classes.
 *
 * @package PSB-CO
 */

$psb_fp = function_exists( 'psb_founder_page_id' ) ? psb_founder_page_id() : 0;
if ( ! $psb_fp ) {
	return;
}
$psb_fp_url  = get_permalink( $psb_fp );
$psb_fp_lead = trim( wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $psb_fp ) ) );
?>
<section class="<?php echo esc_attr( $args['class'] ?? 'pb-section' ); ?>" aria-labelledby="about-founder-title">
	<div class="container">
		<div class="grid overflow-hidden rounded-card border border-line bg-white lg:grid-cols-12">
			<figure class="relative bg-slate-100 lg:col-span-5 lg:min-h-80">
				<?php
				echo psb_founder_photo( // phpcs:ignore -- helper output
					array(
						'class' => 'aspect-[3/2] h-auto w-full object-cover object-[30%_center] lg:absolute lg:inset-0 lg:aspect-auto lg:size-full',
						'sizes' => '(min-width: 80rem) 32rem, (min-width: 64rem) 40vw, 100vw',
					)
				);
				?>
			</figure>
			<div class="flex flex-col justify-center p-6 sm:p-8 lg:col-span-7 lg:p-12">
				<span class="eyebrow">بنیان‌گذار</span>
				<h2 id="about-founder-title" class="section-title"><?php echo esc_html( get_the_title( $psb_fp ) ); ?></h2>
				<?php if ( $psb_fp_lead ) : ?>
					<p class="mt-4 text-[0.9375rem] leading-8 text-slate-700"><?php echo esc_html( $psb_fp_lead ); ?></p>
				<?php endif; ?>
				<a class="link-arrow mt-6 self-start" href="<?php echo esc_url( $psb_fp_url ); ?>">زندگینامه و سوابق حرفه‌ای <?php echo psb_icon( 'arrow', 'btn-arrow size-4' ); // phpcs:ignore ?></a>
			</div>
		</div>
	</div>
</section>
