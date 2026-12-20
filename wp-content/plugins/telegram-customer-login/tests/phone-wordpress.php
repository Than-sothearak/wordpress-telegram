<?php
// Run only against a newly installed, disposable WordPress database.
if ( PHP_SAPI !== 'cli' || '1' !== getenv( 'TMC_DISPOSABLE_TEST' ) ) {
	exit( 1 );
}
define( 'WP_INSTALLING', true );
require '/tmp/tmc-wp/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
function check( $condition, $description ) {
	if ( ! $condition ) { fwrite( STDERR, "FAIL: $description\n" ); exit( 1 ); }
	echo "PASS: $description\n";
}
wp_install( 'Telegram test', 'test-admin', 'admin@example.invalid', false, '', 'test-only-admin-password' );
$result = activate_plugin( 'woocommerce/woocommerce.php' );
check( ! is_wp_error( $result ), 'WooCommerce activated in disposable database' );
$result = activate_plugin( 'telegram-customer-login/telegram-customer-login.php' );
check( ! is_wp_error( $result ), 'Telegram plugin activated in disposable database' );
// Reload in another PHP request so plugins_loaded runs for both active plugins.
