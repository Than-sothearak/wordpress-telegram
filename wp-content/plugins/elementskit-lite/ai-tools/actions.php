<?php
/**
 * First-run installer for the ElementsKit AI Tools page.
 *
 * @package ElementsKit_Lite
 */

namespace ElementsKit_Lite\Ai_Tools;

use ElementsKit_Lite\Ai_Tools\Installer\Dependency_Installer;

defined( 'ABSPATH' ) || exit();

/**
 * Installs and enables Met StarterKit before its own actions are available.
 */
class Actions {
	const INSTALL_ACTION = 'elementskit_ai_tools_enable';

	/** Register the first-run AJAX callback. */
	public function hooks() {
		add_action( 'wp_ajax_' . self::INSTALL_ACTION, array( $this, 'enable' ) );
	}

	/** Install the shared service and enable ElementsKit AI Tools. */
	public function enable() {
		check_ajax_referer( 'elementskit_ai_tools', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'elementskit-lite' ) ), 403 );
		}

		$result = ( new Dependency_Installer() )->ensure_active();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 500 );
		}
		if (
			! class_exists( 'MetStarterKit\\Abilities\\Settings' )
			|| ! class_exists( 'MetStarterKit\\Admin\\AiTools\\PageRenderer' )
		) {
			wp_send_json_error( array( 'message' => __( 'Update Met StarterKit to use this AI Tools interface.', 'elementskit-lite' ) ), 500 );
		}

		\MetStarterKit\Abilities\Settings::enable_product( Menu::PRODUCT );
		// setup.js reloads the page, which then loads the AI Tools dashboard normally.
		wp_send_json_success();
	}
}
