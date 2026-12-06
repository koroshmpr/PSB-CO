<?php
/**
 * Careers — front end: URL helper, assets + JS config, shortcode, JobPosting JSON-LD.
 * Page output has no nonce or per-user data (page-cache safe).
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** URL of the careers page (/careers/). */
function psb_careers_url( $anchor = '' ) {
	$url = get_post_type_archive_link( PSB_JOB_CPT );
	$url = $url ? $url : home_url( '/careers/' );
	return $anchor ? $url . '#' . $anchor : $url;
}

/** Load CSS + JS once (works from inside templates too). */
function psb_jobs_enqueue() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	$dir  = get_template_directory();
	$uri  = get_template_directory_uri();
	$css  = '/css/careers.css';
	$min  = file_exists( $dir . '/js/careers.min.js' ) && ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG );
	$js   = $min ? '/js/careers.min.js' : '/js/careers.js';
	$cver = PSB_JOBS_VERSION . '.' . ( file_exists( $dir . $css ) ? filemtime( $dir . $css ) : 0 );
	$jver = PSB_JOBS_VERSION . '.' . ( file_exists( $dir . $js ) ? filemtime( $dir . $js ) : 0 );
	if ( did_action( 'wp_head' ) && ! doing_action( 'wp_enqueue_scripts' ) ) {
		echo '<link rel="stylesheet" id="psb-careers-css" href="' . esc_url( add_query_arg( 'ver', $cver, $uri . $css ) ) . '">' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources
	} else {
		wp_enqueue_style( 'psb-careers', $uri . $css, array(), $cver );
	}
	wp_enqueue_script( 'psb-careers', $uri . $js, array(), $jver, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	$cfg = array(
		'session' => rest_url( 'psb/v1/rfq/session' ),
		'apply'   => rest_url( 'psb/v1/careers/apply' ),
		'maxB'    => psb_jobs_max_bytes(),
		'maxL'    => psb_rfq_size( psb_jobs_max_bytes() ),
		'ext'     => psb_jobs_resume_ext(),
	);
	wp_add_inline_script( 'psb-careers', 'window.psbJobs=' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_post_type_archive( PSB_JOB_CPT ) || is_singular( PSB_JOB_CPT ) ) {
			psb_jobs_enqueue();
		}
	}
);

/** The sales CTA band («استعلام قیمت») does not belong on careers pages. */
add_filter(
	'psb_show_cta_band',
	static function ( $show ) {
		return ( is_post_type_archive( PSB_JOB_CPT ) || is_singular( PSB_JOB_CPT ) ) ? false : $show;
	}
);

/** [psb_careers_form] — the application form on any page. */
add_shortcode(
	'psb_careers_form',
	static function () {
		psb_jobs_enqueue();
		ob_start();
		get_template_part( 'template-parts/careers/apply-form' );
		return ob_get_clean();
	}
);

/** Archive shows every job on one page (ordering is done by the template). */
add_action(
	'pre_get_posts',
	static function ( $q ) {
		if ( ! is_admin() && $q->is_main_query() && $q->is_post_type_archive( PSB_JOB_CPT ) ) {
			$q->set( 'posts_per_page', 200 );
			$q->set( 'no_found_rows', true );
		}
	}
);

/** JobPosting JSON-LD on open job ads (Google for Jobs). */
add_action(
	'wp_head',
	static function () {
		if ( ! is_singular( PSB_JOB_CPT ) ) {
			return;
		}
		$id = get_queried_object_id();
		$d  = psb_job_data( $id );
		if ( $d['closed'] ) {
			return;
		}
		$types = array(
			'full_time'  => 'FULL_TIME',
			'part_time'  => 'PART_TIME',
			'contract'   => 'CONTRACTOR',
			'internship' => 'INTERN',
		);
		$desc = trim( wp_strip_all_tags( get_post_field( 'post_content', $id ) ) );
		$more = array();
		foreach ( array( 'tasks' => 'شرح وظایف', 'reqs' => 'شرایط احراز', 'benefits' => 'مزایا' ) as $k => $label ) {
			if ( $d[ $k ] ) {
				$more[] = $label . ': ' . implode( '؛ ', $d[ $k ] );
			}
		}
		$desc = trim( $desc . "\n" . implode( "\n", $more ) );
		if ( '' === $desc ) {
			$desc = (string) get_the_excerpt( $id );
		}
		$schema = array(
			'@context'           => 'https://schema.org',
			'@type'              => 'JobPosting',
			'title'              => get_the_title( $id ),
			'description'        => wpautop( esc_html( $desc ) ),
			'datePosted'         => get_post_time( 'Y-m-d', true, $id ),
			'hiringOrganization' => array(
				'@type'  => 'Organization',
				'name'   => function_exists( 'psb_brand_name' ) ? 'شرکت ' . psb_brand_name() : 'شرکت پارس سوئیچ بورد',
				'sameAs' => home_url( '/' ),
				'logo'   => get_template_directory_uri() . '/images/brand/psb-mark-512.png',
			),
			'jobLocation'        => array(
				'@type'   => 'Place',
				'address' => array_filter(
					array(
						'@type'           => 'PostalAddress',
						'streetAddress'   => $d['location'],
						'addressLocality' => $d['city'] ? $d['city'] : 'تهران',
						'addressCountry'  => 'IR',
					)
				),
			),
			'directApply'        => true,
			'url'                => get_permalink( $id ),
		);
		if ( $d['deadline'] ) {
			$schema['validThrough'] = $d['deadline'] . 'T23:59:00+03:30';
		}
		if ( $d['type'] ) {
			$schema['employmentType'] = $types[ $d['type'] ];
		}
		if ( $d['capacity'] ) {
			$schema['totalJobOpenings'] = $d['capacity'];
		}
		if ( null !== $d['exp'] ) {
			$schema['experienceRequirements'] = $d['exp'] ? array( '@type' => 'OccupationalExperienceRequirements', 'monthsOfExperience' => 12 * $d['exp'] ) : 'no requirements';
		}
		if ( $d['dept'] ) {
			$schema['occupationalCategory'] = $d['dept']->name;
		}
		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . '</script>' . "\n";
	},
	30
);
