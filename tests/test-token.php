<?php
/**
 * Testes da verificação do ID token (sem WordPress).
 *
 * Uso: php tests/test-token.php
 *
 * @package Login_Google_WooCommerce
 */

define( 'ABSPATH', __DIR__ );

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private $code;
		public function __construct( $code = '', $message = '' ) {
			$this->code = $code;
		}
		public function get_error_code() {
			return $this->code;
		}
	}
}
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

require dirname( __DIR__ ) . '/includes/class-lgw-settings.php';
require dirname( __DIR__ ) . '/includes/class-lgw-token.php';

$b64 = function ( $s ) {
	return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
};

$key     = openssl_pkey_new( array( 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ) );
$details = openssl_pkey_get_details( $key );
$jwks    = array(
	'keys' => array(
		array( 'kid' => 'k1', 'kty' => 'RSA', 'alg' => 'RS256', 'n' => $b64( $details['rsa']['n'] ), 'e' => $b64( $details['rsa']['e'] ) ),
	),
);

$client = '123-abc.apps.googleusercontent.com';
$now    = 1800000000;

$make = function ( array $payload, $kid = 'k1', $alg = 'RS256' ) use ( $key, $b64 ) {
	$h = $b64( json_encode( array( 'alg' => $alg, 'kid' => $kid, 'typ' => 'JWT' ) ) );
	$p = $b64( json_encode( $payload ) );
	openssl_sign( "$h.$p", $sig, $key, OPENSSL_ALGO_SHA256 );
	return "$h.$p." . $b64( $sig );
};

$base = array(
	'iss'            => 'https://accounts.google.com',
	'aud'            => $client,
	'sub'            => '111',
	'email'          => 'cliente@example.com',
	'email_verified' => true,
	'iat'            => $now - 10,
	'exp'            => $now + 3000,
);

$tampered    = explode( '.', $make( $base ) );
$tampered[1] = $b64( json_encode( array( 'sub' => '999' ) + $base ) );

$cases = array(
	'token válido'          => array( $make( $base ), true ),
	'aud de outro cliente'  => array( $make( array( 'aud' => 'outro' ) + $base ), 'aud' ),
	'token expirado'        => array( $make( array( 'exp' => $now - 120 ) + $base ), 'exp' ),
	'emissor inválido'      => array( $make( array( 'iss' => 'evil.example' ) + $base ), 'iss' ),
	'chave desconhecida'    => array( $make( $base, 'zz' ), 'kid' ),
	'alg none'              => array( $make( $base, 'k1', 'none' ), 'alg' ),
	'payload adulterado'    => array( implode( '.', $tampered ), 'signature' ),
	'JWT malformado'        => array( 'abc', 'format' ),
);

$failed = 0;
foreach ( $cases as $name => $case ) {
	$result = LGW_Token::verify_id_token( $case[0], $client, $now, $jwks );
	$got    = is_wp_error( $result ) ? $result->get_error_code() : true;
	$ok     = $got === $case[1];
	$failed += $ok ? 0 : 1;
	printf( "%s  %s\n", $ok ? 'OK   ' : 'FALHA', $name );
}

$pem = LGW_Token::jwk_to_pem( $jwks['keys'][0]['n'], $jwks['keys'][0]['e'] );
$ok  = trim( $pem ) === trim( $details['key'] );
$failed += $ok ? 0 : 1;
printf( "%s  conversão JWK → PEM\n", $ok ? 'OK   ' : 'FALHA' );

exit( $failed ? 1 : 0 );
