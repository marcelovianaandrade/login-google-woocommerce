<?php
/**
 * Plugin Name:       Login com Google para WooCommerce
 * Plugin URI:        https://github.com/marcelovianaandrade/login-google-woocommerce
 * Description:       Login e cadastro com a conta Google (Google Identity Services) para WordPress e WooCommerce. Valida o ID token no servidor, vincula clientes existentes pelo e-mail e cria contas de cliente.
 * Version:           1.2.0
 * Author:            Marcelo Andrade
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       login-google-woocommerce
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   9.9
 *
 * @package Login_Google_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'LGW_VERSION', '1.2.0' );
define( 'LGW_FILE', __FILE__ );
define( 'LGW_DIR', plugin_dir_path( __FILE__ ) );

require_once LGW_DIR . 'includes/class-lgw-settings.php';
require_once LGW_DIR . 'includes/class-lgw-token.php';
require_once LGW_DIR . 'includes/class-lgw-login.php';
require_once LGW_DIR . 'includes/class-lgw-frontend.php';
require_once LGW_DIR . 'includes/admin/class-lgw-admin.php';

LGW_Login::init();
LGW_Frontend::init();

if ( is_admin() ) {
	LGW_Admin::init();
}

// Declara compatibilidade com o HPOS do WooCommerce (o plugin não acessa pedidos).
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LGW_FILE, true );
		}
	}
);
