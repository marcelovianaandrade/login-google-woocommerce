<?php
/**
 * Botão "Continuar com o Google", One Tap, shortcode e estilos.
 *
 * @package Login_Google_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class LGW_Frontend {

	/** Indica que algum botão foi impresso e o script do Google precisa ser carregado. */
	private static $needs_script = false;

	public static function init() {
		if ( ! LGW_Settings::is_ready() ) {
			return;
		}
		if ( LGW_Settings::get( 'loc_wp_login' ) ) {
			add_action( 'login_form', array( __CLASS__, 'print_button' ) );
			add_action( 'register_form', array( __CLASS__, 'print_button' ) );
			add_action( 'login_footer', array( __CLASS__, 'print_script' ) );
		}
		if ( LGW_Settings::get( 'loc_myaccount' ) ) {
			// Topo dos formulários de login e cadastro (dentro do cartão), seguido do separador "ou".
			add_action( 'woocommerce_login_form_start', array( __CLASS__, 'print_wc_button' ) );
			add_action( 'woocommerce_register_form_start', array( __CLASS__, 'print_wc_button' ) );
		}
		if ( LGW_Settings::get( 'loc_checkout' ) ) {
			add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'print_checkout_button' ), 5 );
		}
		add_shortcode( 'lgw_google_login', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_styles' ) );
		add_action( 'login_head', array( __CLASS__, 'print_styles' ) );
		add_action( 'wp_footer', array( __CLASS__, 'print_script' ) );
	}

	private static function button_html( $context = '' ) {
		if ( is_user_logged_in() ) {
			return '';
		}
		self::$needs_script = true;

		$out = '<div class="lgw-google-login" data-context="' . esc_attr( $context ) . '">';

		$err = isset( $_GET[ LGW_Login::ERROR_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ LGW_Login::ERROR_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $err ) {
			$out .= '<p class="lgw-google-login__error" role="alert">' . esc_html( LGW_Login::error_message( $err ) ) . '</p>';
		}

		// O botão é desenhado por JavaScript (renderButton) com a largura do cartão em que está.
		$out .= sprintf(
			'<div class="lgw-google-login__button" data-text="%s" data-shape="%s" data-theme="%s"></div>',
			esc_attr( LGW_Settings::get( 'btn_text' ) ),
			esc_attr( LGW_Settings::get( 'btn_shape' ) ),
			esc_attr( LGW_Settings::get( 'btn_theme' ) )
		);
		$out .= '</div>';
		return $out;
	}

	public static function print_button() {
		echo self::button_html( current_filter() ); // phpcs:ignore WordPress.Security.EscapeOutput -- escapado em button_html()
	}

	/** Botão no topo dos formulários do WooCommerce, com separador "ou". */
	public static function print_wc_button() {
		// No checkout o botão já aparece no topo da página; evita duplicar dentro do login recolhível.
		if ( LGW_Settings::get( 'loc_checkout' ) && function_exists( 'is_checkout' ) && is_checkout() ) {
			return;
		}
		$html = self::button_html( current_filter() );
		if ( '' === $html ) {
			return;
		}
		$label = 'woocommerce_register_form_start' === current_filter() ? 'ou cadastre-se com seu e-mail' : 'ou entre com seu e-mail';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- escapado em button_html()
		echo '<div class="lgw-google-login__divider" role="separator"><span>' . esc_html( $label ) . '</span></div>';
	}

	public static function print_styles() {
		if ( is_user_logged_in() ) {
			return;
		}
		?>
		<style id="lgw-css">
			.lgw-google-login{display:block;width:100%;box-sizing:border-box;margin:4px 0 12px;}
			.lgw-google-login__button{display:flex!important;justify-content:center;width:100%;min-height:44px;}
			.lgw-google-login__button>div{flex:0 0 auto;width:auto!important;margin:0!important;}
			/* Temas e construtores (ex.: Elementor) aplicam max-width/width 100% a todo iframe e cortam o botão do Google. */
			.lgw-google-login__button iframe{max-width:none!important;width:auto;}
			.lgw-google-login__error{color:#b32d2e;margin:0 0 8px;text-align:center;font-size:14px;}
			.lgw-google-login__divider{display:flex;align-items:center;gap:12px;width:100%;margin:4px 0 16px;color:#6b7280;font-size:13px;}
			.lgw-google-login__divider::before,.lgw-google-login__divider::after{content:"";flex:1;height:1px;background:#d9dee3;}
			.lgw-google-login--checkout{margin:0 0 20px;text-align:center;}
			.lgw-google-login--checkout p{margin:0 0 6px;}
			#loginform .lgw-google-login{margin:8px 0 16px;}
			/* One Tap em navegadores sem FedCM (ex.: Firefox): o Google desenha o quadro dentro da página. Fica acima do cabeçalho fixo do tema. */
			#lgw-onetap{position:fixed;right:16px;top:<?php echo (int) LGW_Settings::get( 'onetap_top' ); ?>px;z-index:2147483647;}
			#credential_picker_container{z-index:2147483647!important;}
			@media (max-width:600px){#lgw-onetap{top:auto;bottom:0;left:0;right:0;}}
		</style>
		<?php
	}

	public static function print_checkout_button() {
		if ( is_user_logged_in() ) {
			return;
		}
		echo '<div class="lgw-google-login--checkout">';
		echo '<p style="margin:0 0 4px;">' . esc_html__( 'Já tem conta Google? Entre com um clique:', 'login-google-woocommerce' ) . '</p>';
		self::print_button();
		echo '</div>';
	}

	public static function shortcode() {
		return self::button_html( 'shortcode' );
	}

	public static function print_script() {
		if ( is_user_logged_in() ) {
			return;
		}
		$one_tap = LGW_Settings::get( 'one_tap' ) && ! is_admin() && 'login_footer' !== current_filter();
		if ( ! self::$needs_script && ! $one_tap ) {
			return;
		}
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		?>
		<?php if ( $one_tap ) : ?><div id="lgw-onetap"></div><?php endif; ?>
		<script>
		(function () {
			// Guarda a página atual para voltar a ela após o login (o POST do Google é cross-site, por isso SameSite=None).
			try {
				document.cookie = <?php echo wp_json_encode( LGW_Login::REDIRECT_CK ); ?> + '=' + encodeURIComponent(location.href.split('#')[0]) +
					'; path=/; max-age=900; SameSite=None' + (location.protocol === 'https:' ? '; Secure' : '');
			} catch (e) {}

			var cfg = <?php echo wp_json_encode( array( 'clientId' => LGW_Settings::get( 'client_id' ), 'loginUri' => LGW_Settings::login_uri(), 'oneTap' => (bool) $one_tap, 'maxWidth' => (int) LGW_Settings::get( 'btn_max_width' ) ) ); ?>;

			// Largura aceita pelo Google: 200 a 400 px. Usa a largura disponível do cartão, com folga nas laterais.
			function widthFor(el) {
				var w = Math.floor(el.getBoundingClientRect().width) - 24;
				var max = Math.min(400, cfg.maxWidth > 0 ? cfg.maxWidth : 400);
				return Math.max(200, Math.min(max, w));
			}

			function renderAll() {
				var els = document.querySelectorAll('.lgw-google-login__button');
				for (var i = 0; i < els.length; i++) {
					var el = els[i];
					var w = widthFor(el);
					if (String(w) === el.getAttribute('data-rendered')) { continue; }
					el.innerHTML = '';
					el.setAttribute('data-rendered', String(w));
					google.accounts.id.renderButton(el, {
						type: 'standard', size: 'large', width: w, locale: 'pt-BR', logo_alignment: 'center',
						text: el.getAttribute('data-text') || 'continue_with',
						shape: el.getAttribute('data-shape') || 'pill',
						theme: el.getAttribute('data-theme') || 'outline'
					});
				}
			}

			window.lgwGoogleInit = function () {
				if (!window.google || !google.accounts || !google.accounts.id) { return; }
				google.accounts.id.initialize({
					client_id: cfg.clientId,
					login_uri: cfg.loginUri,
					ux_mode: 'redirect',
					itp_support: true,
					use_fedcm_for_prompt: true,
					cancel_on_tap_outside: true,
					prompt_parent_id: cfg.oneTap ? 'lgw-onetap' : undefined
				});
				renderAll();
				if (cfg.oneTap) { google.accounts.id.prompt(); }
				var t;
				window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(renderAll, 250); });
			};
		})();
		</script>
		<script src="https://accounts.google.com/gsi/client" async defer onload="window.lgwGoogleInit && window.lgwGoogleInit()"></script>
		<?php
	}
}
