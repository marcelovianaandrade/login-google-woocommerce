<?php
/**
 * Verificação do ID token do Google (RS256 + JWKS), sem dependências externas.
 *
 * @package Login_Google_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class LGW_Token {

	const JWKS_URL   = 'https://www.googleapis.com/oauth2/v3/certs';
	const JWKS_CACHE = 'lgw_jwks';

	/**
	 * @return array|WP_Error Claims do token ou erro.
	 */
	public static function verify_id_token( $jwt, $client_id, $now = null, $jwks = null ) {
		$parts = explode( '.', (string) $jwt );
		if ( 3 !== count( $parts ) ) {
			return new WP_Error( 'format', 'JWT malformado' );
		}
		list( $h64, $p64, $s64 ) = $parts;
		$header  = json_decode( self::b64url_decode( $h64 ), true );
		$payload = json_decode( self::b64url_decode( $p64 ), true );
		$sig     = self::b64url_decode( $s64 );
		if ( ! is_array( $header ) || ! is_array( $payload ) || '' === $sig ) {
			return new WP_Error( 'format', 'JWT ilegível' );
		}
		if ( ! isset( $header['alg'], $header['kid'] ) || 'RS256' !== $header['alg'] ) {
			return new WP_Error( 'alg', 'Algoritmo não suportado' );
		}

		$key = self::get_key( $header['kid'], $jwks );
		if ( ! $key ) {
			return new WP_Error( 'kid', 'Chave pública não encontrada' );
		}
		$ok = openssl_verify( $h64 . '.' . $p64, $sig, $key, OPENSSL_ALGO_SHA256 );
		if ( 1 !== $ok ) {
			return new WP_Error( 'signature', 'Assinatura inválida' );
		}

		$now    = null === $now ? time() : (int) $now;
		$leeway = 60;
		if ( ! isset( $payload['iss'] ) || ! in_array( $payload['iss'], array( 'accounts.google.com', 'https://accounts.google.com' ), true ) ) {
			return new WP_Error( 'iss', 'Emissor inválido' );
		}
		$aud = isset( $payload['aud'] ) ? (array) $payload['aud'] : array();
		if ( ! in_array( $client_id, $aud, true ) ) {
			return new WP_Error( 'aud', 'Token emitido para outro cliente' );
		}
		if ( ! isset( $payload['exp'] ) || $now > (int) $payload['exp'] + $leeway ) {
			return new WP_Error( 'exp', 'Token expirado' );
		}
		if ( isset( $payload['iat'] ) && (int) $payload['iat'] > $now + $leeway ) {
			return new WP_Error( 'iat', 'Token emitido no futuro' );
		}
		if ( empty( $payload['sub'] ) ) {
			return new WP_Error( 'sub', 'Token sem identificador' );
		}
		return $payload;
	}

	private static function get_key( $kid, $jwks = null ) {
		if ( null !== $jwks ) {
			return self::find_key( $jwks, $kid );
		}
		$jwks = get_transient( self::JWKS_CACHE );
		$key  = is_array( $jwks ) ? self::find_key( $jwks, $kid ) : false;
		if ( $key ) {
			return $key;
		}
		// Chave não está no cache (rotação): busca de novo.
		$jwks = self::fetch_jwks();
		return is_array( $jwks ) ? self::find_key( $jwks, $kid ) : false;
	}

	private static function fetch_jwks() {
		$res = wp_remote_get( self::JWKS_URL, array( 'timeout' => 8 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			LGW_Settings::log( 'falha ao baixar JWKS' );
			return false;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! isset( $data['keys'] ) || ! is_array( $data['keys'] ) ) {
			return false;
		}
		$ttl = HOUR_IN_SECONDS;
		$cc  = wp_remote_retrieve_header( $res, 'cache-control' );
		if ( $cc && preg_match( '/max-age=(\d+)/', $cc, $m ) ) {
			$ttl = max( 300, (int) $m[1] );
		}
		set_transient( self::JWKS_CACHE, $data, $ttl );
		return $data;
	}

	private static function find_key( array $jwks, $kid ) {
		foreach ( (array) ( isset( $jwks['keys'] ) ? $jwks['keys'] : array() ) as $k ) {
			if ( isset( $k['kid'], $k['kty'], $k['n'], $k['e'] ) && $k['kid'] === $kid && 'RSA' === $k['kty'] ) {
				return self::jwk_to_pem( $k['n'], $k['e'] );
			}
		}
		return false;
	}

	public static function jwk_to_pem( $n64, $e64 ) {
		$n = self::asn1_int( self::b64url_decode( $n64 ) );
		$e = self::asn1_int( self::b64url_decode( $e64 ) );
		$rsa    = self::asn1( 0x30, $n . $e );
		$bitstr = self::asn1( 0x03, "\x00" . $rsa );
		$algo   = self::asn1( 0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00" );
		$spki   = self::asn1( 0x30, $algo . $bitstr );
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $spki ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}

	private static function asn1_int( $bytes ) {
		$bytes = ltrim( $bytes, "\x00" );
		if ( '' === $bytes || ord( $bytes[0] ) > 0x7f ) {
			$bytes = "\x00" . $bytes;
		}
		return self::asn1( 0x02, $bytes );
	}

	private static function asn1( $tag, $data ) {
		$len = strlen( $data );
		if ( $len < 0x80 ) {
			$l = chr( $len );
		} else {
			$b = ltrim( pack( 'N', $len ), "\x00" );
			$l = chr( 0x80 | strlen( $b ) ) . $b;
		}
		return chr( $tag ) . $l . $data;
	}

	private static function b64url_decode( $s ) {
		$s   = strtr( (string) $s, '-_', '+/' );
		$pad = strlen( $s ) % 4;
		if ( $pad ) {
			$s .= str_repeat( '=', 4 - $pad );
		}
		$out = base64_decode( $s, true );
		return false === $out ? '' : $out;
	}
}
