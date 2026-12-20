<?php
// Offline contract tests. No WordPress database or Telegram API requests.
if ( PHP_SAPI !== 'cli' ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
final class TMC_Checkout_Settings { public static function enabled( $feature ) { return true; } }
final class TMC_Login { const USER_META_ID = '_telegram_user_id'; }
class WP_REST_Request {
	private $body;
	private $secret;
	public function __construct( $body = array(), $secret = '' ) { $this->body = $body; $this->secret = $secret; }
	public function get_json_params() { return $this->body; }
	public function get_header( $key ) { return $this->secret; }
	public function get_param( $key ) { return $this->body[$key] ?? null; }
}
class WP_REST_Response {
	public $data;
	public function __construct( $data, $code, $headers ) { $this->data = $data; }
}
class WP_Error {}
class WC_Customer {
	private $id;
	private $phone;
	public function __construct( $id ) { $this->id = $id; }
	public function set_billing_phone( $phone ) { $this->phone = $phone; }
	public function save() { update_user_meta( $this->id, 'billing_phone', $this->phone ); }
}
class TestDB {
	public $prefix = 'wp_';
	public function prepare( $query, $id ) { return $id; }
	public function get_var( $id ) { return '123456789' === $id ? 42 : 0; }
}
$wpdb = new TestDB();
$meta = array( 42 => array( '_telegram_user_id' => '123456789' ) );
$current_user = 42;
function get_current_user_id() { return $GLOBALS['current_user']; }
function get_userdata( $id ) { return 42 === $id; }
function get_user_meta( $id, $key, $single ) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_user_meta( $id, $key, $value, $previous = null ) {
	if ( null !== $previous && get_user_meta( $id, $key, true ) !== $previous ) return false;
	$GLOBALS['meta'][$id][$key] = $value;
	return true;
}
function delete_user_meta( $id, $key, $previous ) {
	if ( get_user_meta( $id, $key, true ) === $previous ) unset( $GLOBALS['meta'][$id][$key] );
}
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function wp_salt( $scheme ) { return 'test-only-salt'; }
function check( $condition, $description ) {
	if ( ! $condition ) { fwrite( STDERR, "FAIL: $description\n" ); exit( 1 ); }
	echo "PASS: $description\n";
}
require dirname( __DIR__ ) . '/includes/class-tmc-phone.php';
putenv( 'TELEGRAM_BOT_TOKEN=123:test-only' );
putenv( 'TELEGRAM_WEBHOOK_SECRET=test-only-secret' );
check( TMC_Phone::webhook_permission( new WP_REST_Request( array(), 'test-only-secret' ) ), 'Valid webhook secret' );
check( ! TMC_Phone::webhook_permission( new WP_REST_Request( array(), 'invalid' ) ), 'Invalid webhook secret rejected' );
check( ! TMC_Phone::webhook_permission( new WP_REST_Request() ), 'Missing webhook secret rejected' );
check( TMC_Phone::customer_permission(), 'Mapped customer can request phone' );
$update = array( 'message' => array( 'date' => time(), 'from' => array( 'id' => 123456789 ), 'chat' => array( 'id' => 123456789, 'type' => 'private' ), 'contact' => array( 'user_id' => 123456789, 'phone_number' => '85512345678' ) ) );
$invalid = $update;
$invalid['message']['contact']['user_id'] = 999;
check( null === TMC_Phone::contact( $invalid, time() ), 'Another person’s contact rejected' );
$invalid = $update;
$invalid['message']['chat']['type'] = 'group';
check( null === TMC_Phone::contact( $invalid, time() ), 'Group contact rejected' );
check( null === TMC_Phone::contact( $update, time() + 121 ), 'Expired contact rejected' );
TMC_Phone::webhook( new WP_REST_Request( $update ) );
check( '' === get_user_meta( 42, 'billing_phone', true ), 'Unrequested contact ignored' );
$start = TMC_Phone::start()->data;
TMC_Phone::webhook( new WP_REST_Request( $invalid ) );
check( '' === get_user_meta( 42, 'billing_phone', true ), 'Invalid contact cannot update profile' );
TMC_Phone::webhook( new WP_REST_Request( $update ) );
check( '+85512345678' === get_user_meta( 42, 'billing_phone', true ), 'Own contact saved to WooCommerce customer' );
$status = TMC_Phone::status( new WP_REST_Request( $start ) )->data;
check( 'complete' === $status['status'] && '+85512345678' === $status['phone'], 'Authenticated request returns saved phone' );
$update['message']['contact']['phone_number'] = '85599999999';
TMC_Phone::webhook( new WP_REST_Request( $update ) );
check( '+85512345678' === get_user_meta( 42, 'billing_phone', true ), 'Repeated contact cannot overwrite completed request' );
$start = TMC_Phone::start()->data;
TMC_Phone::cancel( new WP_REST_Request( $start ) );
TMC_Phone::webhook( new WP_REST_Request( $update ) );
check( '+85512345678' === get_user_meta( 42, 'billing_phone', true ), 'Cancelled request leaves phone unchanged' );
$current_user = 43;
check( ! TMC_Phone::customer_permission(), 'Unmapped user denied' );
check( 'expired' === TMC_Phone::status( new WP_REST_Request( $start ) )->data['status'], 'Other user cannot retrieve request' );
