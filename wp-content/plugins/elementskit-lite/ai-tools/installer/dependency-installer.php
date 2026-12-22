<?php
/**
 * Install and activate the shared AI Tools dependency.
 *
 * @package ElementsKit_Lite
 */

namespace ElementsKit_Lite\Ai_Tools\Installer;

defined( 'ABSPATH' ) || exit();

/**
 * Installs and activates the Met Starter Templates AI Tools dependency.
 */
class Dependency_Installer {

	const SLUG            = 'met-starter-templates';
	const PLUGIN_FILE     = 'met-starter-templates/met-starter-templates.php';
	const MINIMUM_VERSION = '3.0.2';
	const LOCK            = 'elementskit_ai_tools_install_lock';

	/**
	 * Ensure that the dependency is installed and active.
	 *
	 * @return true|\WP_Error
	 */
	public function ensure_active() {
		if ( $this->is_active() ) {
			return true;
		}

		if ( get_transient( self::LOCK ) ) {
			return new \WP_Error(
				'ekit_ai_tools_busy',
				__( 'AI Tools are already being set up. Please wait a moment.', 'elementskit-lite' ),
				array( 'status' => 409 )
			);
		}

		set_transient( self::LOCK, 1, MINUTE_IN_SECONDS * 5 );
		try {
			if ( ! $this->is_installed() ) {
				$result = $this->install();
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}

			return $this->activate();
		} finally {
			delete_transient( self::LOCK );
		}
	}

	/**
	 * Check whether Met StarterKit is active.
	 *
	 * @return bool Whether the plugin is active.
	 */
	public function is_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( self::PLUGIN_FILE );
	}

	/**
	 * Check whether the dependency file exists.
	 *
	 * @return bool Whether the plugin is installed.
	 */
	public function is_installed() {
		return file_exists( WP_PLUGIN_DIR . '/' . self::PLUGIN_FILE );
	}

	/**
	 * Whether the current user may run the missing step (install or activate).
	 * Normal admins always can; this is false only on locked-down sites
	 * (e.g. multisite sub-site admins or DISALLOW_FILE_MODS).
	 *
	 * @return bool Whether the setup button should be shown.
	 */
	public function can_set_up() {
		if ( $this->is_installed() ) {
			return current_user_can( 'activate_plugins' );
		}

		return current_user_can( 'install_plugins' ) && wp_is_file_mod_allowed( 'install_plugins' );
	}

	/**
	 * Install Met StarterKit from WordPress.org.
	 *
	 * @return true|\WP_Error Installation result.
	 */
	private function install() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return new \WP_Error(
				'ekit_cannot_install',
				__( 'You are not allowed to install the AI Tools dependency.', 'elementskit-lite' ),
				array( 'status' => 403 )
			);
		}

		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$api = plugins_api( 'plugin_information', array( 'slug' => self::SLUG, 'fields' => array( 'sections' => false ) ) );
		if ( is_wp_error( $api ) || empty( $api->download_link ) ) {
			return is_wp_error( $api )
				? $api
				: new \WP_Error(
					'ekit_dependency_package_missing',
					__(
						'The AI Tools package could not be found.',
						'elementskit-lite'
					)
				);
		}

		if ( empty( $api->version ) || version_compare( $api->version, self::MINIMUM_VERSION, '<' ) ) {
			return new \WP_Error(
				'ekit_ai_tools_release_unavailable',
				__( 'The current Met StarterKit release does not include AI Tools yet. Please install a compatible release or try again after it is published.', 'elementskit-lite' )
			);
		}

		$skin     = new \Automatic_Upgrader_Skin();
		$result   = ( new \Plugin_Upgrader( $skin ) )->install( $api->download_link );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! $result || ! $this->is_installed() ) {
			return new \WP_Error(
				'ekit_dependency_install_failed',
				__(
					'Met Starter Templates could not be installed.',
					'elementskit-lite'
				)
			);
		}

		return true;
	}

	/**
	 * Activate the installed dependency.
	 *
	 * @return true|\WP_Error Activation result.
	 */
	private function activate() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return new \WP_Error(
				'ekit_cannot_activate',
				__( 'You are not allowed to activate the AI Tools dependency.', 'elementskit-lite' ),
				array( 'status' => 403 )
			);
		}

		$result = activate_plugin( self::PLUGIN_FILE );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		delete_option( 'metst_activation_redirect' );
		return true;
	}
}
