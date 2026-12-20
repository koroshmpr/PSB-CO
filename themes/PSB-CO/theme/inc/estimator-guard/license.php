<?php
/**
 * Estimator guard — licenses signed with Ed25519 (libsodium).
 *
 * A license is base64url(JSON payload) . '.' . base64url(signature). The payload names the device, its user, the
 * mode and the time until which the app may run without reaching the site (now + offline_days). The app checks the
 * signature with the public key; only this site holds the private key (option psb_eg_keys, autoload no), so nobody
 * can make a license for a copied install. «کلید امضای تازه» in the dashboard replaces the pair: every app then
 * needs one contact with the site to get a license under the new key.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

function psb_eg_b64e( $s ) {
	return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
}

/** {pk, sk} (base64), made on first use. */
function psb_eg_keys( $renew = false ) {
	$k = psb_eg_get( 'psb_eg_keys' );
	if ( $renew || empty( $k['pk'] ) || empty( $k['sk'] ) ) {
		if ( ! function_exists( 'sodium_crypto_sign_keypair' ) ) {
			return array( 'pk' => '', 'sk' => '' );
		}
		$pair = sodium_crypto_sign_keypair();
		$k    = array(
			'pk'      => base64_encode( sodium_crypto_sign_publickey( $pair ) ),
			'sk'      => base64_encode( sodium_crypto_sign_secretkey( $pair ) ),
			'created' => time(),
		);
		psb_eg_put( 'psb_eg_keys', $k );
		if ( $renew ) {
			psb_eg_log( 'keys', 'کلید امضای مجوزها عوض شد.' );
		}
	}
	return $k;
}

function psb_eg_public_key() {
	return psb_eg_keys()['pk'];
}

/** Signed license for a device, or '' (no sodium, or the device is not active). */
function psb_eg_license( $d ) {
	$k = psb_eg_keys();
	if ( '' === $k['sk'] || 'active' !== $d['status'] ) {
		return '';
	}
	$payload = wp_json_encode(
		array(
			'v'      => 1,
			'device' => $d['id'],
			'user'   => psb_eg_user_name( $d['user'] ),
			'name'   => $d['name'],
			'mode'   => psb_eg_mode(),
			'iat'    => time(),
			'exp'    => time() + DAY_IN_SECONDS * max( 1, (int) psb_eg_settings()['offline_days'] ),
		),
		JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
	);
	$sig = sodium_crypto_sign_detached( $payload, base64_decode( $k['sk'] ) );
	return psb_eg_b64e( $payload ) . '.' . psb_eg_b64e( $sig );
}
