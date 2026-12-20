<?php
/**
 * Plugin Name: Telegram Mini App Customer Login
 * Description: Secure Telegram Mini App sign-in for WooCommerce customers.
 * Version: 1.3.1
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: telegram-customer-login
 */

defined( 'ABSPATH' ) || exit;

define( 'TMC_LOGIN_VERSION', '1.3.1' );
define( 'TMC_LOGIN_FILE', __FILE__ );
define( 'TMC_LOGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once TMC_LOGIN_DIR . 'includes/class-tmc-checkout-settings.php';
require_once TMC_LOGIN_DIR . 'includes/class-tmc-login.php';
add_action( 'plugins_loaded', array( 'TMC_Checkout_Settings', 'init' ) );

require_once TMC_LOGIN_DIR . 'includes/class-tmc-phone.php';
require_once TMC_LOGIN_DIR . 'includes/class-tmc-cambodia.php';
require_once TMC_LOGIN_DIR . 'includes/class-tmc-checkout-country.php';
add_action( 'plugins_loaded', array( 'TMC_Checkout_Country', 'init' ) );
add_action( 'plugins_loaded', array( 'TMC_Cambodia', 'init' ) );
add_action( 'plugins_loaded', array( 'TMC_Phone', 'init' ) );

register_activation_hook( __FILE__, array( 'TMC_Login', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TMC_Login', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'TMC_Login', 'init' ) );
