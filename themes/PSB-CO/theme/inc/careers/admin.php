<?php
/**
 * Careers — dashboard: job ad details box, list columns, application view (status, notes, résumé, notification
 * log + resend), menu badge, settings page «تنظیمات همکاری».
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/* =========================================================================
 * Job ads
 * ====================================================================== */

/** Meta fields of a job ad: key => array( type, label, extra ). */
function psb_jobs_ad_fields() {
	$exp = array( '' => '— مشخص نشده —', '0' => 'بدون نیاز به سابقه' );
	foreach ( array( 1, 2, 3, 4, 5, 7, 10 ) as $y ) {
		$exp[ (string) $y ] = 'حداقل ' . psb_rfq_fa( $y ) . ' سال';
	}
	return array(
		'type'     => array( 'select', 'نوع همکاری', array_merge( array( '' => '— انتخاب —' ), psb_jobs_types() ) ),
		'city'     => array( 'text', 'شهر', 'مثلاً تهران' ),
		'location' => array( 'text', 'محل کار', 'مثلاً کارخانه، دفتر مرکزی، محل پروژه‌ها' ),
		'exp'      => array( 'select', 'سابقه کار لازم', $exp ),
		'edu'      => array( 'select', 'حداقل تحصیلات', array_merge( array( '' => '— مشخص نشده —' ), psb_jobs_education( true ) ) ),
		'major'    => array( 'text', 'رشته‌های تحصیلی مرتبط', 'مثلاً برق قدرت، الکترونیک' ),
		'salary'   => array( 'text', 'حقوق (اختیاری)', 'مثلاً توافقی' ),
		'capacity' => array( 'number', 'تعداد نیرو (ظرفیت)', '' ),
		'deadline' => array( 'date', 'مهلت ارسال درخواست (شمسی)', 'مثلاً ۱۴۰۵/۱۱/۳۰ — خالی یعنی تا اطلاع بعدی' ),
		'urgent'   => array( 'check', 'استخدام فوری', 'نشان «فوری» روی کارت و قرار گرفتن در ابتدای فهرست' ),
		'closed'   => array( 'check', 'ظرفیت تکمیل شد', 'دریافت درخواست برای این آگهی متوقف می‌شود' ),
		'tasks'    => array( 'lines', 'شرح وظایف', 'هر مورد در یک خط' ),
		'reqs'     => array( 'lines', 'شرایط احراز و مهارت‌ها', 'هر مورد در یک خط' ),
		'benefits' => array( 'lines', 'مزایا و تسهیلات', 'هر مورد در یک خط؛ فقط مواردی که واقعاً ارائه می‌شود' ),
	);
}

add_action(
	'add_meta_boxes_' . PSB_JOB_CPT,
	static function () {
		add_meta_box( 'psb_job_details', 'جزئیات آگهی استخدام', 'psb_jobs_ad_box', PSB_JOB_CPT, 'normal', 'high' );
	}
);

/** Details box. */
function psb_jobs_ad_box( $post ) {
	wp_nonce_field( 'psb_job_save', 'psb_job_nonce' );
	echo '<style>.psbj-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px 18px;margin:6px 0 4px}.psbj-grid label{display:block;font-weight:600;margin-bottom:4px}.psbj-grid input[type=text],.psbj-grid input[type=number],.psbj-grid select{width:100%}.psbj-wide{grid-column:1/-1}.psbj-wide textarea{width:100%;min-height:110px}.psbj-help{color:#646970;font-size:12px;margin:3px 0 0}.psbj-note{background:#f6f7f7;border-inline-start:3px solid #D60F1A;padding:8px 12px;margin:0 0 10px}</style>';
	echo '<p class="psbj-note">موقعیت شغلی را از کادر «موقعیت‌های شغلی» در ستون کناری انتخاب کنید (یا همان‌جا موقعیت تازه بسازید). «چکیده» متن کوتاه کارت آگهی است و متن اصلی ویرایشگر، توضیح تکمیلی.</p>';
	echo '<div class="psbj-grid">';
	foreach ( psb_jobs_ad_fields() as $k => $def ) {
		list( $type, $label, $extra ) = $def;
		$name  = 'psb_job[' . $k . ']';
		$value = get_post_meta( $post->ID, '_psb_job_' . $k, true );
		$wide  = 'lines' === $type ? ' psbj-wide' : '';
		echo '<div class="psbj-field' . esc_attr( $wide ) . '">';
		if ( 'check' === $type ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( (bool) $value, true, false ) . '> ' . esc_html( $label ) . '</label><p class="psbj-help">' . esc_html( $extra ) . '</p>';
		} else {
			echo '<label for="psbj-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label>';
			if ( 'select' === $type ) {
				echo '<select id="psbj-' . esc_attr( $k ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( $extra as $ok => $ol ) {
					echo '<option value="' . esc_attr( $ok ) . '" ' . selected( (string) $value, (string) $ok, false ) . '>' . esc_html( $ol ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'lines' === $type ) {
				echo '<textarea id="psbj-' . esc_attr( $k ) . '" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( $extra ) . '">' . esc_textarea( (string) $value ) . '</textarea>';
			} elseif ( 'date' === $type ) {
				echo '<input type="text" id="psbj-' . esc_attr( $k ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ? psb_jobs_jdate( $value ) : '' ) . '" placeholder="۱۴۰۵/۱۱/۳۰" dir="ltr"><p class="psbj-help">' . esc_html( $extra ) . '</p>';
			} else {
				echo '<input type="' . ( 'number' === $type ? 'number" min="0" max="999' : 'text' ) . '" id="psbj-' . esc_attr( $k ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" placeholder="' . esc_attr( $extra ) . '"' . ( 'city' === $k ? ' list="psbj-cities"' : '' ) . ( 'location' === $k ? ' list="psbj-places"' : '' ) . '>';
			}
		}
		echo '</div>';
	}
	echo '</div>';
	echo '<datalist id="psbj-cities"><option value="تهران"></datalist>';
	$places = array( 'کارخانه', 'دفتر مرکزی', 'محل پروژه‌ها' );
	if ( function_exists( 'psb_addresses' ) ) {
		foreach ( (array) psb_addresses() as $a ) {
			if ( ! empty( $a['title'] ) ) {
				$places[] = $a['title'];
			}
		}
	}
	echo '<datalist id="psbj-places">';
	foreach ( array_unique( $places ) as $pl ) {
		echo '<option value="' . esc_attr( $pl ) . '">';
	}
	echo '</datalist>';
}

add_action(
	'save_post_' . PSB_JOB_CPT,
	static function ( $post_id ) {
		if ( ! isset( $_POST['psb_job_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['psb_job_nonce'] ), 'psb_job_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['psb_job'] ) && is_array( $_POST['psb_job'] ) ? wp_unslash( $_POST['psb_job'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( psb_jobs_ad_fields() as $k => $def ) {
			$type = $def[0];
			$raw  = isset( $in[ $k ] ) ? $in[ $k ] : '';
			switch ( $type ) {
				case 'check':
					$v = $raw ? 1 : 0;
					break;
				case 'select':
					$v = array_key_exists( (string) $raw, $def[2] ) ? (string) $raw : '';
					break;
				case 'number':
					$v = '' === trim( (string) $raw ) ? '' : absint( psb_rfq_latin( $raw ) );
					break;
				case 'date':
					$v = psb_jobs_parse_date( $raw );
					break;
				case 'lines':
					$v = sanitize_textarea_field( (string) $raw );
					break;
				default:
					$v = sanitize_text_field( (string) $raw );
			}
			if ( '' === $v || 0 === $v && 'check' === $type ) {
				delete_post_meta( $post_id, '_psb_job_' . $k );
			} else {
				update_post_meta( $post_id, '_psb_job_' . $k, $v );
			}
		}
		delete_transient( 'psb_jobs_open_count' );
	}
);

/** Job list columns. */
add_filter(
	'manage_' . PSB_JOB_CPT . '_posts_columns',
	static function ( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['psbj_meta']   = 'نوع / محل';
				$new['psbj_state']  = 'وضعیت';
				$new['psbj_apps']   = 'درخواست‌ها';
			}
		}
		return $new;
	}
);
add_action(
	'manage_' . PSB_JOB_CPT . '_posts_custom_column',
	static function ( $col, $post_id ) {
		$d = psb_job_data( $post_id );
		if ( 'psbj_meta' === $col ) {
			echo esc_html( implode( ' · ', array_filter( array( $d['type_label'], psb_job_place( $d ) ) ) ) );
		} elseif ( 'psbj_state' === $col ) {
			if ( $d['closed'] ) {
				echo '<span style="color:#646970">' . esc_html( $d['expired'] ? 'مهلت تمام شد' : ( 'publish' === get_post_status( $post_id ) ? 'تکمیل ظرفیت' : 'منتشر نشده' ) ) . '</span>';
			} else {
				echo '<strong style="color:#15803D">فعال</strong>' . ( $d['urgent'] ? ' · <strong style="color:#D60F1A">فوری</strong>' : '' );
			}
			if ( $d['deadline'] ) {
				echo '<br><small>مهلت: ' . esc_html( psb_jobs_jdate( $d['deadline'] ) ) . '</small>';
			}
		} elseif ( 'psbj_apps' === $col ) {
			$n = count(
				get_posts(
					array(
						'post_type'      => PSB_JOB_APP,
						'post_status'    => 'any',
						'posts_per_page' => 500,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'meta_key'       => '_psb_job_app_job', // phpcs:ignore
						'meta_value'     => (int) $post_id, // phpcs:ignore
					)
				)
			);
			echo $n ? '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . PSB_JOB_APP . '&psb_job=' . (int) $post_id ) ) . '">' . esc_html( psb_rfq_fa( $n ) ) . '</a>' : '—';
		}
	},
	10,
	2
);

/* =========================================================================
 * Applications
 * ====================================================================== */

/** Count of new applications (menu badge), cached. */
function psb_jobs_new_count() {
	$n = get_transient( 'psb_jobs_new_count' );
	if ( false === $n ) {
		global $wpdb;
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = %s AND p.post_status = 'publish' AND m.meta_key = '_psb_job_app_status' AND m.meta_value = 'new'", PSB_JOB_APP ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		set_transient( 'psb_jobs_new_count', $n, HOUR_IN_SECONDS );
	}
	return (int) $n;
}

add_action(
	'admin_menu',
	static function () {
		global $menu, $submenu;
		$n = current_user_can( PSB_JOBS_CAP ) ? psb_jobs_new_count() : 0;
		if ( $n ) {
			$badge = ' <span class="awaiting-mod"><span class="pending-count">' . (int) $n . '</span></span>';
			foreach ( (array) $menu as $i => $item ) {
				if ( isset( $item[2] ) && 'edit.php?post_type=' . PSB_JOB_CPT === $item[2] ) {
					$menu[ $i ][0] .= $badge; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				}
			}
			foreach ( (array) ( $submenu[ 'edit.php?post_type=' . PSB_JOB_CPT ] ?? array() ) as $i => $item ) {
				if ( isset( $item[2] ) && 'edit.php?post_type=' . PSB_JOB_APP === $item[2] ) {
					$submenu[ 'edit.php?post_type=' . PSB_JOB_CPT ][ $i ][0] .= $badge; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				}
			}
		}
		add_submenu_page( 'edit.php?post_type=' . PSB_JOB_CPT, 'تنظیمات همکاری با ما', 'تنظیمات', 'manage_options', 'psb-jobs-settings', 'psb_jobs_settings_page' );
	},
	99
);

add_filter(
	'manage_' . PSB_JOB_APP . '_posts_columns',
	static function () {
		return array(
			'cb'          => '<input type="checkbox">',
			'title'       => 'متقاضی',
			'psbj_code'   => 'کد پیگیری',
			'psbj_pos'    => 'موقعیت',
			'psbj_mobile' => 'موبایل',
			'psbj_info'   => 'سابقه / تحصیلات',
			'psbj_file'   => 'رزومه',
			'psbj_status' => 'وضعیت',
			'date'        => 'تاریخ',
		);
	}
);
add_action(
	'manage_' . PSB_JOB_APP . '_posts_custom_column',
	static function ( $col, $post_id ) {
		$d = psb_job_app_get( $post_id );
		$f = $d['fields'];
		switch ( $col ) {
			case 'psbj_code':
				echo '<code>' . esc_html( $d['code'] ) . '</code>';
				break;
			case 'psbj_pos':
				echo esc_html( $d['position'] ) . ( $d['job'] ? '<br><small>آگهی: ' . esc_html( $d['job_title'] ) . '</small>' : '<br><small>درخواست عمومی</small>' );
				break;
			case 'psbj_mobile':
				echo '<a href="tel:' . esc_attr( $f['mobile'] ?? '' ) . '" dir="ltr">' . esc_html( $f['mobile'] ?? '' ) . '</a>' . ( ! empty( $f['city'] ) ? '<br><small>' . esc_html( $f['city'] ) . '</small>' : '' );
				break;
			case 'psbj_info':
				echo esc_html( psb_jobs_field_value( 'exp', $f['exp'] ?? '' ) ) . '<br><small>' . esc_html( trim( psb_jobs_field_value( 'education', $f['education'] ?? '' ) . ' ' . ( $f['major'] ?? '' ) ) ) . '</small>';
				break;
			case 'psbj_file':
				echo ! empty( $d['files'] ) ? '<a href="' . esc_url( psb_job_app_file_url( $post_id, 0 ) ) . '">دانلود</a>' : '—';
				break;
			case 'psbj_status':
				$s = psb_job_app_status( $post_id );
				$c = array( 'new' => '#D60F1A', 'interview' => '#1d4ed8', 'hired' => '#15803D', 'rejected' => '#646970' );
				echo '<strong style="color:' . esc_attr( $c[ $s ] ?? '#14171C' ) . '">' . esc_html( psb_jobs_app_statuses()[ $s ] ) . '</strong>';
				break;
		}
	},
	10,
	2
);

/** Filters: status + job. */
add_action(
	'restrict_manage_posts',
	static function ( $post_type ) {
		if ( PSB_JOB_APP !== $post_type ) {
			return;
		}
		$cur = isset( $_GET['psb_status'] ) ? sanitize_key( $_GET['psb_status'] ) : ''; // phpcs:ignore
		echo '<select name="psb_status"><option value="">همه وضعیت‌ها</option>';
		foreach ( psb_jobs_app_statuses() as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $cur, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select>';
		$job  = isset( $_GET['psb_job'] ) ? absint( $_GET['psb_job'] ) : 0; // phpcs:ignore
		$jobs = get_posts( array( 'post_type' => PSB_JOB_CPT, 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => 100, 'no_found_rows' => true ) );
		echo '<select name="psb_job"><option value="">همه آگهی‌ها</option><option value="-1" ' . selected( isset( $_GET['psb_job'] ) && '-1' === $_GET['psb_job'], true, false ) . '>درخواست‌های عمومی</option>'; // phpcs:ignore
		foreach ( $jobs as $j ) {
			echo '<option value="' . (int) $j->ID . '" ' . selected( $job, $j->ID, false ) . '>' . esc_html( $j->post_title ) . '</option>';
		}
		echo '</select>';
	}
);
add_action(
	'pre_get_posts',
	static function ( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || PSB_JOB_APP !== $q->get( 'post_type' ) ) {
			return;
		}
		$mq = array();
		if ( ! empty( $_GET['psb_status'] ) ) { // phpcs:ignore
			$mq[] = array( 'key' => '_psb_job_app_status', 'value' => sanitize_key( $_GET['psb_status'] ) ); // phpcs:ignore
		}
		if ( isset( $_GET['psb_job'] ) && '' !== $_GET['psb_job'] ) { // phpcs:ignore
			$job  = (int) $_GET['psb_job']; // phpcs:ignore
			$mq[] = array( 'key' => '_psb_job_app_job', 'value' => max( 0, $job ), 'type' => 'NUMERIC' );
		}
		if ( $mq ) {
			$q->set( 'meta_query', $mq );
		}
	}
);
// Admin search looks in the excerpt index (code, mobile, name, position, city) — the default search already covers excerpt.

add_filter(
	'post_row_actions',
	static function ( $actions, $post ) {
		if ( PSB_JOB_APP === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
		}
		return $actions;
	},
	10,
	2
);

/** Detail screen. */
add_action(
	'add_meta_boxes_' . PSB_JOB_APP,
	static function () {
		remove_meta_box( 'submitdiv', PSB_JOB_APP, 'side' );
		remove_meta_box( 'slugdiv', PSB_JOB_APP, 'normal' );
		add_meta_box( 'psbj_app_info', 'مشخصات متقاضی', 'psb_jobs_app_info_box', PSB_JOB_APP, 'normal', 'high' );
		add_meta_box( 'psbj_app_status', 'وضعیت و یادداشت', 'psb_jobs_app_status_box', PSB_JOB_APP, 'side', 'high' );
		add_meta_box( 'psbj_app_log', 'وضعیت ارسال اعلان‌ها', 'psb_jobs_app_log_box', PSB_JOB_APP, 'side', 'default' );
	}
);

/** Info table. */
function psb_jobs_app_info_box( $post ) {
	$d = psb_job_app_get( $post->ID );
	$f = $d['fields'];
	echo '<style>.psbj-t{width:100%;border-collapse:collapse}.psbj-t th,.psbj-t td{padding:8px 10px;border-bottom:1px solid #f0f0f1;text-align:right;vertical-align:top}.psbj-t th{width:190px;color:#50575e;font-weight:600}#titlediv #title{pointer-events:none;background:#f6f7f7}</style>';
	echo '<table class="psbj-t"><tbody>';
	echo '<tr><th>کد پیگیری</th><td><code>' . esc_html( $d['code'] ) . '</code></td></tr>';
	echo '<tr><th>موقعیت شغلی</th><td><strong>' . esc_html( $d['position'] ) . '</strong></td></tr>';
	if ( $d['job'] ) {
		echo '<tr><th>آگهی</th><td><a href="' . esc_url( get_edit_post_link( $d['job'] ) ) . '">' . esc_html( $d['job_title'] ) . '</a></td></tr>';
	}
	foreach ( psb_jobs_field_labels() as $k => $label ) {
		if ( empty( $f[ $k ] ) ) {
			continue;
		}
		$v = psb_jobs_field_value( $k, $f[ $k ] );
		if ( 'mobile' === $k ) {
			$cell = '<a href="tel:' . esc_attr( $v ) . '" dir="ltr">' . esc_html( $v ) . '</a>';
		} elseif ( 'email' === $k ) {
			$cell = '<a href="mailto:' . esc_attr( $v ) . '" dir="ltr">' . esc_html( $v ) . '</a>';
		} elseif ( 'link' === $k ) {
			$cell = '<a href="' . esc_url( $v ) . '" target="_blank" rel="noopener noreferrer" dir="ltr">' . esc_html( $v ) . '</a>';
		} else {
			$cell = nl2br( esc_html( $v ) );
		}
		echo '<tr><th>' . esc_html( $label ) . '</th><td>' . $cell . '</td></tr>'; // phpcs:ignore
	}
	echo '<tr><th>رزومه</th><td>';
	if ( $d['files'] ) {
		foreach ( $d['files'] as $i => $file ) {
			echo '<a class="button" href="' . esc_url( psb_job_app_file_url( $post->ID, $i ) ) . '">دانلود ' . esc_html( $file['name'] ) . '</a> <small>(' . esc_html( psb_rfq_size( $file['size'] ) ) . ')</small>';
		}
	} else {
		echo '—';
	}
	echo '</td></tr>';
	if ( ! empty( $d['source']['page'] ) ) {
		echo '<tr><th>صفحه ارسال</th><td dir="ltr" style="text-align:left"><small>' . esc_html( $d['source']['page'] ) . '</small></td></tr>';
	}
	echo '<tr><th>تاریخ ثبت</th><td>' . esc_html( psb_rfq_jdate( get_post_time( 'U', true, $post ) ) ) . '</td></tr>';
	echo '</tbody></table>';
}

/** Status + notes + save. */
function psb_jobs_app_status_box( $post ) {
	wp_nonce_field( 'psb_job_app_save', 'psb_job_app_nonce' );
	$s = psb_job_app_status( $post->ID );
	echo '<p><label for="psbj-status"><strong>وضعیت</strong></label><br><select id="psbj-status" name="psbj_status" style="width:100%">';
	foreach ( psb_jobs_app_statuses() as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '" ' . selected( $s, $k, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select></p>';
	$notes = get_post_meta( $post->ID, '_psb_job_app_notes', true );
	if ( is_array( $notes ) && $notes ) {
		echo '<div style="max-height:220px;overflow:auto;margin-bottom:8px">';
		foreach ( array_reverse( $notes ) as $n ) {
			echo '<div style="background:#f6f7f7;padding:6px 8px;margin-bottom:6px;border-radius:4px"><small style="color:#646970">' . esc_html( $n['u'] . ' — ' . psb_rfq_jdate( $n['t'] ) ) . '</small><br>' . nl2br( esc_html( $n['m'] ) ) . '</div>';
		}
		echo '</div>';
	}
	echo '<p><label for="psbj-note"><strong>یادداشت داخلی</strong></label><textarea id="psbj-note" name="psbj_note" rows="3" style="width:100%" placeholder="مثلاً نتیجه تماس یا زمان مصاحبه"></textarea></p>';
	echo '<p><button type="submit" class="button button-primary button-large" style="width:100%">ذخیره</button></p>';
	echo '<p><a class="submitdelete" style="color:#b32d2e" href="' . esc_url( get_delete_post_link( $post->ID ) ) . '">انتقال به زباله‌دان</a></p>';
}

add_action(
	'save_post_' . PSB_JOB_APP,
	static function ( $post_id ) {
		if ( ! isset( $_POST['psb_job_app_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['psb_job_app_nonce'] ), 'psb_job_app_save' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$s = isset( $_POST['psbj_status'] ) ? sanitize_key( $_POST['psbj_status'] ) : '';
		if ( isset( psb_jobs_app_statuses()[ $s ] ) ) {
			update_post_meta( $post_id, '_psb_job_app_status', $s );
		}
		$note = isset( $_POST['psbj_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['psbj_note'] ) ) : '';
		if ( '' !== trim( $note ) ) {
			$notes   = get_post_meta( $post_id, '_psb_job_app_notes', true );
			$notes   = is_array( $notes ) ? $notes : array();
			$notes[] = array( 'u' => wp_get_current_user()->display_name, 't' => time(), 'm' => mb_substr( $note, 0, 2000 ) );
			update_post_meta( $post_id, '_psb_job_app_notes', $notes );
		}
		delete_transient( 'psb_jobs_new_count' );
	}
);

/** Notification log + resend. */
function psb_jobs_app_log_box( $post ) {
	$log = get_post_meta( $post->ID, '_psb_job_app_log', true );
	$log = is_array( $log ) ? $log : array();
	if ( ! $log ) {
		echo '<p>هنوز اعلانی ارسال نشده است' . ( psb_jobs_enabled_channels() ? ' (در صف ارسال).' : '؛ هیچ کانالی فعال نیست.' ) . '</p>';
	}
	foreach ( $log as $ch => $r ) {
		echo '<p style="margin:0 0 8px"><strong style="color:' . ( $r['ok'] ? '#15803D' : '#b32d2e' ) . '">' . ( $r['ok'] ? '✓' : '✕' ) . ' ' . esc_html( psb_jobs_channel_labels()[ $ch ] ?? $ch ) . '</strong><br><small>' . esc_html( $r['msg'] ) . '</small></p>';
	}
	foreach ( psb_jobs_channel_labels() as $ch => $label ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=psb_job_resend&post=' . $post->ID . '&ch=' . $ch ), 'psb_job_resend_' . $post->ID );
		echo '<a class="button button-small" style="margin:2px" href="' . esc_url( $url ) . '">ارسال مجدد: ' . esc_html( $label ) . '</a>';
	}
}

add_action(
	'admin_post_psb_job_resend',
	static function () {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$ch      = isset( $_GET['ch'] ) ? sanitize_key( $_GET['ch'] ) : '';
		check_admin_referer( 'psb_job_resend_' . $post_id );
		if ( ! $post_id || PSB_JOB_APP !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! isset( psb_jobs_channel_labels()[ $ch ] ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		psb_jobs_dispatch( $post_id, $ch, true );
		wp_safe_redirect( psb_job_app_edit_url( $post_id ) );
		exit;
	}
);

/* =========================================================================
 * Settings
 * ====================================================================== */

add_action(
	'admin_post_psb_jobs_settings',
	static function () {
		check_admin_referer( 'psb_jobs_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		$in  = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore
		$def = psb_jobs_default_settings();
		$out = array();
		foreach ( $def as $k => $v ) {
			if ( is_int( $v ) ) {
				$out[ $k ] = in_array( $k, array( 'max_mb' ), true ) ? max( 1, min( 20, absint( $in[ $k ] ?? $v ) ) ) : ( empty( $in[ $k ] ) ? 0 : 1 );
			} elseif ( in_array( $k, array( 'title' ), true ) ) {
				$out[ $k ] = sanitize_text_field( $in[ $k ] ?? '' );
			} else {
				$out[ $k ] = sanitize_textarea_field( $in[ $k ] ?? '' );
			}
		}
		update_option( 'psb_jobs_settings', $out, false );
		$msg = 'saved';
		if ( ! empty( $_POST['test'] ) && isset( psb_jobs_channel_labels()[ sanitize_key( $_POST['test'] ) ] ) ) {
			psb_jobs_settings( true );
			$r   = psb_jobs_test_channel( sanitize_key( $_POST['test'] ) );
			$msg = ( $r[0] ? 'ok:' : 'fail:' ) . $r[1];
		}
		set_transient( 'psb_jobs_settings_msg_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . PSB_JOB_CPT . '&page=psb-jobs-settings' ) );
		exit;
	}
);

/** Settings screen. */
function psb_jobs_settings_page() {
	$s   = psb_jobs_settings( true );
	$msg = get_transient( 'psb_jobs_settings_msg_' . get_current_user_id() );
	delete_transient( 'psb_jobs_settings_msg_' . get_current_user_id() );
	$rfq = psb_rfq_channels();
	echo '<div class="wrap"><h1>تنظیمات همکاری با ما</h1>';
	if ( $msg ) {
		$ok = 'saved' === $msg || 0 === strpos( $msg, 'ok:' );
		echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . '"><p>' . esc_html( 'saved' === $msg ? 'ذخیره شد.' : preg_replace( '/^(ok|fail):/', '', $msg ) ) . '</p></div>';
	}
	echo '<p>صفحه عمومی: <a href="' . esc_url( psb_careers_url() ) . '" target="_blank">' . esc_html( urldecode( psb_careers_url() ) ) . '</a> · آگهی‌ها در «همکاری با ما ← آگهی‌های استخدام» و فهرست موقعیت‌ها در «موقعیت‌های شغلی» ویرایش می‌شوند.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="psb_jobs_settings">';
	wp_nonce_field( 'psb_jobs_settings' );
	$row = static function ( $label, $html, $help = '' ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $html . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>'; // phpcs:ignore
	};
	$ta = static function ( $k, $rows = 3 ) use ( $s ) {
		return '<textarea name="s[' . esc_attr( $k ) . ']" rows="' . (int) $rows . '" class="large-text">' . esc_textarea( $s[ $k ] ) . '</textarea>';
	};
	$cb = static function ( $k, $label ) use ( $s ) {
		return '<label><input type="checkbox" name="s[' . esc_attr( $k ) . ']" value="1" ' . checked( (bool) $s[ $k ], true, false ) . '> ' . esc_html( $label ) . '</label>';
	};
	echo '<h2>اعلان درخواست‌های جدید</h2><table class="form-table" role="presentation">';
	$row( 'ایمیل', $cb( 'email_on', 'ارسال ایمیل (با رزومه پیوست)' ) . '<br><textarea name="s[email_to]" rows="2" class="large-text" dir="ltr" placeholder="hr@psb.co.ir">' . esc_textarea( $s['email_to'] ) . '</textarea>', 'هر ایمیل در یک خط. خالی = گیرندگان ایمیل استعلام‌ها (' . implode( '، ', psb_jobs_email_to() ) . ').' );
	$row( 'بله', $cb( 'bale_on', 'ارسال به بله' ) . '<br><textarea name="s[bale_chats]" rows="2" class="large-text" dir="ltr" placeholder="Chat ID">' . esc_textarea( $s['bale_chats'] ) . '</textarea>', 'از همان ربات بله استعلام‌ها استفاده می‌شود' . ( empty( $rfq['bale']['token'] ) ? ' (توکن هنوز وارد نشده است: استعلام‌ها ← اتصال بات‌ها)' : '' ) . '. Chat ID گروه یا کانال واحد منابع انسانی را وارد کنید؛ خالی = همان چت‌های استعلام.' );
	$row( 'تلگرام', $cb( 'tg_on', 'ارسال به تلگرام' ) . '<br><textarea name="s[tg_chats]" rows="2" class="large-text" dir="ltr" placeholder="Chat ID">' . esc_textarea( $s['tg_chats'] ) . '</textarea>', 'از همان ربات تلگرام استعلام‌ها استفاده می‌شود' . ( empty( $rfq['telegram']['token'] ) ? ' (توکن هنوز وارد نشده است)' : '' ) . '؛ خالی = همان چت‌های استعلام.' );
	$row( 'فایل رزومه', $cb( 'send_resume', 'فایل رزومه در بله و تلگرام هم ارسال شود' ) . '<br><label>حداکثر حجم رزومه: <input type="number" min="1" max="20" name="s[max_mb]" value="' . (int) $s['max_mb'] . '" class="small-text"> مگابایت</label>' );
	echo '</table>';
	echo '<h2>متن صفحه</h2><table class="form-table" role="presentation">';
	$row( 'عنوان صفحه', '<input type="text" name="s[title]" value="' . esc_attr( $s['title'] ) . '" class="large-text">' );
	$row( 'متن معرفی', $ta( 'lead', 3 ) );
	$row( 'چرا پارس سوئیچ بورد', $ta( 'why', 5 ), 'هر مورد در یک خط: «عنوان | توضیح». فقط ادعاهای واقعی و قابل اثبات.' );
	$row( 'مراحل جذب', $ta( 'steps', 5 ), 'هر مرحله در یک خط: «عنوان | توضیح».' );
	$row( 'وقتی آگهی فعالی نیست', $ta( 'empty', 2 ) );
	$row( 'پیام پس از ثبت', $ta( 'success', 2 ) );
	$row( 'متن حریم خصوصی فرم', $ta( 'privacy', 2 ) );
	$row( 'آگهی‌های بسته', $cb( 'show_closed', 'آگهی‌های تکمیل‌ظرفیت یا منقضی با نشان «بسته شد» در صفحه بمانند' ) );
	echo '</table><p class="submit"><button class="button button-primary">ذخیره تنظیمات</button> ';
	foreach ( psb_jobs_channel_labels() as $ch => $label ) {
		echo '<button class="button" name="test" value="' . esc_attr( $ch ) . '">ذخیره و ارسال پیام تست: ' . esc_html( $label ) . '</button> ';
	}
	echo '</p></form></div>';
}
