<?php
/**
 * Bootstrap the ElementsKit AI Tools page.
 *
 * @package ElementsKit_Lite
 */

namespace ElementsKit_Lite\Ai_Tools;

defined( 'ABSPATH' ) || exit();

/**
 * Initializes the ElementsKit MCP / AI Tools admin module.
 */
class Init {

	/**
	 * Register the module hooks.
	 */
	public function __construct() {
		( new Menu() )->hooks();
		( new Actions() )->hooks();
	}
}
