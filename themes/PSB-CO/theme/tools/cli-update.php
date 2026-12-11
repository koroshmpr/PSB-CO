<?php
/**
 * Command-line updater for WordPress core, translations and free (wordpress.org) plugins.
 *
 * Why: on the shared host the web server cuts long requests (503) because the account's IO limit is low,
 * so updates started from the dashboard die half-way. A cron job runs PHP from the command line, which has
 * no web timeout. Each run does ONE step and exits, so the next step always runs with freshly loaded code:
 *   1. database upgrade (after a core update)  2. core  3. translations  4. free plugins.
 * Premium plugins (ACF PRO, Gravity Forms …) are skipped: they need their licence and their own servers.
 *
 * cPanel → Cron Jobs (every 5 minutes, remove it when the log says ALL DONE):
 *   /usr/local/bin/php /home/<user>/public_html/wp-content/themes/PSB-CO/theme/tools/cli-update.php >> /home/<user>/psb-update.log 2>&1
 * Options: --dry (only report what would be done).
 *
 * Never runs from a browser (CLI only; the folder also has a deny-all .htaccess).
 *
 * @package PSB-CO
 */

if ( 'cli' !== PHP_SAPI ) {
	http_response_code( 404 );
	exit;
}

$psb_dry = in_array( '--dry', $argv ?? array(), true );

/** One log line with a timestamp. */
function psb_cli_log( $msg ) {
	echo '[' . gmdate( 'Y-m-d H:i:s' ) . ' UTC] ' . $msg . "\n"; // phpcs:ignore
}

// Only one run at a time (cron may start the next run while a slow one is still busy).
$psb_lock = fopen( sys_get_temp_dir() . '/psb-cli-update-' . md5( __FILE__ ) . '.lock', 'c' ); // phpcs:ignore
if ( ! $psb_lock || ! flock( $psb_lock, LOCK_EX | LOCK_NB ) ) {
	psb_cli_log( 'Another run is still busy — skipping.' );
	exit( 0 );
}

// Find wp-load.php above this file.
$psb_dir = __DIR__;
while ( $psb_dir && ! file_exists( $psb_dir . '/wp-load.php' ) && dirname( $psb_dir ) !== $psb_dir ) {
	$psb_dir = dirname( $psb_dir );
}
if ( ! file_exists( $psb_dir . '/wp-load.php' ) ) {
	psb_cli_log( 'ERROR: wp-load.php not found.' );
	exit( 1 );
}

define( 'PSB_CLI_UPDATE', true );
define( 'WP_USE_THEMES', false );
$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'psb.co.ir';
$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'psb.co.ir';
$_SERVER['REQUEST_URI'] = '/'; // Not /wp-admin/: the login guard would 404 a guest there.
$_SERVER['HTTPS']       = 'on';
require $psb_dir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

@set_time_limit( 0 ); // phpcs:ignore
ignore_user_abort( true );
wp_raise_memory_limit( 'admin' );

// Run as an administrator (some plugins check capabilities during upgrades).
$psb_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
if ( $psb_admins ) {
	wp_set_current_user( (int) $psb_admins[0] );
}

// Clear a breaker trip for the update hosts, and locks left behind by dashboard attempts that were cut off.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_psb\\_http\\_down\\_%' OR option_name LIKE '\\_transient\\_timeout\\_psb\\_http\\_down\\_%'" ); // phpcs:ignore
foreach ( array( 'core_updater.lock', 'auto_updater.lock' ) as $psb_l ) {
	$psb_t = (int) get_option( $psb_l );
	if ( $psb_t && time() - $psb_t > 5 * MINUTE_IN_SECONDS ) {
		delete_option( $psb_l );
		psb_cli_log( "Removed stale lock $psb_l." );
	}
}

require ABSPATH . WPINC . '/version.php'; // Fresh $wp_version / $wp_db_version from disk.
psb_cli_log( "WordPress $wp_version (db $wp_db_version, stored db " . get_option( 'db_version' ) . ')' . ( $psb_dry ? ' — DRY RUN' : '' ) );

// 1. Database upgrade after a core update (needs the new code, so it runs in the next process).
if ( (int) get_option( 'db_version' ) < (int) $wp_db_version ) {
	psb_cli_log( 'Step: database upgrade.' );
	if ( ! $psb_dry ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		wp_upgrade();
		psb_cli_log( 'Database upgraded to ' . get_option( 'db_version' ) . '.' );
	}
	exit( 0 );
}

// 2. Core.
wp_version_check( array(), true );
$psb_core = null;
foreach ( (array) get_core_updates() as $psb_u ) {
	if ( isset( $psb_u->response ) && 'upgrade' === $psb_u->response ) {
		if ( ! $psb_core || ( get_locale() === $psb_u->locale ) ) {
			$psb_core = $psb_u;
		}
	}
}
if ( $psb_core ) {
	psb_cli_log( "Step: core update $wp_version → {$psb_core->current} ({$psb_core->locale})." );
	if ( ! $psb_dry ) {
		$psb_up  = new Core_Upgrader( new Automatic_Upgrader_Skin() );
		$psb_res = $psb_up->upgrade( $psb_core );
		if ( is_wp_error( $psb_res ) ) {
			psb_cli_log( 'Core update FAILED: ' . $psb_res->get_error_code() . ' — ' . $psb_res->get_error_message() );
			foreach ( (array) $psb_up->skin->get_upgrade_messages() as $psb_m ) {
				psb_cli_log( '  ' . wp_strip_all_tags( (string) $psb_m ) );
			}
			exit( 1 );
		}
		delete_site_option( 'auto_core_update_failed' );
		psb_cli_log( "Core files updated to $psb_res. The database upgrade runs on the next cron run." );
	}
	exit( 0 );
}

// 3. Translations.
$psb_tr = wp_get_translation_updates();
if ( $psb_tr ) {
	psb_cli_log( 'Step: ' . count( $psb_tr ) . ' translation update(s).' );
	if ( ! $psb_dry ) {
		$psb_up = new Language_Pack_Upgrader( new Automatic_Upgrader_Skin() );
		$psb_up->bulk_upgrade( $psb_tr );
		psb_cli_log( 'Translations done.' );
	}
	exit( 0 );
}

// 4. Free plugins (packages from downloads.wordpress.org only).
wp_update_plugins();
$psb_pl   = get_site_transient( 'update_plugins' );
$psb_free = array();
foreach ( (array) ( $psb_pl->response ?? array() ) as $psb_file => $psb_info ) {
	$psb_pkg = (string) ( $psb_info->package ?? '' );
	if ( $psb_pkg && 'downloads.wordpress.org' === wp_parse_url( $psb_pkg, PHP_URL_HOST ) ) {
		$psb_free[] = $psb_file;
		psb_cli_log( "  plugin $psb_file → {$psb_info->new_version}" );
	} else {
		psb_cli_log( "  skipped: $psb_file (package: " . ( $psb_pkg ? wp_parse_url( $psb_pkg, PHP_URL_HOST ) : 'none — licence or requirements' ) . ')' );
	}
}
if ( $psb_free ) {
	psb_cli_log( 'Step: ' . count( $psb_free ) . ' free plugin update(s).' );
	if ( ! $psb_dry ) {
		$psb_up  = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
		$psb_res = $psb_up->bulk_upgrade( $psb_free );
		foreach ( (array) $psb_res as $psb_file => $psb_r ) {
			psb_cli_log( '  ' . $psb_file . ': ' . ( is_wp_error( $psb_r ) ? 'FAILED — ' . $psb_r->get_error_message() : ( $psb_r ? 'updated' : 'not updated' ) ) );
		}
	}
	exit( 0 );
}

psb_cli_log( 'ALL DONE — nothing left to update. Remove the cron job.' );
