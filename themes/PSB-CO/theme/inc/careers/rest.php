<?php
/**
 * Careers — REST: POST /psb/v1/careers/apply (multipart form, optional file field «resume»).
 *
 * The session token comes from GET /psb/v1/rfq/session (RFQ module): HMAC-signed, time-trap, 12 h max age,
 * single use. Plus honeypot «website», per-IP rate limit, strict validation, magic-byte check of the file.
 * The page itself has no nonce, so it is safe for the page cache.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'psb/v1',
			'/careers/apply',
			array(
				'methods'             => 'POST',
				'callback'            => 'psb_jobs_rest_apply',
				'permission_callback' => '__return_true',
			)
		);
	}
);

/** Never cache careers API responses. */
add_filter(
	'rest_post_dispatch',
	static function ( $response, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/psb/v1/careers' ) && $response instanceof WP_HTTP_Response ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
			$response->header( 'X-Robots-Tag', 'noindex' );
		}
		return $response;
	},
	10,
	3
);

/**
 * Validate the posted fields.
 *
 * @param array $p        Body params.
 * @param bool  $has_file A résumé file was sent.
 * @return array|WP_Error
 */
function psb_jobs_validate( $p, $has_file ) {
	$err = static function ( $msg, $field ) {
		return new WP_Error( 'invalid', $msg, array( 'field' => $field ) );
	};
	$get = static function ( $k ) use ( $p ) {
		return isset( $p[ $k ] ) && is_scalar( $p[ $k ] ) ? (string) $p[ $k ] : '';
	};
	$sel = static function ( $k, $opts ) use ( $get ) {
		$v = sanitize_key( $get( $k ) );
		return isset( $opts[ $v ] ) ? $v : '';
	};
	$f = array();

	// Position: a job ad (open) or a position from the list, or «سایر» + free text.
	$job      = absint( $get( 'job' ) );
	$term     = 0;
	$position = '';
	$jtitle   = '';
	if ( $job ) {
		if ( PSB_JOB_CPT !== get_post_type( $job ) || 'publish' !== get_post_status( $job ) ) {
			$job = 0;
		} else {
			$jd = psb_job_data( $job );
			if ( $jd['closed'] ) {
				return $err( 'مهلت ارسال درخواست برای این آگهی به پایان رسیده است. می‌توانید رزومه خود را از صفحه همکاری برای بانک استعدادها ثبت کنید.', 'position' );
			}
			$jtitle = get_the_title( $job );
			$term   = $jd['position'] ? (int) $jd['position']->term_id : 0;
		}
	}
	if ( ! $job ) {
		$raw = $get( 'position' );
		if ( 'other' === $raw ) {
			$position = psb_rfq_text( $get( 'position_other' ), 80 );
			if ( mb_strlen( $position ) < 2 ) {
				return $err( 'عنوان موقعیت شغلی مورد نظر را بنویسید.', 'position_other' );
			}
		} else {
			$t = absint( $raw ) ? get_term( absint( $raw ), PSB_JOB_TAX ) : null;
			if ( ! $t || is_wp_error( $t ) ) {
				return $err( 'موقعیت شغلی مورد نظر را انتخاب کنید.', 'position' );
			}
			$term = (int) $t->term_id;
		}
	}
	if ( $term ) {
		$position = psb_jobs_position_label( $term );
	} elseif ( $job ) {
		$position = $jtitle;
	}

	$f['name'] = psb_rfq_text( $get( 'name' ), 80 );
	if ( mb_strlen( $f['name'] ) < 3 ) {
		return $err( 'نام و نام خانوادگی را وارد کنید.', 'name' );
	}
	$f['mobile'] = psb_rfq_mobile( $get( 'mobile' ) );
	if ( ! $f['mobile'] ) {
		return $err( 'شماره موبایل معتبر نیست (مثال: ۰۹۱۲۱۲۳۴۵۶۷).', 'mobile' );
	}
	$email = trim( psb_rfq_latin( $get( 'email' ) ) );
	if ( '' !== $email && ! is_email( $email ) ) {
		return $err( 'ایمیل معتبر نیست.', 'email' );
	}
	$f['email'] = '' !== $email ? sanitize_email( $email ) : '';
	$f['city']  = psb_rfq_text( $get( 'city' ), 60 );
	if ( mb_strlen( $f['city'] ) < 2 ) {
		return $err( 'شهر محل سکونت را وارد کنید.', 'city' );
	}
	$birth = preg_replace( '/\D+/', '', psb_rfq_latin( $get( 'birth' ) ) );
	if ( '' !== $birth && ! ( ( $birth >= 1300 && $birth <= 1400 ) || ( $birth >= 1920 && $birth <= 2020 ) ) ) {
		return $err( 'سال تولد را چهار رقمی وارد کنید (مثال: ۱۳۷۰).', 'birth' );
	}
	$f['birth']     = $birth;
	$f['military']  = $sel( 'military', psb_jobs_military() );
	$f['education'] = $sel( 'education', psb_jobs_education() );
	if ( '' === $f['education'] ) {
		return $err( 'آخرین مدرک تحصیلی را انتخاب کنید.', 'education' );
	}
	$f['major'] = psb_rfq_text( $get( 'major' ), 80 );
	$f['exp']   = $sel( 'exp', psb_jobs_experience() );
	if ( '' === $f['exp'] ) {
		return $err( 'میزان سابقه کار مرتبط را انتخاب کنید.', 'exp' );
	}
	$f['last_job'] = psb_rfq_text( $get( 'last_job' ), 120 );
	$f['type']     = $sel( 'type', psb_jobs_types() );
	$f['start']    = $sel( 'start', psb_jobs_start() );
	$f['salary']   = psb_rfq_text( $get( 'salary' ), 60 );
	$link          = trim( $get( 'link' ) );
	if ( '' !== $link ) {
		if ( ! preg_match( '#^https?://#i', $link ) ) {
			$link = 'https://' . $link;
		}
		$link = esc_url_raw( mb_substr( $link, 0, 300 ), array( 'http', 'https' ) );
		if ( ! psb_jobs_link_ok( $link ) ) {
			return $err( 'لینک واردشده معتبر نیست.', 'link' );
		}
	}
	$f['link']  = $link;
	$f['about'] = psb_rfq_textarea( $get( 'about' ), 2000 );
	if ( ! $has_file && mb_strlen( $f['about'] ) < 15 ) {
		return $err( 'رزومه را پیوست کنید یا خلاصه سوابق و مهارت‌های خود را بنویسید.', 'about' );
	}
	if ( '1' !== $get( 'consent' ) ) {
		return $err( 'برای ثبت درخواست، تأیید استفاده از اطلاعات در فرایند جذب لازم است.', 'consent' );
	}

	return array(
		'job'       => $job,
		'job_title' => $jtitle,
		'term'      => $term,
		'position'  => $position,
		'fields'    => $f,
		'source'    => array(
			'page'     => esc_url_raw( mb_substr( $get( 'page' ), 0, 400 ) ),
			'referrer' => esc_url_raw( mb_substr( $get( 'referrer' ), 0, 400 ) ),
		),
	);
}

/**
 * Check + store the uploaded résumé.
 *
 * @param array|null $f    $_FILES entry.
 * @param string     $rand Session nonce (bucket).
 * @return array|WP_Error|null File record, error, or null when no file was sent.
 */
function psb_jobs_store_file( $f, $rand ) {
	if ( ! $f || ! is_array( $f ) || is_array( $f['name'] ) || ( isset( $f['error'] ) && UPLOAD_ERR_NO_FILE === (int) $f['error'] ) ) {
		return null;
	}
	$e = static function ( $msg, $status = 400 ) {
		return new WP_Error( 'file', $msg, array( 'field' => 'resume', 'status' => $status ) );
	};
	if ( ! empty( $f['error'] ) ) {
		return $e( psb_rfq_upload_error( $f['error'] ) );
	}
	$max = psb_jobs_max_bytes();
	if ( (int) $f['size'] > $max ) {
		return $e( 'حداکثر حجم فایل رزومه ' . psb_rfq_size( $max ) . ' است.', 413 );
	}
	if ( (int) $f['size'] <= 0 || ! is_uploaded_file( $f['tmp_name'] ) ) {
		return $e( 'فایل خالی یا نامعتبر است.' );
	}
	$name = sanitize_file_name( wp_basename( (string) $f['name'] ) );
	$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	if ( ! in_array( $ext, psb_jobs_resume_ext(), true ) ) {
		return $e( 'فرمت فایل رزومه باید PDF، Word یا تصویر (JPG / PNG) باشد.', 415 );
	}
	if ( ! psb_rfq_magic_ok( $f['tmp_name'], $ext ) ) {
		return $e( 'محتوای فایل با پسوند آن مطابقت ندارد.', 415 );
	}
	$size = (int) $f['size'];
	$used = psb_rfq_storage_used();
	if ( $used + $size > psb_rfq_storage_cap() ) {
		$used = psb_rfq_storage_used( true );
	}
	if ( $used + $size > psb_rfq_storage_cap() ) {
		return $e( 'فضای ذخیره فایل موقتاً پر است. لطفاً درخواست را بدون فایل و با نوشتن خلاصه سوابق ثبت کنید.', 507 );
	}
	$bucket = psb_rfq_bucket( 'job|' . $rand );
	$dir    = psb_rfq_upload_base() . '/' . $bucket;
	if ( ! wp_mkdir_p( $dir ) ) {
		return $e( 'پوشه ذخیره فایل قابل ایجاد نیست.', 500 );
	}
	$stored = strtolower( wp_generate_password( 16, false, false ) ) . '.' . $ext;
	if ( ! @move_uploaded_file( $f['tmp_name'], $dir . '/' . $stored ) ) { // phpcs:ignore
		return $e( 'ذخیره فایل روی سرور ناموفق بود.', 500 );
	}
	@chmod( $dir . '/' . $stored, 0640 ); // phpcs:ignore
	delete_transient( 'psb_rfq_storage_bytes' );
	$display = psb_rfq_text( wp_basename( (string) $f['name'] ), 150 );
	return array(
		'bucket' => $bucket,
		'file'   => $stored,
		'name'   => '' !== $display ? $display : $stored,
		'size'   => $size,
	);
}

/**
 * POST /psb/v1/careers/apply
 */
function psb_jobs_rest_apply( WP_REST_Request $request ) {
	$p = $request->get_body_params();
	if ( ! $p ) {
		$p = $request->get_json_params();
	}
	if ( ! is_array( $p ) ) {
		return psb_rfq_error( 'درخواست نامعتبر است.', '', 400 );
	}

	// Honeypot: pretend success, store nothing.
	if ( ! empty( $p['website'] ) ) {
		return new WP_REST_Response( array( 'ok' => true, 'code' => 'JOB-' . psb_rfq_jyear() . '-' . wp_rand( 1000, 9999 ), 'message' => psb_jobs_opt( 'success' ) ), 201 );
	}

	$sess = psb_rfq_verify_session( isset( $p['token'] ) ? (string) $p['token'] : '', isset( $p['answer'] ) ? (string) $p['answer'] : '', true );
	if ( is_wp_error( $sess ) ) {
		$code = $sess->get_error_code();
		if ( 'challenge' === $code && ! psb_rfq_rate( 'jch', 6, 600 ) ) {
			return psb_rfq_error( 'تلاش‌های ناموفق زیاد بود. چند دقیقه دیگر دوباره تلاش کنید.', 'answer', 429 );
		}
		$data = $sess->get_error_data();
		return psb_rfq_error(
			$sess->get_error_message(),
			'challenge' === $code ? 'answer' : ( 'too_fast' === $code ? '' : 'token' ),
			'too_fast' === $code ? 429 : 403,
			array(
				'code'        => $code,
				'retry_after' => is_array( $data ) && isset( $data['retry_after'] ) ? (int) $data['retry_after'] : 0,
			)
		);
	}

	// Same token never creates two applications (double taps, retries).
	$used_key = 'psb_job_used_' . md5( $sess['rand'] );
	$used     = (int) get_transient( $used_key );
	if ( $used && PSB_JOB_APP === get_post_type( $used ) ) {
		return new WP_REST_Response( psb_jobs_success_payload( $used ), 200 );
	}

	$files    = $request->get_file_params();
	$upload   = isset( $files['resume'] ) ? $files['resume'] : null;
	$has_file = $upload && is_array( $upload ) && ! is_array( $upload['name'] ) && UPLOAD_ERR_NO_FILE !== (int) $upload['error'];

	$data = psb_jobs_validate( $p, $has_file );
	if ( is_wp_error( $data ) ) {
		$d = $data->get_error_data();
		return psb_rfq_error( $data->get_error_message(), is_array( $d ) && isset( $d['field'] ) ? $d['field'] : '', 422 );
	}

	if ( ! psb_rfq_rate( 'job', 4, HOUR_IN_SECONDS ) ) {
		return psb_rfq_error( 'تعداد درخواست‌های ثبت‌شده از این اتصال زیاد است. لطفاً کمی بعد دوباره تلاش کنید.', '', 429 );
	}

	$file = psb_jobs_store_file( $upload, $sess['rand'] );
	if ( is_wp_error( $file ) ) {
		$d = $file->get_error_data();
		return psb_rfq_error( $file->get_error_message(), 'resume', isset( $d['status'] ) ? (int) $d['status'] : 400 );
	}
	$data['files'] = $file ? array( $file ) : array();

	$post_id = psb_jobs_store( $data );
	if ( is_wp_error( $post_id ) ) {
		if ( $file ) {
			wp_delete_file( psb_rfq_file_path( $file ) );
		}
		return psb_rfq_error( 'خطای داخلی در ثبت درخواست. لطفاً دوباره تلاش کنید.', '', 500 );
	}
	set_transient( $used_key, $post_id, PSB_RFQ_SESSION_TTL );
	if ( $file ) {
		psb_rfq_claim_bucket( $file['bucket'], $post_id );
	}

	psb_jobs_queue_notifications( $post_id );

	return new WP_REST_Response( psb_jobs_success_payload( $post_id ), 201 );
}

/**
 * Is this a well-formed public web address? Syntax only: the link is shown to HR, never fetched by the site, so a slow
 * or failing DNS server must not refuse it (wp_http_validate_url() resolves the host).
 */
function psb_jobs_link_ok( $link ) {
	// Not wp_parse_url(): it can damage a Persian host name. «user@host» does not match the host pattern.
	if ( ! preg_match( '#^https?://([^/?\#]+)#i', (string) $link, $m ) ) {
		return false;
	}
	$host = preg_replace( '/:\d{1,5}$/', '', $m[1] );
	return strlen( $host ) <= 253 && (bool) preg_match( '/^(?:[\p{L}\p{N}](?:[\p{L}\p{N}\p{M}_-]{0,61}[\p{L}\p{N}\p{M}])?\.)+\p{L}[\p{L}\p{N}\p{M}-]{1,62}$/u', $host );
}

/** Insert the application + meta. */
function psb_jobs_store( $data ) {
	$code = psb_jobs_next_code();
	$f    = $data['fields'];
	$data['code'] = $code;

	$post_id = wp_insert_post( // these WP functions unslash what they get: wp_slash() keeps a typed backslash.
		wp_slash( array(
			'post_type'    => PSB_JOB_APP,
			'post_status'  => 'publish',
			'post_title'   => wp_strip_all_tags( $f['name'] . ( $data['position'] ? ' — ' . $data['position'] : '' ) ),
			// Admin search index: code / mobile / name / position / city / email.
			'post_excerpt' => implode( ' ', array_filter( array( $code, $f['mobile'], $f['name'], $data['position'], $f['city'], $f['email'], $f['major'] ) ) ),
			'post_content' => '',
		) ),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}
	update_post_meta( $post_id, '_psb_job_app_code', $code );
	update_post_meta( $post_id, '_psb_job_app_status', 'new' );
	update_post_meta( $post_id, '_psb_job_app_data', wp_slash( $data ) );
	update_post_meta( $post_id, '_psb_job_app_files', wp_slash( $data['files'] ) );
	update_post_meta( $post_id, '_psb_job_app_job', (int) $data['job'] );
	update_post_meta( $post_id, '_psb_job_app_term', (int) $data['term'] );
	update_post_meta( $post_id, '_psb_job_app_mobile', $f['mobile'] );
	update_post_meta( $post_id, '_psb_job_app_ip', psb_rfq_ip() );
	update_post_meta( $post_id, '_psb_job_app_ua', isset( $_SERVER['HTTP_USER_AGENT'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '' );
	delete_transient( 'psb_jobs_new_count' );

	do_action( 'psb_job_app_created', $post_id, $data );
	return $post_id;
}

/** Response for a stored application. */
function psb_jobs_success_payload( $post_id ) {
	return array(
		'ok'      => true,
		'code'    => get_post_meta( $post_id, '_psb_job_app_code', true ),
		'message' => psb_jobs_opt( 'success' ),
	);
}
