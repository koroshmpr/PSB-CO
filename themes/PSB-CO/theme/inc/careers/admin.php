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
			update_post_meta( $post_id, '_psb_job_app_notes', wp_slash( $notes ) );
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
		} elseif ( ! empty( $_POST['find'] ) && in_array( $_POST['find'], array( 'bale', 'telegram' ), true ) ) {
			// Chat IDs the RFQ bot has seen (to connect an HR group).
			$ch  = sanitize_key( $_POST['find'] );
			$cfg = psb_rfq_channels()[ $ch ] ?? array();
			psb_rfq_reset_breaker( psb_rfq_channel_url( $ch ) );
			$r   = psb_rfq_bot_updates( $ch, $cfg );
			$msg = ( $r[0] ? 'ok:' : 'fail:' ) . $r[1];
		}
		set_transient( 'psb_jobs_settings_msg_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . PSB_JOB_CPT . '&page=psb-jobs-settings' ) );
		exit;
	}
);

/** Settings screen. */
function psb_jobs_settings_page() {
	$s     = psb_jobs_settings( true );
	$msg   = get_transient( 'psb_jobs_settings_msg_' . get_current_user_id() );
	delete_transient( 'psb_jobs_settings_msg_' . get_current_user_id() );
	$rfq   = psb_rfq_channels();
	$n     = 'psb_ui_n';
	$apps  = admin_url( 'edit.php?post_type=' . PSB_JOB_APP );
	$ads   = admin_url( 'edit.php?post_type=' . PSB_JOB_CPT );
	$bots  = function_exists( 'psb_rfq_settings_url' ) ? psb_rfq_settings_url( 'psb-rfq-channels' ) : admin_url();
	$on    = psb_jobs_enabled_channels();
	$names = psb_jobs_channel_labels();
	$ta    = static function ( $k, $rows = 3, $ltr = false, $ph = '' ) use ( $s ) {
		return '<textarea name="s[' . esc_attr( $k ) . ']" rows="' . (int) $rows . '" class="w-full"' . ( $ltr ? ' dir="ltr"' : '' ) . ( $ph ? ' placeholder="' . esc_attr( $ph ) . '"' : '' ) . '>' . esc_textarea( $s[ $k ] ) . '</textarea>';
	};
	$cb    = static function ( $k, $label, $help = '' ) use ( $s ) {
		return '<div class="psb-ui-checks"><label><input type="checkbox" name="s[' . esc_attr( $k ) . ']" value="1" ' . checked( (bool) $s[ $k ], true, false ) . '><span>' . esc_html( $label ) . ( $help ? '<small>' . esc_html( $help ) . '</small>' : '' ) . '</span></label></div>';
	};

	psb_ui_open(
		'تنظیمات همکاری با ما',
		'صفحه «همکاری با ما» سایت آگهی‌های استخدام را نشان می‌دهد و فرم ارسال رزومه دارد. اینجا مشخص می‌کنید رزومه‌ها به کجا اطلاع داده شوند و متن‌های صفحه چه باشد. آگهی‌ها در «آگهی‌های استخدام» و فهرست موقعیت‌ها در «موقعیت‌های شغلی» ویرایش می‌شوند.',
		'<a class="button" href="' . esc_url( psb_careers_url() ) . '" target="_blank" rel="noopener">' . psb_ui_icon( 'external' ) . 'دیدن صفحه</a><a class="button" href="' . esc_url( admin_url( 'post-new.php?post_type=' . PSB_JOB_CPT ) ) . '">+ آگهی تازه</a>'
	);
	if ( $msg ) {
		$ok = 'saved' === $msg || 0 === strpos( $msg, 'ok:' );
		echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( 'saved' === $msg ? 'ذخیره شد.' : preg_replace( '/^(ok|fail):/', '', $msg ) ) . '</p></div>';
	}

	$new = function_exists( 'psb_jobs_new_count' ) ? psb_jobs_new_count() : 0;
	psb_ui_tiles(
		array(
			array( 'آگهی‌های باز', $n( function_exists( 'psb_jobs_open_count' ) ? psb_jobs_open_count() : 0 ), null, 'در صفحه عمومی نمایش داده می‌شوند', $ads ),
			array( 'درخواست‌های بررسی‌نشده', $n( $new ), $new ? 'warn' : 'ok', $new ? 'در «درخواست‌ها» منتظر بررسی' : 'همه بررسی شده‌اند', $apps ),
			array( 'اعلان رزومه‌ها', $on ? $n( count( $on ) ) . ' مسیر روشن' : 'خاموش', $on ? 'ok' : 'warn', $on ? implode( '، ', array_map( static function ( $c ) use ( $names ) {
				return $names[ $c ];
			}, $on ) ) : 'رزومه‌ها فقط در پیشخوان دیده می‌شوند', '#jobs-notify' ),
		)
	);
	psb_ui_steps(
		array(
			array( 'متقاضی فرم را پر می‌کند', 'برای یک آگهی یا موقعیت شغلی، همراه فایل رزومه (PDF، Word یا تصویر).' ),
			array( 'همیشه در پیشخوان ذخیره می‌شود', 'در «همکاری با ما ← درخواست‌ها» با رزومه، وضعیت و یادداشت داخلی.' ),
			array( 'منابع انسانی باخبر می‌شود', 'ایمیل (با رزومه پیوست) و پیام بله / تلگرام به گروهی که در بخش ۱ مشخص می‌کنید.' ),
			array( 'پیگیری', 'وضعیت درخواست را در پیشخوان تغییر دهید (بررسی، مصاحبه، پذیرفته…) و یادداشت بگذارید.' ),
		)
	);

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="psb_jobs_settings">';
	wp_nonce_field( 'psb_jobs_settings' );
	echo '<button type="submit" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" tabindex="-1" aria-hidden="true">ذخیره</button>';
	echo '<div class="psb-ui-layout"><div class="psb-ui-main">';

	/* 1 — Where résumés go */
	psb_ui_card_open( 1, 'رزومه‌ها کجا ارسال شوند؟', 'هر رزومه <b>همیشه</b> در پیشخوان ذخیره می‌شود. علاوه بر آن، هر مسیری که روشن کنید یک اعلان با خلاصه درخواست (و در صورت تمایل خود فایل رزومه) دریافت می‌کند. پیشنهاد: ایمیل منابع انسانی + یک گروه جداگانه «رزومه‌ها» در بله.', 'jobs-notify' );
	$fallback_mail = array_filter( psb_rfq_lines( $rfq['email']['to'] ?? '' ), 'is_email' );
	echo '<div class="psb-ui-grid2">';
	// E-mail.
	echo '<div class="psb-ui-panel"><h3><span>ایمیل</span>' . psb_ui_switch( 's[email_on]', $s['email_on'], 'روشن' ) . '</h3>'; // phpcs:ignore
	echo $ta( 'email_to', 2, true, 'hr@psb.co.ir' ); // phpcs:ignore
	echo '<span class="psb-ui-help">هر ایمیل در یک خط؛ رزومه پیوست می‌شود. اکنون به: <b dir="ltr">' . esc_html( implode( '، ', psb_jobs_email_to() ) ) . '</b>' . ( '' === trim( $s['email_to'] ) ? ( $fallback_mail ? ' (گیرندگان ایمیل استعلام‌ها)' : ' (ایمیل مدیر سایت)' ) : '' ) . '</span>';
	echo '<div class="psb-ui-inline" style="margin-top:8px"><button class="button" name="test" value="email">ذخیره و ارسال تست</button></div></div>';
	// Bots.
	foreach ( array( 'bale' => array( 'بله', 'bale_on', 'bale_chats' ), 'telegram' => array( 'تلگرام', 'tg_on', 'tg_chats' ) ) as $ch => $m ) {
		$has_tok = ! empty( $rfq[ $ch ]['token'] );
		$eff     = psb_rfq_lines( psb_jobs_bot_cfg( $ch )['chats'] ?? '' );
		echo '<div class="psb-ui-panel"><h3><span>' . esc_html( $m[0] ) . ( $has_tok ? '' : ' ' . psb_ui_pill( 'ربات وصل نیست', 'bad' ) ) . '</span>' . psb_ui_switch( 's[' . $m[1] . ']', $s[ $m[1] ], 'روشن' ) . '</h3>'; // phpcs:ignore
		echo $ta( $m[2], 2, true, 'Chat ID گروه منابع انسانی' ); // phpcs:ignore
		echo '<span class="psb-ui-help">' . ( $has_tok ? 'با همان ربات ' . esc_html( $m[0] ) . ' استعلام‌ها ارسال می‌شود. ' : 'ابتدا توکن ربات را در <a href="' . esc_url( $bots ) . '">اتصال بات‌ها</a> وارد کنید. ' )
			. ( '' === trim( $s[ $m[2] ] ) ? '<b>خالی = همان گروه استعلام‌های فروش</b> (' . esc_html( $n( count( $eff ) ) ) . ' چت).' : 'اکنون به ' . esc_html( $n( count( $eff ) ) ) . ' چت.' ) . '</span>';
		echo '<div class="psb-ui-inline" style="margin-top:8px"><button class="button" name="test" value="' . esc_attr( $ch ) . '">ذخیره و ارسال تست</button><button class="button" name="find" value="' . esc_attr( $ch ) . '">پیدا کردن Chat ID</button></div></div>';
	}
	echo '</div>';
	echo '<details class="psb-ui-how"><summary>راه‌اندازی پیشنهادی: گروه «رزومه‌ها» در بله (۵ دقیقه)</summary><ol>'
		. '<li>در بله یک گروه تازه بسازید، مثلاً «رزومه‌ها — پارس سوئیچ بورد»، و افراد منابع انسانی را عضو کنید.</li>'
		. '<li>ربات بله استعلام‌ها را به گروه اضافه کنید (همان رباتی که درخواست‌های استعلام را می‌فرستد) و آن را ادمین کنید.</li>'
		. '<li>یک پیام کوتاه، مثلاً «سلام»، در گروه بفرستید.</li>'
		. '<li>اینجا در کادر بله، «پیدا کردن Chat ID» را بزنید. شناسه گروه (عددی که معمولاً با منفی شروع می‌شود) در پیام بالای صفحه نمایش داده می‌شود.</li>'
		. '<li>آن عدد را در کادر بله بنویسید، کلید را روشن کنید و «ذخیره و ارسال تست» را بزنید. اگر پیام آزمایشی در گروه آمد، کار تمام است.</li>'
		. '<li>اگر کادر خالی بماند، رزومه‌ها در همان گروه درخواست‌های فروش ارسال می‌شوند؛ پیشنهاد نمی‌شود، چون اطلاعات متقاضیان شخصی است.</li></ol></details>';
	psb_ui_field( 'فایل رزومه', $cb( 'send_resume', 'خود فایل رزومه هم در بله و تلگرام ارسال شود', 'خاموش = فقط خلاصه درخواست؛ فایل از پیشخوان دانلود می‌شود.' ) . '<div class="psb-ui-inline">حداکثر حجم رزومه: <input type="number" min="1" max="20" name="s[max_mb]" value="' . (int) $s['max_mb'] . '"> مگابایت</div>' );
	psb_ui_card_close();

	/* 2 — Page text */
	psb_ui_card_open( 2, 'متن صفحه همکاری با ما', 'متن‌هایی که بازدیدکننده در صفحه عمومی می‌بیند. فقط ادعاهای واقعی و قابل اثبات بنویسید.', 'jobs-text' );
	psb_ui_field( 'عنوان صفحه', '<input type="text" name="s[title]" value="' . esc_attr( $s['title'] ) . '" class="w-full">' );
	psb_ui_field( 'متن معرفی', $ta( 'lead', 3 ), 'زیر عنوان صفحه.' );
	psb_ui_field( 'چرا پارس سوئیچ بورد', $ta( 'why', 5 ), 'هر مورد در یک خط: <code>عنوان | توضیح</code>' );
	psb_ui_field( 'مراحل جذب', $ta( 'steps', 5 ), 'هر مرحله در یک خط: <code>عنوان | توضیح</code>' );
	psb_ui_field( 'وقتی آگهی فعالی نیست', $ta( 'empty', 2 ) );
	psb_ui_field( 'پیام پس از ارسال', $ta( 'success', 2 ), 'متقاضی پس از ثبت فرم این پیام را می‌بیند.' );
	psb_ui_field( 'متن حریم خصوصی فرم', $ta( 'privacy', 2 ) );
	psb_ui_card_close();

	/* 3 — Ads */
	psb_ui_card_open( 3, 'نمایش آگهی‌ها', 'آگهی پس از رسیدن به تاریخ پایان یا با علامت «تکمیل ظرفیت» بسته می‌شود.', 'jobs-ads' );
	psb_ui_field( 'آگهی‌های بسته', $cb( 'show_closed', 'آگهی‌های بسته با نشان «بسته شد» در صفحه بمانند', 'خاموش = آگهی بسته از صفحه حذف می‌شود ولی در پیشخوان می‌ماند.' ) );
	psb_ui_card_close();

	echo '</div><aside class="psb-ui-side"><div class="psb-ui-box psb-ui-save"><button type="submit" class="button button-primary">ذخیره تنظیمات</button></div>';
	psb_ui_nav(
		array(
			array( 'jobs-notify', 'رزومه‌ها کجا ارسال شوند؟', $on ? 'ok' : 'warn' ),
			array( 'jobs-text', 'متن صفحه' ),
			array( 'jobs-ads', 'نمایش آگهی‌ها' ),
		)
	);
	echo '<div class="psb-ui-box"><h2>بخش‌های دیگر</h2><ul class="psb-ui-links">'
		. '<li><a href="' . esc_url( $apps ) . '">درخواست‌ها و رزومه‌های رسیده</a></li>'
		. '<li><a href="' . esc_url( $ads ) . '">آگهی‌های استخدام</a></li>'
		. '<li><a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=psb_job_position&post_type=' . PSB_JOB_CPT ) ) . '">موقعیت‌های شغلی</a></li>'
		. '<li><a href="' . esc_url( $bots ) . '">اتصال بات‌ها (توکن بله و تلگرام)</a></li>'
		. '</ul></div></aside></div></form>';
	psb_ui_close();
}
