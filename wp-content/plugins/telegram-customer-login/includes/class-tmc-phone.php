<?php
defined( 'ABSPATH' ) || exit;

final class TMC_Phone {
	const REQUEST_META = '_tmc_phone_request';
	const REQUEST_TTL = 120;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
	}

	public static function secret() {
		$token = getenv( 'TELEGRAM_BOT_TOKEN' );
		if ( ! $token ) {
			return '';
		}
		$secret = getenv( 'TELEGRAM_WEBHOOK_SECRET' );
		if ( false !== $secret && '' !== $secret ) {
			return preg_match( '/^[A-Za-z0-9_-]{1,256}$/D', $secret ) ? $secret : '';
		}
		// Stable, site-specific secret without storing or exposing the bot token.
		return hash_hmac( 'sha256', 'tmc-phone-webhook:' . wp_salt( 'auth' ), $token );
	}

	public static function webhook_url() {
		return rest_url( TMC_Login::REST_NAMESPACE . '/contact-webhook', 'https' );
	}

	public static function register_routes() {
		foreach ( array( 'start', 'status', 'cancel' ) as $action ) {
			register_rest_route( TMC_Login::REST_NAMESPACE, '/phone/' . $action, array(
				'methods' => 'POST',
				'permission_callback' => array( __CLASS__, 'customer_permission' ),
				'callback' => array( __CLASS__, $action ),
			) );
		}
		register_rest_route( TMC_Login::REST_NAMESPACE, '/contact-webhook', array(
			'methods' => 'POST',
			'permission_callback' => array( __CLASS__, 'webhook_permission' ),
			'callback' => array( __CLASS__, 'webhook' ),
		) );
	}

	private static function mapped_user( $telegram_id ) {
		global $wpdb;
		if ( ! preg_match( '/^[1-9][0-9]{0,15}$/D', (string) $telegram_id ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT user_id FROM {$wpdb->prefix}tmc_telegram_users WHERE telegram_user_id = %s",
			(string) $telegram_id
		) );
	}

	public static function customer_permission() {
		$user_id = get_current_user_id();
		return $user_id && self::mapped_user( get_user_meta( $user_id, TMC_Login::USER_META_ID, true ) ) === $user_id;
	}

	public static function webhook_permission( WP_REST_Request $request ) {
		$secret = self::secret();
		return '' !== $secret && hash_equals( $secret, (string) $request->get_header( 'x-telegram-bot-api-secret-token' ) );
	}

	private static function response( $data ) {
		return new WP_REST_Response( $data, 200, array( 'Cache-Control' => 'private, no-store' ) );
	}

	public static function start() {
		if ( ! TMC_Checkout_Settings::enabled( 'phone' ) || ! self::secret() ) {
			return new WP_Error( 'tmc_phone_unavailable', 'Phone sharing is unavailable.', array( 'status' => 503 ) );
		}
		$state = array( 'id' => wp_generate_uuid4(), 'started' => time(), 'status' => 'pending' );
		update_user_meta( get_current_user_id(), self::REQUEST_META, $state );
		return self::response( array( 'requestId' => $state['id'] ) );
	}

	private static function request_state( WP_REST_Request $request ) {
		$state = get_user_meta( get_current_user_id(), self::REQUEST_META, true );
		if ( ! is_array( $state ) || (string) $request->get_param( 'requestId' ) !== $state['id'] || time() - $state['started'] > self::REQUEST_TTL ) {
			return null;
		}
		return $state;
	}

	public static function status( WP_REST_Request $request ) {
		$state = self::request_state( $request );
		if ( ! $state ) {
			return self::response( array( 'status' => 'expired' ) );
		}
		$result = array( 'status' => $state['status'] );
		if ( 'complete' === $state['status'] ) {
			$result['phone'] = get_user_meta( get_current_user_id(), 'billing_phone', true );
		}
		return self::response( $result );
	}

	public static function cancel( WP_REST_Request $request ) {
		$state = self::request_state( $request );
		if ( $state && 'pending' === $state['status'] ) {
			delete_user_meta( get_current_user_id(), self::REQUEST_META, $state );
		}
		return self::response( array( 'status' => 'cancelled' ) );
	}

	/** Only accept a recent private message sharing the sender's own contact. */
	public static function contact( $update, $now ) {
		$message = $update['message'] ?? array();
		$contact = $message['contact'] ?? array();
		$sender = (string) ( $message['from']['id'] ?? '' );
		$date = $message['date'] ?? 0;
		if ( ! is_int( $date ) || $date < $now - self::REQUEST_TTL || $date > $now + 10 ||
			! preg_match( '/^[1-9][0-9]{0,15}$/D', $sender ) ||
			'private' !== ( $message['chat']['type'] ?? '' ) ||
			$sender !== (string) ( $message['chat']['id'] ?? '' ) ||
			$sender !== (string) ( $contact['user_id'] ?? '' ) ) {
			return null;
		}
		$phone = $contact['phone_number'] ?? '';
		if ( ! is_string( $phone ) || ! preg_match( '/^\+?[0-9]{5,15}$/D', $phone ) ) {
			return null;
		}
		return array( 'id' => $sender, 'phone' => '+' . ltrim( $phone, '+' ), 'date' => $date );
	}

	public static function webhook( WP_REST_Request $request ) {
		if ( ! TMC_Checkout_Settings::enabled( 'phone' ) ) {
			return self::response( array( 'ok' => true ) );
		}
		$contact = self::contact( $request->get_json_params() ?: array(), time() );
		if ( ! $contact ) {
			return self::response( array( 'ok' => true ) );
		}
		$user_id = self::mapped_user( $contact['id'] );
		if ( ! $user_id || ! get_userdata( $user_id ) ||
			(string) get_user_meta( $user_id, TMC_Login::USER_META_ID, true ) !== $contact['id'] ) {
			return self::response( array( 'ok' => true ) );
		}
		$state = get_user_meta( $user_id, self::REQUEST_META, true );
		if ( ! is_array( $state ) || 'pending' !== $state['status'] ||
			$contact['date'] < $state['started'] || time() - $state['started'] > self::REQUEST_TTL ) {
			return self::response( array( 'ok' => true ) );
		}
		// Claim this request once, so a duplicate webhook cannot overwrite the phone.
		$claimed = $state;
		$claimed['status'] = 'processing';
		if ( ! update_user_meta( $user_id, self::REQUEST_META, $claimed, $state ) ) {
			return self::response( array( 'ok' => true ) );
		}
		try {
			$customer = new WC_Customer( $user_id );
			$customer->set_billing_phone( $contact['phone'] );
			$customer->save();
		} catch ( Throwable $error ) {
			update_user_meta( $user_id, self::REQUEST_META, $state, $claimed );
			return new WP_Error( 'tmc_phone_save_failed', 'Unable to save contact.', array( 'status' => 503 ) );
		}
		$complete = $claimed;
		$complete['status'] = 'complete';
		update_user_meta( $user_id, self::REQUEST_META, $complete, $claimed );
		return self::response( array( 'ok' => true ) );
	}

	public static function enqueue() {
		if ( ! TMC_Checkout_Settings::enabled( 'phone' ) || ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || ! self::customer_permission() ) {
			return;
		}
		wp_enqueue_script( 'tmc-phone', plugins_url( 'assets/js/telegram-phone.js', TMC_LOGIN_FILE ), array( 'telegram-web-app', 'wp-data' ), TMC_LOGIN_VERSION, true );
		wp_localize_script( 'tmc-phone', 'TMCPhone', array(
			'endpoint' => rest_url( TMC_Login::REST_NAMESPACE . '/phone/' ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'telegramId' => (string) get_user_meta( get_current_user_id(), TMC_Login::USER_META_ID, true ),
		) );
	}

	/** No existing external webhook is replaced. Call only from trusted server CLI. */
	public static function setup_webhook() {
		$secret = self::secret();
		if ( ! $secret || ! function_exists( 'curl_init' ) ) {
			return 'unavailable';
		}
		$info = self::bot_api( 'getWebhookInfo', array() );
		if ( empty( $info['ok'] ) ) {
			return 'unavailable';
		}
		$url = self::webhook_url();
		$current = $info['result']['url'] ?? '';
		if ( $current === $url ) {
			return 'already-configured';
		}
		if ( '' !== $current ) {
			return 'existing-webhook-preserved';
		}
		$result = self::bot_api( 'setWebhook', array( 'url' => $url, 'secret_token' => $secret, 'allowed_updates' => array( 'message' ) ) );
		return ! empty( $result['ok'] ) ? 'configured' : 'unavailable';
	}

	private static function bot_api( $method, $data ) {
		$curl = curl_init( 'https://api.telegram.org/bot' . getenv( 'TELEGRAM_BOT_TOKEN' ) . '/' . $method );
		curl_setopt_array( $curl, array(
			CURLOPT_POST => true,
			CURLOPT_HTTPHEADER => array( 'Content-Type: application/json' ),
			CURLOPT_POSTFIELDS => wp_json_encode( (object) $data ),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 15,
		) );
		$result = curl_exec( $curl );
		curl_close( $curl );
		return is_string( $result ) ? json_decode( $result, true ) : null;
	}
}
