<?php
/**
 * Channel broadcast — settings (option psb_bc_settings, no secrets) and channel helpers.
 *
 * Bot tokens are NOT stored here: Bale / Telegram use the RFQ channel config (psb_rfq_channels).
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** Networks. */
function psb_bc_networks() {
	return array(
		'telegram' => 'تلگرام',
		'bale'     => 'بله',
	);
}

/** Default settings. */
function psb_bc_default_settings() {
	return array(
		'auto'      => 1,
		'types'     => array( 'post' ),
		'channels'  => array(),
		'paras'     => 3,
		'max'       => 850,
		'photo'     => 1,
		'link_line' => 1,
		'tags'      => 1,
		'utm'       => 1,
		'delay'     => 2,
		'btn'       => '📖 مطالعه کامل مقاله در سایت',
		'btn2_on'   => 1,
		'btn2'      => '📝 درخواست استعلام قیمت',
		'btn2_url'  => home_url( '/request-quote/' ),
		'footer'    => '🔹 پارس سوئیچ بورد | سازنده تابلو برق فشار ضعیف و متوسط از ۱۳۵۵',
		'since'     => 0,
		'win_start' => 9,
		'win_end'   => 18,
		'gap'       => 30,
		'drip_on'   => 0,
		'drip_day'  => 3,
	);
}

/**
 * Settings merged with defaults.
 *
 * @param bool $fresh Skip the static cache.
 */
function psb_bc_settings( $fresh = false ) {
	static $cache = null;
	if ( null === $cache || $fresh ) {
		$saved = get_option( 'psb_bc_settings', null );
		$cache = array_merge( psb_bc_default_settings(), is_array( $saved ) ? $saved : array() );
		if ( null === $saved ) {
			// First run: the company channel (on) + the RFQ chats (off), saved once so automatic sending starts now.
			$cache['channels'] = psb_bc_seed_channels();
			$cache['since']    = time();
			update_option( 'psb_bc_settings', psb_bc_emoji_store( $cache ), false );
		}
		$cache = psb_bc_emoji_load( $cache );
		if ( ! is_array( $cache['channels'] ) ) {
			$cache['channels'] = array();
		}
		if ( ! is_array( $cache['types'] ) ) {
			$cache['types'] = array( 'post' );
		}
	}
	return $cache;
}

/** Text settings that may hold emoji (buttons, footer). */
function psb_bc_emoji_keys() {
	return array( 'btn', 'btn2', 'footer' );
}

/**
 * Emoji are kept as HTML entities in the option, so a database whose connection is not utf8mb4 (e.g. utf8mb3)
 * cannot turn them into «????».
 */
function psb_bc_emoji_store( $s ) {
	foreach ( psb_bc_emoji_keys() as $k ) {
		if ( isset( $s[ $k ] ) && is_string( $s[ $k ] ) ) {
			$s[ $k ] = wp_encode_emoji( $s[ $k ] );
		}
	}
	return $s;
}

/** Decode stored emoji; repair a default text whose emoji were already lost («????»). */
function psb_bc_emoji_load( $s ) {
	$def = psb_bc_default_settings();
	foreach ( psb_bc_emoji_keys() as $k ) {
		if ( ! isset( $s[ $k ] ) || ! is_string( $s[ $k ] ) ) {
			continue;
		}
		$v = preg_replace_callback(
			'/&#x([0-9a-f]{4,6});/i',
			static function ( $m ) {
				return mb_chr( hexdec( $m[1] ), 'UTF-8' );
			},
			$s[ $k ]
		);
		if ( false !== strpos( $v, '?' ) && preg_replace( '/[\x{10000}-\x{10FFFF}]/u', '????', $def[ $k ] ) === $v ) {
			$v = $def[ $k ];
		}
		$s[ $k ] = $v;
	}
	return $s;
}

/** Post types that can be broadcast (label per type). */
function psb_bc_type_choices() {
	$out = array();
	foreach ( array( 'post', 'psb_job', 'product', 'project_record' ) as $t ) {
		$o = get_post_type_object( $t );
		if ( $o && $o->public ) {
			$out[ $t ] = $o->labels->name;
		}
	}
	return $out;
}

/**
 * Normalise a chat: «@name», «https://t.me/name», «ble.ir/name» → «@name»; numeric IDs (-100…) stay as they are.
 *
 * @return string '' when invalid.
 */
function psb_bc_normalize_chat( $chat ) {
	$chat = trim( (string) $chat );
	$chat = preg_replace( '#^(?:https?://)?(?:www\.)?(?:t\.me|telegram\.me|ble\.ir|web\.bale\.ai)/(?:s/)?#i', '@', $chat );
	if ( preg_match( '/^-?\d{5,20}$/', $chat ) ) {
		return $chat;
	}
	$chat = '@' . ltrim( $chat, '@' );
	return preg_match( '/^@[A-Za-z][A-Za-z0-9_]{3,63}$/', $chat ) ? $chat : '';
}

/**
 * Sanitize one channel row.
 *
 * @return array|null
 */
function psb_bc_sanitize_channel( $row ) {
	if ( ! is_array( $row ) ) {
		return null;
	}
	$net  = isset( $row['net'] ) ? sanitize_key( $row['net'] ) : '';
	$chat = psb_bc_normalize_chat( isset( $row['chat'] ) ? $row['chat'] : '' );
	if ( ! isset( psb_bc_networks()[ $net ] ) || '' === $chat ) {
		return null;
	}
	$id = isset( $row['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $row['id'] ) ) : '';
	return array(
		'id'   => $id ? substr( $id, 0, 12 ) : strtolower( wp_generate_password( 8, false, false ) ),
		'net'  => $net,
		'chat' => $chat,
		'name' => sanitize_text_field( isset( $row['name'] ) && '' !== trim( $row['name'] ) ? $row['name'] : psb_bc_networks()[ $net ] . ' ' . $chat ),
		'on'   => empty( $row['on'] ) ? 0 : 1,
	);
}

/**
 * Sanitize the whole settings array.
 *
 * @param array $in  Raw input.
 * @param array $old Current settings (for keys the form does not send).
 */
function psb_bc_sanitize_settings( $in, $old = null ) {
	$old = $old ? $old : psb_bc_settings( true );
	$def = psb_bc_default_settings();
	$out = $old;
	foreach ( array( 'auto', 'photo', 'link_line', 'tags', 'utm', 'btn2_on' ) as $k ) {
		if ( array_key_exists( $k, $in ) || isset( $in['_form'] ) ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
	}
	if ( isset( $in['paras'] ) ) {
		$out['paras'] = max( 1, min( 4, absint( $in['paras'] ) ) );
	}
	if ( isset( $in['max'] ) ) {
		$out['max'] = max( 300, min( 3500, absint( $in['max'] ) ) );
	}
	if ( isset( $in['win_start'], $in['win_end'] ) ) {
		$a = max( 0, min( 23, absint( $in['win_start'] ) ) );
		$b = max( 1, min( 24, absint( $in['win_end'] ) ) );
		if ( $b > $a ) {
			$out['win_start'] = $a;
			$out['win_end']   = $b;
		}
	}
	if ( isset( $in['gap'] ) ) {
		$out['gap'] = max( 10, min( 600, absint( $in['gap'] ) ) );
	}
	if ( isset( $in['drip_day'] ) ) {
		$out['drip_day'] = max( 1, min( 12, absint( $in['drip_day'] ) ) );
	}
	if ( isset( $in['delay'] ) ) {
		$out['delay'] = max( 0, min( 120, absint( $in['delay'] ) ) );
	}
	foreach ( array( 'btn', 'btn2' ) as $k ) {
		if ( isset( $in[ $k ] ) ) {
			$v         = sanitize_text_field( $in[ $k ] );
			$out[ $k ] = '' !== $v ? mb_substr( $v, 0, 60 ) : $def[ $k ];
		}
	}
	if ( isset( $in['btn2_url'] ) ) {
		$u               = esc_url_raw( trim( $in['btn2_url'] ), array( 'http', 'https' ) );
		$out['btn2_url'] = $u ? $u : $def['btn2_url'];
	}
	if ( isset( $in['footer'] ) ) {
		$out['footer'] = mb_substr( sanitize_textarea_field( $in['footer'] ), 0, 300 );
	}
	if ( isset( $in['types'] ) || isset( $in['_form'] ) ) {
		$types        = isset( $in['types'] ) ? array_map( 'sanitize_key', (array) $in['types'] ) : array();
		$out['types'] = array_values( array_intersect( $types, array_keys( psb_bc_type_choices() ) ) );
	}
	if ( isset( $in['channels'] ) ) {
		$rows = array();
		$seen = array();
		foreach ( (array) $in['channels'] as $row ) {
			$c = psb_bc_sanitize_channel( $row );
			if ( ! $c || isset( $seen[ $c['net'] . $c['chat'] ] ) ) {
				continue;
			}
			while ( isset( $rows[ $c['id'] ] ) ) {
				$c['id'] = strtolower( wp_generate_password( 8, false, false ) );
			}
			$seen[ $c['net'] . $c['chat'] ] = 1;
			$rows[ $c['id'] ]               = $c;
			if ( count( $rows ) >= 20 ) {
				break;
			}
		}
		$out['channels'] = array_values( $rows );
	}
	// Only articles published after the first save are sent automatically (no flood of old posts).
	if ( empty( $out['since'] ) ) {
		$out['since'] = time();
	}
	return $out;
}

/** Save settings. */
function psb_bc_save_settings( $s ) {
	update_option( 'psb_bc_settings', psb_bc_emoji_store( $s ), false );
	psb_bc_settings( true );
}

/**
 * Own bot for broadcasting (option psb_bc_bots, never autoloaded, never shown in full): per network a token and an
 * optional API base. Empty token = the RFQ bot (استعلام‌ها ← اتصال بات‌ها) is used.
 */
function psb_bc_own_bots() {
	$b = get_option( 'psb_bc_bots', array() );
	$b = is_array( $b ) ? $b : array();
	foreach ( array_keys( psb_bc_networks() ) as $net ) {
		$b[ $net ] = array_merge( array( 'token' => '', 'base' => '' ), isset( $b[ $net ] ) && is_array( $b[ $net ] ) ? $b[ $net ] : array() );
	}
	return $b;
}

/** Does this network use its own broadcast bot? */
function psb_bc_uses_own_bot( $net ) {
	$b = psb_bc_own_bots();
	return '' !== $b[ $net ]['token'];
}

/** Bot config of a network: the RFQ bot (token, base, relay), with the broadcast bot's token/base when set. */
function psb_bc_bot_cfg( $net ) {
	$all = psb_rfq_channels();
	$cfg = isset( $all[ $net ] ) ? $all[ $net ] : array();
	$own = psb_bc_own_bots()[ $net ];
	if ( '' !== $own['token'] ) {
		$cfg['token'] = $own['token'];
		if ( '' !== $own['base'] ) {
			$cfg['base'] = $own['base'];
		}
	}
	return $cfg;
}

/** Masked token for display. */
function psb_bc_mask( $token ) {
	return '' === (string) $token ? '' : '••••' . substr( (string) $token, -4 );
}

/**
 * The Bale channel from Site Setting → social links: the «bale-channel» row (ble.ir/psbco, added by the one-time
 * live step psb_live_content_1), else PSB_BC_DEFAULT_BALE. A plain «bale» row is a contact account, not the channel.
 */
function psb_bc_social_bale_channel() {
	if ( function_exists( 'psb_socials' ) ) {
		foreach ( psb_socials() as $s ) {
			if ( false !== strpos( $s['name'], 'channel' ) && preg_match( '#ble\.ir/#i', $s['url'] ) ) {
				$chat = psb_bc_normalize_chat( $s['url'] );
				if ( $chat ) {
					return $chat;
				}
			}
		}
	}
	return PSB_BC_DEFAULT_BALE;
}

/**
 * Seed channels from the RFQ bot's chats (first run only): same bot, same chats, switched OFF so nothing is posted
 * before an admin reviews / changes them.
 */
function psb_bc_seed_channels() {
	$all = psb_rfq_channels();
	$out = array(
		array(
			'id'   => 'psbtg',
			'net'  => 'telegram',
			'chat' => PSB_BC_DEFAULT_TELEGRAM,
			'name' => 'کانال تلگرام پارس سوئیچ بورد',
			'on'   => 1,
		),
		array(
			'id'   => 'psbble',
			'net'  => 'bale',
			'chat' => psb_bc_social_bale_channel(),
			'name' => 'کانال بله پارس سوئیچ بورد',
			'on'   => 1,
		),
	);
	foreach ( array_keys( psb_bc_networks() ) as $net ) {
		foreach ( array_slice( psb_rfq_lines( isset( $all[ $net ]['chats'] ) ? $all[ $net ]['chats'] : '' ), 0, 2 ) as $i => $chat ) {
			$c = psb_bc_sanitize_channel(
				array(
					'id'   => 'rfq' . substr( $net, 0, 2 ) . $i,
					'net'  => $net,
					'chat' => $chat,
					'name' => 'چت استعلام‌های ' . psb_bc_networks()[ $net ] . ' (پیش‌فرض؛ پیش از فعال‌سازی بررسی کنید)',
					'on'   => 0,
				)
			);
			if ( $c ) {
				$out[] = $c;
			}
		}
	}
	return $out;
}

/** Has the bot of this network got a token? */
function psb_bc_bot_ready( $net ) {
	$cfg = psb_bc_bot_cfg( $net );
	return ! empty( $cfg['token'] );
}

/** Channels that are switched on and whose bot has a token. */
function psb_bc_active_channels() {
	return array_values(
		array_filter(
			psb_bc_settings()['channels'],
			static function ( $c ) {
				return ! empty( $c['on'] ) && psb_bc_bot_ready( $c['net'] );
			}
		)
	);
}

/** Channel by id. */
function psb_bc_channel( $id ) {
	foreach ( psb_bc_settings()['channels'] as $c ) {
		if ( $c['id'] === $id ) {
			return $c;
		}
	}
	return null;
}

/** Public link of a channel (only for @usernames). */
function psb_bc_channel_url( $c ) {
	if ( 0 !== strpos( $c['chat'], '@' ) ) {
		return '';
	}
	return ( 'bale' === $c['net'] ? 'https://ble.ir/' : 'https://t.me/' ) . substr( $c['chat'], 1 );
}

/** Link to a sent message (Telegram public channels only). */
function psb_bc_message_url( $c, $mid ) {
	if ( ! $mid || 'telegram' !== $c['net'] || 0 !== strpos( $c['chat'], '@' ) ) {
		return '';
	}
	return 'https://t.me/' . substr( $c['chat'], 1 ) . '/' . (int) $mid;
}

/** Admin URL of the settings screen. */
function psb_bc_settings_url() {
	return admin_url( 'edit.php?page=' . PSB_BC_PAGE );
}

/** Persian number. */
function psb_bc_n( $n ) {
	return function_exists( 'psb_fa_num' ) ? psb_fa_num( number_format_i18n( (int) $n ) ) : number_format_i18n( (int) $n );
}

/** Jalali date + time of a timestamp. */
function psb_bc_when( $ts ) {
	$wall = psb_bc_local( $ts )->format( 'Y-m-d H:i:s' );
	return function_exists( 'psb_jalali_format' ) ? psb_jalali_format( $wall, 'EEEE d MMMM، ساعت HH:mm' ) : $wall;
}
