<?php
/**
 * React admin on the existing Checkout Form page.
 *
 * @package woo-checkout-field-editor-pro
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! class_exists( 'THWCFD_Admin_Checkout_Form_Revamp' ) ) :

class THWCFD_Admin_Checkout_Form_Revamp {
	const SCRIPT_HANDLE = 'thwcfd-checkout-form-revamp';
	const ROOT_ID       = 'thwcfd-checkout-form-revamp-root';

	/** Keep the render and enqueue decisions consistent throughout a request. */
	private static $use_legacy;
	private static $asset;

	/** Recovery must work without REST and must never change preferences on a GET. */
	public function switch_to_legacy() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( THWCFD_Utils::wcfd_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'woo-checkout-field-editor-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'thwcfd_switch_to_legacy' );
		$settings = get_option( THWCFD_Utils::OPTION_KEY_ADVANCED_SETTINGS );
		$settings = is_array( $settings ) ? $settings : array();
		$settings['use_legacy_admin_ui'] = '1';
		update_option( THWCFD_Utils::OPTION_KEY_ADVANCED_SETTINGS, $settings, 'no' );
		if ( '1' !== ( get_option( THWCFD_Utils::OPTION_KEY_ADVANCED_SETTINGS )['use_legacy_admin_ui'] ?? '' ) ) {
			wp_die( esc_html__( 'Unable to save the editor preference. Please try again.', 'woo-checkout-field-editor-pro' ), '', array( 'response' => 500 ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=checkout_form_designer&tab=advanced_settings' ) );
		exit;
	}

	/** Use the saved preference, with a code filter for development fallback. */
	public static function use_legacy_admin_ui( $refresh = false ) {
		if ( $refresh ) {
			self::$use_legacy = null;
		}
		if ( null === self::$use_legacy ) {
			// WordPress added createRoot() in 6.2.
			if ( version_compare( get_bloginfo( 'version' ), '6.2', '<' ) ) {
				self::$use_legacy = true;
				return true;
			}
			$settings = THWCFD_Utils::get_advanced_settings();
			self::$use_legacy = (bool) apply_filters( 'thwcfd_use_legacy_admin_ui', is_array( $settings ) && '1' === ( $settings['use_legacy_admin_ui'] ?? '' ) );
			// Keep the explicit legacy view and the existing Other Free Plugins page reachable.
			$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
			$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
			if ( 'checkout_form_designer' === $page && ( ( isset( $_GET['thwcfd_legacy'] ) && '1' === $_GET['thwcfd_legacy'] ) || 'themehigh_plugins' === $tab ) ) {
				self::$use_legacy = true;
			}
			if ( ! self::$use_legacy ) {
				$directory = THWCFD_PATH . 'admin/assets/dist/';
				foreach ( array( 'thwcfd-admin-v2.asset.php', 'thwcfd-admin-v2.js', 'style-thwcfd-admin-v2.css', 'style-thwcfd-admin-v2-rtl.css' ) as $file ) {
					if ( ! is_readable( $directory . $file ) ) {
						self::$use_legacy = true;
						return true;
					}
				}
				self::$asset = require $directory . 'thwcfd-admin-v2.asset.php';
				self::$use_legacy = ! is_array( self::$asset ) || ! isset( self::$asset['dependencies'], self::$asset['version'] ) || ! is_array( self::$asset['dependencies'] );
			}
		}
		return self::$use_legacy;
	}

	/** Use the actual WordPress screen, including translated WooCommerce parents. */
	public static function is_current_page() {
		$screen = get_current_screen();
		return $screen && substr( $screen->id, -28 ) === '_page_checkout_form_designer';
	}

	/** Keep ThemeHigh plugin notices only  on the revamped page. */
	public function filter_plugin_notices() {
		if ( ! self::is_current_page() || self::use_legacy_admin_ui() ) {
			return;
		}

		global $wp_filter;
		$other_plugin_paths = array();
		foreach ( get_plugins() as $plugin_file => $plugin_data ) {
			$plugin_path = realpath( WP_PLUGIN_DIR . '/' . $plugin_file );
			if ( $plugin_path && 0 !== strcasecmp( trim( wp_strip_all_tags( $plugin_data['Author'] ) ), 'ThemeHigh' ) ) {
				$other_plugin_paths[] = wp_normalize_path( false === strpos( $plugin_file, '/' ) ? $plugin_path : dirname( $plugin_path ) . '/' );
			}
		}

		foreach ( array( 'admin_notices', 'all_admin_notices' ) as $hook_name ) {
			foreach ( $wp_filter[ $hook_name ]->callbacks ?? array() as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					try {
						$reflection = new ReflectionFunction( Closure::fromCallable( $callback['function'] ) );
						$callback_file = wp_normalize_path( $reflection->getFileName() ?: '' );
					} catch ( Throwable $exception ) {
						continue;
					}
					foreach ( $other_plugin_paths as $plugin_path ) {
						if ( $callback_file === $plugin_path || ( '/' === substr( $plugin_path, -1 ) && 0 === strpos( $callback_file, $plugin_path ) ) ) {
							remove_action( $hook_name, $callback['function'], $priority );
							break;
						}
					}
				}
			}
		}
	}

	public function handle_admin_enqueue_scripts() {
		if ( ! self::is_current_page() || self::use_legacy_admin_ui() || ! current_user_can( THWCFD_Utils::wcfd_capability() ) ) {
			return;
		}

		$url = THWCFD_URL . 'admin/assets/dist/';
		wp_enqueue_script( self::SCRIPT_HANDLE, $url . 'thwcfd-admin-v2.js', self::$asset['dependencies'], self::$asset['version'], true );
		wp_enqueue_style( self::SCRIPT_HANDLE, $url . 'style-thwcfd-admin-v2.css', array(), self::$asset['version'] );
		wp_style_add_data( self::SCRIPT_HANDLE, 'rtl', 'replace' );
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'fields';
		$type = isset( $_GET['c_type'] ) && is_string( $_GET['c_type'] ) && 'block' === wp_unslash( $_GET['c_type'] ) ? 'block' : 'classic';
		$initial_fields = null;
		if ( ! in_array( $tab, array( 'advanced_settings', 'pro', 'themehigh_plugins' ), true ) ) {
			$response = ( new THWCFD_Admin_REST_Controller() )->prepare_checkout_fields_response( $type );
			if ( ! is_wp_error( $response ) ) $initial_fields = $response->get_data();
		}
		wp_add_inline_script(
			self::SCRIPT_HANDLE,
			'window.thwcfdCheckoutFormRevamp = ' . wp_json_encode(
				array(
					'restUrl'    => esc_url_raw( rest_url( 'thwcfd/v1/admin/' ) ),
					'ajaxUrl'    => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
					'nonce'      => wp_create_nonce( 'wp_rest' ),
					'legacyPostUrl' => esc_url_raw( admin_url( 'admin-post.php' ) ),
					'legacyNonce' => wp_create_nonce( 'thwcfd_switch_to_legacy' ),
					'upgradeUrl' => esc_url_raw( THWCFD_Admin_Settings_Pro::get_upgrade_url() ),
					'initialFields' => $initial_fields,
					'classicNoticeDismissed' => '1' === get_user_meta( get_current_user_id(), THWCFD_Admin_REST_Controller::CLASSIC_NOTICE_META_KEY, true ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
		wp_set_script_translations( self::SCRIPT_HANDLE, 'woo-checkout-field-editor-pro', THWCFD_PATH . 'languages' );
	}

	public static function render_page() {
		echo '<div class="wrap" id="' . esc_attr( self::ROOT_ID ) . '"></div>';
	}
}

endif;
