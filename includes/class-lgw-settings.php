<?php
/**
 * Opções do plugin e utilitários compartilhados.
 *
 * @package Login_Google_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class LGW_Settings {

	const OPTION = 'lgw_settings';

	public static function defaults() {
		return array(
			'client_id'        => '',
			'enabled'          => 0,
			'loc_wp_login'     => 1,
			'loc_myaccount'    => 1,
			'loc_checkout'     => 1,
			'one_tap'          => 0,
			'allow_signup'     => 1,
			'block_privileged' => 1,
			'btn_text'         => 'continue_with',
			'btn_shape'        => 'pill',
			'btn_theme'        => 'outline',
			'btn_max_width'    => 360,
			'onetap_top'       => 100,
		);
	}

	public static function get( $key ) {
		$o = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		return isset( $o[ $key ] ) ? $o[ $key ] : null;
	}

	public static function is_ready() {
		return self::get( 'enabled' ) && '' !== trim( (string) self::get( 'client_id' ) );
	}

	public static function login_uri() {
		$uri = add_query_arg( 'action', LGW_Login::ACTION, wp_login_url() );
		return apply_filters( 'lgw_login_uri', $uri );
	}

	public static function log( $msg ) {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( '[Login Google WooCommerce] ' . $msg ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}
	}
}
