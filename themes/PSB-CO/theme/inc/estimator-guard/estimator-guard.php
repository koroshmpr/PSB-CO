<?php
/**
 * Estimator guard — «امنیت برنامه برآورد».
 *
 * Who may run the company's local estimating app, on which computers, and what they are working on. The site is the
 * app's server: every install says hello and sends a short heartbeat; a new computer waits for an admin's approval
 * in the Bale / Telegram bot (or the dashboard); each approved computer gets a license signed here (Ed25519) that
 * keeps the app open offline for a set number of days. Admins see who is online, on which project, and get a daily
 * report. See themes/PSB-CO/ESTIMATOR-GUARD.md.
 *
 * Modes (dashboard, bot «وضعیت», or wp-config):
 *   off      nothing is checked or recorded; the app runs as before (also the emergency constant below)
 *   observe  devices, approvals, online list and reports work, but the app is never locked
 *   enforce  an app whose computer is not approved (or was cut) is locked
 * Emergency switch, even when the dashboard is unreachable: define( 'PSB_EST_GUARD_DISABLE', true ) in wp-config.php.
 *
 * Needs the RFQ module (bot channels, estimator API key). Bot tokens stay in option `psb_rfq_channels`.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'PSB_EG_VERSION' ) || ! function_exists( 'psb_est_auth' ) ) {
	return;
}
define( 'PSB_EG_VERSION', '1.0.0' );
define( 'PSB_EG_DIR', __DIR__ );

require PSB_EG_DIR . '/store.php';
require PSB_EG_DIR . '/license.php';
require PSB_EG_DIR . '/bot.php';
require PSB_EG_DIR . '/rest.php';
require PSB_EG_DIR . '/report.php';
require PSB_EG_DIR . '/actions.php';
require PSB_EG_DIR . '/panel.php';

if ( is_admin() ) {
	require PSB_EG_DIR . '/admin.php';
}
