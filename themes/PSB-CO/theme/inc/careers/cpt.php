<?php
/**
 * Careers — post types, taxonomy, capabilities, seed, tracking codes, data accessors.
 *
 * psb_job (public, archive /careers/): title, editor (free description), excerpt (card summary).
 *   Meta _psb_job_*: type, location, city, exp (min years, '' = not set), edu, major, salary, capacity,
 *   deadline (Gregorian Y-m-d), urgent, closed, tasks, reqs, benefits (one item per line).
 * psb_job_position (hierarchical, not public): departments (parents) → positions (children).
 * psb_job_app (private): meta _psb_job_app_* code, status, data (full array), job, position, name, mobile,
 *   files (array of RFQ-style file records), log, notes, ip, ua.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function () {
		register_post_type(
			PSB_JOB_CPT,
			array(
				'labels'          => array(
					'name'               => 'فرصت‌های شغلی',
					'singular_name'      => 'آگهی استخدام',
					'menu_name'          => 'همکاری با ما',
					'all_items'          => 'آگهی‌های استخدام',
					'add_new'            => 'افزودن آگهی',
					'add_new_item'       => 'افزودن آگهی استخدام',
					'edit_item'          => 'ویرایش آگهی استخدام',
					'new_item'           => 'آگهی جدید',
					'view_item'          => 'مشاهده آگهی',
					'view_items'         => 'مشاهده صفحه همکاری',
					'search_items'       => 'جستجوی آگهی‌ها',
					'not_found'          => 'آگهی‌ای پیدا نشد.',
					'not_found_in_trash' => 'سطل زباله خالی است.',
					'archives'           => 'فرصت‌های شغلی',
				),
				'public'          => true,
				'show_in_rest'    => true,
				'has_archive'     => 'careers',
				'rewrite'         => array( 'slug' => 'careers', 'with_front' => false ),
				'menu_icon'       => 'dashicons-groups',
				'menu_position'   => 4,
				'supports'        => array( 'title', 'editor', 'excerpt', 'revisions' ),
				'capability_type' => 'post',
			)
		);

		register_taxonomy(
			PSB_JOB_TAX,
			PSB_JOB_CPT,
			array(
				'labels'             => array(
					'name'              => 'موقعیت‌های شغلی',
					'singular_name'     => 'موقعیت شغلی',
					'menu_name'         => 'موقعیت‌های شغلی',
					'all_items'         => 'همه موقعیت‌ها',
					'parent_item'       => 'واحد (دپارتمان)',
					'parent_item_colon' => 'واحد (دپارتمان):',
					'edit_item'         => 'ویرایش موقعیت',
					'add_new_item'      => 'افزودن موقعیت یا واحد',
					'new_item_name'     => 'نام موقعیت',
					'search_items'      => 'جستجوی موقعیت‌ها',
					'not_found'         => 'موقعیتی پیدا نشد.',
					'back_to_items'     => '← بازگشت به موقعیت‌ها',
				),
				'description'        => 'واحدها (بدون والد) و موقعیت‌های شغلی زیر هر واحد. همین فهرست در فرم درخواست همکاری نمایش داده می‌شود.',
				'hierarchical'       => true,
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_rest'       => true,
				'show_admin_column'  => true,
				'show_in_nav_menus'  => false,
				'rewrite'            => false,
			)
		);

		register_post_type(
			PSB_JOB_APP,
			array(
				'labels'              => array(
					'name'               => 'درخواست‌های همکاری',
					'singular_name'      => 'درخواست همکاری',
					'menu_name'          => 'درخواست‌های همکاری',
					'all_items'          => 'درخواست‌های همکاری',
					'edit_item'          => 'جزئیات درخواست همکاری',
					'view_item'          => 'مشاهده درخواست',
					'search_items'       => 'جستجو (کد پیگیری، موبایل، نام، موقعیت)',
					'not_found'          => 'درخواستی پیدا نشد.',
					'not_found_in_trash' => 'سطل زباله خالی است.',
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'edit.php?post_type=' . PSB_JOB_CPT,
				'show_in_admin_bar'   => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capability_type'     => array( 'psb_job_app', 'psb_job_apps' ),
				'map_meta_cap'        => true,
				'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
			)
		);

	},
	9
);

// New rewrite rules (/careers/) once per version, on any request after deploy — after every CPT is registered.
add_action(
	'init',
	static function () {
		if ( get_option( 'psb_jobs_rewrite' ) !== PSB_JOBS_VERSION ) {
			update_option( 'psb_jobs_rewrite', PSB_JOBS_VERSION, true );
			flush_rewrite_rules( false );
		}
	},
	999
);

/** Seed departments + positions once (only names that do not exist yet). */
add_action(
	'init',
	static function () {
		if ( (int) get_option( 'psb_jobs_seeded', 0 ) >= 1 || ! taxonomy_exists( PSB_JOB_TAX ) ) {
			return;
		}
		update_option( 'psb_jobs_seeded', 1, true );
		foreach ( psb_jobs_seed_positions() as $dept => $positions ) {
			$parent = term_exists( $dept, PSB_JOB_TAX, 0 );
			if ( ! $parent ) {
				$parent = wp_insert_term( $dept, PSB_JOB_TAX );
			}
			if ( is_wp_error( $parent ) || empty( $parent['term_id'] ) ) {
				continue;
			}
			foreach ( $positions as $name ) {
				if ( ! term_exists( $name, PSB_JOB_TAX, (int) $parent['term_id'] ) ) {
					wp_insert_term( $name, PSB_JOB_TAX, array( 'parent' => (int) $parent['term_id'] ) );
				}
			}
		}
	},
	20
);

/** Grant the application capabilities once per version (filter psb_jobs_roles). */
add_action(
	'admin_init',
	static function () {
		if ( get_option( 'psb_jobs_caps_ver' ) === PSB_JOBS_VERSION ) {
			return;
		}
		$caps  = array( 'edit_psb_job_apps', 'edit_others_psb_job_apps', 'edit_published_psb_job_apps', 'read_private_psb_job_apps', 'delete_psb_job_apps', 'delete_others_psb_job_apps', 'delete_published_psb_job_apps', 'delete_private_psb_job_apps', 'edit_private_psb_job_apps', 'publish_psb_job_apps' );
		$roles = apply_filters( 'psb_jobs_roles', array( 'administrator', 'editor' ) );
		foreach ( $roles as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				foreach ( $caps as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
		update_option( 'psb_jobs_caps_ver', PSB_JOBS_VERSION, true );
	}
);

/** Next tracking code, e.g. JOB-1405-0007 (sequence per Jalali year, atomic UPDATE). */
function psb_jobs_next_code() {
	global $wpdb;
	$year   = psb_rfq_jyear();
	$option = 'psb_job_seq_' . $year;
	add_option( $option, '0', '', 'no' );
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$seq = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_cache_delete( $option, 'options' );
	return 'JOB-' . $year . '-' . str_pad( (string) max( 1, $seq ), 4, '0', STR_PAD_LEFT );
}

/* -------------------------------------------------------------------------
 * Positions
 * ---------------------------------------------------------------------- */

/**
 * Positions grouped by department for the form: array( array( 'dept' => WP_Term|null, 'items' => WP_Term[] ) ).
 * Departments keep the seed order (term_id); top-level terms without children go into a last «سایر» group.
 */
function psb_jobs_position_groups() {
	$terms = get_terms(
		array(
			'taxonomy'   => PSB_JOB_TAX,
			'hide_empty' => false,
			'orderby'    => 'term_id',
			'order'      => 'ASC',
		)
	);
	if ( is_wp_error( $terms ) || ! $terms ) {
		return array();
	}
	$children = array();
	foreach ( $terms as $t ) {
		if ( $t->parent ) {
			$children[ $t->parent ][] = $t;
		}
	}
	$groups = array();
	$loose  = array();
	foreach ( $terms as $t ) {
		if ( $t->parent ) {
			continue;
		}
		if ( ! empty( $children[ $t->term_id ] ) ) {
			$groups[] = array( 'dept' => $t, 'items' => $children[ $t->term_id ] );
		} else {
			$loose[] = $t;
		}
	}
	if ( $loose ) {
		$groups[] = array( 'dept' => null, 'items' => $loose );
	}
	return $groups;
}

/** Position term of a job (prefers a child term) and its department. array( position, dept ) — WP_Term|null. */
function psb_job_terms( $job_id ) {
	$terms = get_the_terms( $job_id, PSB_JOB_TAX );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return array( null, null );
	}
	usort(
		$terms,
		static function ( $a, $b ) {
			return (int) ( 0 === (int) $a->parent ) - (int) ( 0 === (int) $b->parent ); // children first.
		}
	);
	$pos  = $terms[0];
	$dept = $pos->parent ? get_term( $pos->parent, PSB_JOB_TAX ) : $pos;
	return array( $pos, ( $dept && ! is_wp_error( $dept ) ) ? $dept : null );
}

/** Label of a position term id, «واحد › موقعیت». */
function psb_jobs_position_label( $term_id, $with_dept = true ) {
	$t = $term_id ? get_term( (int) $term_id, PSB_JOB_TAX ) : null;
	if ( ! $t || is_wp_error( $t ) ) {
		return '';
	}
	if ( $with_dept && $t->parent ) {
		$p = get_term( $t->parent, PSB_JOB_TAX );
		if ( $p && ! is_wp_error( $p ) ) {
			return $p->name . ' › ' . $t->name;
		}
	}
	return $t->name;
}

/* -------------------------------------------------------------------------
 * Job ads
 * ---------------------------------------------------------------------- */

/** Split a textarea into non-empty lines (leading bullets removed). */
function psb_jobs_lines( $text ) {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
		$line = trim( preg_replace( '/^[\-\*•·▪●–]+\s*/u', '', trim( $line ) ) );
		if ( '' !== $line ) {
			$out[] = $line;
		}
	}
	return $out;
}

/**
 * Normalised data of a job ad.
 *
 * @return array
 */
function psb_job_data( $job_id ) {
	$m        = static function ( $k ) use ( $job_id ) {
		return get_post_meta( $job_id, '_psb_job_' . $k, true );
	};
	$types    = psb_jobs_types();
	$edus     = psb_jobs_education( true );
	$type     = (string) $m( 'type' );
	$edu      = (string) $m( 'edu' );
	$exp_raw  = $m( 'exp' );
	$exp      = ( '' === $exp_raw || null === $exp_raw ) ? null : max( 0, (int) $exp_raw );
	$deadline = (string) $m( 'deadline' );
	$expired  = $deadline && $deadline < psb_jobs_today();
	$closed   = (bool) $m( 'closed' ) || $expired || 'publish' !== get_post_status( $job_id );
	list( $pos, $dept ) = psb_job_terms( $job_id );
	$cap      = (int) $m( 'capacity' );

	if ( null === $exp ) {
		$exp_label = '';
	} elseif ( 0 === $exp ) {
		$exp_label = 'بدون نیاز به سابقه';
	} else {
		$exp_label = 'حداقل ' . psb_rfq_fa( $exp ) . ' سال سابقه';
	}

	return array(
		'id'             => (int) $job_id,
		'type'           => isset( $types[ $type ] ) ? $type : '',
		'type_label'     => isset( $types[ $type ] ) ? $types[ $type ] : '',
		'location'       => trim( (string) $m( 'location' ) ),
		'city'           => trim( (string) $m( 'city' ) ),
		'exp'            => $exp,
		'exp_label'      => $exp_label,
		'edu'            => isset( $edus[ $edu ] ) ? $edu : '',
		'edu_label'      => ( isset( $edus[ $edu ] ) && 'any' !== $edu ) ? $edus[ $edu ] : '',
		'major'          => trim( (string) $m( 'major' ) ),
		'salary'         => trim( (string) $m( 'salary' ) ),
		'capacity'       => $cap > 0 ? $cap : 0,
		'deadline'       => $deadline,
		'deadline_label' => $deadline ? psb_jobs_jdate_words( $deadline ) : '',
		'urgent'         => (bool) $m( 'urgent' ) && ! $closed,
		'closed'         => $closed,
		'expired'        => $expired,
		'position'       => $pos,
		'dept'           => $dept,
		'tasks'          => psb_jobs_lines( $m( 'tasks' ) ),
		'reqs'           => psb_jobs_lines( $m( 'reqs' ) ),
		'benefits'       => psb_jobs_lines( $m( 'benefits' ) ),
	);
}

/** «تهران — کارخانه» style place line. */
function psb_job_place( $d ) {
	return implode( ' — ', array_filter( array( $d['city'], $d['location'] ) ) );
}

/**
 * Published job ads for the careers page, open first (urgent, then newest), closed last.
 *
 * @param bool $with_closed Include closed / expired ads.
 * @return int[]
 */
function psb_jobs_list_ids( $with_closed = false ) {
	$ids = get_posts(
		array(
			'post_type'        => PSB_JOB_CPT,
			'post_status'      => 'publish',
			'posts_per_page'   => 200,
			'fields'           => 'ids',
			'orderby'          => array( 'menu_order' => 'ASC', 'date' => 'DESC' ),
			'no_found_rows'    => true,
			'suppress_filters' => false,
		)
	);
	$open   = array();
	$urgent = array();
	$closed = array();
	foreach ( $ids as $id ) {
		$d = psb_job_data( $id );
		if ( $d['closed'] ) {
			$closed[] = $id;
		} elseif ( $d['urgent'] ) {
			$urgent[] = $id;
		} else {
			$open[] = $id;
		}
	}
	return array_merge( $urgent, $open, $with_closed ? $closed : array() );
}

/** Number of open job ads (cached until a job changes). */
function psb_jobs_open_count() {
	$n = get_transient( 'psb_jobs_open_count' );
	if ( false === $n ) {
		$n = count( psb_jobs_list_ids( false ) );
		set_transient( 'psb_jobs_open_count', $n, 6 * HOUR_IN_SECONDS ); // Deadlines pass without a save.
	}
	return (int) $n;
}
add_action(
	'save_post_' . PSB_JOB_CPT,
	static function () {
		delete_transient( 'psb_jobs_open_count' );
	}
);

/* -------------------------------------------------------------------------
 * Applications
 * ---------------------------------------------------------------------- */

/** Stored data of an application. */
function psb_job_app_get( $post_id ) {
	$d = get_post_meta( $post_id, '_psb_job_app_data', true );
	return array_merge(
		array(
			'code'      => get_post_meta( $post_id, '_psb_job_app_code', true ),
			'job'       => 0,
			'job_title' => '',
			'position'  => '',
			'term'      => 0,
			'fields'    => array(),
			'files'     => array(),
			'source'    => array(),
		),
		is_array( $d ) ? $d : array()
	);
}

/** Current status key of an application. */
function psb_job_app_status( $post_id ) {
	$s = get_post_meta( $post_id, '_psb_job_app_status', true );
	return isset( psb_jobs_app_statuses()[ $s ] ) ? $s : 'new';
}

/** Field labels for an application (order of display). */
function psb_jobs_field_labels() {
	return array(
		'name'      => 'نام و نام خانوادگی',
		'mobile'    => 'موبایل',
		'email'     => 'ایمیل',
		'city'      => 'شهر محل سکونت',
		'birth'     => 'سال تولد',
		'military'  => 'وضعیت نظام وظیفه',
		'education' => 'آخرین مدرک تحصیلی',
		'major'     => 'رشته تحصیلی',
		'exp'       => 'سابقه کار مرتبط',
		'last_job'  => 'آخرین محل کار / سمت',
		'type'      => 'نوع همکاری مورد نظر',
		'start'     => 'زمان شروع همکاری',
		'salary'    => 'حقوق درخواستی',
		'link'      => 'لینک رزومه یا نمونه‌کار',
		'about'     => 'خلاصه سوابق و مهارت‌ها',
	);
}

/** Human value of an application field (select keys → labels). */
function psb_jobs_field_value( $key, $value ) {
	$maps = array(
		'military'  => psb_jobs_military(),
		'education' => psb_jobs_education(),
		'exp'       => psb_jobs_experience(),
		'type'      => psb_jobs_types(),
		'start'     => psb_jobs_start(),
	);
	if ( isset( $maps[ $key ] ) ) {
		return isset( $maps[ $key ][ $value ] ) ? $maps[ $key ][ $value ] : '';
	}
	return (string) $value;
}

/** Admin edit URL (works in cron). */
function psb_job_app_edit_url( $post_id ) {
	return admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' );
}

/** Staff download URL of a résumé (nonce'd). */
function psb_job_app_file_url( $post_id, $index ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=psb_job_file&post=' . (int) $post_id . '&i=' . (int) $index ), 'psb_job_file_' . (int) $post_id );
}

/** Staff download handler. */
add_action(
	'admin_post_psb_job_file',
	static function () {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$index   = isset( $_GET['i'] ) ? absint( $_GET['i'] ) : 0;
		check_admin_referer( 'psb_job_file_' . $post_id );
		if ( ! $post_id || PSB_JOB_APP !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		$files = get_post_meta( $post_id, '_psb_job_app_files', true );
		$f     = is_array( $files ) && isset( $files[ $index ] ) ? $files[ $index ] : null;
		$path  = $f ? psb_rfq_file_path( $f ) : '';
		if ( ! $path ) {
			wp_die( 'فایل پیدا نشد.', 404 );
		}
		$name  = $f['name'] ? $f['name'] : $f['file'];
		$ascii = preg_replace( '/[^A-Za-z0-9._-]+/', '_', $name );
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( "Content-Disposition: attachment; filename=\"{$ascii}\"; filename*=UTF-8''" . rawurlencode( $name ) );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $path ); // phpcs:ignore
		exit;
	}
);

/** Delete the résumé when an application is permanently deleted. */
add_action(
	'before_delete_post',
	static function ( $post_id ) {
		if ( PSB_JOB_APP !== get_post_type( $post_id ) ) {
			return;
		}
		$files = get_post_meta( $post_id, '_psb_job_app_files', true );
		foreach ( is_array( $files ) ? $files : array() as $f ) {
			$path = psb_rfq_file_path( $f );
			if ( $path ) {
				wp_delete_file( $path );
				psb_rfq_rmdir( dirname( $path ) );
			}
		}
		delete_transient( 'psb_rfq_storage_bytes' );
	}
);
