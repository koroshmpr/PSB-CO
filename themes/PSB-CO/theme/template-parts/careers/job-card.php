<?php
/**
 * Job ad card (careers page + «سایر فرصت‌ها»). Whole card is one link (stretched .job-link).
 *
 * $args: post (ID), tag (h2|h3)
 */
$psb_id  = (int) ( $args['post'] ?? get_the_ID() );
$psb_d   = psb_job_data( $psb_id );
$psb_tag = in_array( $args['tag'] ?? 'h3', array( 'h2', 'h3' ), true ) ? ( $args['tag'] ?? 'h3' ) : 'h3';
$psb_sum = has_excerpt( $psb_id ) ? get_the_excerpt( $psb_id ) : wp_trim_words( wp_strip_all_tags( get_post_field( 'post_content', $psb_id ) ), 26, '…' );
$psb_pl  = psb_job_place( $psb_d );
$psb_q   = implode( ' ', array_filter( array( get_the_title( $psb_id ), $psb_d['dept'] ? $psb_d['dept']->name : '', $psb_d['position'] ? $psb_d['position']->name : '', $psb_pl, $psb_d['major'] ) ) );
?>
<article class="job-card<?php echo $psb_d['closed'] ? ' is-closed' : ''; ?>"
	data-dept="<?php echo esc_attr( $psb_d['dept'] ? $psb_d['dept']->term_id : 0 ); ?>"
	data-type="<?php echo esc_attr( $psb_d['type'] ); ?>"
	data-q="<?php echo esc_attr( $psb_q ); ?>">
	<div class="job-card-top">
		<span class="job-dept"><?php echo esc_html( $psb_d['dept'] ? $psb_d['dept']->name : 'فرصت شغلی' ); ?></span>
		<?php if ( $psb_d['closed'] ) : ?>
			<span class="job-badge job-badge--closed">بسته شد</span>
		<?php elseif ( $psb_d['urgent'] ) : ?>
			<span class="job-badge job-badge--urgent">فوری</span>
		<?php endif; ?>
	</div>
	<<?php echo $psb_tag; // phpcs:ignore ?> class="job-title">
		<a class="job-link" href="<?php echo esc_url( get_permalink( $psb_id ) ); ?>"><?php echo function_exists( 'psb_lat' ) ? psb_lat( get_the_title( $psb_id ) ) : esc_html( get_the_title( $psb_id ) ); // phpcs:ignore ?></a>
	</<?php echo $psb_tag; // phpcs:ignore ?>>
	<ul class="job-meta">
		<?php if ( $psb_pl ) : ?>
			<li><?php echo psb_icon( 'pin', 'job-ico' ); // phpcs:ignore ?><?php echo esc_html( $psb_pl ); ?></li>
		<?php endif; ?>
		<?php if ( $psb_d['type_label'] ) : ?>
			<li><?php echo psb_icon( 'briefcase', 'job-ico' ); // phpcs:ignore ?><?php echo esc_html( $psb_d['type_label'] ); ?></li>
		<?php endif; ?>
		<?php if ( $psb_d['exp_label'] ) : ?>
			<li><?php echo psb_icon( 'clock', 'job-ico' ); // phpcs:ignore ?><?php echo esc_html( $psb_d['exp_label'] ); ?></li>
		<?php endif; ?>
		<?php if ( $psb_d['edu_label'] ) : ?>
			<li><?php echo psb_icon( 'award', 'job-ico' ); // phpcs:ignore ?><?php echo esc_html( $psb_d['edu_label'] ); ?></li>
		<?php endif; ?>
	</ul>
	<?php if ( $psb_sum ) : ?>
		<p class="job-sum"><?php echo esc_html( $psb_sum ); ?></p>
	<?php endif; ?>
	<div class="job-foot">
		<span class="job-when">
			<?php
			if ( $psb_d['closed'] ) {
				echo esc_html( $psb_d['expired'] ? 'مهلت ارسال پایان یافت' : 'ظرفیت تکمیل شد' );
			} elseif ( $psb_d['deadline_label'] ) {
				echo psb_icon( 'calendar', 'job-ico' ) . esc_html( 'مهلت: ' . $psb_d['deadline_label'] ); // phpcs:ignore
			} else {
				echo psb_icon( 'calendar', 'job-ico' ) . esc_html( 'انتشار: ' . psb_jobs_jdate_words( get_post_time( 'Y-m-d', false, $psb_id ) ) ); // phpcs:ignore
			}
			?>
		</span>
		<span class="job-go" aria-hidden="true"><?php echo $psb_d['closed'] ? 'مشاهده' : 'جزئیات و ارسال درخواست'; ?><?php echo psb_icon( 'arrow', 'job-ico' ); // phpcs:ignore ?></span>
	</div>
</article>
