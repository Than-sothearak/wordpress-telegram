<?php
/**
 * Plugin Name: Telegram Notification
 * Description: WooCommerce order notifications for Telegram customers and store admins.
 * Version: 1.2.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: telegram-notification
 */
defined( 'ABSPATH' ) || exit;

final class TMN_Notifications {
	const OPTION = 'tmn_notification_settings';
	const PAIR = 'tmn_chat_pairing';
	const JOB = 'tmn_deliver_order_notification';
	const GROUP = 'telegram-notification';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'cron_request', array( __CLASS__, 'local_cron_request' ) );
		add_filter( 'as_async_request_queue_runner_query_url', array( __CLASS__, 'local_async_url' ) );
		add_filter( 'as_async_request_queue_runner_post_args', array( __CLASS__, 'local_async_args' ) );
		add_action( 'admin_post_tmn_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_tmn_pair', array( __CLASS__, 'generate_pairing' ) );
		add_action( 'admin_post_tmn_test', array( __CLASS__, 'test_delivery' ) );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'pair_from_webhook' ), 10, 3 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'classic_order' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'block_order' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 10, 4 );
		add_action( self::JOB, array( __CLASS__, 'deliver' ), 10, 4 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 30 );
	}

	public static function events() {
		$events = array( 'received' => 'Order received' );
		foreach ( function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array() as $status => $label ) {
			$events[ substr( $status, 3 ) ] = $label;
		}
		return $events;
	}

	public static function settings() {
		return wp_parse_args( get_option( self::OPTION, array() ), array(
			'customers' => true,
			'admins' => true,
			'chat_ids' => array(),
			'local_cron' => false,
			'events' => array_keys( self::events() ),
		) );
	}

	/** Use the same Apache container for WP-Cron when its public tunnel cannot loop back. */
	public static function local_cron_request( $request ) {
		if ( ! self::settings()['local_cron'] || empty( $request['url'] ) ) {
			return $request;
		}
		$url = wp_parse_url( $request['url'] );
		$home = wp_parse_url( home_url() );
		if ( empty( $url['host'] ) || empty( $home['host'] ) ||
			strtolower( $url['host'] ) !== strtolower( $home['host'] ) ||
			'wp-cron.php' !== basename( $url['path'] ?? '' ) ) {
			return $request;
		}
		$request['url'] = 'http://127.0.0.1' . $url['path'] . ( isset( $url['query'] ) ? '?' . $url['query'] : '' );
		$request['args']['headers'] = array_merge( (array) ( $request['args']['headers'] ?? array() ), array(
			'Host' => $home['host'],
			'X-Forwarded-Proto' => $home['scheme'] ?? 'https',
		) );
		return $request;
	}

	/** Action Scheduler's immediate runner also needs the local, tunnel-free route. */
	public static function local_async_url( $url ) {
		if ( ! self::settings()['local_cron'] ) {
			return $url;
		}
		$parts = wp_parse_url( $url );
		$site = wp_parse_url( home_url() );
		if ( empty( $parts['host'] ) || empty( $site['host'] ) ||
			strtolower( $parts['host'] ) !== strtolower( $site['host'] ) ||
			'admin-ajax.php' !== basename( $parts['path'] ?? '' ) ) {
			return $url;
		}
		return 'http://127.0.0.1' . $parts['path'] . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	public static function local_async_args( $args ) {
		if ( ! self::settings()['local_cron'] || 0 !== strpos( self::local_async_url( admin_url( 'admin-ajax.php' ) ), 'http://127.0.0.1/' ) ) {
			return $args;
		}
		$site = wp_parse_url( home_url() );
		$args['headers'] = array_merge( (array) ( $args['headers'] ?? array() ), array(
			'Host' => $site['host'],
			'X-Forwarded-Proto' => $site['scheme'] ?? 'https',
		) );
		return $args;
	}

	public static function dispatch_queue() {
		if ( ! self::settings()['local_cron'] || ! class_exists( 'ActionScheduler_AsyncRequest_QueueRunner' ) ) {
			return;
		}
		if ( ! ActionScheduler::store()->has_pending_actions_due() || ActionScheduler::runner()->has_maximum_concurrent_batches() || ! function_exists( 'curl_init' ) ) {
			return;
		}
		$url = self::local_async_url( admin_url( 'admin-ajax.php' ) );
		if ( 0 !== strpos( $url, 'http://127.0.0.1/' ) ) {
			return;
		}
		$url = add_query_arg( array(
			'action' => 'as_async_request_queue_runner',
			'nonce' => wp_create_nonce( 'as_async_request_queue_runner' ),
		), $url );
		$site = wp_parse_url( home_url() );
		// Forward only WordPress authentication cookies to the same local container.
		$cookies = array();
		foreach ( array( 'LOGGED_IN_COOKIE', 'AUTH_COOKIE', 'SECURE_AUTH_COOKIE' ) as $constant ) {
			if ( defined( $constant ) && isset( $_COOKIE[ constant( $constant ) ] ) ) {
				$name = constant( $constant );
				$cookies[] = $name . '=' . rawurlencode( wp_unslash( $_COOKIE[ $name ] ) );
			}
		}
		$curl = curl_init( $url );
		curl_setopt_array( $curl, array(
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => '',
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER => array( 'Host: ' . $site['host'], 'X-Forwarded-Proto: ' . ( $site['scheme'] ?? 'https' ) ),
			CURLOPT_COOKIE => implode( '; ', $cookies ),
			CURLOPT_CONNECTTIMEOUT_MS => 300,
			CURLOPT_TIMEOUT_MS => 500,
		) );
		// Apache continues processing the authenticated request after this short timeout.
		curl_exec( $curl );
		curl_close( $curl );
	}

	public static function chat_ids( $text ) {
		$ids = preg_split( '/[\s,]+/', trim( (string) $text ), -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_unique( array_filter( $ids, function ( $id ) {
			return preg_match( '/^-?[1-9][0-9]{0,15}$/D', $id );
		} ) ) );
	}

	private static function token() {
		return trim( (string) getenv( 'TELEGRAM_BOT_TOKEN' ) );
	}

	public static function classic_order( $order_id ) {
		self::queue( $order_id, 'received' );
	}

	public static function block_order( $order ) {
		self::queue( $order->get_id(), 'received' );
	}

	public static function status_changed( $order_id, $from, $to, $order ) {
		self::queue( $order_id, $to, wp_generate_uuid4() );
	}

	private static function queue( $order_id, $event, $occurrence = 'checkout' ) {
		$settings = self::settings();
		if ( ! self::token() || ! in_array( $event, $settings['events'], true ) || ( ! $settings['customers'] && ! $settings['admins'] ) ) {
			return;
		}
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			$job = as_enqueue_async_action( self::JOB, array( (int) $order_id, $event, $occurrence, 0 ), self::GROUP, true );
			if ( $job && self::settings()['local_cron'] ) {
				add_action( 'shutdown', array( __CLASS__, 'dispatch_queue' ), 50 );
			}
		}
	}

	public static function recipients( $order, $settings ) {
		$recipients = array();
		if ( $settings['customers'] && $order->get_customer_id() ) {
			$id = (string) get_user_meta( $order->get_customer_id(), '_telegram_user_id', true );
			if ( preg_match( '/^[1-9][0-9]{0,15}$/D', $id ) ) {
				$recipients[] = array( 'role' => 'customer', 'chat' => $id );
			}
		}
		if ( $settings['admins'] ) {
			foreach ( self::chat_ids( implode( ' ', (array) $settings['chat_ids'] ) ) as $id ) {
				$recipients[] = array( 'role' => 'admin', 'chat' => $id );
			}
		}
		return $recipients;
	}

	private static function text( $value, $limit = 160 ) {
		$plain = trim( html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' ) );
		if ( mb_strlen( $plain, 'UTF-8' ) > $limit ) {
			$plain = mb_substr( $plain, 0, $limit - 1, 'UTF-8' ) . '…';
		}
		return htmlspecialchars( $plain, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	private static function visible_length( $message ) {
		return mb_strlen( html_entity_decode( strip_tags( $message ), ENT_QUOTES, 'UTF-8' ), 'UTF-8' );
	}

	/** Corresponding WooCommerce email class for events with a native notification. */
	public static function email_class( $event, $role ) {
		$admin = array(
			'received' => 'WC_Email_New_Order',
			'cancelled' => 'WC_Email_Cancelled_Order',
			'failed' => 'WC_Email_Failed_Order',
		);
		$customer = array(
			'cancelled' => 'WC_Email_Customer_Cancelled_Order',
			'failed' => 'WC_Email_Customer_Failed_Order',
			'on-hold' => 'WC_Email_Customer_On_Hold_Order',
			'processing' => 'WC_Email_Customer_Processing_Order',
			'completed' => 'WC_Email_Customer_Completed_Order',
			'refunded' => 'WC_Email_Customer_Refunded_Order',
		);
		$templates = 'admin' === $role ? $admin : $customer;
		return $templates[ $event ] ?? '';
	}

	/** Render the email template without triggering or sending an email. */
	private static function native_email_message( $order, $event, $role ) {
		$class = self::email_class( $event, $role );
		if ( ! $class || ! $order instanceof WC_Order ) {
			return '';
		}
		$emails = WC()->mailer()->get_emails();
		if ( ! isset( $emails[ $class ] ) ) {
			return '';
		}
		$email = clone $emails[ $class ];
		$email->object = $order;
		$email->placeholders['{order_number}'] = $order->get_order_number();
		$email->placeholders['{order_date}'] = $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '';
		$email->placeholders['{order_billing_full_name}'] = $order->get_formatted_billing_full_name();
		if ( $email instanceof WC_Email_Customer_Refunded_Order ) {
			$email->partial_refund = false;
			$email->refund = false;
		}
		$locale_set = false;
		$shipping_filter = has_filter( 'woocommerce_order_shipping_to_display_shipped_via', '__return_false' );
		try {
			$email->setup_locale();
			$locale_set = true;
			$body = $email->format_string( $email->get_content_plain() );
			$heading = $email->get_heading();
			return self::format_native_email( $body, $heading );
		} catch ( Throwable $error ) {
			// A custom email template may not support plain text. Keep the order notification available.
			return '';
		} finally {
			if ( false === $shipping_filter ) {
				remove_filter( 'woocommerce_order_shipping_to_display_shipped_via', '__return_false' );
			}
			if ( $locale_set ) {
				$email->restore_locale();
			}
		}
	}

	private static function clean_email_line( $line ) {
		$line = preg_replace( '~https?://[^\s<>]+|www\.[^\s<>]+~iu', '', $line );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( $host ) {
			$line = preg_replace( '~(?<![@\w])' . preg_quote( $host, '~' ) . '(?:/[^\s<>]*)?~iu', '', $line );
		}
		$line = preg_replace( '/[^\s<>]+@users\.invalid\b/i', '', $line );
		return trim( preg_replace( '/[\p{Z}\t ]+/u', ' ', $line ) );
	}

	public static function format_native_email( $body, $heading ) {
		$body = preg_replace( '~<br\s*/?>~i', "\n", $body );
		$body = html_entity_decode( wp_strip_all_tags( $body ), ENT_QUOTES, 'UTF-8' );
		$heading = self::clean_email_line( html_entity_decode( wp_strip_all_tags( $heading ), ENT_QUOTES, 'UTF-8' ) );
		$lines = preg_split( '/\r\n|\r|\n/', $body );
		$result = array( '<b>' . self::text( get_bloginfo( 'name' ), 100 ) . '</b>', '', '<b>' . self::text( $heading, 200 ) . '</b>', '' );
		$summary = false;
		$started = false;
		foreach ( $lines as $line ) {
			$line = self::clean_email_line( $line );
			if ( '' === $line ) {
				if ( $started && end( $result ) !== '' ) {
					$result[] = '';
				}
				continue;
			}
			if ( ! $started && ( $line === $heading || preg_match( '/^[=\-]{3,}$/D', $line ) ) ) {
				continue;
			}
			$started = true;
			if ( preg_match( '/^(?:View order|Pay for this order|Pay now)\s*:?$/iD', $line ) ) {
				continue;
			}
			if ( preg_match( '/^[=\-]{3,}$/D', $line ) ) {
				if ( end( $result ) !== '' ) {
					$result[] = '';
				}
				$result[] = '──────────';
				continue;
			}
			$safe = htmlspecialchars( $line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
			if ( ! $summary && preg_match( '/^\[?Order #/i', $line ) ) {
				$result[] = '<b>Order summary</b>';
				$summary = true;
			}
			if ( preg_match( '/^(?:\[?Order #|Billing address$|Shipping address$|Total:)/i', $line ) ) {
				$safe = '<b>' . $safe . '</b>';
			}
			$result[] = $safe;
		}
		$message = trim( implode( "\n", $result ) );
		// Telegram's 4096-character limit: use the compact order summary for unusually long emails.
		return self::visible_length( $message ) <= 3900 ? $message : '';
	}

	public static function message( $order, $event, $role ) {
		$native = self::native_email_message( $order, $event, $role );
		if ( '' !== $native ) {
			return $native;
		}
		$events = self::events();
		$status = self::text( $events[ $event ] ?? $event, 80 );
		$number = self::text( $order->get_order_number(), 60 );
		$customer = self::text( $order->get_formatted_billing_full_name(), 100 );
		$verb = array(
			'received' => 'has been received',
			'cancelled' => 'has been cancelled',
			'completed' => 'has been completed',
			'refunded' => 'has been refunded',
			'processing' => 'is now processing',
			'failed' => 'has failed',
			'on-hold' => 'is on hold',
			'pending' => 'is awaiting payment',
		);
		$description = $verb[ $event ] ?? 'is now ' . $status;
		$subject = 'admin' === $role ? 'Order #' . $number . ( $customer ? ' from ' . $customer : '' ) : 'Your order #' . $number;
		$title = 'Order ' . ( 'received' === $event ? 'received' : strtolower( $status ) ) . ': #' . $number;
		$date = $order->get_date_created();
		$header = '<b>' . self::text( get_bloginfo( 'name' ), 100 ) . "</b>\n\n<b>" . $title . "</b>\n\n" . $subject . ' ' . $description . ".\n\n<b>Order summary</b>\nOrder #" . $number;
		if ( $date ) {
			$header .= ' (' . self::text( wc_format_datetime( $date, 'F j, Y' ), 60 ) . ')';
		}
		$header .= "\n\n";

		$totals = array();
		$rows = $order->get_order_item_totals();
		$standard_totals = array( 'cart_subtotal', 'discount', 'shipping', 'tax', 'order_total', 'payment_method' );
		$extra = 0;
		foreach ( $rows as $key => $row ) {
			if ( ! in_array( $key, $standard_totals, true ) ) {
				if ( $extra >= 6 ) {
					continue;
				}
				++$extra;
			}
			$line = self::text( $row['label'], 60 ) . ' ' . self::text( $row['value'], 100 );
			$totals[] = 'order_total' === $key ? '<b>' . $line . '</b>' : $line;
		}
		if ( ! isset( $rows['order_total'] ) ) {
			$totals[] = '<b>Total: ' . self::text( $order->get_formatted_order_total(), 100 ) . '</b>';
		}
		if ( ! isset( $rows['payment_method'] ) && $order->get_payment_method_title() ) {
			$totals[] = 'Payment method: ' . self::text( $order->get_payment_method_title(), 100 );
		}

		$country_code = $order->get_billing_country();
		$state_code = $order->get_billing_state();
		$countries = WC()->countries->get_countries();
		$states = WC()->countries->get_states( $country_code );
		$address = array(
			$order->get_formatted_billing_full_name(),
			$order->get_billing_company(),
			$order->get_billing_address_1(),
			$order->get_billing_address_2(),
			$order->get_billing_city(),
			$states[ $state_code ] ?? $state_code,
			$order->get_billing_postcode(),
			$countries[ $country_code ] ?? $country_code,
			$order->get_billing_phone(),
		);
		$email = $order->get_billing_email();
		if ( $email && ! preg_match( '/@users\.invalid$/i', $email ) ) {
			$address[] = $email;
		}
		$address = array_values( array_filter( array_map( function ( $line ) {
			return self::text( $line, 100 );
		}, $address ), 'strlen' ) );
		$footer = "\n──────────\n" . implode( "\n", $totals );
		if ( $address ) {
			$footer .= "\n\n<b>Billing address</b>\n" . implode( "\n", $address );
		}
		$footer .= "\n\nThanks for reading.";

		$items = $order->get_items();
		$body = '';
		$included = 0;
		foreach ( $items as $item ) {
			$line = '<b>' . self::text( $item->get_name(), 180 ) . "</b>\n×" . self::text( $item->get_quantity(), 20 ) . ' | ' . self::text( $order->get_formatted_line_subtotal( $item ), 100 ) . "\n\n";
			if ( self::visible_length( $header . $body . $line . $footer ) > 3900 ) {
				break;
			}
			$body .= $line;
			++$included;
		}
		if ( $included < count( $items ) ) {
			$body .= '… and ' . ( count( $items ) - $included ) . " more product(s).\n";
		}
		return $header . rtrim( $body ) . $footer;
	}

	/** Record completed deliveries per status transition, destination and role. */
	public static function deliver( $order_id, $event, $occurrence = 'checkout', $attempt = 0 ) {
		$settings = self::settings();
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order instanceof WC_Order || ! self::token() || ! in_array( $event, $settings['events'], true ) ) {
			return;
		}
		$retry = 0;
		foreach ( self::recipients( $order, $settings ) as $recipient ) {
			$key = hash( 'sha256', $order_id . '|' . $event . '|' . $occurrence . '|' . $recipient['role'] . '|' . $recipient['chat'] );
			$meta = '_tmn_delivery_' . $key;
			$lock = 'tmn_lock_' . $key;
			if ( $order->get_meta( $meta ) ) {
				continue;
			}
			if ( ! add_option( $lock, time(), '', false ) ) {
				if ( (int) get_option( $lock ) < time() - 300 ) {
					delete_option( $lock );
				}
				$retry = max( $retry, 120 );
				continue;
			}
			try {
				$order->read_meta_data( true );
				if ( $order->get_meta( $meta ) ) {
					continue;
				}
				$result = self::send( $recipient['chat'], self::message( $order, $event, $recipient['role'] ) );
				if ( 'sent' === $result['status'] ) {
					$order->update_meta_data( $meta, 'sent' );
					$order->save_meta_data();
				} elseif ( 'retry' === $result['status'] ) {
					$retry = max( $retry, $result['delay'] );
				} else {
					$order->update_meta_data( $meta, 'unavailable' );
					$order->save_meta_data();
				}
			} finally {
				delete_option( $lock );
			}
		}
		if ( $retry && $attempt < 3 && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + max( $retry, 60 * ( 2 ** $attempt ) ), self::JOB, array( (int) $order_id, $event, $occurrence, $attempt + 1 ), self::GROUP, true );
		}
	}

	private static function send( $chat, $message ) {
		if ( ! self::token() || ! function_exists( 'curl_init' ) ) {
			return array( 'status' => 'unavailable', 'delay' => 0 );
		}
		$curl = curl_init( 'https://api.telegram.org/bot' . self::token() . '/sendMessage' );
		curl_setopt_array( $curl, array(
			CURLOPT_POST => true,
			CURLOPT_HTTPHEADER => array( 'Content-Type: application/json' ),
			CURLOPT_POSTFIELDS => wp_json_encode( array( 'chat_id' => $chat, 'text' => $message, 'parse_mode' => 'HTML', 'link_preview_options' => array( 'is_disabled' => true ) ) ),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT => 12,
		) );
		$body = curl_exec( $curl );
		$http = curl_getinfo( $curl, CURLINFO_HTTP_CODE );
		curl_close( $curl );
		$data = json_decode( is_string( $body ) ? $body : '', true );
		if ( ! empty( $data['ok'] ) ) {
			return array( 'status' => 'sent', 'delay' => 0 );
		}
		if ( 0 === $http || 429 === $http || $http >= 500 ) {
			return array( 'status' => 'retry', 'delay' => max( 60, (int) ( $data['parameters']['retry_after'] ?? 0 ) ) );
		}
		return array( 'status' => 'unavailable', 'delay' => 0 );
	}

	private static function admin_permission( $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Permission denied.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function redirect( $result = '' ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'telegram-notification', 'tmn_result' => $result ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function save() {
		self::admin_permission( 'tmn_save' );
		$events = isset( $_POST['events'] ) && is_array( $_POST['events'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['events'] ) ) : array();
		$ids = isset( $_POST['chat_ids'] ) && is_string( $_POST['chat_ids'] ) ? self::chat_ids( wp_unslash( $_POST['chat_ids'] ) ) : array();
		update_option( self::OPTION, array(
			'customers' => isset( $_POST['customers'] ),
			'admins' => isset( $_POST['admins'] ),
			'chat_ids' => $ids,
			'local_cron' => isset( $_POST['local_cron'] ),
			'events' => array_values( array_intersect( array_keys( self::events() ), $events ) ),
		), false );
		self::redirect( 'saved' );
	}

	public static function generate_pairing() {
		self::admin_permission( 'tmn_pair' );
		update_option( self::PAIR, array( 'code' => bin2hex( random_bytes( 16 ) ), 'expires' => time() + 600 ), false );
		self::redirect();
	}

	/** Listen to an already authenticated update without replacing the login plugin's webhook. */
	public static function pair_from_webhook( $response, $handler, $request ) {
		if ( '/telegram-customer-login/v1/contact-webhook' !== $request->get_route() || ! class_exists( 'TMC_Phone' ) || ! TMC_Phone::webhook_permission( $request ) ) {
			return $response;
		}
		$message = $request->get_json_params()['message'] ?? array();
		$text = $message['text'] ?? '';
		$pair = get_option( self::PAIR, array() );
		if ( ! is_string( $text ) || ! preg_match( '/^\/connect(?:@[A-Za-z0-9_]+)?\s+([a-f0-9]{32})$/D', trim( $text ), $matches ) ||
			empty( $pair['code'] ) || time() > $pair['expires'] || ! hash_equals( $pair['code'], $matches[1] ) ) {
			return $response;
		}
		$chat = (string) ( $message['chat']['id'] ?? '' );
		if ( ! in_array( $message['chat']['type'] ?? '', array( 'private', 'group', 'supergroup' ), true ) || ! self::chat_ids( $chat ) || ! delete_option( self::PAIR ) ) {
			return $response;
		}
		$settings = self::settings();
		$settings['chat_ids'] = array_values( array_unique( array_merge( $settings['chat_ids'], array( $chat ) ) ) );
		update_option( self::OPTION, $settings, false );
		return $response;
	}

	public static function test_delivery() {
		self::admin_permission( 'tmn_test' );
		$sent = 0;
		$chats = self::settings()['chat_ids'];
		foreach ( $chats as $chat ) {
			$sent += 'sent' === self::send( $chat, 'Telegram Notification is connected to your WooCommerce store.' )['status'] ? 1 : 0;
		}
		self::redirect( 'test-' . $sent . '-' . count( $chats ) );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', 'Telegram Notification', 'Telegram Notification', 'manage_woocommerce', 'telegram-notification', array( __CLASS__, 'page' ) );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$settings = self::settings();
		$pair = get_option( self::PAIR, array() );
		$result = isset( $_GET['tmn_result'] ) && is_string( $_GET['tmn_result'] ) ? sanitize_key( $_GET['tmn_result'] ) : '';
		?>
		<div class="wrap">
			<h1>Telegram Notification</h1>
			<p>Bot token: <strong><?php echo self::token() ? 'Configured' : 'Missing'; ?></strong></p>
			<?php if ( 'saved' === $result ) : ?><div class="notice notice-success"><p>Settings saved.</p></div><?php endif; ?>
			<?php if ( preg_match( '/^test-([0-9]+)-([0-9]+)$/', $result, $counts ) ) : ?><div class="notice notice-info"><p>Test messages delivered: <?php echo esc_html( $counts[1] . ' of ' . $counts[2] ); ?></p></div><?php endif; ?>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="tmn_save">
				<?php wp_nonce_field( 'tmn_save' ); ?>
				<h2>Recipients</h2>
				<p><label><input type="checkbox" name="customers" <?php checked( $settings['customers'] ); ?>> Telegram customers</label></p>
				<p><label><input type="checkbox" name="admins" <?php checked( $settings['admins'] ); ?>> Store admin chats and groups</label></p>
				<p><label for="tmn-chat-ids">Admin chat IDs (one per line)</label></p>
				<textarea id="tmn-chat-ids" name="chat_ids" rows="4" cols="40"><?php echo esc_textarea( implode( "\n", $settings['chat_ids'] ) ); ?></textarea>
				<h2>Background delivery</h2>
				<p><label><input type="checkbox" name="local_cron" <?php checked( $settings['local_cron'] ); ?>> Use local WordPress cron (Docker / Cloudflare Tunnel)</label></p>
				<p>Enable only when WordPress runs on a local HTTP server and cannot reach its public URL from the container.</p>
				<h2>Order events</h2>
				<?php foreach ( self::events() as $event => $label ) : ?>
					<p><label><input type="checkbox" name="events[]" value="<?php echo esc_attr( $event ); ?>" <?php checked( in_array( $event, $settings['events'], true ) ); ?>> <?php echo esc_html( $label ); ?></label></p>
				<?php endforeach; ?>
				<?php submit_button( 'Save notification settings' ); ?>
			</form>
			<hr>
			<h2>Connect an admin chat or group</h2>
			<p>Open the store bot in Telegram or add it to your group. Generate a pairing code and send the displayed command to the bot. In a group, address the command to the bot using /connect@BotUsername. Repeat for each destination.</p>
			<?php if ( ! empty( $pair['code'] ) && time() <= $pair['expires'] ) : ?>
				<p><code><?php echo esc_html( '/connect ' . $pair['code'] ); ?></code> (expires in 10 minutes). Refresh this page after sending the command.</p>
			<?php endif; ?>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="tmn_pair"><?php wp_nonce_field( 'tmn_pair' ); ?>
				<?php submit_button( 'Generate pairing code', 'secondary', 'submit', false ); ?>
			</form>
			<h2>Test connected chats</h2>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="tmn_test"><?php wp_nonce_field( 'tmn_test' ); ?>
				<?php submit_button( 'Send test notification', 'secondary', 'submit', false, empty( $settings['chat_ids'] ) ? array( 'disabled' => 'disabled' ) : array() ); ?>
			</form>
		</div>
		<?php
	}

	public static function enqueue() {
		if ( ! function_exists( 'is_checkout' ) || ! self::settings()['customers'] || ! is_user_logged_in() || ! ( is_checkout() || is_account_page() ) ) {
			return;
		}
		$id = (string) get_user_meta( get_current_user_id(), '_telegram_user_id', true );
		if ( ! $id || ! wp_script_is( 'telegram-web-app', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_script( 'tmn-write-access', plugins_url( 'assets/write-access.js', __FILE__ ), array( 'telegram-web-app' ), '1.0.0', true );
		wp_localize_script( 'tmn-write-access', 'TMNAccess', array( 'telegramId' => $id ) );
	}
}
add_action( 'plugins_loaded', array( 'TMN_Notifications', 'init' ) );
