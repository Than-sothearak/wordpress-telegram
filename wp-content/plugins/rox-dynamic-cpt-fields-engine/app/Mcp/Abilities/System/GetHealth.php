<?php
/**
 * MCP Tool: get-health
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\System;

use RDCFE\Mcp\Abilities\AbstractAbility;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GetHealth
 */
class GetHealth extends AbstractAbility {

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'get-health';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Get plugin health', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Returns the plugin health report: whether the database needs an update, the plugin version, how many configurations of each type are saved and how many post types and taxonomies are registered, and the PHP and WordPress versions. A quick way to see what the site currently holds.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array();
	}

	/**
	 * Run the tool.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function run( array $input ): array|WP_Error {
		return $this->dispatch( 'GET', 'health-check' );
	}
}
