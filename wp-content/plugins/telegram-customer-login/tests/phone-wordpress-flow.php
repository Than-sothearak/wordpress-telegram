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
$user = $method->invoke( null, array( 'id' => '123456789', 'first_name' => 'Test', 'last_name' => 'Customer', 'username' => 'example' ), hash( 'sha256', 'isolated-test' ) );
check( $user instanceof WP_User && in_array( 'customer', $user->roles, true ), 'Real WooCommerce customer created' );
check( '123456789' === get_user_meta( $user->ID, TMC_Login::USER_META_ID, true ), 'New customer Telegram ID persisted' );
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
