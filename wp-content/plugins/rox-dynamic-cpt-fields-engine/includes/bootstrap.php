<?php
/**
 * Plugin bootstrap.
 *
 * Holds the plugin's named functions and hook registration. These live
 * here, not in the main plugin file, because PHP declares a file's
 * top-level functions when it compiles the file, before any code in it
 * runs. Had they stayed in the main file, a second copy of the plugin
 * would fail with "Cannot redeclare rdcfe_init()" before its duplicate
 * guard could stop it. The main file only requires this file once the
 * guard has passed.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Initialize the plugin.
 *
 * @return void
 */
function rdcfe_init(): void {
	// Check PHP version.
	if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
		add_action( 'admin_notices', 'rdcfe_php_version_notice' );
		return;
	}

	// Check WordPress version.
	if ( version_compare( get_bloginfo( 'version' ), '6.4', '<' ) ) {
		add_action( 'admin_notices', 'rdcfe_wp_version_notice' );
		return;
	}

	// Boot the plugin.
	$plugin = \RDCFE\Plugin::get_instance();
	$plugin->init();
}

/**
 * PHP version notice.
 *
 * @return void
 */
function rdcfe_php_version_notice(): void {
	$message = sprintf(
		/* translators: 1: Required PHP version, 2: Current PHP version */
		esc_html__( 'Rox Dynamic CPT Fields Engine requires PHP %1$s or higher. You are running PHP %2$s.', 'rox-dynamic-cpt-fields-engine' ),
		'8.0',
		PHP_VERSION
	);
	printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $message ) );
}

/**
 * WordPress version notice.
 *
 * @return void
 */
function rdcfe_wp_version_notice(): void {
	$message = sprintf(
		/* translators: 1: Required WordPress version, 2: Current WordPress version */
		esc_html__( 'Rox Dynamic CPT Fields Engine requires WordPress %1$s or higher. You are running WordPress %2$s.', 'rox-dynamic-cpt-fields-engine' ),
		'6.4',
		get_bloginfo( 'version' )
	);
	printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $message ) );
}

/**
 * Activation hook.
 *
 * @return void
 */
function rdcfe_activate(): void {
	// Run activation tasks.
	if ( class_exists( '\RDCFE\Plugin' ) ) {
		\RDCFE\Plugin::activate();
	}
}

/**
 * Deactivation hook.
 *
 * @return void
 */
function rdcfe_deactivate(): void {
	// Run deactivation tasks.
	if ( class_exists( '\RDCFE\Plugin' ) ) {
		\RDCFE\Plugin::deactivate();
	}
}

/**
 * Load plugin text domain for PHP translations.
 *
 * @return void
 */
function rdcfe_load_textdomain(): void {
	load_plugin_textdomain(
		'rox-dynamic-cpt-fields-engine',
		false,
		dirname( RDCFE_PLUGIN_BASENAME ) . '/languages'
	);
}

// Register hooks against the main plugin file.
register_activation_hook( RDCFE_PLUGIN_FILE, 'rdcfe_activate' );
register_deactivation_hook( RDCFE_PLUGIN_FILE, 'rdcfe_deactivate' );

// Initialize plugin after plugins are loaded.
add_action( 'plugins_loaded', 'rdcfe_init' );
add_action( 'init', 'rdcfe_load_textdomain' );
