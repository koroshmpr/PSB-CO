<?php
/**
 * Channel broadcast — the message: featured image + title + 2–3 paragraphs + link line + hashtags + footer,
 * with inline buttons «مطالعه کامل مقاله در سایت» and (optional) «درخواست استعلام قیمت».
 *
 * Text source: the per-post «متن کانال» (meta _psb_bc_text) if filled, otherwise the excerpt and the first body
 * paragraphs, cut at a sentence end so a photo caption stays under the Bot API limit (1024 characters).
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

/** Telegram / Bale photo caption limit. */
const PSB_BC_CAPTION_MAX = 1024;

/** Plain text from HTML (shortcodes, tags and entities removed, spaces collapsed). */
function psb_bc_clean_text( $html ) {
	$t = strip_shortcodes( (string) $html );
	$t = wp_strip_all_tags( $t );
	$t = html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$t = preg_replace( '/[\x{200B}\x{FEFF}]/u', '', $t );
	return trim( preg_replace( '/[ \t\r\n\x{00A0}]+/u', ' ', $t ) );
}

/** Body paragraphs of a post (only real prose: <p> blocks of 80+ characters). */
function psb_bc_body_paragraphs( $post ) {
	$html = (string) $post->post_content;
	$html = preg_replace( '#<(table|figure|ul|ol|blockquote|pre|script|style)\b.*?</\1>#is', ' ', $html );
	$out  = array();
	if ( preg_match_all( '#<p\b[^>]*>(.*?)</p>#is', $html, $m ) ) {
		foreach ( $m[1] as $p ) {
			$p = psb_bc_clean_text( $p );
			if ( mb_strlen( $p ) >= 80 ) {
				$out[] = $p;
			}
		}
	}
	if ( ! $out ) { // Classic content without <p>: blank-line separated blocks.
		foreach ( preg_split( '/\n\s*\n/', wp_strip_all_tags( strip_shortcodes( $html ) ) ) as $p ) {
			$p = psb_bc_clean_text( $p );
			if ( mb_strlen( $p ) >= 80 ) {
				$out[] = $p;
			}
		}
	}
	return $out;
}

/** Cut text at the last sentence end within $max characters (or at a word, with «…»). */
function psb_bc_cut( $text, $max ) {
	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}
	$cut  = mb_substr( $text, 0, $max );
	$best = 0;
	foreach ( array( '. ', '؟ ', '! ', '؛ ', '.', '؟', '!' ) as $end ) {
		$pos = mb_strrpos( $cut, $end );
		if ( false !== $pos && $pos > $best ) {
			$best = $pos + 1;
		}
	}
	if ( $best >= $max * 0.55 ) {
		return trim( mb_substr( $cut, 0, $best ) );
	}
	$sp = mb_strrpos( $cut, ' ' );
	return trim( mb_substr( $cut, 0, $sp ? $sp : $max - 1 ) ) . '…';
}

/**
 * Paragraphs of the message.
 *
 * @param WP_Post $post   Post.
 * @param int     $budget Maximum characters for all paragraphs together.
 * @return string[]
 */
function psb_bc_paragraphs( $post, $budget ) {
	$s      = psb_bc_settings();
	$custom = trim( (string) get_post_meta( $post->ID, '_psb_bc_text', true ) );
	if ( '' !== $custom ) {
		$paras = array_values( array_filter( array_map( 'trim', preg_split( '/\n\s*\n/', str_replace( "\r", '', $custom ) ) ) ) );
		$limit = 99;
	} else {
		$paras = array();
		if ( has_excerpt( $post ) ) {
			$paras[] = psb_bc_clean_text( $post->post_excerpt );
		}
		foreach ( psb_bc_body_paragraphs( $post ) as $p ) {
			if ( $paras && ( mb_strpos( $paras[0], mb_substr( $p, 0, 60 ) ) !== false || mb_strpos( $p, mb_substr( $paras[0], 0, 60 ) ) !== false ) ) {
				continue; // The excerpt repeats the first paragraph.
			}
			$paras[] = $p;
		}
		$limit = (int) $s['paras'];
	}
	$out  = array();
	$used = 0;
	foreach ( $paras as $p ) {
		if ( count( $out ) >= $limit ) {
			break;
		}
		$left = $budget - $used - ( $out ? 2 : 0 );
		if ( mb_strlen( $p ) <= $left ) {
			$out[] = $p;
			$used += mb_strlen( $p ) + ( count( $out ) > 1 ? 2 : 0 );
			continue;
		}
		if ( ! $out || $left >= 160 ) {
			$out[] = psb_bc_cut( $p, max( 120, $left ) );
		}
		break;
	}
	return $out;
}

/** Hashtags: series, categories (or product categories), at most four. */
function psb_bc_hashtags( $post ) {
	$names = array();
	foreach ( array( 'series', 'category', 'product_cat' ) as $tax ) {
		if ( ! taxonomy_exists( $tax ) ) {
			continue;
		}
		$terms = get_the_terms( $post, $tax );
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			if ( 'uncategorized' !== $t->slug && 'بدون-دسته‌بندی' !== urldecode( $t->slug ) ) {
				$names[] = $t->name;
			}
		}
	}
	$tags = array();
	foreach ( array_unique( $names ) as $n ) {
		$n = preg_replace( '/[^\p{L}\p{N}]+/u', '_', html_entity_decode( $n, ENT_QUOTES, 'UTF-8' ) );
		$n = trim( $n, '_' );
		if ( '' !== $n ) {
			$tags[] = '#' . $n;
		}
	}
	$tags[] = '#پارس_سوئیچ_بورد';
	return array_slice( array_unique( $tags ), 0, 4 );
}

/** Article URL; with UTM for the buttons (the canonical stays the clean URL). */
function psb_bc_link( $post_id, $net, $utm = false ) {
	$url = get_permalink( $post_id );
	if ( $utm && psb_bc_settings()['utm'] ) {
		$url = add_query_arg(
			array(
				'utm_source'   => $net,
				'utm_medium'   => 'channel',
				'utm_campaign' => get_post_type( $post_id ),
			),
			$url
		);
	}
	return $url;
}

/** Inline keyboard. */
function psb_bc_buttons( $post_id, $net ) {
	$s    = psb_bc_settings();
	$rows = array( array( array( 'text' => $s['btn'], 'url' => psb_bc_link( $post_id, $net, true ) ) ) );
	if ( $s['btn2_on'] && $s['btn2'] && preg_match( '#^https?://#', $s['btn2_url'] ) ) {
		$url = $s['btn2_url'];
		if ( $s['utm'] && 0 === strpos( $url, home_url() ) ) {
			$url = add_query_arg( array( 'utm_source' => $net, 'utm_medium' => 'channel' ), $url );
		}
		$rows[] = array( array( 'text' => $s['btn2'], 'url' => $url ) );
	}
	return $rows;
}

/**
 * Build the message of a post for one network.
 *
 * @param int    $post_id Post.
 * @param string $net     telegram | bale.
 * @return array{html:string,plain:string,md:string,buttons:array,photo:bool,length:int}
 */
function psb_bc_compose( $post_id, $net ) {
	$post  = get_post( $post_id );
	$s     = psb_bc_settings();
	$photo = $s['photo'] && psb_bc_photo_source( $post_id );
	$title = psb_bc_clean_text( get_the_title( $post ) );
	$link  = psb_bc_link( $post_id, $net );
	$tags  = $s['tags'] ? implode( ' ', psb_bc_hashtags( $post ) ) : '';
	$foot  = trim( (string) $s['footer'] );
	$label = 'ادامه مطلب در ' . wp_parse_url( home_url(), PHP_URL_HOST );

	// Visible length of everything except the paragraphs (title, link line, hashtags, footer, blank lines).
	$over = mb_strlen( $title ) + 4 + ( $s['link_line'] ? mb_strlen( $label ) + 6 : 0 ) + ( $tags ? mb_strlen( $tags ) + 2 : 0 ) + ( $foot ? mb_strlen( $foot ) + 2 : 0 );
	$cap  = $photo ? PSB_BC_CAPTION_MAX - $over - 8 : 3500 - $over;
	$has_custom = '' !== trim( (string) get_post_meta( $post_id, '_psb_bc_text', true ) );
	$budget     = $has_custom ? $cap : min( (int) $s['max'], $cap );
	$paras      = psb_bc_paragraphs( $post, max( 200, $budget ) );

	$e    = static function ( $t ) {
		return htmlspecialchars( $t, ENT_NOQUOTES, 'UTF-8' );
	};
	// Bale has no parse_mode: every message is read as its own Markdown (*bold*, [text](url)), so a literal
	// asterisk or bracket in the text is swapped for a look-alike that the parser leaves alone.
	$m    = static function ( $t ) {
		return strtr( $t, array( '*' => '٭', '[' => '［', ']' => '］', '`' => 'ˋ' ) );
	};
	$html = array( '<b>' . $e( $title ) . '</b>', '' );
	$pln  = array( $title, '' );
	$md   = array( '*' . $m( $title ) . '*', '' );
	foreach ( $paras as $p ) {
		$html[] = $e( $p );
		$html[] = '';
		$pln[]  = $p;
		$pln[]  = '';
		$md[]   = $m( $p );
		$md[]   = '';
	}
	if ( $s['link_line'] ) {
		$html[] = '🔗 <a href="' . esc_url( $link ) . '">' . $e( $label ) . '</a>';
		$pln[]  = '🔗 ' . $label . ': ' . $link;
		$md[]   = '🔗 [' . $m( $label ) . '](' . esc_url_raw( $link ) . ')';
	}
	if ( $tags ) {
		$html[] = '';
		$html[] = $e( $tags );
		$pln[]  = '';
		$pln[]  = $tags;
		$md[]   = '';
		$md[]   = $m( $tags );
	}
	if ( $foot ) {
		$html[] = '';
		$html[] = $e( $foot );
		$pln[]  = '';
		$pln[]  = $foot;
		$md[]   = '';
		$md[]   = $m( $foot );
	}
	$html = trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $html ) ) );
	$pln  = trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $pln ) ) );
	$md   = trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $md ) ) );
	$len  = mb_strlen( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	return array(
		'html'    => $html,
		'plain'   => $pln,
		'md'      => $md,
		'buttons' => psb_bc_buttons( $post_id, $net ),
		'photo'   => $photo && $len <= PSB_BC_CAPTION_MAX,
		'length'  => $len,
	);
}

/** Featured image attachment file (raster formats only; SVG placeholders are skipped). */
function psb_bc_photo_source( $post_id ) {
	$id = (int) get_post_thumbnail_id( $post_id );
	if ( ! $id ) {
		return '';
	}
	$file = get_attached_file( $id );
	if ( ! $file || ! file_exists( $file ) ) {
		return '';
	}
	$type = wp_check_filetype( $file );
	return in_array( $type['type'], array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif' ), true ) ? $file : '';
}

/**
 * A JPEG copy (≤ 1280 px) of the featured image for upload. Caller deletes the returned temp file.
 *
 * @return array{path:string,temp:bool}|null
 */
function psb_bc_photo_file( $post_id ) {
	$src = psb_bc_photo_source( $post_id );
	if ( ! $src ) {
		return null;
	}
	$ed = wp_get_image_editor( $src );
	if ( ! is_wp_error( $ed ) ) {
		$ed->resize( 1280, 1280, false );
		$ed->set_quality( 82 );
		$tmp   = trailingslashit( get_temp_dir() ) . 'psb-bc-' . (int) $post_id . '-' . wp_generate_password( 6, false, false ) . '.jpg';
		$saved = $ed->save( $tmp, 'image/jpeg' );
		if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) && file_exists( $saved['path'] ) ) {
			return array( 'path' => $saved['path'], 'temp' => true );
		}
	}
	$type = wp_check_filetype( $src );
	if ( in_array( $type['type'], array( 'image/jpeg', 'image/png' ), true ) && filesize( $src ) < 9 * 1048576 ) {
		return array( 'path' => $src, 'temp' => false );
	}
	return null;
}
