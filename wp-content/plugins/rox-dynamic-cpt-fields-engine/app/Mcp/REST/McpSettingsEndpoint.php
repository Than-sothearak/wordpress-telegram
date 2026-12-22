<?php
/**
 * MCP Settings Endpoint
 *
 * Lets the admin settings tab read and save the MCP switches stored in the
 * `rdcfe_mcp_settings` option.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\REST;

use RDCFE\Mcp\Services\McpSettings;
use RDCFE\REST\RestController;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class McpSettingsEndpoint
 */
class McpSettingsEndpoint extends RestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected string $rest_base = 'mcp-settings';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'check_permissions' ),
					'args'                => $this->get_update_args(),
				),
			)
		);
	}

	/**
	 * GET /mcp-settings handler.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response
	 */
	public function get_settings( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );

		return $this->success(
			array(
				'success' => true,
				'data'    => McpSettings::for_response(),
			)
		);
	}

	/**
	 * POST /mcp-settings handler.
	 *
	 * Accepts a partial payload; only the whitelisted switches are written.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function update_settings( WP_REST_Request $request ) {
		$body = $this->get_json_body( $request );

		if ( $body instanceof \WP_Error ) {
			return $body;
		}

		McpSettings::save( $body );

		return $this->success(
			array(
				'success' => true,
				'data'    => McpSettings::for_response(),
			)
		);
	}

	/**
	 * Argument schema for the update endpoint.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function get_update_args(): array {
		$args = array();

		foreach ( McpSettings::keys() as $key ) {
			$args[ $key ] = array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			);
		}

		return $args;
	}
}
