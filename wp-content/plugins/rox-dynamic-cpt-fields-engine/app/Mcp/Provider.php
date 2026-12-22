<?php
/**
 * MCP Provider
 *
 * Boots the MCP module: the built-in server and the Abilities API registration.
 * Both do nothing until an admin switches them on.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp;

use RDCFE\Mcp\Server\McpServer;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Provider
 */
class Provider {

	/**
	 * Hook the module.
	 *
	 * @return void
	 */
	public function init(): void {
		( new McpServer() )->init();
		( new McpBootstrap() )->init();
	}
}
