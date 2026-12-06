<?php
/**
 * Single job ad (CPT psb_job): hero, description + tasks / requirements / benefits, application form (#apply);
 * sticky summary panel; other open positions. JobPosting JSON-LD: inc/careers/frontend.php.
 *
 * @package PSB-CO
 */

get_header();

while ( have_posts() ) :
	the_post();
	$psb_id  = get_the_ID();
	$psb_d   = psb_job_data( $psb_id );
	$psb_pl  = psb_job_place( $psb_d );
	$psb_fac = array_values( array_filter( array( $psb_pl, $psb_d['type_label'], $psb_d['exp_label'] ) ) );
	$psb_act = $psb_d['closed']
		? '<a class="btn btn-outline" href="' . esc_url( psb_careers_url() ) . '">مشاهده فرصت‌های فعال</a>'
		: '<a class="btn btn-primary" href="#apply">ارسال درخواست ' . psb_icon( 'arrow', 'btn-arrow' ) . '</a><a class="btn btn-outline" href="' . esc_url( psb_careers_url() ) . '">همه فرصت‌های شغلی</a>';
	$psb_rows = array(
		'واحد'            => $psb_d['dept'] ? $psb_d['dept']->name : '',
		'موقعیت'          => ( $psb_d['position'] && $psb_d['position'] !== $psb_d['dept'] ) ? $psb_d['position']->name : '',
		'محل کار'         => $psb_pl,
		'نوع همکاری'      => $psb_d['type_label'],
		'سابقه کار'       => $psb_d['exp_label'],
		'تحصیلات'         => $psb_d['edu_label'] ? $psb_d['edu_label'] . ( $psb_d['major'] ? ' — ' . $psb_d['major'] : '' ) : $psb_d['major'],
		'تعداد نیرو'      => $psb_d['capacity'] ? psb_fa_num( $psb_d['capacity'] ) . ' نفر' : '',
		'حقوق'            => $psb_d['salary'],
		'مهلت ارسال'      => $psb_d['deadline_label'],
	);
	$psb_lists = array(
		'tasks'    => 'شرح وظایف',
		'reqs'     => 'شرایط احراز و مهارت‌ها',
		'benefits' => 'مزایا و تسهیلات',
	);
	?>
	<div class="careers careers--single">
		<?php
		get_template_part(
			'template-parts/global/page-hero',
			null,
			array(
				'eyebrow' => $psb_d['dept'] ? 'استخدام — ' . $psb_d['dept']->name : 'فرصت شغلی',
				'title'   => get_the_title(),
				'lead'    => has_excerpt() ? get_the_excerpt() : '',
				'facts'   => $psb_fac,
				'actions' => $psb_act,
			)
		);
		?>
		<section class="container py-section-sm lg:py-section">
			<div class="inner-grid">
				<div class="inner-main">
					<?php if ( $psb_d['closed'] ) : ?>
						<div class="job-closed" role="status">
							<?php echo psb_icon( 'clock', 'job-ico' ); // phpcs:ignore ?>
							<p><?php echo esc_html( $psb_d['expired'] ? 'مهلت ارسال درخواست برای این آگهی به پایان رسیده است.' : 'ظرفیت این موقعیت تکمیل شده است.' ); ?> می‌توانید رزومه خود را از <a href="<?php echo esc_url( psb_careers_url( 'apply' ) ); ?>">صفحه همکاری</a> برای بانک استعدادها ثبت کنید.</p>
						</div>
					<?php endif; ?>

					<?php if ( '' !== trim( get_the_content() ) ) : ?>
						<div class="article-prose job-body"><?php the_content(); ?></div>
					<?php endif; ?>

					<?php foreach ( $psb_lists as $psb_k => $psb_t ) : ?>
						<?php if ( $psb_d[ $psb_k ] ) : ?>
							<section class="job-list" aria-labelledby="jl-<?php echo esc_attr( $psb_k ); ?>">
								<h2 class="job-list-t" id="jl-<?php echo esc_attr( $psb_k ); ?>"><?php echo esc_html( $psb_t ); ?></h2>
								<ul>
									<?php foreach ( $psb_d[ $psb_k ] as $psb_li ) : ?>
										<li><?php echo psb_icon( 'check', 'job-list-ico' ); // phpcs:ignore ?><span><?php echo function_exists( 'psb_lat' ) ? psb_lat( $psb_li ) : esc_html( $psb_li ); // phpcs:ignore ?></span></li>
									<?php endforeach; ?>
								</ul>
							</section>
						<?php endif; ?>
					<?php endforeach; ?>

					<div id="apply" class="job-apply">
						<?php
						if ( $psb_d['closed'] ) {
							get_template_part( 'template-parts/careers/apply-form', null, array( 'title' => 'ثبت رزومه برای بانک استعدادها' ) );
						} else {
							get_template_part( 'template-parts/careers/apply-form', null, array( 'job' => $psb_id ) );
						}
						?>
					</div>
				</div>

				<aside class="inner-aside lg:col-span-4">
					<div class="job-panel">
						<p class="job-panel-t">خلاصه آگهی</p>
						<dl class="job-panel-dl">
							<?php foreach ( $psb_rows as $psb_k => $psb_v ) : ?>
								<?php if ( $psb_v ) : ?>
									<div><dt><?php echo esc_html( $psb_k ); ?></dt><dd><?php echo function_exists( 'psb_lat' ) ? psb_lat( $psb_v ) : esc_html( $psb_v ); // phpcs:ignore ?></dd></div>
								<?php endif; ?>
							<?php endforeach; ?>
							<div><dt>وضعیت</dt><dd><?php echo $psb_d['closed'] ? '<span class="job-badge job-badge--closed">بسته شد</span>' : '<span class="job-badge job-badge--open">در حال پذیرش</span>' . ( $psb_d['urgent'] ? ' <span class="job-badge job-badge--urgent">فوری</span>' : '' ); // phpcs:ignore ?></dd></div>
						</dl>
						<?php if ( ! $psb_d['closed'] ) : ?>
							<a class="btn btn-primary btn-block mt-5" href="#apply">ارسال درخواست <?php echo psb_icon( 'arrow', 'btn-arrow' ); // phpcs:ignore ?></a>
						<?php endif; ?>
						<button type="button" class="btn btn-ghost btn-block mt-2" data-copy-link="<?php echo esc_url( wp_get_shortlink() ? wp_get_shortlink() : get_permalink() ); ?>">
							<?php echo psb_icon( 'external', 'size-[18px]' ); // phpcs:ignore ?><span data-copy-label>کپی لینک آگهی</span>
						</button>
					</div>
				</aside>
			</div>
		</section>

		<?php
		$psb_more = array_slice( array_diff( psb_jobs_list_ids( false ), array( $psb_id ) ), 0, 3 );
		if ( $psb_more ) :
			?>
			<section class="border-t border-line py-section-sm lg:py-section" aria-labelledby="more-jobs">
				<div class="container">
					<div class="jobs-head">
						<h2 id="more-jobs" class="section-title">سایر فرصت‌های شغلی</h2>
						<a class="link-arrow" href="<?php echo esc_url( psb_careers_url() ); ?>">همه آگهی‌ها <?php echo psb_icon( 'arrow', 'btn-arrow' ); // phpcs:ignore ?></a>
					</div>
					<div class="jobs-grid">
						<?php
						foreach ( $psb_more as $psb_m ) {
							get_template_part( 'template-parts/careers/job-card', null, array( 'post' => $psb_m ) );
						}
						?>
					</div>
				</div>
			</section>
		<?php endif; ?>
	</div>
	<?php
endwhile;

get_footer();
