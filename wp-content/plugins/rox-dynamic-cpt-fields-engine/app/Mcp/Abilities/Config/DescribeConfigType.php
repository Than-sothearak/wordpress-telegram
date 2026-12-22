<?php
/**
 * MCP Tool: describe-config-type
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Config;

use RDCFE\Mcp\Services\ConfigSchema;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class DescribeConfigType
 */
class DescribeConfigType extends AbstractConfigAbility {

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'describe-config-type';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Describe a configuration type', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Explains what the data of one configuration type may contain: the required keys, every accepted key with its type, allowed values and default, older keys that are still accepted, notes and a small example. Call this before creating or changing a configuration, because the data object has many keys and an unknown key is not accepted.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array(
			'type' => $this->type_property(),
		);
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

		$description = ConfigSchema::describe( (string) $input['type'] );

		if ( null === $description ) {
			return new WP_Error(
				'rdcfe_mcp_no_schema',
				__( 'This type has no description yet.', 'rox-dynamic-cpt-fields-engine' )
			);
		}

		return $description;
	}
}
