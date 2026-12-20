<?php
if ( PHP_SAPI !== 'cli' || '1' !== getenv( 'TMC_DISPOSABLE_TEST' ) ) exit( 1 );
require '/tmp/tmc-wp/wp-load.php';
function check( $condition, $description ) {
	if ( ! $condition ) { fwrite( STDERR, "FAIL: $description\n" ); exit( 1 ); }
	echo "PASS: $description\n";
}
$user = wp_insert_user( array( 'user_login' => 'telegram-test', 'user_pass' => 'test-only-password', 'role' => 'customer' ) );
update_user_meta( $user, '_telegram_user_id', '123456789' );
$order = wc_create_order( array( 'customer_id' => $user ) );
check( $order instanceof WC_Order, 'WooCommerce test order created' );
TMN_Notifications::classic_order( $order->get_id() );
$order->update_status( 'processing' );
$order->update_status( 'on-hold' );
$order->update_status( 'processing' );
$jobs = as_get_scheduled_actions( array( 'hook' => TMN_Notifications::JOB, 'group' => TMN_Notifications::GROUP, 'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => 20 ) );
$events = array();
foreach ( $jobs as $job ) { $events[] = $job->get_args()[1]; }
check( in_array( 'received', $events, true ) && count( array_keys( $events, 'processing', true ) ) === 2 && in_array( 'on-hold', $events, true ), 'Real WooCommerce order transitions queue all notifications including repeated status' );
$code = str_repeat( 'a', 32 );
update_option( TMN_Notifications::PAIR, array( 'code' => $code, 'expires' => time() + 600 ) );
$request = new WP_REST_Request( 'POST', '/telegram-customer-login/v1/contact-webhook' );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_header( 'X-Telegram-Bot-Api-Secret-Token', TMC_Phone::secret() );
$request->set_body( wp_json_encode( array( 'message' => array( 'text' => '/connect ' . $code, 'chat' => array( 'id' => 222, 'type' => 'private' ) ) ) ) );
$response = rest_do_request( $request );
check( 200 === $response->get_status() && array( '222' ) === TMN_Notifications::settings()['chat_ids'], 'Pairing succeeds through existing Telegram login webhook' );
check( count( TMN_Notifications::recipients( $order, TMN_Notifications::settings() ) ) === 2, 'Order resolves real Telegram customer and paired admin' );
