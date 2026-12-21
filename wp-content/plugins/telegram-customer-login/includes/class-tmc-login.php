<?php

defined( 'ABSPATH' ) || exit;

final class TMC_Login {
	const REST_NAMESPACE = 'telegram-customer-login/v1';
	const USER_META_ID   = '_telegram_user_id';
	const MAX_AGE        = 300;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'deleted_user', array( __CLASS__, 'delete_mapping' ) );
		add_action( 'tmc_cleanup_replay_records', array( __CLASS__, 'cleanup_replay_records' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_filter( 'get_avatar_url', array( __CLASS__, 'telegram_avatar' ), 20, 3 );
		add_filter( 'woocommerce_checkout_get_value', array( __CLASS__, 'checkout_value' ), 10, 2 );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'checkout_fields' ) );
		add_action( 'admin_notices', array( __CLASS__, 'woocommerce_notice' ) );
	}

	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$mapping = self::mapping_table();
		$used    = self::used_table();
		dbDelta( "CREATE TABLE {$mapping} (
			telegram_user_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (telegram_user_id),
			KEY user_id (user_id)
		) {$charset} ENGINE=InnoDB;" );
		dbDelta( "CREATE TABLE {$used} (
			init_data_hash char(64) NOT NULL,
			used_at datetime NOT NULL,
			PRIMARY KEY  (init_data_hash),
			KEY used_at (used_at)
		) {$charset} ENGINE=InnoDB;" );
		if ( ! wp_next_scheduled( 'tmc_cleanup_replay_records' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'tmc_cleanup_replay_records' );
		}
	}

	private static function mapping_table() {
		global $wpdb;
		return $wpdb->prefix . 'tmc_telegram_users';
	}

	public static function delete_mapping( $user_id ) {
		global $wpdb;
		$wpdb->delete( self::mapping_table(), array( 'user_id' => (int) $user_id ), array( '%d' ) );
	}

	private static function used_table() {
		global $wpdb;
		return $wpdb->prefix . 'tmc_init_data_uses';
	}

	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/login',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'login' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'initData' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);
	}

	public static function cleanup_replay_records() {
		global $wpdb;
		$table = self::used_table();
		$wpdb->query( "DELETE FROM {$table} WHERE used_at < (UTC_TIMESTAMP() - INTERVAL 30 DAY)" );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'tmc_cleanup_replay_records' );
	}

	public static function enqueue_scripts() {
		if ( is_admin() ) {
			return;
		}
		wp_enqueue_script( 'telegram-web-app', 'https://telegram.org/js/telegram-web-app.js', array(), null, true );
		wp_enqueue_script(
			'tmc-navigation',
			plugins_url( '../assets/js/telegram-navigation.js', __FILE__ ),
			array( 'telegram-web-app' ),
			TMC_LOGIN_VERSION,
			true
		);
		wp_localize_script(
			'tmc-navigation',
			'TMCNavigation',
			array(
				'homeUrl' => esc_url_raw( home_url( '/' ) ),
				'isHome'  => is_front_page() ? '1' : '0',
			)
		);
		wp_enqueue_script(
			'tmc-login',
			plugins_url( '../assets/js/telegram-login.js', __FILE__ ),
			array( 'telegram-web-app' ),
			TMC_LOGIN_VERSION,
			true
		);
		wp_localize_script(
			'tmc-login',
			'TMCLogin',
			array( 'endpoint' => esc_url_raw( rest_url( self::REST_NAMESPACE . '/login' ) ), 'telegramId' => (string) get_user_meta( get_current_user_id(), self::USER_META_ID, true ) )
		);
	}

	public static function login( WP_REST_Request $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'tmc_woocommerce_required', __( 'WooCommerce is required.', 'telegram-customer-login' ), array( 'status' => 503 ) );
		}
		$token = self::bot_token();
		if ( '' === $token ) {
			return new WP_Error( 'tmc_not_configured', __( 'Telegram login is not configured.', 'telegram-customer-login' ), array( 'status' => 503 ) );
		}
		$init_data = (string) $request->get_param( 'initData' );
		$verified  = self::verify_init_data( $init_data, $token );
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}

		$user = self::consume_and_get_user( $verified, hash( 'sha256', $init_data ) );
		if ( is_wp_error( $user ) ) {
			return $user;
		}

		if ( function_exists( 'wc_set_customer_auth_cookie' ) ) {
			// Keep the WooCommerce customer session in sync with WordPress auth.
			wc_set_customer_auth_cookie( $user->ID );
		} else {
			wp_set_current_user( $user->ID );
			wp_set_auth_cookie( $user->ID, true, is_ssl() );
		}
		do_action( 'wp_login', $user->user_login, $user );

		return new WP_REST_Response(
			array( 'authenticated' => true ),
			200,
			array( 'Cache-Control' => 'no-store, private' )
		);
	}

	private static function bot_token() {
		$value = getenv( 'TELEGRAM_BOT_TOKEN' );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Validate Telegram WebApp initData using Telegram's official WebAppData HMAC scheme.
	 * Returns decoded, verified fields or a generic client error.
	 */
	public static function verify_init_data( $raw, $bot_token, $now = null ) {
		if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 16384 || '' === $bot_token ) {
			return self::invalid_init_data();
		}
		$fields = array();
		foreach ( explode( '&', $raw ) as $pair ) {
			$parts = explode( '=', $pair, 2 );
			$key   = rawurldecode( str_replace( '+', ' ', $parts[0] ) );
			$value = isset( $parts[1] ) ? rawurldecode( str_replace( '+', ' ', $parts[1] ) ) : '';
			if ( '' === $key || array_key_exists( $key, $fields ) ) {
				return self::invalid_init_data();
			}
			$fields[ $key ] = $value;
		}
		if ( empty( $fields['hash'] ) || ! preg_match( '/^[a-f0-9]{64}$/i', $fields['hash'] ) || empty( $fields['auth_date'] ) || empty( $fields['user'] ) ) {
			return self::invalid_init_data();
		}

		$provided_hash = strtolower( $fields['hash'] );
		unset( $fields['hash'] );
		ksort( $fields, SORT_STRING );
		$check_parts = array();
		foreach ( $fields as $key => $value ) {
			$check_parts[] = $key . '=' . $value;
		}
		$data_check_string = implode( "\n", $check_parts );
		$secret_key        = hash_hmac( 'sha256', $bot_token, 'WebAppData', true );
		$calculated_hash   = hash_hmac( 'sha256', $data_check_string, $secret_key );
		if ( ! hash_equals( $calculated_hash, $provided_hash ) ) {
			return self::invalid_init_data();
		}

		$now       = null === $now ? time() : (int) $now;
		$auth_date = filter_var( $fields['auth_date'], FILTER_VALIDATE_INT );
		if ( false === $auth_date || $auth_date > $now + 60 || $auth_date < $now - self::MAX_AGE ) {
			return new WP_Error( 'tmc_expired_init_data', __( 'Telegram sign-in data has expired. Reopen the Mini App and try again.', 'telegram-customer-login' ), array( 'status' => 401 ) );
		}
		$telegram_user = json_decode( $fields['user'], true );
		if ( ! is_array( $telegram_user ) || empty( $telegram_user['id'] ) || ! preg_match( '/^[0-9]{1,20}$/', (string) $telegram_user['id'] ) ) {
			return self::invalid_init_data();
		}
		return array(
			'id'         => (string) $telegram_user['id'],
			'first_name' => isset( $telegram_user['first_name'] ) ? sanitize_text_field( $telegram_user['first_name'] ) : '',
			'last_name'  => isset( $telegram_user['last_name'] ) ? sanitize_text_field( $telegram_user['last_name'] ) : '',
			'username'   => isset( $telegram_user['username'] ) ? sanitize_text_field( $telegram_user['username'] ) : '',
			'photo_url'  => self::photo_url( $telegram_user['photo_url'] ?? '' ),
		);
	}

	private static function invalid_init_data() {
		return new WP_Error( 'tmc_invalid_init_data', __( 'Telegram sign-in could not be verified.', 'telegram-customer-login' ), array( 'status' => 401 ) );
	}

	/** Persist one-time use and customer mapping in unique-keyed InnoDB tables. */
	private static function consume_and_get_user( $telegram, $init_hash ) {
		global $wpdb;
		$mapping = self::mapping_table();
		$used    = self::used_table();
		$now     = current_time( 'mysql', true );
		$wpdb->query( 'START TRANSACTION' );
		$inserted = $wpdb->insert( $used, array( 'init_data_hash' => $init_hash, 'used_at' => $now ), array( '%s', '%s' ) );
		if ( false === $inserted ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'tmc_replayed_init_data', __( 'This Telegram sign-in request was already used. Reopen the Mini App and try again.', 'telegram-customer-login' ), array( 'status' => 401 ) );
		}

		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$mapping} (telegram_user_id, user_id, created_at) VALUES (%s, 0, %s)", $telegram['id'], $now ) );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT user_id FROM {$mapping} WHERE telegram_user_id = %s FOR UPDATE", $telegram['id'] ) );
		if ( ! $row ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'tmc_storage_error', __( 'Sign-in could not be completed.', 'telegram-customer-login' ), array( 'status' => 500 ) );
		}

		$user_id = (int) $row->user_id;
		$user    = $user_id ? get_user_by( 'id', $user_id ) : false;
		if ( ! $user ) {
			$user = self::create_customer( $telegram );
			if ( is_wp_error( $user ) ) {
				$wpdb->query( 'ROLLBACK' );
				return $user;
			}
			$previous_user_id = $user_id;
			$user_id = (int) $user->ID;
			// The previous mapping may refer to a deleted customer. Its row is locked.
			$updated = $wpdb->update( $mapping, array( 'user_id' => $user_id ), array( 'telegram_user_id' => $telegram['id'], 'user_id' => $previous_user_id ), array( '%d' ), array( '%s', '%d' ) );
			if ( false === $updated || 1 !== (int) $updated ) {
				$wpdb->query( 'ROLLBACK' );
				require_once ABSPATH . 'wp-admin/includes/user.php';
				wp_delete_user( $user_id );
				return new WP_Error( 'tmc_storage_error', __( 'Sign-in could not be completed.', 'telegram-customer-login' ), array( 'status' => 500 ) );
			}
		}

		update_user_meta( $user_id, self::USER_META_ID, $telegram['id'] );
		update_user_meta( $user_id, '_telegram_first_name', $telegram['first_name'] );
		update_user_meta( $user_id, '_telegram_last_name', $telegram['last_name'] );
		update_user_meta( $user_id, '_telegram_username', $telegram['username'] );
		self::fill_profile( $user_id, $telegram );
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'tmc_storage_error', __( 'Sign-in could not be completed.', 'telegram-customer-login' ), array( 'status' => 500 ) );
		}
		return get_user_by( 'id', $user_id );
	}

	private static function photo_url( $value ) {
		if ( ! is_string( $value ) || 'https' !== wp_parse_url( $value, PHP_URL_SCHEME ) || ! wp_parse_url( $value, PHP_URL_HOST ) ) {
			return '';
		}
		return esc_url_raw( $value, array( 'https' ) );
	}

	private static function fill_profile( $user_id, $telegram ) {
		foreach ( array( 'first_name', 'last_name' ) as $field ) {
			$name = $telegram[ $field ];
			if ( '' === $name ) {
				continue;
			}
			if ( '' === get_user_meta( $user_id, $field, true ) ) {
				update_user_meta( $user_id, $field, $name );
			}
			foreach ( TMC_Checkout_Settings::enabled( 'names' ) ? array( 'billing_', 'shipping_' ) : array() as $prefix ) {
				if ( '' === get_user_meta( $user_id, $prefix . $field, true ) ) {
					update_user_meta( $user_id, $prefix . $field, $name );
				}
			}
		}
		if ( array_key_exists( 'photo_url', $telegram ) ) {
			$photo = self::photo_url( $telegram['photo_url'] );
			if ( $photo ) {
				update_user_meta( $user_id, '_telegram_photo_url', $photo );
			} else {
				delete_user_meta( $user_id, '_telegram_photo_url' );
			}
		}
	}

	public static function telegram_avatar( $url, $id_or_email, $args ) {
		if ( ! TMC_Checkout_Settings::enabled( 'avatar' ) || ! empty( $args['force_default'] ) ) {
			return $url;
		}
		$user = false;
		if ( $id_or_email instanceof WP_User ) {
			$user = $id_or_email;
		} elseif ( is_numeric( $id_or_email ) ) {
			$user = get_user_by( 'id', (int) $id_or_email );
		} elseif ( is_object( $id_or_email ) && ! empty( $id_or_email->user_id ) ) {
			$user = get_user_by( 'id', (int) $id_or_email->user_id );
		} elseif ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$user = get_user_by( 'email', $id_or_email );
		}
		if ( $user && get_user_meta( $user->ID, self::USER_META_ID, true ) ) {
			$photo = self::photo_url( get_user_meta( $user->ID, '_telegram_photo_url', true ) );
			if ( $photo ) {
				return $photo;
			}
		}
		return $url;
	}

	private static function create_customer( $telegram ) {
		$login = 'telegram_' . $telegram['id'];
		if ( username_exists( $login ) ) {
			$login .= '_' . wp_generate_password( 8, false, false );
		}
		$email = 'telegram+' . $telegram['id'] . '@users.invalid';
		if ( email_exists( $email ) ) {
			return new WP_Error( 'tmc_customer_conflict', __( 'A customer account could not be created.', 'telegram-customer-login' ), array( 'status' => 409 ) );
		}
		$customer_data = array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password( 40, true, true ),
			'user_email'   => $email,
			'first_name'   => $telegram['first_name'],
			'last_name'    => $telegram['last_name'],
			'display_name' => trim( $telegram['first_name'] . ' ' . $telegram['last_name'] ) ?: $login,
			'role'         => 'customer',
		);
		$user_id = wp_insert_user( $customer_data );
		if ( is_wp_error( $user_id ) ) {
			return new WP_Error( 'tmc_customer_error', __( 'A customer account could not be created.', 'telegram-customer-login' ), array( 'status' => 500 ) );
		}

		$user = get_user_by( 'id', $user_id );
		self::sync_customizer_profile( $user );
		return $user;
	}

	/** Bridge Telegram-created accounts into the installed Xootix profile hooks. */
	private static function sync_customizer_profile( $user ) {
		if ( ! TMC_Checkout_Settings::enabled( 'names' ) || ! $user || ! function_exists( 'xoo_el' ) || get_user_meta( $user->ID, '_tmc_xoo_profile_synced', true ) ) {
			return;
		}
		do_action(
			'xoo_el_created_customer',
			(int) $user->ID,
			array(
				'user_login' => $user->user_login,
				'user_email' => $user->user_email,
				'first_name' => $user->first_name,
				'last_name'  => $user->last_name,
			)
		);
		update_user_meta( $user->ID, '_tmc_xoo_profile_synced', 1 );
	}

	public static function admin_menu() {
		add_options_page(
			__( 'Telegram Customer Login', 'telegram-customer-login' ),
			__( 'Telegram Login', 'telegram-customer-login' ),
			'manage_options',
			'telegram-customer-login',
			array( __CLASS__, 'settings_page' )
		);
	}

	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$configured = '' !== self::bot_token();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Telegram Mini App Login', 'telegram-customer-login' ); ?></h1>
			<p><?php esc_html_e( 'Bot token status:', 'telegram-customer-login' ); ?>
				<strong><?php echo $configured ? esc_html__( 'Configured', 'telegram-customer-login' ) : esc_html__( 'Not configured', 'telegram-customer-login' ); ?></strong>
			</p>
			<p><?php esc_html_e( 'Set TELEGRAM_BOT_TOKEN in the PHP/WordPress container environment and restart the container. The token is never stored in WordPress settings or displayed here.', 'telegram-customer-login' ); ?></p>
		</div>
		<?php
	}

	public static function checkout_value( $value, $input ) {
		if ( 'billing_email' === $input && is_user_logged_in() ) {
			$user = wp_get_current_user();
			if ( preg_match( '/^telegram\+[0-9]+@users\.invalid$/', $user->user_email ) ) {
				return '';
			}
		}
		return $value;
	}

	public static function checkout_fields( $fields ) {
		if ( is_user_logged_in() ) {
			$user = wp_get_current_user();
			if ( preg_match( '/^telegram\+[0-9]+@users\.invalid$/', $user->user_email ) && isset( $fields['billing']['billing_email'] ) ) {
				$fields['billing']['billing_email']['required'] = true;
				unset( $fields['billing']['billing_email']['default'] );
			}
		}
		return $fields;
	}

	public static function woocommerce_notice() {
		if ( current_user_can( 'activate_plugins' ) && ! class_exists( 'WooCommerce' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Telegram Mini App Customer Login requires WooCommerce.', 'telegram-customer-login' ) . '</p></div>';
		}
	}
}
