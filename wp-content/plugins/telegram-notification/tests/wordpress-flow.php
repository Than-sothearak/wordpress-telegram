<?php
if ( PHP_SAPI !== 'cli' || '1' !== getenv( 'TMC_DISPOSABLE_TEST' ) ) exit( 1 );
require '/tmp/tmc-wp/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
function check( $condition, $description ) {
	if ( ! $condition ) { fwrite( STDERR, "FAIL: $description\n" ); exit( 1 ); }
	echo "PASS: $description\n";
}
$result = activate_plugin( 'telegram-notification/telegram-notification.php' );
check( ! is_wp_error( $result ), 'Notification plugin activates with WooCommerce' );
