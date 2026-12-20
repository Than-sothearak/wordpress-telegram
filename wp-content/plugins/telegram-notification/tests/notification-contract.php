<?php
if ( PHP_SAPI !== 'cli' ) exit;
define( 'ABSPATH', __DIR__ );
$options = array();
$jobs = array();
function add_action() {}
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function home_url() { return 'https://shop.example.invalid'; }
function admin_url( $path ) { return 'https://shop.example.invalid/wp-admin/' . $path; }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, $args ); }
function get_option( $key, $default = false ) { return $GLOBALS['options'][$key] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['options'][$key] = $value; return true; }
function delete_option( $key ) { if ( ! isset( $GLOBALS['options'][$key] ) ) return false; unset( $GLOBALS['options'][$key] ); return true; }
function wc_get_order_statuses() { return array( 'wc-pending' => 'Pending payment', 'wc-processing' => 'Processing', 'wc-on-hold' => 'On hold', 'wc-completed' => 'Completed', 'wc-cancelled' => 'Cancelled', 'wc-refunded' => 'Refunded', 'wc-failed' => 'Failed' ); }
function get_user_meta( $id, $key, $single ) { return 42 === $id ? '123456789' : ''; }
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function as_enqueue_async_action( $hook, $args, $group, $unique ) { $GLOBALS['jobs'][] = $args; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function get_bloginfo( $key ) { return 'Example store'; }
function WC() { return (object) array( 'countries' => new Countries() ); }
class Countries {
	public function get_countries() { return array( 'KH' => 'Cambodia' ); }
	public function get_states( $country ) { return array( 'KH-12' => 'Phnom Penh' ); }
}
class Item {
	public function get_name() { return 'Cap & Hat'; }
	public function get_quantity() { return 2; }
}
class Order {
	public function get_customer_id() { return 42; }
	public function get_order_number() { return '1001'; }
	public function get_formatted_order_total() { return '<b>$12.00</b>'; }
	public function get_formatted_billing_full_name() { return 'Example Customer'; }
	public function get_date_created() { return null; }
	public function get_order_item_totals() { return array( 'cart_subtotal' => array( 'label' => 'Subtotal:', 'value' => '$12.00' ), 'order_total' => array( 'label' => 'Total:', 'value' => '$12.00' ) ); }
	public function get_payment_method_title() { return 'Cash on delivery'; }
	public function get_billing_country() { return 'KH'; }
	public function get_billing_state() { return 'KH-12'; }
	public function get_billing_company() { return ''; }
	public function get_billing_address_1() { return 'Test street'; }
	public function get_billing_address_2() { return ''; }
	public function get_billing_city() { return 'Phnom Penh'; }
	public function get_billing_postcode() { return ''; }
	public function get_billing_phone() { return '+85512345678'; }
	public function get_billing_email() { return 'telegram+123@users.invalid'; }
	public function get_items() { return array( new Item() ); }
	public function get_formatted_line_subtotal( $item ) { return '$12.00'; }
}

class TMC_Phone { public static function webhook_permission( $request ) { return $request->allowed; } }
class Request {
	public $allowed;
	private $message;
	public function __construct( $allowed, $message ) { $this->allowed = $allowed; $this->message = $message; }
	public function get_route() { return '/telegram-customer-login/v1/contact-webhook'; }
	public function get_json_params() { return array( 'message' => $this->message ); }
}
function check( $condition, $description ) {
	if ( ! $condition ) { fwrite( STDERR, "FAIL: $description\n" ); exit( 1 ); }
	echo "PASS: $description\n";
}
require dirname( __DIR__ ) . '/telegram-notification.php';
putenv( 'TELEGRAM_BOT_TOKEN=123:test-only' );
check( count( TMN_Notifications::settings()['events'] ) === 8, 'All order statuses and new order enabled by default' );
check( array( '123', '-100456' ) === TMN_Notifications::chat_ids( "123, -100456\ninvalid, 123" ), 'Personal and group chat IDs validated and deduplicated' );
$settings = TMN_Notifications::settings();
$settings['chat_ids'] = array( '222', '-100333' );
check( count( TMN_Notifications::recipients( new Order(), $settings ) ) === 3, 'Customer, admin personal chat and group recipients' );
$customer_message = TMN_Notifications::message( new Order(), 'processing', 'customer' );
$admin_message = TMN_Notifications::message( new Order(), 'cancelled', 'admin' );
check( strpos( $customer_message, 'Your order #1001 is now processing' ) !== false, 'Customer status wording' );
check( strpos( $admin_message, '<b>Order cancelled: #1001</b>' ) !== false, 'Admin status heading' );
check( strpos( $admin_message, 'Cap &amp; Hat' ) !== false && strpos( $admin_message, '×2 | $12.00' ) !== false, 'Product name escaped, quantity and price included' );
check( strpos( $admin_message, 'Cash on delivery' ) !== false && strpos( $admin_message, 'Cambodia' ) !== false && strpos( $admin_message, '+85512345678' ) !== false, 'Payment and billing details included' );
check( strpos( $admin_message, 'users.invalid' ) === false && strpos( $admin_message, 'http' ) === false && strpos( $customer_message, 'http' ) === false, 'No placeholder email or website links' );
TMN_Notifications::classic_order( 1001 );
TMN_Notifications::status_changed( 1001, 'pending', 'processing', new Order() );
TMN_Notifications::status_changed( 1001, 'on-hold', 'processing', new Order() );
check( count( $jobs ) === 3 && $jobs[1][2] !== $jobs[2][2], 'Repeated genuine status transitions have separate jobs' );
$code = str_repeat( 'a', 32 );
update_option( TMN_Notifications::PAIR, array( 'code' => $code, 'expires' => time() + 600 ) );
$message = array( 'text' => '/connect ' . $code, 'chat' => array( 'id' => 222, 'type' => 'private' ) );
TMN_Notifications::pair_from_webhook( null, null, new Request( false, $message ) );
check( empty( TMN_Notifications::settings()['chat_ids'] ), 'Unauthorized webhook cannot pair a chat' );
TMN_Notifications::pair_from_webhook( null, null, new Request( true, $message ) );
check( array( '222' ) === TMN_Notifications::settings()['chat_ids'], 'Authenticated one-time pairing connects personal chat' );
$message = array( 'text' => '/connect@StoreBot ' . $code, 'chat' => array( 'id' => -100333, 'type' => 'supergroup' ) );
TMN_Notifications::pair_from_webhook( null, null, new Request( true, $message ) );
check( array( '222' ) === TMN_Notifications::settings()['chat_ids'], 'Replayed pairing code rejected' );
update_option( TMN_Notifications::PAIR, array( 'code' => $code, 'expires' => time() + 600 ) );
TMN_Notifications::pair_from_webhook( null, null, new Request( true, $message ) );
check( array( '222', '-100333' ) === TMN_Notifications::settings()['chat_ids'], 'Group pairing appends destination without replacing personal chat' );

$settings = TMN_Notifications::settings();
$settings['local_cron'] = true;
update_option( TMN_Notifications::OPTION, $settings );
$cron = array( 'url' => 'https://shop.example.invalid/wp-cron.php?doing_wp_cron=123', 'args' => array( 'blocking' => false, 'timeout' => 0.01 ) );
$local = TMN_Notifications::local_cron_request( $cron );
check( 'http://127.0.0.1/wp-cron.php?doing_wp_cron=123' === $local['url'] && 'shop.example.invalid' === $local['args']['headers']['Host'] && 'https' === $local['args']['headers']['X-Forwarded-Proto'], 'Cron loopback uses local container and preserves virtual host and HTTPS' );
check( false === $local['args']['blocking'] && 0.01 === $local['args']['timeout'], 'Cron keeps nonblocking behavior' );
$cron['url'] = 'https://external.example.invalid/wp-cron.php';
check( $cron === TMN_Notifications::local_cron_request( $cron ), 'External cron URL is not rewritten' );

check( 'WC_Email_Cancelled_Order' === TMN_Notifications::email_class( 'cancelled', 'admin' ), 'Admin cancellation uses native WooCommerce email' );
check( 'WC_Email_Customer_Completed_Order' === TMN_Notifications::email_class( 'completed', 'customer' ), 'Customer completed status uses native WooCommerce email' );
$native = TMN_Notifications::format_native_email( "=====\nOrder cancelled: #1001\n=====\n\nWe’re getting in touch to let you know that order #1001 has been cancelled.\n\nOrder #1001\n=====\nCap × 1 $12.00\nTotal: $12.00\nView order: https://shop.example.invalid/admin/1001\nBILLING ADDRESS\ntelegram+123@users.invalid\nThanks for reading.\nhttps://shop.example.invalid/", 'Order cancelled: #1001' );
check( strpos( $native, 'We’re getting in touch' ) !== false && strpos( $native, '<b>Order summary</b>' ) !== false, 'Native email content and structure retained' );
check( strpos( $native, 'http' ) === false && strpos( $native, 'View order:' ) === false && strpos( $native, 'users.invalid' ) === false, 'Native email links and placeholder email removed' );

check( 'http://127.0.0.1/wp-admin/admin-ajax.php' === TMN_Notifications::local_async_url( admin_url( 'admin-ajax.php' ) ), 'Immediate scheduler uses local container AJAX' );
$args = TMN_Notifications::local_async_args( array( 'blocking' => false, 'cookies' => array( 'test' => 'cookie' ) ) );
check( 'shop.example.invalid' === $args['headers']['Host'] && 'https' === $args['headers']['X-Forwarded-Proto'] && false === $args['blocking'] && isset( $args['cookies']['test'] ), 'Immediate scheduler preserves virtual host, secure context and nonblocking session' );
check( 'https://external.example.invalid/wp-admin/admin-ajax.php' === TMN_Notifications::local_async_url( 'https://external.example.invalid/wp-admin/admin-ajax.php' ), 'External AJAX URLs remain untouched' );
