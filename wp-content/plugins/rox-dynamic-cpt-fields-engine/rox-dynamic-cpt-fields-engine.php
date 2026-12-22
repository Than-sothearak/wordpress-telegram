<?php
/**
 * Plugin Name: Dynamic Fields Engine
 * Plugin URI: https://dynamicfieldsengine.com/
 * Description: Build Custom Post Types, Taxonomies, Custom Fields, Queries, and Listings from one unified interface.
 * Version: 1.2.5
 * Author: Roxnor,  Wpmet
 * Author URI: https://wpmet.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rox-dynamic-cpt-fields-engine
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 8.0
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Duplicate-copy guard.
 *
 * If another copy of this plugin (same code in a different folder) is
 * already loaded, this copy stays idle instead of loading a second time,
 * which would end in a fatal "Cannot redeclare" error. The check uses the
 * loaded copy's constant, not folder names, so it works whatever the
 * folders are called.
 *
 * - Activating this copy while another one runs is refused with a message,
 *   and the site keeps running on the active copy.
 * - If both copies are already active, this one does nothing and admins
 *   see a notice naming both folders.
 *
 * Only closures are used below: a named function here would be declared
 * as soon as PHP compiles this file and clash with the running copy.
 */
if ( defined( 'RDCFE_VERSION' ) ) {
	$rdcfe_duplicate = array(
		'idle_basename'    => plugin_basename( __FILE__ ),
		'idle_file'        => __FILE__,
		'running_basename' => defined( 'RDCFE_PLUGIN_BASENAME' ) ? (string) RDCFE_PLUGIN_BASENAME : '',
		'running_version'  => (string) RDCFE_VERSION,
	);

	add_action(
		'activate_' . $rdcfe_duplicate['idle_basename'],
		static function () use ( $rdcfe_duplicate ): void {
			wp_die(
				esc_html(
					sprintf(
						/* translators: 1: Folder of the active copy, 2: Version of the active copy */
						__( 'This copy of Dynamic Fields Engine was not activated, because another copy is already active from the "%1$s" folder (version %2$s). Deactivate that copy first, then activate this one. Your data is kept.', 'rox-dynamic-cpt-fields-engine' ),
						dirname( $rdcfe_duplicate['running_basename'] ),
						$rdcfe_duplicate['running_version']
					)
				),
				esc_html__( 'Plugin not activated', 'rox-dynamic-cpt-fields-engine' ),
				array( 'back_link' => true )
			);
		}
	);

	$rdcfe_duplicate_notice = static function () use ( $rdcfe_duplicate ): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$idle_data = get_file_data( $rdcfe_duplicate['idle_file'], array( 'Version' => 'Version' ) );
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: Folder of the running copy, 2: Its version, 3: Folder of the idle copy, 4: Its version */
					__( 'Two copies of Dynamic Fields Engine are active. The copy in the "%1$s" folder (version %2$s) is running; the copy in the "%3$s" folder (version %4$s) is doing nothing. Deactivate the copy you do not need. Your data is kept.', 'rox-dynamic-cpt-fields-engine' ),
					dirname( $rdcfe_duplicate['running_basename'] ),
					$rdcfe_duplicate['running_version'],
					dirname( $rdcfe_duplicate['idle_basename'] ),
					(string) ( $idle_data['Version'] ?? '' )
				)
			)
		);
	};
	add_action( 'admin_notices', $rdcfe_duplicate_notice );
	add_action( 'network_admin_notices', $rdcfe_duplicate_notice );

	unset( $rdcfe_duplicate, $rdcfe_duplicate_notice );
	return;
}

// Plugin constants.
define( 'RDCFE_VERSION', '1.2.5' );

/*
 * What this Free offers to Pro, as a whole number. Pro reads it to switch off
 * only the parts that need a newer Free when Pro was updated first.
 * Raise it by 1 when Pro starts to depend on something new here.
 *
 * 1 = the relation form, AI Assistant and MCP can answer "this slug still has
 *     saved pairs" (relation_pairs_exist); slugs are unique per type, and looked up
 *     by the slug itself (ConfigRepository::registered_slug()).
 */
define( 'RDCFE_API_VERSION', 1 );
define( 'RDCFE_PLUGIN_FILE', __FILE__ );
define( 'RDCFE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RDCFE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'RDCFE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Autoloader.
if ( file_exists( RDCFE_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once RDCFE_PLUGIN_DIR . 'vendor/autoload.php';
}

// Load public API functions (available early for theme/plugin use).
require_once RDCFE_PLUGIN_DIR . 'includes/api.php';

// Named functions and hooks (kept out of this file, see includes/bootstrap.php).
require_once RDCFE_PLUGIN_DIR . 'includes/bootstrap.php';
