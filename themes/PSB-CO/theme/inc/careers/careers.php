<?php
/**
 * Careers — «همکاری با ما»
 *
 * Job ads (public CPT psb_job, archive /careers/), a positions list (taxonomy psb_job_position: departments as
 * parents, positions as children; editable in the dashboard) and applications (private CPT psb_job_app) with an
 * optional résumé upload. Every application is stored first, then sent by e-mail, Bale and Telegram.
 *
 * Reuses the RFQ module (load after inc/rfq/rfq.php): session token GET /psb/v1/rfq/session, HMAC, rate limit,
 * private file storage (uploads/psb-rfq/<bucket>/) and the bot transport + tokens. See themes/PSB-CO/CAREERS.md.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'PSB_JOBS_VERSION' ) || ! function_exists( 'psb_rfq_verify_session' ) ) {
	return;
}
define( 'PSB_JOBS_VERSION', '1.0.0' );
define( 'PSB_JOBS_DIR', __DIR__ );
define( 'PSB_JOB_CPT', 'psb_job' );
define( 'PSB_JOB_TAX', 'psb_job_position' );
define( 'PSB_JOB_APP', 'psb_job_app' );
/** Capability to view / manage applications (granted to administrator and editor). */
define( 'PSB_JOBS_CAP', 'edit_psb_job_apps' );

require PSB_JOBS_DIR . '/options.php';
require PSB_JOBS_DIR . '/cpt.php';
require PSB_JOBS_DIR . '/notify.php';
require PSB_JOBS_DIR . '/rest.php';
require PSB_JOBS_DIR . '/frontend.php';

if ( is_admin() ) {
	require PSB_JOBS_DIR . '/admin.php';
}
