<?php
/**
 * MCP Tool: get-config
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Config;

use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GetConfig
 */
class GetConfig extends AbstractConfigAbility {

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'get-config';

	/**
	 * A saved configuration is returned exactly as stored.
	 *
	 * @var bool
	 */
	protected bool $redact_output = false;

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Get a configuration', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Returns one saved configuration with its full data: id, title, slug, status, the data object (every setting, and the fields) and when it was created and last changed. Give the id, or the slug if you do not have it (list-configs shows both). Use this before changing a configuration, so you work from what is saved.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array( 'type' => $this->type_property() ) + $this->identifier_properties();
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'type' );
	}

	/**
	 * Run the tool.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function run( array $input ): array|WP_Error {
		$base = $this->rest_base( $input );

		if ( is_wp_error( $base ) ) {
			return $base;
		}

		$id = $this->resolve_id( $input );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		return $this->dispatch( 'GET', $base . '/' . $id );
	}
}
