<?php
/**
 * Endpoint que recebe o POST do Google, valida o token e autentica o usuário.
 *
 * @package Login_Google_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class LGW_Login {

	const ACTION      = 'lgw_google_login';
	const META_SUB    = '_lgw_google_sub';
	const REDIRECT_CK = 'lgw_redirect';
	const ERROR_ARG   = 'lgw_err';

	public static function init() {
		// wp-login.php?action=lgw_google_login (funciona também com a tela de login renomeada).
		add_action( 'login_form_' . self::ACTION, array( __CLASS__, 'handle_login' ) );
	}

	public static function handle_login() {
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || ! LGW_Settings::is_ready() ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		$back = self::redirect_target();

		// CSRF de dupla submissão do Google: cookie g_csrf_token == campo g_csrf_token.
		$ck = isset( $_COOKIE['g_csrf_token'] ) ? (string) wp_unslash( $_COOKIE['g_csrf_token'] ) : '';
		$pv = isset( $_POST['g_csrf_token'] ) ? (string) wp_unslash( $_POST['g_csrf_token'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $ck || '' === $pv || ! hash_equals( $ck, $pv ) ) {
			self::fail( 'csrf', $back );
		}

		$jwt    = isset( $_POST['credential'] ) ? trim( (string) wp_unslash( $_POST['credential'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$claims = LGW_Token::verify_id_token( $jwt, LGW_Settings::get( 'client_id' ) );
		if ( is_wp_error( $claims ) ) {
			LGW_Settings::log( 'token inválido: ' . $claims->get_error_code() . ' ' . $claims->get_error_message() );
			self::fail( 'token', $back );
		}
		if ( empty( $claims['email'] ) || empty( $claims['email_verified'] ) || true !== filter_var( $claims['email_verified'], FILTER_VALIDATE_BOOLEAN ) ) {
			self::fail( 'email', $back );
		}

		$user = self::resolve_user( $claims );
		if ( is_wp_error( $user ) ) {
			self::fail( $user->get_error_code(), $back );
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );

		self::clear_redirect_cookie();
		$dest = apply_filters( 'lgw_redirect', $back ? $back : self::default_redirect(), $user );
		wp_safe_redirect( remove_query_arg( self::ERROR_ARG, $dest ) );
		exit;
	}

	private static function resolve_user( array $c ) {
		$sub   = (string) $c['sub'];
		$email = sanitize_email( $c['email'] );

		// 1) Conta já vinculada ao Google (pelo ID estável "sub").
		$found = get_users( array( 'meta_key' => self::META_SUB, 'meta_value' => $sub, 'number' => 1, 'fields' => 'all' ) );
		$user  = $found ? $found[0] : false;

		// 2) Cliente existente com o mesmo e-mail (só e-mail verificado pelo Google chega aqui).
		if ( ! $user ) {
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				$existing = get_user_meta( $user->ID, self::META_SUB, true );
				if ( $existing && $existing !== $sub ) {
					return new WP_Error( 'mismatch' );
				}
			}
		}

		if ( $user ) {
			if ( LGW_Settings::get( 'block_privileged' ) && self::is_privileged( $user ) ) {
				return new WP_Error( 'privileged' );
			}
			update_user_meta( $user->ID, self::META_SUB, $sub );
			return $user;
		}

		// 3) Cadastro novo.
		if ( ! LGW_Settings::get( 'allow_signup' ) ) {
			return new WP_Error( 'nosignup' );
		}

		$first = isset( $c['given_name'] ) ? sanitize_text_field( $c['given_name'] ) : '';
		$last  = isset( $c['family_name'] ) ? sanitize_text_field( $c['family_name'] ) : '';
		$role  = get_role( 'customer' ) ? 'customer' : get_option( 'default_role', 'subscriber' );

		$user_id = wp_insert_user(
			array(
				'user_login'   => self::unique_login( $email ),
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'first_name'   => $first,
				'last_name'    => $last,
				'display_name' => trim( $first . ' ' . $last ) ? trim( $first . ' ' . $last ) : $email,
				'role'         => apply_filters( 'lgw_new_user_role', $role ),
			)
		);
		if ( is_wp_error( $user_id ) ) {
			LGW_Settings::log( 'falha ao criar usuário: ' . $user_id->get_error_message() );
			return new WP_Error( 'create' );
		}

		update_user_meta( $user_id, self::META_SUB, $sub );
		if ( class_exists( 'WooCommerce' ) ) {
			update_user_meta( $user_id, 'billing_first_name', $first );
			update_user_meta( $user_id, 'billing_last_name', $last );
			update_user_meta( $user_id, 'billing_email', $email );
		}
		do_action( 'lgw_user_created', $user_id, $c );

		return get_user_by( 'id', $user_id );
	}

	private static function is_privileged( WP_User $user ) {
		$priv = user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_woocommerce' ) || user_can( $user, 'manage_options' );
		return (bool) apply_filters( 'lgw_is_privileged', $priv, $user );
	}

	private static function unique_login( $email ) {
		$base = sanitize_user( strtolower( strstr( $email, '@', true ) ), true );
		$base = $base ? substr( $base, 0, 50 ) : 'cliente';
		$login = $base;
		$i     = 1;
		while ( username_exists( $login ) ) {
			$login = $base . $i;
			$i++;
		}
		return $login;
	}

	private static function redirect_target() {
		$raw = isset( $_COOKIE[ self::REDIRECT_CK ] ) ? rawurldecode( (string) wp_unslash( $_COOKIE[ self::REDIRECT_CK ] ) ) : '';
		$raw = esc_url_raw( $raw );
		if ( ! $raw || false !== strpos( $raw, 'wp-login.php' ) ) {
			return '';
		}
		return wp_validate_redirect( $raw, '' );
	}

	private static function default_redirect() {
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			return wc_get_page_permalink( 'myaccount' );
		}
		return home_url( '/' );
	}

	private static function clear_redirect_cookie() {
		setcookie( self::REDIRECT_CK, '', time() - 3600, '/' );
	}

	private static function fail( $code, $back ) {
		self::clear_redirect_cookie();
		$target = $back ? $back : wp_login_url();
		wp_safe_redirect( add_query_arg( self::ERROR_ARG, sanitize_key( $code ), $target ) );
		exit;
	}

	public static function error_message( $code ) {
		$m = array(
			'csrf'       => 'Não foi possível confirmar a solicitação de login. Tente novamente.',
			'token'      => 'Não foi possível validar o login com o Google. Tente novamente.',
			'email'      => 'Sua conta Google não tem um e-mail verificado.',
			'mismatch'   => 'Este e-mail já está vinculado a outra conta Google.',
			'privileged' => 'Contas da equipe não podem entrar com o Google. Use usuário e senha.',
			'nosignup'   => 'Não encontramos uma conta com este e-mail. Cadastre-se primeiro.',
			'create'     => 'Não foi possível criar sua conta. Fale com o atendimento.',
		);
		return isset( $m[ $code ] ) ? $m[ $code ] : 'Não foi possível entrar com o Google.';
	}
}
