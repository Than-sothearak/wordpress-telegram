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

$item = new WC_Order_Item_Product();
$item->set_name( 'Test Cap & Hat' );
$item->set_quantity( 2 );
$item->set_subtotal( 30 );
$item->set_total( 30 );
$order->add_item( $item );
$order->set_billing_first_name( 'Test' );
$order->set_billing_last_name( 'Customer' );
$order->set_billing_address_1( 'Test street' );
$order->set_billing_country( 'KH' );
$order->set_billing_state( 'KH-12' );
$order->set_billing_city( 'Phnom Penh' );
$order->set_billing_phone( '+85512345678' );
$order->set_billing_email( 'telegram+123@users.invalid' );
$order->set_payment_method_title( 'Cash on delivery' );
$order->calculate_totals();
$order->save();
$message = TMN_Notifications::message( $order, 'cancelled', 'admin' );
check( stripos( $message, 'Order cancelled:' ) !== false && strpos( $message, 'Test Cap &amp; Hat' ) !== false && strpos( $message, 'Cash on delivery' ) !== false && strpos( $message, 'Cambodia' ) !== false, 'Real WooCommerce order summary includes product, payment and billing details' );
check( strpos( $message, 'http' ) === false && strpos( $message, 'users.invalid' ) === false, 'Real order message excludes website and placeholder email' );

check( strpos( $message, 'has been cancelled' ) !== false && strpos( $message, '<b>Order summary</b>' ) !== false, 'Native admin cancellation template wording and summary used' );
$customer_message = TMN_Notifications::message( $order, 'processing', 'customer' );
check( stripos( $customer_message, 'Thank you for your order' ) !== false && strpos( $customer_message, 'http' ) === false, 'Native customer processing email heading used without links' );
