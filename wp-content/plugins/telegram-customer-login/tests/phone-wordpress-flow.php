<?php
if ( PHP_SAPI !== 'cli' || '1' !== getenv( 'TMC_DISPOSABLE_TEST' ) ) {
	exit( 1 );
}
require '/tmp/tmc-wp/wp-load.php';
function check( $condition, $description ) {
	if ( ! $condition ) { fwrite( STDERR, "FAIL: $description\n" ); exit( 1 ); }
	echo "PASS: $description\n";
}
$method = new ReflectionMethod( TMC_Login::class, 'consume_and_get_user' );
$method->setAccessible( true );
$user = $method->invoke( null, array( 'id' => '123456789', 'first_name' => 'Test', 'last_name' => 'Customer', 'username' => 'example', 'photo_url' => 'https://t.me/i/userpic/320/example.jpg' ), hash( 'sha256', 'isolated-test' ) );
check( $user instanceof WP_User && in_array( 'customer', $user->roles, true ), 'Real WooCommerce customer created' );
check( '123456789' === get_user_meta( $user->ID, TMC_Login::USER_META_ID, true ), 'New customer Telegram ID persisted' );
check( 'Test' === get_user_meta( $user->ID, 'billing_first_name', true ) && 'Customer' === get_user_meta( $user->ID, 'billing_last_name', true ), 'Telegram names fill billing profile' );
check( 'https://t.me/i/userpic/320/example.jpg' === get_avatar_url( $user->ID ), 'Telegram photo used as WordPress avatar' );
update_user_meta( $user->ID, 'billing_first_name', 'Edited' );
$again = $method->invoke( null, array( 'id' => '123456789', 'first_name' => 'Changed', 'last_name' => 'Customer', 'username' => 'example', 'photo_url' => '' ), hash( 'sha256', 'isolated-test-return' ) );
check( $again instanceof WP_User && $again->ID === $user->ID, 'Returning Telegram customer reused' );
check( 'Edited' === get_user_meta( $user->ID, 'billing_first_name', true ), 'Manual billing name preserved' );
check( '' === get_user_meta( $user->ID, '_telegram_photo_url', true ), 'Missing Telegram photo removes stored avatar' );
check( 25 === count( WC()->countries->get_states( 'KH' ) ) && 'Phnom Penh' === WC()->countries->get_states( 'KH' )['KH-12'], 'All Cambodia province codes registered' );
add_filter( 'woocommerce_billing_fields', function( $fields ) { unset( $fields['billing_state'] ); return $fields; }, 1000 );
$fields = WC()->countries->get_address_fields( 'KH', 'billing_' );
check( ! isset( $fields['billing_state'] ), 'Disabled Cambodia province respects checkout field editor' );

wp_set_current_user( $user->ID );
function route( $path, $body = array(), $secret = '' ) {
	$request = new WP_REST_Request( 'POST', '/telegram-customer-login/v1/' . $path );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_header( 'X-Telegram-Bot-Api-Secret-Token', $secret );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
}
$start = route( 'phone/start' );
check( 200 === $start->get_status(), 'Authenticated phone request route (HTTP ' . $start->get_status() . ')' );
$id = $start->get_data()['requestId'];
$update = array( 'message' => array( 'date' => time(), 'from' => array( 'id' => 123456789 ), 'chat' => array( 'id' => 123456789, 'type' => 'private' ), 'contact' => array( 'user_id' => 123456789, 'phone_number' => '85512345678' ) ) );
wp_set_current_user( 0 );
check( 401 === route( 'contact-webhook', $update )->get_status() || 403 === route( 'contact-webhook', $update )->get_status(), 'Unauthenticated webhook denied' );
check( 200 === route( 'contact-webhook', $update, TMC_Phone::secret() )->get_status(), 'Secret-authenticated webhook accepted' );
$customer = new WC_Customer( $user->ID );
check( '+85512345678' === $customer->get_billing_phone(), 'Real WooCommerce billing phone saved' );
check( 401 === route( 'phone/status', array( 'requestId' => $id ) )->get_status() || 403 === route( 'phone/status', array( 'requestId' => $id ) )->get_status(), 'Guest cannot retrieve phone' );
wp_set_current_user( $user->ID );
$status = route( 'phone/status', array( 'requestId' => $id ) );
check( 'complete' === $status->get_data()['status'] && '+85512345678' === $status->get_data()['phone'], 'Customer can retrieve own saved phone' );

// An account deleted before the cleanup hook was installed leaves a stale mapping.
require_once ABSPATH . 'wp-admin/includes/user.php';
$old_id = $user->ID;
wp_set_current_user( 0 );
wp_delete_user( $old_id );
global $wpdb;
$mapping = $wpdb->prefix . 'tmc_telegram_users';
check( null === $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$mapping} WHERE telegram_user_id=%s", '123456789' ) ), 'Deleting customer removes Telegram mapping' );
$wpdb->insert( $mapping, array( 'telegram_user_id' => '123456789', 'user_id' => $old_id, 'created_at' => current_time( 'mysql', true ) ) );
$telegram = array( 'id' => '123456789', 'first_name' => 'Test', 'last_name' => 'Customer', 'username' => 'example' );
$replay = $method->invoke( null, $telegram, hash( 'sha256', 'isolated-test' ) );
check( is_wp_error( $replay ) && 'tmc_replayed_init_data' === $replay->get_error_code(), 'Deleting a customer does not permit replaying an old credential' );
$replacement = $method->invoke( null, $telegram, hash( 'sha256', 'isolated-test-new-launch' ) );
check( $replacement instanceof WP_User && $replacement->ID !== $old_id, 'Fresh Telegram login recreates deleted customer' );
check( (int) $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$mapping} WHERE telegram_user_id=%s", '123456789' ) ) === $replacement->ID, 'Orphaned mapping repaired' );

update_option( TMC_Checkout_Settings::OPTION, array( 'phone' => 0, 'names' => 0, 'cities' => 0, 'avatar' => 0 ) );
check( ! TMC_Checkout_Settings::enabled( 'phone' ) && ! TMC_Checkout_Settings::enabled( 'cities' ), 'Saved feature switches disable phone and city controls' );
wp_set_current_user( $replacement->ID );
check( 503 === route( 'phone/start' )->get_status(), 'Disabled phone sharing rejects new requests' );

// Simulate ThemeHigh removing the country selector in a disposable store.
if ( ! class_exists( 'THWCFD_Utils' ) ) { class THWCFD_Utils {} }
update_option( 'woocommerce_default_country', 'KH' );
update_option( 'wc_fields_billing', array( 'billing_country' => array( 'enabled' => 0 ) ) );
update_option( 'wc_fields_shipping', array( 'shipping_country' => array( 'enabled' => 0 ) ) );
add_filter( 'woocommerce_billing_fields', function( $fields ) { unset( $fields['billing_country'] ); return $fields; }, 1000 );
add_filter( 'woocommerce_shipping_fields', function( $fields ) { unset( $fields['shipping_country'] ); return $fields; }, 1000 );
$billing = WC()->countries->get_address_fields( 'KH', 'billing_' );
$shipping = WC()->countries->get_address_fields( 'KH', 'shipping_' );
check( 'hidden' === $billing['billing_country']['type'] && 'KH' === $billing['billing_country']['default'], 'Disabled billing country uses hidden Cambodia field' );
check( 'hidden' === $shipping['shipping_country']['type'] && 'KH' === $shipping['shipping_country']['default'], 'Disabled shipping country uses hidden Cambodia field' );
check( 'KH' === apply_filters( 'woocommerce_checkout_get_value', null, 'billing_country' ), 'Checkout default billing country is Cambodia' );
check( 'KH' === apply_filters( 'woocommerce_process_checkout_field_billing_country', '' ), 'Missing billing country is populated during submission' );
check( 'KH' === apply_filters( 'woocommerce_process_checkout_field_billing_country', 'US' ), 'Hidden billing country is enforced server-side' );
WC()->initialize_session();
WC()->initialize_cart();
$_POST = array( 'woocommerce-process-checkout-nonce' => 'synthetic-test' );
$posted = WC()->checkout()->get_posted_data();
check( 'KH' === ( $posted['billing_country'] ?? '' ), 'Real WooCommerce checkout posted data contains Cambodia billing country' );
$_POST = array();
update_option( 'wc_fields_billing', array( 'billing_country' => array( 'enabled' => 1 ) ) );
check( 'US' === apply_filters( 'woocommerce_process_checkout_field_billing_country', 'US' ), 'Enabled country selector preserves customer selection' );
