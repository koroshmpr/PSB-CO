<?php
/**
 * Careers page «همکاری با ما» (/careers/ = archive of psb_job).
 * Hero · open positions (search + department chips + type filter, client-side) · why PSB · hiring steps ·
 * general application form (#apply). Texts: «همکاری با ما ← تنظیمات». Module: inc/careers/.
 *
 * @package PSB-CO
 */

get_header();

if ( ! function_exists( 'psb_jobs_list_ids' ) ) {
	get_template_part( 'template-parts/global/page-hero' );
	get_footer();
	return;
}

psb_jobs_enqueue();
$psb_ids   = psb_jobs_list_ids( (bool) psb_jobs_opt( 'show_closed' ) );
$psb_open  = 0;
$psb_depts = array();
$psb_types = array();
foreach ( $psb_ids as $psb_id ) {
	$psb_d = psb_job_data( $psb_id );
	if ( ! $psb_d['closed'] ) {
		++$psb_open;
	}
	if ( $psb_d['dept'] ) {
		$psb_depts[ $psb_d['dept']->term_id ] = $psb_d['dept']->name;
	}
	if ( $psb_d['type'] ) {
		$psb_types[ $psb_d['type'] ] = $psb_d['type_label'];
	}
}
$psb_why   = psb_jobs_pairs( 'why' );
$psb_steps = psb_jobs_pairs( 'steps' );
$psb_icons = array( 'factory', 'building', 'shield', 'users', 'bolt', 'award' );
$psb_facts = array( 'فعالیت از سال ' . psb_fa_num( defined( 'PSB_FOUNDED_JALALI' ) ? PSB_FOUNDED_JALALI : 1355 ) );
if ( $psb_open ) {
	$psb_facts[] = psb_fa_num( $psb_open ) . ' فرصت شغلی فعال';
}
$psb_facts[] = 'ثبت رزومه برای بانک استعدادها';
?>
<div class="careers">
	<?php
	get_template_part(
		'template-parts/global/page-hero',
		null,
		array(
			'eyebrow' => 'همکاری با ما',
			'title'   => psb_jobs_opt( 'title' ),
			'lead'    => psb_jobs_opt( 'lead' ),
			'facts'   => $psb_facts,
			'actions' => '<a class="btn btn-primary" href="#jobs">مشاهده فرصت‌های شغلی ' . psb_icon( 'arrow', 'btn-arrow' ) . '</a><a class="btn btn-outline" href="#apply">ارسال رزومه</a>',
		)
	);
	?>

	<section id="jobs" class="jobs-section container py-section-sm lg:py-section" aria-labelledby="jobs-title" data-jobs>
		<div class="jobs-head">
			<div>
				<span class="eyebrow">فرصت‌های شغلی</span>
				<h2 id="jobs-title" class="section-title mt-3">موقعیت‌های باز</h2>
			</div>
			<?php if ( $psb_ids ) : ?>
				<p class="jobs-count" aria-live="polite"><span data-jobs-count><?php echo esc_html( psb_fa_num( count( $psb_ids ) ) ); ?></span> آگهی</p>
			<?php endif; ?>
		</div>

		<?php if ( $psb_ids ) : ?>
			<?php if ( count( $psb_ids ) > 3 ) : ?>
				<div class="jobs-tools">
					<label class="jobs-search">
						<?php echo psb_icon( 'search', 'jobs-search-ico' ); // phpcs:ignore ?>
						<span class="sr-only">جستجو در آگهی‌ها</span>
						<input type="search" class="jobs-search-input" placeholder="جستجوی عنوان شغل، واحد یا شهر" data-jobs-q>
					</label>
					<?php if ( count( $psb_types ) > 1 ) : ?>
						<label class="jobs-type">
							<span class="sr-only">نوع همکاری</span>
							<select class="jobs-type-select" data-jobs-type>
								<option value="">همه انواع همکاری</option>
								<?php foreach ( $psb_types as $psb_k => $psb_l ) : ?>
									<option value="<?php echo esc_attr( $psb_k ); ?>"><?php echo esc_html( $psb_l ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( count( $psb_depts ) > 1 ) : ?>
				<div class="jobs-chips" role="group" aria-label="فیلتر بر اساس واحد">
					<button type="button" class="chip" aria-pressed="true" data-dept="">همه واحدها</button>
					<?php foreach ( $psb_depts as $psb_k => $psb_l ) : ?>
						<button type="button" class="chip" aria-pressed="false" data-dept="<?php echo (int) $psb_k; ?>"><?php echo esc_html( $psb_l ); ?></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="jobs-grid">
				<?php
				foreach ( $psb_ids as $psb_id ) {
					get_template_part( 'template-parts/careers/job-card', null, array( 'post' => $psb_id ) );
				}
				?>
			</div>
			<div class="jobs-none" data-jobs-none hidden>
				<p>آگهی‌ای با این مشخصات پیدا نشد.</p>
				<button type="button" class="link-arrow" data-jobs-reset>نمایش همه آگهی‌ها</button>
			</div>
		<?php else : ?>
			<div class="jobs-empty">
				<span class="icon-tile"><?php echo psb_icon( 'briefcase' ); // phpcs:ignore ?></span>
				<div>
					<p class="jobs-empty-t">آگهی فعالی در حال حاضر منتشر نشده است</p>
					<p class="jobs-empty-s"><?php echo esc_html( psb_jobs_opt( 'empty' ) ); ?></p>
				</div>
				<a class="btn btn-primary" href="#apply">ثبت رزومه <?php echo psb_icon( 'arrow', 'btn-arrow' ); // phpcs:ignore ?></a>
			</div>
		<?php endif; ?>
	</section>

	<?php if ( $psb_why ) : ?>
		<section class="jobs-why py-section-sm lg:py-section" aria-labelledby="why-title">
			<div class="container">
				<div class="section-head">
					<div>
						<span class="eyebrow">چرا پارس سوئیچ بورد</span>
						<h2 id="why-title" class="section-title">کار در کنار سازنده تابلوهای برق صنعتی</h2>
					</div>
				</div>
				<ul class="why-grid">
					<?php foreach ( $psb_why as $psb_i => $psb_w ) : ?>
						<li class="why-item">
							<span class="icon-tile"><?php echo psb_icon( $psb_icons[ $psb_i % count( $psb_icons ) ] ); // phpcs:ignore ?></span>
							<h3 class="why-t"><?php echo esc_html( $psb_w[0] ); ?></h3>
							<?php if ( $psb_w[1] ) : ?>
								<p class="why-s"><?php echo function_exists( 'psb_lat' ) ? psb_lat( $psb_w[1] ) : esc_html( $psb_w[1] ); // phpcs:ignore ?></p>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</section>
	<?php endif; ?>

	<section id="apply" class="jobs-apply container py-section-sm lg:py-section" aria-label="ارسال درخواست همکاری">
		<div class="apply-layout">
			<aside class="apply-side">
				<span class="eyebrow">ارسال درخواست</span>
				<h2 class="section-title mt-3">رزومه خود را ثبت کنید</h2>
				<p class="section-lead mt-3">برای هر یک از موقعیت‌های فهرست، حتی اگر آگهی فعالی برای آن منتشر نشده باشد، می‌توانید درخواست بفرستید. درخواست‌ها در بانک استعدادها نگهداری و هنگام نیاز بررسی می‌شوند.</p>
				<?php if ( $psb_steps ) : ?>
					<ol class="steps">
						<?php foreach ( $psb_steps as $psb_i => $psb_s ) : ?>
							<li class="step">
								<span class="step-n"><?php echo esc_html( psb_fa_num( $psb_i + 1 ) ); ?></span>
								<div>
									<p class="step-t"><?php echo esc_html( $psb_s[0] ); ?></p>
									<?php if ( $psb_s[1] ) : ?>
										<p class="step-s"><?php echo esc_html( $psb_s[1] ); ?></p>
									<?php endif; ?>
								</div>
							</li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
			</aside>
			<div class="apply-main">
				<?php get_template_part( 'template-parts/careers/apply-form' ); ?>
			</div>
		</div>
	</section>
</div>
<?php
get_footer();
