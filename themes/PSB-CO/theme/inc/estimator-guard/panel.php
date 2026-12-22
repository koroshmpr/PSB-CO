<?php
/**
 * Estimator guard — mobile panel (/panel/estimator/): the same state and actions as the dashboard page, as JSON.
 *
 *   GET  psb-panel/v1/guard        state: mode, tiles, pending, devices, users, today's report, last days, log
 *   POST psb-panel/v1/guard        {op, device, user, name, role, mode, ch} → {ok, type, message, data, state}
 *
 * Only administrators (manage_options) with panel access. Settings, bot tokens and signing keys stay in the dashboard.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

const PSB_EG_PANEL_OPS = array( 'mode', 'approve', 'reject', 'revoke', 'pending', 'rename', 'assign', 'delete', 'add_user', 'role', 'del_user', 'link', 'unlink', 'code', 'poll', 'report_now' );

function psb_eg_panel_can() {
	return ( function_exists( 'psb_panel_can' ) ? psb_panel_can() : true ) && current_user_can( 'manage_options' );
}

add_action(
	'rest_api_init',
	static function () {
		foreach ( array( 'GET' => 'psb_eg_panel_get', 'POST' => 'psb_eg_panel_post' ) as $method => $cb ) {
			register_rest_route(
				'psb-panel/v1',
				'/guard',
				array(
					'methods'             => $method,
					'callback'            => $cb,
					'permission_callback' => static function () {
						return psb_eg_panel_can() ? true : new WP_Error( 'rest_forbidden', 'دسترسی ندارید.', array( 'status' => rest_authorization_required_code() ) );
					},
				)
			);
		}
	}
);

function psb_eg_dev_json( $d ) {
	return array(
		'id'       => $d['id'],
		'name'     => $d['name'],
		'claimed'  => $d['claimed'],
		'user'     => $d['user'],
		'userName' => $d['user'] ? psb_eg_user_name( $d['user'] ) : ( 'rejected' === $d['status'] ? $d['claimed'] : '' ),
		'status'   => $d['status'],
		'label'    => psb_eg_status_label( $d['status'] ),
		'online'   => 'active' === $d['status'] && psb_eg_online( $d ),
		'seen'     => psb_eg_ago( $d['last_seen'] ),
		'created'  => psb_eg_ago( $d['created'] ),
		'project'  => (string) $d['project'],
		'version'  => (string) $d['version'],
		'platform' => (string) $d['platform'],
		'ip'       => (string) $d['last_ip'],
	);
}

function psb_eg_panel_state() {
	$devs = psb_eg_devices();
	uasort( $devs, static function ( $a, $b ) { return array( 'rejected' === $a['status'], (int) $b['last_seen'] ) <=> array( 'rejected' === $b['status'], (int) $a['last_seen'] ); } );
	$today = psb_eg_activity();
	$users = array();
	foreach ( psb_eg_users() as $u ) {
		$users[] = array(
			'id'      => $u['id'],
			'name'    => $u['name'],
			'admin'   => 'admin' === $u['role'],
			'bale'    => ! empty( $u['chats']['bale'] ),
			'tg'      => ! empty( $u['chats']['telegram'] ),
			'devices' => count( psb_eg_user_devices( $u['id'] ) ),
		);
	}
	$days = array();
	$all  = psb_eg_get( 'psb_eg_activity' );
	krsort( $all );
	foreach ( array_slice( $all, 0, 14, true ) as $day => $a ) {
		$who = array();
		$pr  = array();
		foreach ( $a as $dev_id => $x ) {
			$dd    = psb_eg_device( $dev_id );
			$who[] = $dd ? psb_eg_user_name( $dd['user'] ) : '—';
			$pr    = array_merge( $pr, array_keys( $x['projects'] ) );
		}
		$days[] = array(
			'label'    => psb_eg_day_label( $day ),
			'minutes'  => psb_eg_minutes( array_sum( array_column( $a, 'min' ) ) ),
			'users'    => implode( '، ', array_unique( $who ) ),
			'projects' => implode( '، ', array_slice( array_unique( $pr ), 0, 6 ) ),
		);
	}
	$log = array();
	foreach ( array_slice( psb_eg_get( 'psb_eg_log' ), 0, 40 ) as $e ) {
		$log[] = array( 'ago' => psb_eg_ago( $e['t'] ), 'text' => $e['text'], 'warn' => 'forged' === $e['kind'] );
	}
	$bots = array();
	foreach ( PSB_EG_CHANNELS as $ch => $label ) {
		$bots[] = array( 'label' => $label, 'ready' => (bool) psb_eg_bot_cfg( $ch ), 'own' => psb_eg_uses_own_bot( $ch ) );
	}
	$list = array_map( 'psb_eg_dev_json', array_values( $devs ) );
	return array(
		'mode'      => psb_eg_mode(),
		'modeSaved' => psb_eg_settings()['mode'],
		'modes'     => array( 'off' => psb_eg_mode_label( 'off' ), 'observe' => psb_eg_mode_label( 'observe' ), 'enforce' => psb_eg_mode_label( 'enforce' ) ),
		'forced'    => defined( 'PSB_EST_GUARD_DISABLE' ) && PSB_EST_GUARD_DISABLE,
		'online'    => count( array_filter( $list, static function ( $d ) { return $d['online']; } ) ),
		'active'    => count( array_filter( $list, static function ( $d ) { return 'active' === $d['status']; } ) ),
		'minutes'   => psb_eg_minutes( array_sum( array_column( $today, 'min' ) ) ),
		'maxDev'    => (int) psb_eg_settings()['max_devices'],
		'pending'   => array_values( array_filter( $list, static function ( $d ) { return 'pending' === $d['status']; } ) ),
		'devices'   => array_values( array_filter( $list, static function ( $d ) { return 'pending' !== $d['status']; } ) ), // rejected ones last: «وصل دوباره» undoes a wrong «رد»
		'users'     => $users,
		'bots'      => $bots,
		'report'    => psb_eg_report_text( psb_eg_today() ),
		'days'      => $days,
		'log'       => $log,
		'adminUrl'  => admin_url( 'edit.php?post_type=' . PSB_RFQ_CPT . '&page=psb-est-guard' ),
	);
}

function psb_eg_panel_get() {
	if ( 'off' !== psb_eg_mode() ) {
		psb_eg_poll();
	}
	return psb_eg_panel_state();
}

function psb_eg_panel_post( WP_REST_Request $req ) {
	$in = (array) $req->get_json_params();
	$op = sanitize_key( (string) ( $in['op'] ?? '' ) );
	if ( ! in_array( $op, PSB_EG_PANEL_OPS, true ) ) {
		return new WP_Error( 'psb_eg_op', 'این کار از پنل ممکن نیست؛ از پیشخوان انجام دهید.', array( 'status' => 400 ) );
	}
	$r = psb_eg_do( $op, $in, wp_get_current_user()->display_name, 'پنل' );
	return array(
		'ok'      => 'bad' !== $r[0],
		'type'    => $r[0],
		'message' => $r[1],
		'data'    => $r[2] ?? (object) array(),
		'state'   => psb_eg_panel_state(),
	);
}
