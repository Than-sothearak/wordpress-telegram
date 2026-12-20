<?php
if ( PHP_SAPI !== 'cli' ) exit;
define( 'ABSPATH', __DIR__ );
$options = array();
$jobs = array();
function add_action() {}
function wp_parse_url( $url ) { return parse_url( $url ); }
function home_url() { return 'https://shop.example.invalid'; }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, $args ); }
function get_option( $key, $default = false ) { return $GLOBALS['options'][$key] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['options'][$key] = $value; return true; }
function delete_option( $key ) { if ( ! isset( $GLOBALS['options'][$key] ) ) return false; unset( $GLOBALS['options'][$key] ); return true; }
function wc_get_order_statuses() { return array( 'wc-pending' => 'Pending payment', 'wc-processing' => 'Processing', 'wc-on-hold' => 'On hold', 'wc-completed' => 'Completed', 'wc-cancelled' => 'Cancelled', 'wc-refunded' => 'Refunded', 'wc-failed' => 'Failed' ); }
function get_user_meta( $id, $key, $single ) { return 42 === $id ? '123456789' : ''; }
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function as_enqueue_async_action( $hook, $args, $group, $unique ) { $GLOBALS['jobs'][] = $args; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
class Order {
	public function get_customer_id() { return 42; }
	public function get_order_number() { return '1001'; }
	public function get_formatted_order_total() { return '<b>$12.00</b>'; }
	public function get_edit_order_url() { return 'https://example.invalid/admin/order/1001'; }
	public function get_view_order_url() { return 'https://example.invalid/account/order/1001'; }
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
check( strpos( TMN_Notifications::message( new Order(), 'processing', 'customer' ), '/account/order/1001' ) !== false, 'Customer message uses account order link' );
check( strpos( TMN_Notifications::message( new Order(), 'processing', 'admin' ), '/admin/order/1001' ) !== false, 'Admin message uses order management link' );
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
