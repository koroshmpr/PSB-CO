<?php
/**
 * Application form («درخواست همکاری»). Submitted by js/careers.js to POST /psb/v1/careers/apply.
 * No nonce in the HTML (page cache safe): the JS fetches a signed session token at runtime.
 *
 * $args: job (ID of an open ad — the position is fixed), title, lead
 */
$psb_job  = (int) ( $args['job'] ?? 0 );
$psb_jd   = $psb_job ? psb_job_data( $psb_job ) : null;
if ( $psb_jd && $psb_jd['closed'] ) {
	$psb_job = 0;
	$psb_jd  = null;
}
$psb_uid    = 'ap' . wp_rand( 100, 999 );
$psb_groups = $psb_job ? array() : psb_jobs_position_groups();

/** One select. */
$psb_select = static function ( $name, $opts, $placeholder, $req = false ) use ( $psb_uid ) {
	echo '<select class="ap-input" id="' . esc_attr( $psb_uid . '-' . $name ) . '" name="' . esc_attr( $name ) . '"' . ( $req ? ' required' : '' ) . '>';
	echo '<option value="">' . esc_html( $placeholder ) . '</option>';
	foreach ( $opts as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
	}
	echo '</select>';
};
/** Label. */
$psb_label = static function ( $name, $text, $req = false, $hint = '' ) use ( $psb_uid ) {
	echo '<label class="ap-label" for="' . esc_attr( $psb_uid . '-' . $name ) . '">' . esc_html( $text ) . ( $req ? ' <span class="ap-req" aria-hidden="true">*</span>' : ' <span class="ap-opt">(اختیاری)</span>' ) . '</label>';
	if ( $hint ) {
		echo '<p class="ap-hint" id="' . esc_attr( $psb_uid . '-' . $name . '-h' ) . '">' . esc_html( $hint ) . '</p>';
	}
};
$psb_err = static function () {
	echo '<p class="ap-err" role="alert" hidden></p>';
};
?>
<form class="apply" data-apply novalidate aria-labelledby="<?php echo esc_attr( $psb_uid ); ?>-t">
	<div class="apply-head">
		<h2 class="apply-title" id="<?php echo esc_attr( $psb_uid ); ?>-t"><?php echo esc_html( $args['title'] ?? ( $psb_job ? 'ارسال درخواست برای این موقعیت' : 'فرم درخواست همکاری' ) ); ?></h2>
		<p class="apply-lead"><?php echo esc_html( $args['lead'] ?? 'تکمیل فیلدهای ستاره‌دار الزامی است. ثبت درخواست حدود سه دقیقه زمان می‌برد.' ); ?></p>
	</div>

	<div class="apply-body">
		<!-- Position -->
		<fieldset class="ap-fs">
			<legend class="ap-legend"><span class="ap-n">۱</span>موقعیت شغلی</legend>
			<?php if ( $psb_job ) : ?>
				<input type="hidden" name="job" value="<?php echo (int) $psb_job; ?>">
				<div class="ap-fixed">
					<?php echo psb_icon( 'briefcase', 'ap-fixed-ico' ); // phpcs:ignore ?>
					<div>
						<p class="ap-fixed-t"><?php echo esc_html( get_the_title( $psb_job ) ); ?></p>
						<p class="ap-fixed-s"><?php echo esc_html( implode( ' · ', array_filter( array( $psb_jd['dept'] ? $psb_jd['dept']->name : '', psb_job_place( $psb_jd ), $psb_jd['type_label'] ) ) ) ); ?></p>
					</div>
				</div>
			<?php else : ?>
				<div class="ap-grid">
					<div class="ap-field ap-span2" data-f="position">
						<?php $psb_label( 'position', 'موقعیت شغلی مورد نظر', true, 'اگر موقعیت مورد نظر در فهرست نیست، گزینه «سایر» را انتخاب کنید.' ); ?>
						<select class="ap-input" id="<?php echo esc_attr( $psb_uid ); ?>-position" name="position" required>
							<option value="">انتخاب موقعیت…</option>
							<?php foreach ( $psb_groups as $psb_g ) : ?>
								<optgroup label="<?php echo esc_attr( $psb_g['dept'] ? $psb_g['dept']->name : 'سایر واحدها' ); ?>">
									<?php foreach ( $psb_g['items'] as $psb_t ) : ?>
										<option value="<?php echo (int) $psb_t->term_id; ?>"><?php echo esc_html( $psb_t->name ); ?></option>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
							<option value="other">سایر (عنوان را بنویسید)</option>
						</select>
						<?php $psb_err(); ?>
					</div>
					<div class="ap-field ap-span2" data-f="position_other" hidden>
						<?php $psb_label( 'position_other', 'عنوان موقعیت مورد نظر', true ); ?>
						<input class="ap-input" type="text" id="<?php echo esc_attr( $psb_uid ); ?>-position_other" name="position_other" maxlength="80" placeholder="مثلاً کارشناس ایمنی (HSE)">
						<?php $psb_err(); ?>
					</div>
				</div>
			<?php endif; ?>
		</fieldset>

		<!-- Personal -->
		<fieldset class="ap-fs">
			<legend class="ap-legend"><span class="ap-n">۲</span>اطلاعات فردی</legend>
			<div class="ap-grid">
				<div class="ap-field" data-f="name">
					<?php $psb_label( 'name', 'نام و نام خانوادگی', true ); ?>
					<input class="ap-input" type="text" id="<?php echo esc_attr( $psb_uid ); ?>-name" name="name" autocomplete="name" maxlength="80" required>
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field" data-f="mobile">
					<?php $psb_label( 'mobile', 'شماره موبایل', true ); ?>
					<input class="ap-input ap-ltr" type="tel" id="<?php echo esc_attr( $psb_uid ); ?>-mobile" name="mobile" autocomplete="tel" inputmode="tel" maxlength="16" placeholder="09121234567" dir="ltr" required>
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field" data-f="city">
					<?php $psb_label( 'city', 'شهر محل سکونت', true ); ?>
					<input class="ap-input" type="text" id="<?php echo esc_attr( $psb_uid ); ?>-city" name="city" autocomplete="address-level2" maxlength="60" required>
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field" data-f="email">
					<?php $psb_label( 'email', 'ایمیل' ); ?>
					<input class="ap-input ap-ltr" type="email" id="<?php echo esc_attr( $psb_uid ); ?>-email" name="email" autocomplete="email" maxlength="100" dir="ltr">
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field" data-f="birth">
					<?php $psb_label( 'birth', 'سال تولد' ); ?>
					<input class="ap-input ap-ltr" type="text" id="<?php echo esc_attr( $psb_uid ); ?>-birth" name="birth" inputmode="numeric" maxlength="4" placeholder="1370" dir="ltr">
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field" data-f="military">
					<?php $psb_label( 'military', 'وضعیت نظام وظیفه' ); ?>
					<?php $psb_select( 'military', psb_jobs_military(), 'انتخاب…' ); ?>
					<?php $psb_err(); ?>
				</div>
			</div>
		</fieldset>

		<!-- Education + experience -->
		<fieldset class="ap-fs">
			<legend class="ap-legend"><span class="ap-n">۳</span>تحصیلات و سوابق کاری</legend>
			<div class="ap-grid">
				<div class="ap-field" data-f="education">
					<?php $psb_label( 'education', 'آخرین مدرک تحصیلی', true ); ?>
					<?php $psb_select( 'education', psb_jobs_education(), 'انتخاب…', true ); ?>
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field" data-f="major">
					<?php $psb_label( 'major', 'رشته تحصیلی' ); ?>
					<input class="ap-input" type="text" id="<?php echo esc_attr( $psb_uid ); ?>-major" name="major" maxlength="80" placeholder="مثلاً مهندسی برق قدرت">
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field" data-f="exp">
					<?php $psb_label( 'exp', 'سابقه کار مرتبط', true ); ?>
					<?php $psb_select( 'exp', psb_jobs_experience(), 'انتخاب…', true ); ?>
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field" data-f="last_job">
					<?php $psb_label( 'last_job', 'آخرین محل کار و سمت' ); ?>
					<input class="ap-input" type="text" id="<?php echo esc_attr( $psb_uid ); ?>-last_job" name="last_job" maxlength="120" placeholder="مثلاً سیم‌کش تابلو — شرکت …">
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field" data-f="type">
					<?php $psb_label( 'type', 'نوع همکاری مورد نظر' ); ?>
					<?php $psb_select( 'type', psb_jobs_types(), 'انتخاب…' ); ?>
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field" data-f="start">
					<?php $psb_label( 'start', 'زمان امکان شروع همکاری' ); ?>
					<?php $psb_select( 'start', psb_jobs_start(), 'انتخاب…' ); ?>
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field" data-f="salary">
					<?php $psb_label( 'salary', 'حقوق درخواستی' ); ?>
					<input class="ap-input" type="text" id="<?php echo esc_attr( $psb_uid ); ?>-salary" name="salary" maxlength="60" placeholder="مثلاً ۲۵ میلیون تومان یا توافقی">
					<?php $psb_err(); ?>
				</div>
			</div>
		</fieldset>

		<!-- Résumé -->
		<fieldset class="ap-fs">
			<legend class="ap-legend"><span class="ap-n">۴</span>رزومه</legend>
			<div class="ap-field" data-f="resume">
				<span class="ap-label" id="<?php echo esc_attr( $psb_uid ); ?>-resume-l">فایل رزومه <span class="ap-opt">(پیشنهادی)</span></span>
				<label class="ap-drop" data-drop>
					<input class="ap-file-input" type="file" name="resume" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" aria-labelledby="<?php echo esc_attr( $psb_uid ); ?>-resume-l">
					<?php echo psb_icon( 'doc', 'ap-drop-ico' ); // phpcs:ignore ?>
					<span class="ap-drop-t">فایل را اینجا رها کنید یا <u>انتخاب فایل</u></span>
					<span class="ap-drop-s">PDF، Word یا تصویر — حداکثر <?php echo esc_html( psb_rfq_size( psb_jobs_max_bytes() ) ); ?></span>
				</label>
				<div class="ap-file" data-file hidden>
					<?php echo psb_icon( 'doc', 'ap-file-ico' ); // phpcs:ignore ?>
					<span class="ap-file-n" data-file-name></span>
					<span class="ap-file-s" data-file-size></span>
					<button type="button" class="ap-file-x" data-file-remove aria-label="حذف فایل"><?php echo psb_icon( 'close', 'size-4' ); // phpcs:ignore ?></button>
				</div>
				<?php $psb_err(); ?>
			</div>
			<div class="ap-grid">
				<div class="ap-field ap-span2" data-f="about">
					<label class="ap-label" for="<?php echo esc_attr( $psb_uid ); ?>-about">خلاصه سوابق و مهارت‌ها <span class="ap-opt" data-about-hint>(اگر فایل رزومه ندارید، الزامی است)</span></label>
					<textarea class="ap-input ap-textarea" id="<?php echo esc_attr( $psb_uid ); ?>-about" name="about" rows="4" maxlength="2000" placeholder="مثلاً سه سال سابقه سیم‌کشی تابلوهای MCC، آشنایی با نقشه‌خوانی و نرم‌افزار EPLAN…"></textarea>
					<?php $psb_err(); ?>
				</div>
				<div class="ap-field ap-span2" data-f="link">
					<?php $psb_label( 'link', 'لینک رزومه آنلاین یا نمونه‌کار', false, '' ); ?>
					<input class="ap-input ap-ltr" type="url" id="<?php echo esc_attr( $psb_uid ); ?>-link" name="link" maxlength="300" placeholder="https://linkedin.com/in/…" dir="ltr">
					<?php $psb_err(); ?>
				</div>
			</div>
		</fieldset>

		<div class="ap-field" data-f="answer" data-challenge hidden>
			<label class="ap-label" for="<?php echo esc_attr( $psb_uid ); ?>-answer">سؤال امنیتی: <span data-question></span> = ؟ <span class="ap-req" aria-hidden="true">*</span></label>
			<input class="ap-input ap-ltr ap-short" type="text" id="<?php echo esc_attr( $psb_uid ); ?>-answer" name="answer" inputmode="numeric" maxlength="3" dir="ltr">
			<?php $psb_err(); ?>
		</div>

		<div class="ap-field" data-f="consent">
			<label class="ap-check">
				<input type="checkbox" name="consent" value="1" required>
				<span><?php echo esc_html( psb_jobs_opt( 'privacy' ) ); ?> این شرایط را می‌پذیرم.</span>
			</label>
			<?php $psb_err(); ?>
		</div>

		<div class="ap-hp" aria-hidden="true"><label>وب‌سایت<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

		<p class="ap-alert" data-alert role="alert" hidden></p>

		<div class="ap-actions">
			<button type="submit" class="btn btn-primary btn-lg ap-submit" data-submit>
				<span data-submit-label>ثبت درخواست</span>
				<?php echo psb_icon( 'arrow', 'btn-arrow' ); // phpcs:ignore ?>
			</button>
			<div class="ap-progress" data-progress hidden><span></span></div>
		</div>
	</div>

	<div class="ap-success" data-success tabindex="-1" hidden>
		<span class="ap-success-ico"><?php echo psb_icon( 'check', 'size-7' ); // phpcs:ignore ?></span>
		<h3 class="ap-success-t">درخواست شما ثبت شد</h3>
		<p class="ap-success-code">کد پیگیری: <bdi dir="ltr" class="lat" data-code></bdi></p>
		<p class="ap-success-m" data-msg></p>
		<a class="btn btn-outline" href="<?php echo esc_url( psb_careers_url() ); ?>">مشاهده سایر فرصت‌های شغلی</a>
	</div>
</form>
