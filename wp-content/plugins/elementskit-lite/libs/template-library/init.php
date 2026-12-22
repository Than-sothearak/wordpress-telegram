<?php

namespace ElementsKit_Lite\Libs\Template_Library;

defined('ABSPATH') || exit;

/**
 * Class Init
 *
 * Adds a "Template Library" button to the block editor toolbar. The button
 * opens a small dialog that links to the GutenKit template library on
 * wpgutenkit.com and, with the user's consent, installs and activates the
 * free GutenKit plugin from WordPress.org. After the editor reloads, GutenKit's
 * own template library is opened.
 *
 * ElementsKit Lite ships no template library code of its own.
 *
 * @since 3.1.4
 */
class Init {

	/**
	 * GutenKit plugin file, relative to the plugins folder.
	 *
	 * @since 4.4.1
	 * @var string
	 */
	const GUTENKIT_FILE = 'gutenkit-blocks-addon/gutenkit-blocks-addon.php';

	/**
	 * Hook the template library into WordPress.
	 *
	 * @since 3.1.4
	 */
	public function __construct() {
		add_action('activate_' . self::GUTENKIT_FILE, array($this, 'load_gutenkit_plugin'), 9999);
		add_action('enqueue_block_editor_assets', array($this, 'library_enqueue_block_editor_assets'));
	}

	/**
	 * Retrieves the URL of the Template Library.
	 *
	 * @since 3.1.4
	 *
	 * @return string The URL of the Template Library.
	 */
	public static function get_url() {
		return \ElementsKit_Lite::lib_url() . 'template-library/';
	}

	/**
	 * Retrieves the directory of the Template Library.
	 *
	 * @since 3.1.4
	 *
	 * @return string The directory of the Template Library.
	 */
	public static function get_dir() {
		return \ElementsKit_Lite::lib_dir() . 'template-library/';
	}

	/**
	 * Stop GutenKit redirecting to its dashboard after it is activated from
	 * the editor, so the editor reload lands back in the editor.
	 *
	 * Hooked to `activate_gutenkit-blocks-addon/gutenkit-blocks-addon.php`.
	 *
	 * @since 3.1.4
	 *
	 * @return void
	 */
	public function load_gutenkit_plugin() {
		delete_option('gutenkit_do_activation_redirect');
	}

	/**
	 * Get the GutenKit plugin status.
	 *
	 * @since 4.4.1
	 *
	 * @return string `active`, `inactive` or `not_installed`.
	 */
	public static function get_gutenkit_status() {
		if (did_action('gutenkit/init') || defined('GUTENKIT_PLUGIN_VERSION')) {
			return 'active';
		}

		if (!function_exists('get_plugins')) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// match any folder name (e.g. a renamed or GitHub zip folder), not only GUTENKIT_FILE
		foreach (get_plugins() as $file => $data) {
			if ('gutenkit-blocks-addon.php' === basename($file) || 'gutenkit-blocks-addon' === $data['TextDomain']) {
				return 'inactive';
			}
		}

		return 'not_installed';
	}

	/**
	 * Enqueue the template library button in the block editor.
	 *
	 * The button is shown only while GutenKit is not installed. While GutenKit
	 * is active, GutenKit shows its own template library button, so only the
	 * opener is loaded: it opens GutenKit's library once after GutenKit was
	 * installed from this button. While GutenKit is installed but inactive,
	 * nothing is loaded.
	 *
	 * Hooked to `enqueue_block_editor_assets`.
	 *
	 * @since 3.1.4
	 *
	 * @return void
	 */
	public function library_enqueue_block_editor_assets() {
		$url     = self::get_url() . 'assets/js/';
		$version = \ElementsKit_Lite::version();
		$status  = self::get_gutenkit_status();

		if ('active' === $status) {
			wp_enqueue_script('elementskit-gutenkit-library-opener', $url . 'opener.js', array(), $version, true);
			return;
		}

		if ('not_installed' !== $status) {
			return;
		}

		// small files, each adds one part to window.ElementsKitGutenkitLibrary;
		// listed in load order, each depending on the one before it
		$files = array(
			'api'    => array('api.js', array('wp-api-fetch')),
			'icon'   => array('components/icon.js', array('wp-element')),
			'banner' => array('components/banner.js', array('wp-components', 'wp-i18n')),
			'setup'  => array('components/setup.js', array('wp-components', 'wp-i18n')),
			'dialog' => array('components/dialog.js', array('wp-components', 'wp-i18n')),
			'button' => array('components/button.js', array('wp-components', 'wp-i18n')),
		);

		$previous = null;
		foreach ($files as $name => $file) {
			$handle = 'elementskit-gutenkit-library-' . $name;
			$deps   = $previous ? array_merge($file[1], array($previous)) : $file[1];

			wp_register_script($handle, $url . $file[0], $deps, $version, true);
			wp_set_script_translations($handle, 'elementskit-lite');
			$previous = $handle;
		}

		wp_localize_script(
			'elementskit-gutenkit-library-api',
			'ekitGutenkitLibrary',
			array(
				'status'       => $status,
				'canInstall'   => current_user_can('install_plugins') && current_user_can('activate_plugins'),
				'canActivate'  => current_user_can('activate_plugins'),
				'pluginSlug'   => dirname(self::GUTENKIT_FILE),
				'pluginFile'   => str_replace('.php', '', self::GUTENKIT_FILE),
				'templatesUrl' => 'https://wpgutenkit.com/templates/',
				'pluginUrl'    => 'https://wordpress.org/plugins/gutenkit-blocks-addon/',
			)
		);

		// entry point: mounts the button; pulls in the files above as dependencies
		wp_enqueue_script(
			'elementskit-gutenkit-library',
			$url . 'index.js',
			array('wp-element', 'wp-data', $previous),
			$version,
			true
		);

		wp_enqueue_style(
			'elementskit-gutenkit-library',
			self::get_url() . 'assets/css/gutenkit-library.css',
			array(),
			$version
		);
	}
}
