<?php
/**
 * Plugin Name: Telegram Mini App Customer Login
 * Description: Secure Telegram Mini App sign-in for WooCommerce customers.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: telegram-customer-login
 */

defined( 'ABSPATH' ) || exit;

define( 'TMC_LOGIN_VERSION', '1.0.0' );
define( 'TMC_LOGIN_FILE', __FILE__ );
define( 'TMC_LOGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once TMC_LOGIN_DIR . 'includes/class-tmc-login.php';

register_activation_hook( __FILE__, array( 'TMC_Login', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TMC_Login', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'TMC_Login', 'init' ) );
