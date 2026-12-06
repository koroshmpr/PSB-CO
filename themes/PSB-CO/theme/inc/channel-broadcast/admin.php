<?php
/**
 * Channel broadcast — dashboard: settings screen (نوشته‌ها ← انتشار در کانال‌ها), the «انتشار در کانال‌ها» box on
 * the post editor, and a status column in the posts list.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		add_submenu_page( 'edit.php', 'انتشار در کانال‌های بله و تلگرام', 'انتشار در کانال‌ها', 'manage_options', PSB_BC_PAGE, 'psb_bc_settings_page' );
	}
);

/** Flash message for the next screen. */
function psb_bc_flash( $msg = null, $ok = true ) {
	$key = 'psb_bc_msg_' . get_current_user_id();
	if ( null === $msg ) {
		$m = get_transient( $key );
		delete_transient( $key );
		return $m;
	}
	set_transient( $key, array( $ok, $msg ), 120 );
}

/* -------------------------------------------------------------------------
 * Settings: save + actions
 * ---------------------------------------------------------------------- */

add_action(
	'admin_post_psb_bc_settings',
	static function () {
		check_admin_referer( 'psb_bc_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		$in  = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore
		$in['_form'] = 1;
		$s = psb_bc_sanitize_settings( $in );
		psb_bc_save_settings( $s );
		$bin  = isset( $_POST['bots'] ) && is_array( $_POST['bots'] ) ? wp_unslash( $_POST['bots'] ) : array(); // phpcs:ignore
		$bots = psb_bc_own_bots();
		foreach ( array_keys( psb_bc_networks() ) as $net ) {
			if ( ! isset( $bin[ $net ] ) || ! is_array( $bin[ $net ] ) ) {
				continue;
			}
			$b = $bin[ $net ];
			if ( 'own' === ( $b['mode'] ?? '' ) ) {
				$tok = preg_replace( '/\s+/', '', (string) ( $b['token'] ?? '' ) );
				if ( '' !== $tok && preg_match( '/^[A-Za-z0-9:_\-]{20,200}$/', $tok ) ) {
					$bots[ $net ]['token'] = $tok;
				}
				$base                 = esc_url_raw( trim( (string) ( $b['base'] ?? '' ) ), array( 'https', 'http' ) );
				$bots[ $net ]['base'] = $base ? untrailingslashit( $base ) : '';
			} else {
				$bots[ $net ] = array( 'token' => '', 'base' => '' );
			}
		}
		update_option( 'psb_bc_bots', $bots, false );
		$msg = array( true, 'تنظیمات ذخیره شد.' );

		$do = isset( $_POST['do'] ) ? sanitize_text_field( wp_unslash( $_POST['do'] ) ) : '';
		if ( 0 === strpos( $do, 'bot:' ) && isset( psb_bc_networks()[ substr( $do, 4 ) ] ) ) {
			$net = substr( $do, 4 );
			$cfg = psb_bc_bot_cfg( $net );
			if ( empty( $cfg['token'] ) ) {
				$msg = array( false, 'توکنی برای ربات ' . psb_bc_networks()[ $net ] . ' وجود ندارد.' );
			} else {
				psb_rfq_reset_breaker( psb_rfq_bot_base( $net, $cfg ) );
				$r   = psb_rfq_bot_call( $net, $cfg, 'getMe', array() );
				$msg = $r[0] ? array( true, 'ربات ' . psb_bc_networks()[ $net ] . ' متصل است: @' . ( $r[2]['result']['username'] ?? '?' ) . ( psb_bc_uses_own_bot( $net ) ? ' (ربات جداگانه انتشار)' : ' (ربات استعلام‌ها)' ) ) : array( false, 'ربات پاسخ نداد: ' . $r[1] );
			}
		} elseif ( 0 === strpos( $do, 'check:' ) ) {
			$c   = psb_bc_channel( substr( $do, 6 ) );
			$r   = $c ? psb_bc_check_channel( $c ) : array( false, 'کانال پیدا نشد؛ ابتدا ذخیره کنید.' );
			$msg = array( $r[0], ( $c ? $c['name'] . ': ' : '' ) . $r[1] );
		} elseif ( 0 === strpos( $do, 'preview:' ) ) {
			$net = substr( $do, 8 );
			$pid = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
			$r   = $pid && isset( psb_bc_networks()[ $net ] ) ? psb_bc_preview( $pid, $net ) : array( false, 'یک مقاله انتخاب کنید.' );
			$msg = array( $r[0], $r[1] );
		} elseif ( 'send' === $do ) {
			$pid = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
			$why = $pid ? psb_bc_blocked_reason( $pid ) : 'یک مقاله انتخاب کنید.';
			if ( $why ) {
				$msg = array( false, $why );
			} else {
				$log = psb_bc_dispatch( $pid, null, true );
				$ok  = $log && count( array_filter( wp_list_pluck( $log, 'ok' ) ) ) === count( $log );
				$msg = array( $ok, '«' . get_the_title( $pid ) . '»: ' . implode( ' | ', array_map( static function ( $l ) {
					return ( $l['name'] ?? '' ) . ' ← ' . $l['msg'];
				}, $log ) ) );
			}
		} elseif ( 'q_build' === $do ) {
			$msg = array( true, 'صف ساخته شد: ' . psb_bc_n( psb_bc_backlog_build() ) . ' مقاله منتشرشده که هنوز به کانال‌ها ارسال نشده‌اند. برای شروع ارسال تدریجی، «شروع ارسال تدریجی» را بزنید.' );
		} elseif ( 'q_start' === $do ) {
			if ( ! psb_bc_active_channels() ) {
				$msg = array( false, 'هیچ کانال فعالی با ربات متصل وجود ندارد.' );
			} else {
				if ( ! psb_bc_backlog() ) {
					psb_bc_backlog_build();
				}
				psb_bc_drip_set( true );
				$next = psb_bc_drip_next();
				$msg  = array( true, 'ارسال تدریجی شروع شد. اولین ارسال: ' . ( $next ? psb_bc_when( $next ) : '—' ) );
			}
		} elseif ( 'q_stop' === $do ) {
			psb_bc_drip_set( false );
			$msg = array( true, 'ارسال تدریجی متوقف شد؛ صف باقی است و با «شروع» ادامه می‌یابد.' );
		} elseif ( 'q_clear' === $do ) {
			psb_bc_drip_set( false );
			update_option( 'psb_bc_backlog', array(), false );
			$msg = array( true, 'صف خالی شد.' );
		}
		psb_bc_flash( $msg[1], $msg[0] );
		wp_safe_redirect( psb_bc_settings_url() );
		exit;
	}
);

/** Recent published posts for the «send / preview» select. */
function psb_bc_recent_posts( $n = 30 ) {
	return get_posts(
		array(
			'post_type'      => psb_bc_settings()['types'] ? psb_bc_settings()['types'] : array( 'post' ),
			'post_status'    => 'publish',
			'posts_per_page' => $n,
			'no_found_rows'  => true,
		)
	);
}

/* -------------------------------------------------------------------------
 * Settings screen
 * ---------------------------------------------------------------------- */

/** Icon helper for the settings screen (theme icon set; empty when unavailable). */
function psb_bc_i( $name, $class = 'psb-bc-ic' ) {
	return function_exists( 'psb_icon' ) ? psb_icon( $name, $class ) : '';
}

/** Screen styles (brand tokens: DESIGN.md). */
function psb_bc_admin_css() {
	return '<style>
.psb-bc{max-width:1240px;color:#14171C}
.psb-bc *{box-sizing:border-box}
.psb-bc-ic{width:18px;height:18px;flex:none}
.psb-bc-sr{position:absolute!important;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);padding:0;border:0}
.psb-bc-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin:14px 0 16px}
.psb-bc-head h1{font-size:22px;font-weight:700;margin:0 0 4px;padding:0;line-height:1.5}
.psb-bc-head p{margin:0;color:#525C6B;font-size:13px;max-width:760px;line-height:1.9}
.psb-bc .notice{margin:0 0 16px}
.psb-bc-tiles{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:0 0 16px}
.psb-bc-tile{background:#fff;border:1px solid #D9DEE5;border-radius:8px;padding:12px 14px;min-width:0}
.psb-bc-tile span{display:block;font-size:12px;color:#525C6B}
.psb-bc-tile b{display:flex;align-items:center;gap:6px;font-size:16px;margin:4px 0 2px;line-height:1.5}
.psb-bc-tile small{display:block;font-size:12px;color:#525C6B;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.psb-bc-dot{width:8px;height:8px;border-radius:50%;background:#9AA3AF;flex:none}
.psb-bc-dot.is-ok{background:#15803D}.psb-bc-dot.is-bad{background:#D60F1A}.psb-bc-dot.is-warn{background:#B45309}
.psb-bc-flow{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:0;background:#fff;border:1px solid #D9DEE5;border-radius:8px;margin:0 0 16px;overflow:hidden}
.psb-bc-step{padding:14px 16px;position:relative;border-inline-start:1px solid #EEF1F4}
.psb-bc-step:first-child{border-inline-start:0}
.psb-bc-step em{font-style:normal;display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:#14171C;color:#fff;font-size:12px;margin-inline-end:6px}
.psb-bc-step b{font-size:13px}
.psb-bc-step p{margin:6px 0 0;font-size:12px;color:#525C6B;line-height:1.9}
.psb-bc-todo{background:#FFF8F1;border:1px solid #F3D9BF;border-radius:8px;padding:12px 16px;margin:0 0 16px}
.psb-bc-todo b{display:block;margin-bottom:6px}
.psb-bc-todo ul{margin:0;padding:0;list-style:none}
.psb-bc-todo li{display:flex;gap:8px;align-items:flex-start;margin:4px 0;font-size:13px;line-height:1.8}
.psb-bc-todo li .psb-bc-ic{color:#B45309;margin-top:3px}
.psb-bc-layout{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:16px;align-items:start}
.psb-bc-side{position:sticky;top:46px;display:flex;flex-direction:column;gap:12px}
.psb-bc-card{background:#fff;border:1px solid #D9DEE5;border-radius:8px;margin:0 0 16px}
.psb-bc-card>header{display:flex;gap:12px;padding:14px 18px;border-bottom:1px solid #EEF1F4}
.psb-bc-num{flex:none;width:28px;height:28px;border-radius:6px;background:#F3F5F8;color:#14171C;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px}
.psb-bc-card h2{font-size:15px;margin:2px 0 2px;padding:0}
.psb-bc-card>header p{margin:0;font-size:12.5px;color:#525C6B;line-height:1.9}
.psb-bc-body{padding:14px 18px}
.psb-bc-field{display:grid;grid-template-columns:190px minmax(0,1fr);gap:4px 16px;padding:12px 0;border-top:1px solid #F1F3F6}
.psb-bc-field:first-child{border-top:0;padding-top:2px}
.psb-bc-field>label,.psb-bc-field>.psb-bc-lab{font-weight:600;font-size:13px;padding-top:6px}
.psb-bc-help{display:block;font-size:12px;color:#525C6B;line-height:1.9;margin-top:4px}
.psb-bc input[type=text],.psb-bc input[type=url],.psb-bc input[type=password],.psb-bc input[type=number],.psb-bc select,.psb-bc textarea{border:1px solid #D9DEE5;border-radius:6px;min-height:34px;box-shadow:none}
.psb-bc input:focus,.psb-bc select:focus,.psb-bc textarea:focus{border-color:#14171C;box-shadow:0 0 0 1px #14171C;outline:0}
.psb-bc input[type=number]{width:72px}
.psb-bc select{background-position:left 8px top 55%;padding:0 10px 0 28px}
.psb-bc .w-full{width:100%;max-width:520px}
.psb-bc-checks label{display:flex;gap:8px;align-items:flex-start;margin:0 0 8px;font-size:13px;line-height:1.7}
.psb-bc-checks label input{margin-top:3px}
.psb-bc-checks small{display:block;color:#525C6B;font-size:12px}
.psb-bc-inline{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.psb-bc .button{border-radius:6px;min-height:34px;line-height:32px;padding:0 14px;border-color:#D9DEE5;color:#14171C;background:#fff;display:inline-flex;align-items:center;gap:6px}
.psb-bc .button:hover{border-color:#14171C;color:#14171C;background:#F8F9FB}
.psb-bc .button-primary{background:#D60F1A;border-color:#D60F1A;color:#fff}
.psb-bc .button-primary:hover,.psb-bc .button-primary:focus{background:#B30C16;border-color:#B30C16;color:#fff}
.psb-bc .button-link-delete{color:#B91C1C}
.psb-bc-pill{display:inline-flex;align-items:center;gap:5px;font-size:12px;border-radius:999px;padding:2px 10px;background:#F3F5F8;color:#525C6B;white-space:nowrap;font-weight:500}
.psb-bc-pill.is-ok{background:#ECFDF3;color:#15803D}.psb-bc-pill.is-bad{background:#FEF2F2;color:#B91C1C}.psb-bc-pill.is-warn{background:#FFF7ED;color:#B45309}
.psb-bc-bots{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.psb-bc-bot{border:1px solid #D9DEE5;border-radius:8px;padding:12px 14px}
.psb-bc-bot h3{display:flex;justify-content:space-between;align-items:center;margin:0 0 10px;font-size:14px}
.psb-bc-seg{display:flex;flex-direction:column;gap:6px}
.psb-bc-seg label{display:flex;gap:8px;align-items:flex-start;border:1px solid #D9DEE5;border-radius:6px;padding:8px 10px;cursor:pointer;font-size:13px;line-height:1.7}
.psb-bc-seg label:has(input:checked){border-color:#14171C;background:#F8F9FB}
.psb-bc-seg label input{margin-top:4px}
.psb-bc-seg small{display:block;color:#525C6B;font-size:12px}
.psb-bc-own{margin-top:8px;display:flex;flex-direction:column;gap:6px}
.psb-bc-bot:not(.is-own) .psb-bc-own{display:none}
.psb-bc-bot .psb-bc-actions{margin-top:10px}
.psb-bc-chs{display:flex;flex-direction:column;gap:10px}
.psb-bc-ch{border:1px solid #D9DEE5;border-radius:8px;padding:12px 14px;display:grid;grid-template-columns:auto 130px minmax(0,1fr) minmax(0,1fr);gap:10px 12px;align-items:center}
.psb-bc-ch[hidden]{display:none}
.psb-bc-ch.is-off{background:#FAFBFC}
.psb-bc-ch.is-off .psb-bc-ch-meta{opacity:.75}
.psb-bc-ch input[type=text],.psb-bc-ch select{width:100%}
.psb-bc-ch-meta{grid-column:1/-1;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;font-size:12px;color:#525C6B;border-top:1px dashed #E6E9EE;padding-top:8px}
.psb-bc-ch-meta .psb-bc-inline .button{min-height:30px;line-height:28px;font-size:12px;padding:0 10px}
.psb-bc-ch small.psb-bc-cap{display:block;font-size:11px;color:#525C6B;margin-bottom:3px}
.psb-bc-sw{position:relative;display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;font-weight:600;white-space:nowrap}
.psb-bc-sw input{position:absolute;opacity:0;width:1px;height:1px}
.psb-bc-sw i{width:38px;height:22px;border-radius:999px;background:#C9CFD8;position:relative;transition:background .15s;flex:none}
.psb-bc-sw i:after{content:"";position:absolute;top:3px;right:3px;width:16px;height:16px;border-radius:50%;background:#fff;transition:transform .15s;box-shadow:0 1px 2px rgba(0,0,0,.2)}
.psb-bc-sw input:checked+i{background:#15803D}
.psb-bc-sw input:checked+i:after{transform:translateX(-16px)}
.psb-bc-sw input:focus-visible+i{outline:2px solid #14171C;outline-offset:2px}
.psb-bc-add{margin-top:10px}
.psb-bc details.psb-bc-how{margin-top:12px;border:1px solid #EEF1F4;border-radius:6px;padding:8px 12px;background:#FAFBFC}
.psb-bc details.psb-bc-how summary{cursor:pointer;font-weight:600;font-size:13px}
.psb-bc details.psb-bc-how ol{margin:8px 0 0;padding-inline-start:20px;font-size:12.5px;line-height:2;color:#14171C}
.psb-bc code{font-size:12px;background:#F3F5F8;border-radius:4px;padding:1px 5px}
.psb-bc-clock{direction:ltr;margin-top:10px;max-width:520px}
.psb-bc-clock-bar{display:grid;grid-template-columns:repeat(24,1fr);gap:2px}
.psb-bc-clock-bar i{height:14px;background:#E6E9EE;border-radius:2px;position:relative}
.psb-bc-clock-bar i.on{background:#14171C}
.psb-bc-clock-bar i.now:after{content:"";position:absolute;left:50%;top:-5px;bottom:-5px;width:2px;margin-left:-1px;background:#D60F1A;border-radius:1px}
.psb-bc-clock-axis{display:flex;justify-content:space-between;font-size:11px;color:#525C6B;margin-top:4px}
.psb-bc-clock-key{direction:rtl;display:flex;gap:14px;font-size:11.5px;color:#525C6B;margin-top:6px}
.psb-bc-clock-key span{display:inline-flex;align-items:center;gap:5px}
.psb-bc-clock-key i{display:inline-block;width:12px;height:8px;border-radius:2px;background:#14171C}
.psb-bc-clock-key i.off{background:#E6E9EE}.psb-bc-clock-key i.now{width:2px;height:12px;background:#D60F1A}
.psb-bc-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-bottom:12px}
.psb-bc-kpis div{border:1px solid #EEF1F4;border-radius:6px;padding:8px 10px}
.psb-bc-kpis span{display:block;font-size:11.5px;color:#525C6B}
.psb-bc-kpis b{display:block;font-size:14px;margin-top:2px;line-height:1.6}
.psb-bc-note{display:flex;gap:8px;align-items:flex-start;font-size:12.5px;line-height:1.9;background:#F8F9FB;border-radius:6px;padding:8px 12px;margin:0 0 12px;color:#14171C}
.psb-bc-note .psb-bc-ic{color:#525C6B;margin-top:3px}
.psb-bc-note.is-warn{background:#FFF7ED}.psb-bc-note.is-warn .psb-bc-ic{color:#B45309}
.psb-bc-tbl{width:100%;border-collapse:collapse;font-size:12.5px}
.psb-bc-tbl th{text-align:right;font-weight:600;color:#525C6B;font-size:12px;padding:6px 8px;border-bottom:1px solid #D9DEE5}
.psb-bc-tbl td{padding:8px;border-bottom:1px solid #F1F3F6;vertical-align:top;line-height:1.8}
.psb-bc-tbl tr:last-child td{border-bottom:0}
.psb-bc-tbl .muted{color:#525C6B}
.psb-bc-empty{color:#525C6B;font-size:13px;padding:6px 0}
.psb-bc-sub{font-size:13px;font-weight:700;margin:16px 0 6px}
.psb-bc-sub:first-child{margin-top:0}
.psb-bc-box{background:#fff;border:1px solid #D9DEE5;border-radius:8px;padding:14px}
.psb-bc-box h2{font-size:14px;margin:0 0 4px;padding:0}
.psb-bc-box>p{margin:0 0 10px;font-size:12px;color:#525C6B;line-height:1.8}
.psb-bc-tg{background:#E7EEF4;border-radius:8px;padding:12px}
.psb-bc-msg{background:#fff;border-radius:10px 10px 10px 4px;overflow:hidden;box-shadow:0 1px 1px rgba(0,0,0,.08);max-width:100%}
.psb-bc-msg img{display:block;width:100%;height:auto;aspect-ratio:16/10;object-fit:cover}
.psb-bc-msg-t{padding:8px 10px;font-size:12.5px;line-height:1.85;word-wrap:break-word}
.psb-bc-msg-t a{color:#2481CC;text-decoration:none}
.psb-bc-msg-meta{text-align:left;font-size:10.5px;color:#9AA3AF;padding:0 10px 6px;direction:ltr}
.psb-bc-kb{display:flex;flex-direction:column;gap:4px;margin-top:4px}
.psb-bc-kb span{display:block;text-align:center;background:rgba(255,255,255,.65);border-radius:6px;padding:7px 8px;font-size:12px;font-weight:600;color:#14171C}
.psb-bc-len{display:flex;justify-content:space-between;font-size:11.5px;color:#525C6B;margin-top:8px}
.psb-bc-save .button-primary{width:100%;justify-content:center;min-height:40px;font-size:14px}
.psb-bc-save p{margin:8px 0 0;font-size:12px;color:#525C6B;line-height:1.8}
@media (max-width:1180px){.psb-bc-layout{grid-template-columns:1fr}.psb-bc-side{position:static}}
@media (max-width:900px){.psb-bc-tiles,.psb-bc-flow,.psb-bc-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.psb-bc-bots{grid-template-columns:1fr}.psb-bc-ch{grid-template-columns:1fr 1fr}.psb-bc-field{grid-template-columns:1fr}.psb-bc-step{border-inline-start:0;border-top:1px solid #EEF1F4}}
</style>';
}

/** Small behaviour: bot mode, channel switches, add-channel, live clock bar. */
function psb_bc_admin_js() {
	return <<<'JS'
<script>
(function () {
	var root = document.querySelector('.psb-bc');
	if (!root) return;
	root.querySelectorAll('.psb-bc-bot').forEach(function (b) {
		b.querySelectorAll('input[type=radio]').forEach(function (r) {
			r.addEventListener('change', function () { b.classList.toggle('is-own', r.value === 'own' && r.checked); });
		});
	});
	root.querySelectorAll('.psb-bc-ch').forEach(function (c) {
		var t = c.querySelector('.psb-bc-sw input');
		if (t) t.addEventListener('change', function () { c.classList.toggle('is-off', !t.checked); });
	});
	var add = root.querySelector('[data-bc-add]');
	if (add) add.addEventListener('click', function () {
		var n = root.querySelector('.psb-bc-ch[hidden]');
		if (n) { n.hidden = false; var i = n.querySelector('input[type=text]'); if (i) i.focus(); }
		if (!root.querySelector('.psb-bc-ch[hidden]')) add.hidden = true;
	});
	var fa = function (n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
	var ws = root.querySelector('[name="s[win_start]"]'), we = root.querySelector('[name="s[win_end]"]');
	var bar = root.querySelector('.psb-bc-clock-bar'), out = root.querySelector('[data-bc-win]');
	function clock() {
		if (!ws || !we || !bar) return;
		var a = parseInt(ws.value, 10) || 0, z = parseInt(we.value, 10) || 0;
		bar.querySelectorAll('i').forEach(function (i, h) { i.classList.toggle('on', h >= a && h < z); });
		if (out) out.textContent = z > a ? 'هر روز از ساعت ' + fa(a) + ' تا ' + fa(z) + ' (' + fa(z - a) + ' ساعت)' : 'ساعت پایان باید بعد از ساعت شروع باشد.';
	}
	if (ws) { ws.addEventListener('input', clock); we.addEventListener('input', clock); }
})();
</script>
JS;
}

/** Upcoming channel sends from WP-Cron (time + post). */
function psb_bc_upcoming( $n = 8 ) {
	$out = array();
	foreach ( (array) _get_cron_array() as $ts => $hooks ) {
		if ( empty( $hooks['psb_bc_send'] ) ) {
			continue;
		}
		foreach ( $hooks['psb_bc_send'] as $ev ) {
			$out[] = array( 't' => (int) $ts, 'post' => (int) ( $ev['args'][0] ?? 0 ) );
		}
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return $a['t'] <=> $b['t'];
		}
	);
	return array_slice( $out, 0, $n );
}

function psb_bc_settings_page() {
	$s      = psb_bc_settings( true );
	$nets   = psb_bc_networks();
	$rfq    = function_exists( 'psb_rfq_settings_url' ) ? psb_rfq_settings_url( 'psb-rfq-channels' ) : admin_url();
	$own    = psb_bc_own_bots();
	$recent = psb_bc_recent();
	$active = psb_bc_active_channels();
	$q      = psb_bc_backlog();
	$next_q = psb_bc_drip_next();
	$up     = psb_bc_upcoming();
	$posts  = psb_bc_recent_posts();
	$n      = 'psb_bc_n';
	$h      = static function ( $hour ) use ( $n ) {
		return $n( (int) $hour ) . ':۰۰';
	};

	echo psb_bc_admin_css(); // phpcs:ignore
	echo '<div class="wrap psb-bc" dir="rtl">';

	// Header.
	echo '<div class="psb-bc-head"><div><h1>انتشار خودکار مقاله‌ها در کانال‌های بله و تلگرام</h1>'
		. '<p>این بخش هر مقاله تازه سایت را خودکار به کانال‌های شرکت می‌فرستد: تصویر، عنوان، دو تا سه پاراگراف و دکمه‌ای که خواننده را به همان مقاله در سایت می‌برد. نتیجه: هر مقاله یک پیوند ورودی تازه و بازدید از کانال‌ها می‌گیرد.</p></div>'
		. '<a class="button" href="' . esc_url( admin_url( 'index.php?page=psb-stats' ) ) . '">' . psb_bc_i( 'report' ) . 'آمار بازدید</a></div>'; // phpcs:ignore
	echo '<hr class="wp-header-end">';

	$m = psb_bc_flash();
	if ( $m ) {
		echo '<div class="notice notice-' . ( $m[0] ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( $m[1] ) . '</p></div>';
	}

	// Status tiles.
	$last_ok = null;
	foreach ( $recent as $r ) {
		if ( $r['ok'] ) {
			$last_ok = $r;
			break;
		}
	}
	$in_win  = psb_bc_in_window( time() );
	$next_up = $up ? $up[0] : null;
	$tiles   = array(
		array(
			'ارسال خودکار',
			$s['auto'] ? 'روشن' : 'خاموش',
			$s['auto'] ? 'ok' : 'bad',
			$s['auto'] ? 'هر مقاله تازه ارسال می‌شود' : 'فقط ارسال دستی انجام می‌شود',
		),
		array(
			'کانال‌های فعال',
			$n( count( $active ) ) . ' از ' . $n( count( $s['channels'] ) ),
			$active ? 'ok' : 'bad',
			$active ? implode( '، ', wp_list_pluck( $active, 'name' ) ) : 'هیچ کانالی آماده ارسال نیست',
		),
		array(
			'ساعت مجاز ارسال',
			$h( $s['win_start'] ) . ' تا ' . $h( $s['win_end'] ),
			$in_win ? 'ok' : 'warn',
			$in_win ? 'اکنون داخل بازه است' : 'اکنون خارج از بازه است؛ ارسال‌ها منتظر می‌مانند',
		),
		$next_up
			? array( 'ارسال بعدی', psb_bc_when( $next_up['t'] ), 'ok', get_the_title( $next_up['post'] ) )
			: array( 'آخرین ارسال موفق', $last_ok ? psb_bc_when( $last_ok['t'] ) : 'هنوز ندارد', $last_ok ? 'ok' : '', $last_ok ? $last_ok['title'] : 'پس از اولین ارسال اینجا نمایش داده می‌شود' ),
	);
	echo '<div class="psb-bc-tiles">';
	foreach ( $tiles as $t ) {
		echo '<div class="psb-bc-tile"><span>' . esc_html( $t[0] ) . '</span><b><i class="psb-bc-dot' . ( $t[2] ? ' is-' . esc_attr( $t[2] ) : '' ) . '"></i>' . esc_html( $t[1] ) . '</b><small title="' . esc_attr( $t[3] ) . '">' . esc_html( $t[3] ) . '</small></div>';
	}
	echo '</div>';

	// How it works.
	$steps = array(
		array( 'مقاله منتشر می‌شود', 'از جمله مقاله‌های زمان‌بندی‌شده، در لحظه انتشار. مقاله‌های قدیمی خودکار ارسال نمی‌شوند.' ),
		array( 'کمی صبر می‌کند', $n( $s['delay'] ) . ' دقیقه فرصت برای اصلاح آخرین لحظه؛ سپس نوبت ارسال گرفته می‌شود.' ),
		array( 'نوبت مناسب را پیدا می‌کند', 'فقط بین ساعت ' . $n( $s['win_start'] ) . ' تا ' . $n( $s['win_end'] ) . ' و دست‌کم ' . $n( $s['gap'] ) . ' دقیقه بعد از پست قبلی؛ شب‌ها چیزی ارسال نمی‌شود.' ),
		array( 'در همه کانال‌های روشن ارسال می‌شود', 'نتیجه هر کانال در صفحه همان مقاله و پایین همین صفحه ثبت می‌شود؛ خطا تا ۳ بار دوباره امتحان می‌شود.' ),
	);
	echo '<div class="psb-bc-flow" aria-label="روند کار">';
	foreach ( $steps as $i => $st ) {
		echo '<div class="psb-bc-step"><em>' . esc_html( $n( $i + 1 ) ) . '</em><b>' . esc_html( $st[0] ) . '</b><p>' . esc_html( $st[1] ) . '</p></div>';
	}
	echo '</div>';

	// Setup checklist (only what is missing).
	$todo = array();
	foreach ( $nets as $net => $label ) {
		$has = array_filter(
			$s['channels'],
			static function ( $c ) use ( $net ) {
				return ! empty( $c['on'] ) && $c['net'] === $net;
			}
		);
		if ( $has && ! psb_bc_bot_ready( $net ) ) {
			$todo[] = 'ربات ' . $label . ' توکن ندارد؛ در بخش ۱ ربات را مشخص کنید یا توکن ربات استعلام‌ها را در «اتصال بات‌ها» وارد کنید.';
		}
	}
	if ( ! $active ) {
		$todo[] = 'هیچ کانال روشنی با ربات آماده وجود ندارد؛ در بخش ۲ دست‌کم یک کانال را روشن کنید.';
	}
	if ( ! $s['auto'] ) {
		$todo[] = 'ارسال خودکار خاموش است؛ مقاله‌های تازه فقط با «ارسال همین حالا» به کانال‌ها می‌روند (بخش ۳).';
	}
	$checked = array_filter( $recent, static function ( $r ) {
		return ! empty( $r['ok'] );
	} );
	if ( $active && ! $checked ) {
		$todo[] = 'هنوز ارسالی ثبت نشده است. برای اطمینان، کنار هر کانال «بررسی اتصال» را بزنید؛ این دکمه چیزی منتشر نمی‌کند.';
	}
	if ( $todo ) {
		echo '<div class="psb-bc-todo"><b>برای آماده شدن کامل:</b><ul>';
		foreach ( $todo as $t ) {
			echo '<li>' . psb_bc_i( 'clock' ) . '<span>' . esc_html( $t ) . '</span></li>'; // phpcs:ignore
		}
		echo '</ul></div>';
	}

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="psb_bc_settings">';
	wp_nonce_field( 'psb_bc_settings' );
	// Enter in any field = save (the first submit button is the form default).
	echo '<button type="submit" name="do" value="save" class="psb-bc-sr" tabindex="-1" aria-hidden="true">ذخیره</button>';
	echo '<div class="psb-bc-layout"><div class="psb-bc-main">';

	$card = static function ( $num, $title, $desc ) use ( $n ) {
		echo '<section class="psb-bc-card"><header><span class="psb-bc-num">' . esc_html( $n( $num ) ) . '</span><div><h2>' . esc_html( $title ) . '</h2><p>' . $desc . '</p></div></header><div class="psb-bc-body">'; // phpcs:ignore
	};
	$end  = static function () {
		echo '</div></section>';
	};
	$cb   = static function ( $k, $label, $help = '' ) use ( $s ) {
		return '<label><input type="checkbox" name="s[' . esc_attr( $k ) . ']" value="1" ' . checked( ! empty( $s[ $k ] ), true, false ) . '><span>' . esc_html( $label ) . ( $help ? '<small>' . esc_html( $help ) . '</small>' : '' ) . '</span></label>';
	};
	$num  = static function ( $k, $min, $max ) use ( $s ) {
		return '<input type="number" min="' . (int) $min . '" max="' . (int) $max . '" name="s[' . esc_attr( $k ) . ']" value="' . (int) $s[ $k ] . '">';
	};
	$field = static function ( $label, $html, $help = '', $for = '' ) {
		echo '<div class="psb-bc-field"><span class="psb-bc-lab">' . esc_html( $label ) . '</span><div>' . $html . ( $help ? '<span class="psb-bc-help">' . $help . '</span>' : '' ) . '</div></div>'; // phpcs:ignore
	};

	/* 1 — Bots */
	$card( 1, 'ربات ارسال‌کننده', 'ربات، پیام را از طرف سایت در کانال می‌گذارد. پیش‌فرض همان رباتی است که درخواست‌های استعلام قیمت را می‌فرستد؛ نیازی به ساخت ربات تازه نیست. فقط اگر می‌خواهید پست‌های کانال از ربات دیگری ارسال شود، «ربات جداگانه» را انتخاب کنید.' );
	echo '<div class="psb-bc-bots">';
	foreach ( $nets as $net => $label ) {
		$rfq_cfg = psb_rfq_channels()[ $net ] ?? array();
		$uses    = '' !== $own[ $net ]['token'];
		$ready   = psb_bc_bot_ready( $net );
		$fn      = 'bots[' . $net . ']';
		echo '<div class="psb-bc-bot' . ( $uses ? ' is-own' : '' ) . '"><h3><span>ربات ' . esc_html( $label ) . '</span><span class="psb-bc-pill ' . ( $ready ? 'is-ok' : 'is-bad' ) . '">' . ( $ready ? 'آماده' : 'توکن ندارد' ) . '</span></h3><div class="psb-bc-seg">';
		echo '<label><input type="radio" name="' . esc_attr( $fn ) . '[mode]" value="rfq" ' . checked( ! $uses, true, false ) . '><span>همان ربات استعلام‌ها <small>'
			. ( empty( $rfq_cfg['token'] ) ? 'توکن آن هنوز وارد نشده است — <a href="' . esc_url( $rfq ) . '">اتصال بات‌ها</a>' : 'توکن ' . esc_html( psb_bc_mask( $rfq_cfg['token'] ) ) . ' · تنظیم در «استعلام‌ها ← اتصال بات‌ها»' )
			. '</small></span></label>';
		echo '<label><input type="radio" name="' . esc_attr( $fn ) . '[mode]" value="own" ' . checked( $uses, true, false ) . '><span>ربات جداگانه برای کانال‌ها <small>یک ربات دیگر که فقط مقاله‌ها را منتشر می‌کند</small></span></label>';
		echo '</div><div class="psb-bc-own"><input type="password" autocomplete="off" dir="ltr" class="w-full" name="' . esc_attr( $fn ) . '[token]" value="" placeholder="' . esc_attr( $uses ? 'ذخیره‌شده ' . psb_bc_mask( $own[ $net ]['token'] ) . ' — خالی بماند = بدون تغییر' : 'توکن ربات (از BotFather' . ( 'bale' === $net ? ' بله' : ' تلگرام' ) . ')' ) . '">';
		echo '<input type="url" dir="ltr" class="w-full" name="' . esc_attr( $fn ) . '[base]" value="' . esc_attr( $own[ $net ]['base'] ) . '" placeholder="نشانی API (اختیاری؛ خالی = همان نشانی ربات استعلام‌ها)"></div>';
		echo '<div class="psb-bc-actions"><button class="button" name="do" value="bot:' . esc_attr( $net ) . '">' . psb_bc_i( 'check' ) . 'ذخیره و بررسی ربات</button></div></div>'; // phpcs:ignore
	}
	echo '</div><div class="psb-bc-note" style="margin:12px 0 0">' . psb_bc_i( 'shield' ) . '<span>توکن ربات فقط در پایگاه‌داده سایت نگه‌داری می‌شود و هیچ‌جا به‌طور کامل نمایش داده نمی‌شود.</span></div>'; // phpcs:ignore
	$end();

	/* 2 — Channels */
	$card( 2, 'کانال‌ها', 'هر مقاله در <b>همه کانال‌های روشن</b> ارسال می‌شود. برای اینکه ارسال کار کند، ربات هر پیام‌رسان باید در کانال آن <b>مدیر (ادمین)</b> با اجازه «ارسال پیام» باشد.' );
	$last = array();
	foreach ( $recent as $r ) {
		if ( ! isset( $last[ $r['ch'] ] ) ) {
			$last[ $r['ch'] ] = $r;
		}
	}
	$rows = $s['channels'];
	$base = count( $rows );
	for ( $k = 0; $k < 3; $k++ ) {
		$rows[] = array( 'id' => '', 'net' => $k % 2 ? 'bale' : 'telegram', 'chat' => '', 'name' => '', 'on' => 1 );
	}
	echo '<div class="psb-bc-chs">';
	foreach ( $rows as $i => $c ) {
		$fn  = 's[channels][' . $i . ']';
		$new = $i >= $base;
		$on  = ! empty( $c['on'] );
		echo '<div class="psb-bc-ch' . ( $on ? '' : ' is-off' ) . '"' . ( $new ? ' hidden' : '' ) . '>';
		echo '<input type="hidden" name="' . esc_attr( $fn ) . '[id]" value="' . esc_attr( $c['id'] ) . '">';
		echo '<label class="psb-bc-sw" title="روشن = مقاله‌ها در این کانال ارسال می‌شوند"><input type="checkbox" name="' . esc_attr( $fn ) . '[on]" value="1" ' . checked( $on, true, false ) . '><i></i><span>' . ( $new ? 'کانال تازه' : 'ارسال' ) . '</span></label>';
		echo '<label><small class="psb-bc-cap">پیام‌رسان</small><select name="' . esc_attr( $fn ) . '[net]">';
		foreach ( $nets as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $c['net'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		echo '<label><small class="psb-bc-cap">شناسه کانال</small><input type="text" dir="ltr" name="' . esc_attr( $fn ) . '[chat]" value="' . esc_attr( $c['chat'] ) . '" placeholder="@channel"></label>';
		echo '<label><small class="psb-bc-cap" title="فقط برای نمایش در همین صفحه">نام نمایشی</small><input type="text" name="' . esc_attr( $fn ) . '[name]" value="' . esc_attr( $c['name'] ) . '" placeholder="مثلاً کانال تلگرام شرکت"></label>';
		echo '<div class="psb-bc-ch-meta"><span>';
		if ( $new ) {
			echo 'شناسه را وارد کنید و «ذخیره تنظیمات» را بزنید؛ سپس «بررسی اتصال» نمایش داده می‌شود.';
		} elseif ( ! psb_bc_bot_ready( $c['net'] ) ) {
			echo '<span class="psb-bc-pill is-bad">ربات ' . esc_html( $nets[ $c['net'] ] ?? '' ) . ' آماده نیست</span>';
		} elseif ( isset( $last[ $c['id'] ] ) ) {
			$l = $last[ $c['id'] ];
			echo '<span class="psb-bc-pill ' . ( $l['ok'] ? 'is-ok' : 'is-bad' ) . '">' . ( $l['ok'] ? 'آخرین ارسال موفق' : 'آخرین ارسال ناموفق' ) . '</span> ' . esc_html( wp_html_excerpt( $l['title'], 50, '…' ) ) . ' · ' . esc_html( psb_bc_when( $l['t'] ) ) . ( $l['ok'] ? '' : '<br><span style="color:#B91C1C">' . esc_html( wp_html_excerpt( $l['msg'], 140, '…' ) ) . '</span>' );
		} else {
			echo '<span class="psb-bc-pill">هنوز ارسالی نداشته</span>';
		}
		echo '</span>';
		if ( ! $new ) {
			echo '<span class="psb-bc-inline"><button class="button" name="do" value="check:' . esc_attr( $c['id'] ) . '" title="فقط دسترسی ربات را می‌سنجد؛ چیزی منتشر نمی‌شود">' . psb_bc_i( 'check' ) . 'بررسی اتصال</button>'; // phpcs:ignore
			$url = psb_bc_channel_url( $c );
			if ( $url ) {
				echo '<a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . psb_bc_i( 'external' ) . 'دیدن کانال</a>'; // phpcs:ignore
			}
			echo '</span>';
		}
		echo '</div></div>';
	}
	echo '</div><button type="button" class="button psb-bc-add" data-bc-add>+ افزودن کانال</button>';
	echo '<details class="psb-bc-how"><summary>چطور یک کانال را وصل کنم؟</summary><ol>'
		. '<li>در تلگرام یا بله، تنظیمات کانال ← مدیران ← افزودن مدیر؛ ربات بخش ۱ را جست‌وجو و اضافه کنید و اجازه «ارسال پیام» را بدهید.</li>'
		. '<li>شناسه کانال را بنویسید: برای کانال عمومی <code dir="ltr">@username</code> یا نشانی آن (<code dir="ltr">t.me/username</code> یا <code dir="ltr">ble.ir/username</code>)؛ برای کانال خصوصی شناسه عددی که با <code dir="ltr">-100</code> شروع می‌شود.</li>'
		. '<li>«ذخیره تنظیمات» و سپس «بررسی اتصال» را بزنید. اگر پیام سبز آمد، کانال آماده است.</li>'
		. '<li>برای دیدن شکل پیام پیش از انتشار عمومی، از بخش ۵ «پیش‌نمایش» بگیرید؛ پیش‌نمایش فقط در گروه استعلام‌ها ارسال می‌شود.</li>'
		. '<li>برای حذف یک کانال، شناسه آن را پاک کنید و ذخیره کنید. برای توقف موقت، کلید «ارسال» را خاموش کنید.</li></ol></details>';
	$end();

	/* 3 — Timing */
	$card( 3, 'زمان ارسال', 'تعیین می‌کند چه چیزی، چه ساعتی و با چه فاصله‌ای در کانال‌ها ارسال شود تا کانال شلوغ نشود و پیام‌ها نیمه‌شب نرسند.' );
	$field( 'ارسال خودکار', '<label class="psb-bc-sw"><input type="checkbox" name="s[auto]" value="1" ' . checked( ! empty( $s['auto'] ), true, false ) . '><i></i><span>هر مقاله تازه پس از انتشار، خودکار ارسال شود</span></label>', 'اگر خاموش باشد، فقط با «ارسال همین حالا» (بخش ۵ یا صفحه ویرایش مقاله) پیام ارسال می‌شود.' );
	$types = '<div class="psb-bc-checks psb-bc-inline">';
	foreach ( psb_bc_type_choices() as $t => $label ) {
		$types .= '<label><input type="checkbox" name="s[types][]" value="' . esc_attr( $t ) . '" ' . checked( in_array( $t, $s['types'], true ), true, false ) . '><span>' . esc_html( $label ) . '</span></label>';
	}
	$types .= '</div>';
	$field( 'چه محتوایی', $types, 'معمولاً فقط «نوشته‌ها» (مقاله‌های وبلاگ) کافی است.' );
	$clock = '<div class="psb-bc-clock" aria-hidden="true"><div class="psb-bc-clock-bar">';
	$now_h = (int) psb_bc_local( time() )->format( 'G' );
	for ( $hr = 0; $hr < 24; $hr++ ) {
		$cls    = array();
		$cls[]  = ( $hr >= (int) $s['win_start'] && $hr < (int) $s['win_end'] ) ? 'on' : '';
		$cls[]  = $hr === $now_h ? 'now' : '';
		$clock .= '<i class="' . esc_attr( trim( implode( ' ', $cls ) ) ) . '" title="' . esc_attr( $n( $hr ) ) . '"></i>';
	}
	$clock .= '</div><div class="psb-bc-clock-axis"><span>0</span><span>6</span><span>12</span><span>18</span><span>24</span></div>'
		. '<div class="psb-bc-clock-key"><span><i></i>ساعت مجاز</span><span><i class="off"></i>بدون ارسال</span><span><i class="now"></i>اکنون</span></div></div>';
	$field(
		'ساعت مجاز ارسال',
		'<div class="psb-bc-inline">از ساعت ' . $num( 'win_start', 0, 23 ) . ' تا ساعت ' . $num( 'win_end', 1, 24 ) . ' <span class="muted">به وقت تهران</span></div>' . $clock,
		'<b data-bc-win>هر روز از ساعت ' . esc_html( $n( $s['win_start'] ) ) . ' تا ' . esc_html( $n( $s['win_end'] ) ) . '</b> — مقاله‌ای که بیرون از این بازه منتشر شود (مثلاً ساعت ۲۲)، صبح روز بعد چند دقیقه پس از شروع بازه ارسال می‌شود.'
	);
	$field( 'فاصله بین دو پست', '<div class="psb-bc-inline">' . $num( 'gap', 10, 600 ) . ' دقیقه</div>', 'اگر دو مقاله نزدیک به هم منتشر شوند، دومی دست‌کم این مقدار بعد از اولی ارسال می‌شود تا پست‌ها پشت سر هم نیایند.' );
	$field( 'مکث پس از انتشار', '<div class="psb-bc-inline">' . $num( 'delay', 0, 120 ) . ' دقیقه</div>', 'فرصتی برای اصلاح غلط تایپی یا تصویر، پیش از اینکه پیام به کانال برود.' );
	$end();

	/* 4 — Message */
	$card( 4, 'متن و شکل پیام', 'پیام کانال از خود مقاله ساخته می‌شود؛ لازم نیست برای هر مقاله متن جداگانه بنویسید. نمونه زنده پیام در ستون کناری دیده می‌شود (پس از ذخیره به‌روز می‌شود).' );
	$field( 'طول متن', '<div class="psb-bc-inline">' . $num( 'paras', 1, 4 ) . ' پاراگراف، حداکثر ' . $num( 'max', 300, 3500 ) . ' نویسه</div>', 'پاراگراف اول از «چکیده» مقاله و بقیه از ابتدای متن برداشته می‌شود و همیشه در پایان یک جمله بریده می‌شود. تلگرام برای پیام همراه عکس حداکثر ۱۰۲۴ نویسه می‌پذیرد؛ متن طولانی‌تر خودکار کوتاه می‌شود. برای یک مقاله خاص می‌توانید در صفحه ویرایش آن، در جعبه «انتشار در کانال‌ها»، متن دلخواه بنویسید.' );
	$field(
		'اجزای پیام',
		'<div class="psb-bc-checks">' . $cb( 'photo', 'تصویر شاخص مقاله', 'پیام‌های تصویردار در کانال بیشتر دیده می‌شوند.' )
		. $cb( 'link_line', 'پیوند متنی «ادامه مطلب» زیر متن', 'علاوه بر دکمه؛ در نسخه وب کانال و جست‌وجو هم دیده می‌شود.' )
		. $cb( 'tags', 'هشتگ سری و دسته مقاله', 'مثلاً #تابلو_برق — برای پیدا شدن پست‌های هم‌موضوع در کانال.' )
		. $cb( 'utm', 'برچسب UTM روی پیوندها', 'تا در «آمار بازدید» دیده شود چند نفر از تلگرام یا بله به سایت آمده‌اند.' ) . '</div>'
	);
	$field( 'دکمه اصلی', '<input type="text" class="w-full" name="s[btn]" value="' . esc_attr( $s['btn'] ) . '">', 'به خود مقاله در سایت پیوند دارد.' );
	$field(
		'دکمه دوم',
		'<div class="psb-bc-checks">' . $cb( 'btn2_on', 'نمایش دکمه دوم' ) . '</div><div class="psb-bc-own" style="display:flex;margin-top:0"><input type="text" class="w-full" name="s[btn2]" value="' . esc_attr( $s['btn2'] ) . '" placeholder="متن دکمه"><input type="url" dir="ltr" class="w-full" name="s[btn2_url]" value="' . esc_attr( $s['btn2_url'] ) . '" placeholder="https://"></div>',
		'پیش‌فرض: صفحه درخواست استعلام قیمت، تا خواننده کانال مستقیم به مشتری تبدیل شود.'
	);
	$field( 'امضای پایان پیام', '<textarea name="s[footer]" rows="2" class="w-full">' . esc_textarea( $s['footer'] ) . '</textarea>', 'یک خط ثابت زیر همه پیام‌ها. خالی بماند = بدون امضا.' );
	$end();

	/* 5 — Manual */
	$card( 5, 'پیش‌نمایش یا ارسال دستی یک مقاله', 'برای آزمایش، یا ارسال مقاله‌ای که قبل از راه‌اندازی این بخش منتشر شده است.' );
	echo '<div class="psb-bc-note">' . psb_bc_i( 'eye' ) . '<span><b>پیش‌نمایش</b> پیام را فقط به گروه/چت استعلام‌ها (جایی که فقط مدیران می‌بینند) می‌فرستد، نه به کانال عمومی. <b>ارسال همین حالا</b> مقاله را بدون توجه به ساعت مجاز در همه کانال‌های روشن منتشر می‌کند.</span></div>'; // phpcs:ignore
	echo '<p><select name="post" class="w-full"><option value="">— یک مقاله منتشرشده انتخاب کنید —</option>';
	foreach ( $posts as $p ) {
		$st = psb_bc_status_labels()[ psb_bc_post_status( $p->ID ) ];
		echo '<option value="' . (int) $p->ID . '">' . esc_html( wp_html_excerpt( get_the_title( $p ), 70, '…' ) . ' — ' . $st ) . '</option>';
	}
	echo '</select></p><div class="psb-bc-inline">';
	foreach ( $nets as $net => $label ) {
		echo '<button class="button" name="do" value="preview:' . esc_attr( $net ) . '">' . psb_bc_i( 'eye' ) . 'پیش‌نمایش در ' . esc_html( $label ) . '</button>'; // phpcs:ignore
	}
	echo '<button class="button button-primary" name="do" value="send" onclick="return confirm(\'این مقاله همین حالا در همه کانال‌های روشن منتشر شود؟\')">ارسال همین حالا به کانال‌ها</button></div>';
	$end();

	/* 6 — Gradual queue */
	$card( 6, 'ارسال تدریجی مقاله‌های قبلی', 'مقاله‌هایی که پیش از راه‌اندازی این بخش منتشر شده‌اند، خودکار ارسال نمی‌شوند. صف تدریجی آن‌ها را یکی‌یکی، فقط در ساعت مجاز و با فاصله زیاد از هم، در کانال‌ها منتشر می‌کند تا کانال پر از پیام نشود.' );
	if ( ! $s['drip_on'] ) {
		echo '<div class="psb-bc-note is-warn">' . psb_bc_i( 'clock' ) . '<span>پیشنهاد: پیش از شروع، چند مقاله تازه را ارسال کنید و پیام‌ها را در کانال ببینید؛ وقتی از شکل و اتصال مطمئن شدید، ارسال تدریجی را شروع کنید.</span></div>'; // phpcs:ignore
	}
	echo '<div class="psb-bc-kpis">'
		. '<div><span>وضعیت</span><b><span class="psb-bc-pill ' . ( $s['drip_on'] ? 'is-ok' : '' ) . '">' . ( $s['drip_on'] ? 'در حال اجرا' : 'متوقف' ) . '</span></b></div>'
		. '<div><span>مقاله در صف</span><b>' . esc_html( $n( count( $q ) ) ) . '</b></div>'
		. '<div><span>ارسال‌شده امروز</span><b>' . esc_html( $n( psb_bc_drip_today() ) . ' از ' . $n( $s['drip_day'] ) ) . '</b></div>'
		. '<div><span>ارسال بعدی</span><b>' . esc_html( $s['drip_on'] && $next_q ? psb_bc_when( $next_q ) : '—' ) . '</b></div></div>';
	if ( $q ) {
		echo '<p class="psb-bc-help" style="margin:0 0 10px">نفر بعدی صف: <b>' . esc_html( wp_html_excerpt( get_the_title( $q[0] ), 90, '…' ) ) . '</b></p>';
	}
	$field( 'تعداد در روز', '<div class="psb-bc-inline">' . $num( 'drip_day', 1, 12 ) . ' مقاله</div>', 'ساعت مجاز به‌طور مساوی تقسیم می‌شود؛ با تنظیم فعلی هر ' . esc_html( $n( psb_bc_drip_gap() ) ) . ' دقیقه یک مقاله. اگر مقاله تازه‌ای نوبت ارسال داشته باشد، مقاله تازه جلوتر است.' );
	echo '<div class="psb-bc-inline" style="margin-top:6px">';
	if ( $s['drip_on'] ) {
		echo '<button class="button" name="do" value="q_stop">توقف ارسال تدریجی</button>';
	} else {
		echo '<button class="button button-primary" name="do" value="q_start" onclick="return confirm(\'ارسال تدریجی مقاله‌های قبلی به کانال‌ها شروع شود؟\')">شروع ارسال تدریجی</button>';
	}
	echo '<button class="button" name="do" value="q_build" title="همه مقاله‌های منتشرشده‌ای که هنوز ارسال نشده‌اند، از قدیمی به جدید">ساخت دوباره صف</button>';
	if ( $q ) {
		echo '<button class="button button-link-delete" name="do" value="q_clear" onclick="return confirm(\'صف خالی شود؟ مقاله‌ها حذف نمی‌شوند، فقط از صف ارسال بیرون می‌آیند.\')">خالی کردن صف</button>';
	}
	echo '</div>';
	$end();

	/* 7 — Activity */
	$card( 7, 'برنامه و گزارش ارسال‌ها', 'ارسال‌هایی که در نوبت هستند، مقاله‌های زمان‌بندی‌شده سایت که پس از انتشار ارسال می‌شوند، و نتیجه ارسال‌های اخیر.' );
	echo '<div class="psb-bc-sub">در نوبت ارسال</div>';
	if ( $up ) {
		echo '<table class="psb-bc-tbl"><thead><tr><th style="width:230px">زمان ارسال</th><th>مقاله</th></tr></thead><tbody>';
		foreach ( $up as $u ) {
			echo '<tr><td>' . esc_html( psb_bc_when( $u['t'] ) ) . '</td><td><a href="' . esc_url( (string) get_edit_post_link( $u['post'] ) ) . '">' . esc_html( get_the_title( $u['post'] ) ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<p class="psb-bc-empty">اکنون ارسالی در نوبت نیست.</p>';
	}
	$future = get_posts(
		array(
			'post_type'      => $s['types'] ? $s['types'] : array( 'post' ),
			'post_status'    => 'future',
			'posts_per_page' => 6,
			'orderby'        => 'date',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	);
	if ( $future ) {
		echo '<div class="psb-bc-sub">مقاله‌های زمان‌بندی‌شده بعدی <span class="muted" style="font-weight:400">(پس از انتشار، خودکار ارسال می‌شوند)</span></div>';
		echo '<table class="psb-bc-tbl"><thead><tr><th style="width:230px">زمان انتشار در سایت</th><th>مقاله</th></tr></thead><tbody>';
		foreach ( $future as $p ) {
			$skip = get_post_meta( $p->ID, '_psb_bc_skip', true );
			echo '<tr><td>' . esc_html( psb_bc_when( (int) get_post_time( 'U', true, $p ) ) ) . '</td><td><a href="' . esc_url( (string) get_edit_post_link( $p->ID ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>' . ( $skip ? ' <span class="psb-bc-pill">ارسال نمی‌شود</span>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '<div class="psb-bc-sub">آخرین ارسال‌ها</div>';
	if ( ! $recent ) {
		echo '<p class="psb-bc-empty">هنوز ارسالی انجام نشده است.</p>';
	} else {
		echo '<table class="psb-bc-tbl"><thead><tr><th style="width:190px">زمان</th><th>مقاله</th><th style="width:150px">کانال</th><th>نتیجه</th></tr></thead><tbody>';
		foreach ( array_slice( $recent, 0, 20 ) as $r ) {
			echo '<tr><td class="muted">' . esc_html( psb_bc_when( $r['t'] ) ) . '</td><td><a href="' . esc_url( (string) get_edit_post_link( $r['post'] ) ) . '">' . esc_html( wp_html_excerpt( $r['title'], 60, '…' ) ) . '</a></td><td>' . esc_html( $r['name'] ) . '</td><td><span class="psb-bc-pill ' . ( $r['ok'] ? 'is-ok' : 'is-bad' ) . '">' . ( $r['ok'] ? 'موفق' : 'ناموفق' ) . '</span> ' . ( $r['ok'] ? '' : '<span class="muted">' . esc_html( $r['msg'] ) . '</span>' ) . ( $r['url'] ? ' <a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener">دیدن پیام</a>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	$end();

	echo '</div><aside class="psb-bc-side">';

	// Save.
	echo '<div class="psb-bc-box psb-bc-save"><button class="button button-primary" name="do" value="save">ذخیره تنظیمات</button><p>تغییرات بخش‌های ۱ تا ۴ و «تعداد در روز» فقط پس از ذخیره اعمال می‌شوند.</p></div>';

	// Live preview from the newest published article.
	$sample = $posts ? $posts[0] : null;
	echo '<div class="psb-bc-box"><h2>نمونه پیام در کانال</h2>';
	if ( $sample ) {
		$msg  = psb_bc_compose( $sample->ID, 'telegram' );
		$img  = $msg['photo'] ? get_the_post_thumbnail_url( $sample, 'medium_large' ) : '';
		$body = wp_kses(
			nl2br( $msg['html'] ),
			array(
				'b'  => array(),
				'br' => array(),
				'a'  => array( 'href' => true ),
			)
		);
		echo '<p>بر پایه آخرین مقاله منتشرشده و تنظیمات ذخیره‌شده. پیام واقعی در بله هم همین شکل را دارد.</p><div class="psb-bc-tg wp-exclude-emoji"><div class="psb-bc-msg">';
		if ( $img ) {
			echo '<img src="' . esc_url( $img ) . '" alt="" loading="lazy">';
		}
		echo '<div class="psb-bc-msg-t">' . $body . '</div><div class="psb-bc-msg-meta">' . esc_html( psb_bc_local( time() )->format( 'H:i' ) ) . '</div></div><div class="psb-bc-kb">'; // phpcs:ignore
		foreach ( $msg['buttons'] as $row ) {
			foreach ( $row as $b ) {
				echo '<span>' . esc_html( $b['text'] ) . '</span>';
			}
		}
		echo '</div></div><div class="psb-bc-len"><span>' . esc_html( $n( $msg['length'] ) ) . ' نویسه' . ( $msg['photo'] ? ' از سقف ' . $n( PSB_BC_CAPTION_MAX ) : '' ) . '</span><a href="' . esc_url( (string) get_edit_post_link( $sample->ID ) ) . '">ویرایش این مقاله</a></div>';
	} else {
		echo '<p>پس از انتشار اولین مقاله، نمونه پیام اینجا نمایش داده می‌شود.</p>';
	}
	echo '</div>';

	// Where else.
	echo '<div class="psb-bc-box"><h2>جاهای دیگر این بخش</h2><p style="margin:0">'
		. '• صفحه ویرایش هر مقاله: جعبه «انتشار در کانال‌ها» (وضعیت، متن اختصاصی، «ارسال نشود»، ارسال دوباره).<br>'
		. '• فهرست نوشته‌ها: ستون «کانال‌ها».<br>'
		. '• پنل موبایل: <a href="' . esc_url( home_url( '/panel/channels/' ) ) . '" target="_blank" rel="noopener">/panel/channels/</a></p></div>';

	echo '</aside></div></form></div>';
	echo psb_bc_admin_js(); // phpcs:ignore
}

/* -------------------------------------------------------------------------
 * Post editor box
 * ---------------------------------------------------------------------- */

add_action(
	'add_meta_boxes',
	static function ( $type ) {
		if ( in_array( $type, psb_bc_settings()['types'], true ) ) {
			add_meta_box( 'psb_bc_box', 'انتشار در کانال‌ها', 'psb_bc_meta_box', $type, 'side', 'default' );
		}
	}
);

function psb_bc_meta_box( $post ) {
	wp_nonce_field( 'psb_bc_box', 'psb_bc_box_nonce' );
	$log   = get_post_meta( $post->ID, '_psb_bc_log', true );
	$log   = is_array( $log ) ? $log : array();
	$state = psb_bc_post_status( $post->ID );
	echo '<p><b>وضعیت:</b> ' . esc_html( psb_bc_status_labels()[ $state ] ) . '</p>';
	foreach ( $log as $id => $l ) {
		$c   = psb_bc_channel( $id );
		$url = $c ? psb_bc_message_url( $c, $l['mid'] ?? 0 ) : '';
		echo '<p style="font-size:12px;margin:4px 0">' . ( $l['ok'] ? '✓ ' : '✗ ' ) . esc_html( $l['name'] ?? $id ) . ' — ' . esc_html( psb_bc_when( $l['t'] ) ) . ( $url ? ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">پیام</a>' : '' ) . ( $l['ok'] ? '' : '<br><span style="color:#b91c1c">' . esc_html( $l['msg'] ) . '</span>' ) . '</p>';
	}
	if ( 'queued' === $state ) {
		$at = wp_next_scheduled( 'psb_bc_send', array( (int) $post->ID ) );
		echo '<p style="font-size:12px">زمان ارسال: ' . esc_html( psb_bc_when( $at ) ) . '</p>';
	}
	if ( ! psb_bc_active_channels() ) {
		echo '<p style="font-size:12px;color:#b45309">هنوز کانال فعالی تعریف نشده است: <a href="' . esc_url( psb_bc_settings_url() ) . '">تنظیمات</a></p>';
	}
	echo '<p><label for="psb-bc-text"><b>متن اختصاصی کانال</b> (اختیاری)</label><textarea id="psb-bc-text" name="psb_bc_text" rows="6" style="width:100%" placeholder="خالی = چکیده و پاراگراف‌های ابتدای مقاله. پاراگراف‌ها را با یک خط خالی جدا کنید.">' . esc_textarea( (string) get_post_meta( $post->ID, '_psb_bc_text', true ) ) . '</textarea></p>';
	echo '<p><label><input type="checkbox" name="psb_bc_skip" value="1" ' . checked( (bool) get_post_meta( $post->ID, '_psb_bc_skip', true ), true, false ) . '> این مقاله به کانال‌ها ارسال نشود</label></p>';
	if ( 'publish' === $post->post_status && psb_bc_active_channels() ) {
		$send = wp_nonce_url( admin_url( 'admin-post.php?action=psb_bc_send_now&post=' . $post->ID ), 'psb_bc_send_' . $post->ID );
		echo '<p><a class="button" href="' . esc_url( $send ) . '" onclick="return confirm(\'همین حالا در همه کانال‌های فعال منتشر شود؟\')">' . ( $log ? 'ارسال دوباره به کانال‌ها' : 'ارسال همین حالا به کانال‌ها' ) . '</a></p>';
	}
}

add_action(
	'save_post',
	static function ( $post_id ) {
		if ( ! isset( $_POST['psb_bc_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['psb_bc_box_nonce'] ) ), 'psb_bc_box' ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$text = isset( $_POST['psb_bc_text'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['psb_bc_text'] ) ) ) : '';
		'' === $text ? delete_post_meta( $post_id, '_psb_bc_text' ) : update_post_meta( $post_id, '_psb_bc_text', mb_substr( $text, 0, 3000 ) );
		empty( $_POST['psb_bc_skip'] ) ? delete_post_meta( $post_id, '_psb_bc_skip' ) : update_post_meta( $post_id, '_psb_bc_skip', 1 );
	}
);

add_action(
	'admin_post_psb_bc_send_now',
	static function () {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'psb_bc_send_' . $post_id );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( 'publish_posts' ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		psb_bc_dispatch( $post_id, null, true );
		wp_safe_redirect( get_edit_post_link( $post_id, 'raw' ) );
		exit;
	}
);

/* Posts list column. */
add_action(
	'admin_init',
	static function () {
		foreach ( psb_bc_settings()['types'] as $type ) {
			add_filter(
				'manage_' . $type . '_posts_columns',
				static function ( $cols ) {
					$cols['psb_bc'] = 'کانال‌ها';
					return $cols;
				}
			);
			add_action(
				'manage_' . $type . '_posts_custom_column',
				static function ( $col, $post_id ) {
					if ( 'psb_bc' !== $col ) {
						return;
					}
					$st  = psb_bc_post_status( $post_id );
					$ico = array( 'sent' => '✓', 'partial' => '◐', 'failed' => '✗', 'queued' => '⏱', 'skip' => '—', 'none' => '' );
					echo '<span title="' . esc_attr( psb_bc_status_labels()[ $st ] ) . '">' . esc_html( $ico[ $st ] . ' ' . ( 'none' === $st ? '' : psb_bc_status_labels()[ $st ] ) ) . '</span>';
				},
				10,
				2
			);
		}
	}
);
