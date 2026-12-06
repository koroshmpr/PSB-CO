<?php
/**
 * Channel broadcast + site statistics — endpoints for the mobile panel (psb-panel/v1, cookie + nonce).
 *
 *   GET  /channels                 status, channels, queue, recent sends, recent articles
 *   POST /channels                 save channels / timing (admins)
 *   POST /channels/check   {id}    check bot access to a channel (posts nothing)
 *   POST /channels/send    {post}  send one published article now
 *   POST /channels/queue   {op}    build | start | stop | clear (admins)
 *   GET  /stats?days=30            visit statistics (inc/site-stats)
 *
 * Bot tokens are never returned; they are edited only in the dashboard.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** Panel access (the owner panel's role check, else editors). */
function psb_bc_panel_can() {
	return function_exists( 'psb_panel_can' ) ? psb_panel_can() : current_user_can( 'edit_others_posts' );
}

add_action(
	'rest_api_init',
	static function () {
		$reg = static function ( $path, $methods, $cb, $cap = '' ) {
			register_rest_route(
				'psb-panel/v1',
				$path,
				array(
					'methods'             => $methods,
					'callback'            => $cb,
					'permission_callback' => static function () use ( $cap ) {
						if ( ! psb_bc_panel_can() || ( $cap && ! current_user_can( $cap ) ) ) {
							return new WP_Error( 'rest_forbidden', 'دسترسی ندارید.', array( 'status' => rest_authorization_required_code() ) );
						}
						return true;
					},
				)
			);
		};
		$reg( '/channels', 'GET', 'psb_bc_api_get', 'publish_posts' );
		$reg( '/channels', 'POST', 'psb_bc_api_save', 'manage_options' );
		$reg( '/channels/check', 'POST', 'psb_bc_api_check', 'manage_options' );
		$reg( '/channels/send', 'POST', 'psb_bc_api_send', 'publish_posts' );
		$reg( '/channels/queue', 'POST', 'psb_bc_api_queue', 'manage_options' );
		if ( function_exists( 'psb_stats_report' ) ) {
			$reg( '/stats', 'GET', 'psb_bc_api_stats', psb_stats_cap() );
		}
	}
);

/** Panel state. */
function psb_bc_api_get() {
	$s     = psb_bc_settings( true );
	$q     = psb_bc_backlog();
	$next  = psb_bc_drip_next();
	$bots  = array();
	foreach ( psb_bc_networks() as $net => $label ) {
		$bots[] = array(
			'net'   => $net,
			'label' => $label,
			'ready' => psb_bc_bot_ready( $net ),
			'own'   => psb_bc_uses_own_bot( $net ),
		);
	}
	$posts = array_map(
		static function ( $p ) {
			$st = psb_bc_post_status( $p->ID );
			return array(
				'id'     => $p->ID,
				'title'  => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
				'ts'     => (int) get_post_time( 'U', true, $p ),
				'status' => $st,
				'label'  => psb_bc_status_labels()[ $st ],
				'url'    => get_permalink( $p ),
			);
		},
		get_posts(
			array(
				'post_type'      => $s['types'] ? $s['types'] : array( 'post' ),
				'post_status'    => 'publish',
				'posts_per_page' => 15,
				'no_found_rows'  => true,
			)
		)
	);
	return array(
		'admin'    => current_user_can( 'manage_options' ),
		'settings' => array_intersect_key( $s, array_flip( array( 'auto', 'win_start', 'win_end', 'gap', 'drip_on', 'drip_day' ) ) ),
		'bots'     => $bots,
		'channels' => array_map(
			static function ( $c ) {
				return $c + array( 'url' => psb_bc_channel_url( $c ) );
			},
			$s['channels']
		),
		'queue'    => array(
			'count' => count( $q ),
			'next'  => $next,
			'today' => psb_bc_drip_today(),
			'gap'   => psb_bc_drip_gap(),
			'first' => $q ? html_entity_decode( get_the_title( $q[0] ), ENT_QUOTES, 'UTF-8' ) : '',
		),
		'recent'   => array_slice( psb_bc_recent(), 0, 15 ),
		'posts'    => $posts,
		'settingsUrl' => psb_bc_settings_url(),
	);
}

/** Save channels / timing. */
function psb_bc_api_save( WP_REST_Request $req ) {
	$in = (array) $req->get_json_params();
	$s  = psb_bc_sanitize_settings( array_intersect_key( $in, array_flip( array( 'channels', 'auto', 'win_start', 'win_end', 'gap', 'drip_day' ) ) ) );
	psb_bc_save_settings( $s );
	return psb_bc_api_get();
}

function psb_bc_api_check( WP_REST_Request $req ) {
	$c = psb_bc_channel( sanitize_key( (string) $req->get_param( 'id' ) ) );
	if ( ! $c ) {
		return new WP_Error( 'psb_bc', 'کانال پیدا نشد؛ ابتدا ذخیره کنید.', array( 'status' => 404 ) );
	}
	$r = psb_bc_check_channel( $c );
	return array( 'ok' => $r[0], 'message' => $r[1] );
}

function psb_bc_api_send( WP_REST_Request $req ) {
	$id = absint( $req->get_param( 'post' ) );
	if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
		return new WP_Error( 'psb_bc', 'دسترسی به این نوشته ندارید.', array( 'status' => 403 ) );
	}
	$why = psb_bc_blocked_reason( $id );
	if ( $why ) {
		return new WP_Error( 'psb_bc', $why, array( 'status' => 400 ) );
	}
	if ( ! psb_bc_active_channels() ) {
		return new WP_Error( 'psb_bc', 'هیچ کانال فعالی تعریف نشده است.', array( 'status' => 400 ) );
	}
	$log = psb_bc_dispatch( $id, null, true );
	$ok  = $log && count( array_filter( wp_list_pluck( $log, 'ok' ) ) ) === count( $log );
	return array(
		'ok'      => $ok,
		'message' => implode( ' | ', array_map( static function ( $l ) {
			return ( $l['name'] ?? '' ) . ': ' . $l['msg'];
		}, $log ) ),
		'state'   => psb_bc_api_get(),
	);
}

function psb_bc_api_queue( WP_REST_Request $req ) {
	$op = sanitize_key( (string) $req->get_param( 'op' ) );
	switch ( $op ) {
		case 'build':
			psb_bc_backlog_build();
			break;
		case 'start':
			if ( ! psb_bc_active_channels() ) {
				return new WP_Error( 'psb_bc', 'هیچ کانال فعالی با ربات متصل وجود ندارد.', array( 'status' => 400 ) );
			}
			if ( ! psb_bc_backlog() ) {
				psb_bc_backlog_build();
			}
			psb_bc_drip_set( true );
			break;
		case 'stop':
			psb_bc_drip_set( false );
			break;
		case 'clear':
			psb_bc_drip_set( false );
			update_option( 'psb_bc_backlog', array(), false );
			break;
		default:
			return new WP_Error( 'psb_bc', 'عملیات نامعتبر.', array( 'status' => 400 ) );
	}
	return psb_bc_api_get();
}

function psb_bc_api_stats( WP_REST_Request $req ) {
	$days = absint( $req->get_param( 'days' ) );
	return psb_stats_report( in_array( $days, array( 7, 14, 30, 90, 365 ), true ) ? $days : 30 );
}
