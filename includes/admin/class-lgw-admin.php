<?php
/**
 * Tela de configurações, menu do painel e vínculo da conta no perfil do usuário.
 *
 * @package Login_Google_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class LGW_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LGW_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'profile_row' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_row' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'profile_save' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'profile_save' ) );
	}

	/** Ícone do menu (pessoa + chave). O preenchimento "black" é recolorido pelo WordPress conforme o esquema de cores. */
	private static function menu_icon() {
		$svg = file_get_contents( LGW_DIR . 'assets/icon.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $svg ? 'data:image/svg+xml;base64,' . base64_encode( $svg ) : 'dashicons-admin-network'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	public static function admin_menu() {
		add_menu_page( 'Login com Google', 'Login com Google', 'manage_options', 'login-google-woocommerce', array( __CLASS__, 'settings_page' ), self::menu_icon(), 81 );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=login-google-woocommerce' ) ) . '">Configurações</a>' );
		return $links;
	}

	public static function register_settings() {
		register_setting(
			'lgw_settings',
			LGW_Settings::OPTION,
			array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) )
		);
	}

	public static function sanitize( $in ) {
		$in  = (array) $in;
		$out = LGW_Settings::defaults();
		$out['client_id'] = isset( $in['client_id'] ) ? preg_replace( '/[^A-Za-z0-9\-\._]/', '', (string) $in['client_id'] ) : '';
		foreach ( array( 'enabled', 'loc_wp_login', 'loc_myaccount', 'loc_checkout', 'one_tap', 'allow_signup', 'block_privileged' ) as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		$choices = array(
			'btn_text'  => array( 'continue_with', 'signin_with', 'signup_with', 'signin' ),
			'btn_shape' => array( 'pill', 'rectangular' ),
			'btn_theme' => array( 'outline', 'filled_blue', 'filled_black' ),
		);
		foreach ( $choices as $k => $allowed ) {
			$out[ $k ] = ( isset( $in[ $k ] ) && in_array( $in[ $k ], $allowed, true ) ) ? $in[ $k ] : $out[ $k ];
		}
		$w = isset( $in['btn_max_width'] ) ? absint( $in['btn_max_width'] ) : 360;
		$out['btn_max_width'] = $w ? max( 200, min( 400, $w ) ) : 360;
		$out['onetap_top']    = isset( $in['onetap_top'] ) ? min( 400, absint( $in['onetap_top'] ) ) : 100;
		if ( $out['client_id'] && ! preg_match( '/\.apps\.googleusercontent\.com$/', $out['client_id'] ) ) {
			add_settings_error( LGW_Settings::OPTION, 'client_id', 'O ID do cliente deve terminar em .apps.googleusercontent.com' );
		}
		return $out;
	}

	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o    = wp_parse_args( (array) get_option( LGW_Settings::OPTION, array() ), LGW_Settings::defaults() );
		$name = LGW_Settings::OPTION;
		$home = wp_parse_url( home_url() );
		$origin = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		$check = function ( $key, $label ) use ( $o, $name ) {
			printf(
				'<label style="display:block;margin:4px 0;"><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> %4$s</label>',
				esc_attr( $name ),
				esc_attr( $key ),
				checked( ! empty( $o[ $key ] ), true, false ),
				esc_html( $label )
			);
		};
		$select = function ( $key, $opts ) use ( $o, $name ) {
			printf( '<select name="%s[%s]">', esc_attr( $name ), esc_attr( $key ) );
			foreach ( $opts as $v => $l ) {
				printf( '<option value="%s" %s>%s</option>', esc_attr( $v ), selected( $o[ $key ], $v, false ), esc_html( $l ) );
			}
			echo '</select>';
		};
		?>
		<div class="wrap">
			<h1>Login com Google</h1>
			<?php settings_errors(); ?>

			<div class="notice notice-info inline" style="padding:12px;">
				<p><strong>Configure no Google Cloud (cliente OAuth do tipo “Aplicativo da Web”):</strong></p>
				<p>Origem JavaScript autorizada: <code><?php echo esc_html( $origin ); ?></code></p>
				<p>URI de redirecionamento autorizado: <code><?php echo esc_html( LGW_Settings::login_uri() ); ?></code></p>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'lgw_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="lgw-client">ID do cliente</label></th>
						<td>
							<input id="lgw-client" type="text" class="large-text code" name="<?php echo esc_attr( $name ); ?>[client_id]" value="<?php echo esc_attr( $o['client_id'] ); ?>" placeholder="000000000000-xxxx.apps.googleusercontent.com">
							<p class="description">Somente o ID do cliente. A chave secreta não é usada.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Ativação</th>
						<td><?php $check( 'enabled', 'Ativar login com Google' ); ?></td>
					</tr>
					<tr>
						<th scope="row">Onde mostrar o botão</th>
						<td>
							<?php
							$check( 'loc_wp_login', 'Tela de login do WordPress (wp-login.php)' );
							$check( 'loc_myaccount', 'WooCommerce: Minha Conta (login e cadastro) e login do checkout' );
							$check( 'loc_checkout', 'WooCommerce: topo do checkout para visitantes' );
							$check( 'one_tap', 'One Tap: sugerir login no canto da tela em todas as páginas' );
							printf(
								'<p style="margin:4px 0 0 24px;"><label>Distância do topo do One Tap: <input type="number" min="0" max="400" step="10" class="small-text" name="%s[onetap_top]" value="%d"> px</label></p>',
								esc_attr( $name ),
								(int) $o['onetap_top']
							);
							echo '<p class="description" style="margin-left:24px;">Usada em navegadores que mostram o One Tap dentro da página (ex.: Firefox). Ajuste para ficar abaixo do cabeçalho fixo do site.</p>';
							?>
							<p class="description">Em qualquer lugar: shortcode <code>[lgw_google_login]</code>.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Contas</th>
						<td>
							<?php
							$check( 'allow_signup', 'Criar conta de cliente automaticamente para quem ainda não tem cadastro' );
							$check( 'block_privileged', 'Bloquear login com Google para contas da equipe (administradores, editores, gerentes de loja)' );
							?>
							<p class="description">Clientes existentes são vinculados pelo e-mail (apenas e-mails verificados pelo Google).</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Aparência do botão</th>
						<td>
							<?php
							$select( 'btn_text', array( 'continue_with' => 'Continuar com o Google', 'signin_with' => 'Fazer login com o Google', 'signup_with' => 'Inscrever-se com o Google', 'signin' => 'Fazer login' ) );
							echo ' ';
							$select( 'btn_shape', array( 'pill' => 'Arredondado', 'rectangular' => 'Retangular' ) );
							echo ' ';
							$select( 'btn_theme', array( 'outline' => 'Claro', 'filled_blue' => 'Azul', 'filled_black' => 'Preto' ) );
							printf(
								'<p style="margin-top:10px;"><label>Largura máxima: <input type="number" min="200" max="400" step="10" class="small-text" name="%s[btn_max_width]" value="%d"> px</label></p>',
								esc_attr( $name ),
								(int) $o['btn_max_width']
							);
							?>
							<p class="description">O botão se ajusta à largura do cartão onde aparece, sem passar deste limite (o Google aceita de 200 a 400 px).</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<p class="description">Exclua do cache (WP Rocket, servidor, Cloudflare) a URL <code>wp-login.php</code>. Páginas com o botão podem ficar em cache normalmente.</p>
		</div>
		<?php
	}

	public static function profile_row( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$sub = get_user_meta( $user->ID, LGW_Login::META_SUB, true );
		?>
		<h2>Login com Google</h2>
		<table class="form-table" role="presentation"><tr>
			<th>Conta Google</th>
			<td>
				<?php if ( $sub ) : ?>
					Vinculada.
					<label><input type="checkbox" name="lgw_unlink" value="1"> Desvincular</label>
				<?php else : ?>
					Não vinculada.
				<?php endif; ?>
			</td>
		</tr></table>
		<?php
	}

	public static function profile_save( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		// O nonce do formulário de perfil já é verificado pelo WordPress antes destes hooks.
		if ( ! empty( $_POST['lgw_unlink'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			delete_user_meta( $user_id, LGW_Login::META_SUB );
		}
	}
}
