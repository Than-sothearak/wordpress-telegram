<?php
/**
 * MCP Abstract Config Write Ability
 *
 * Base of the write tools that work on one configuration type. The impact
 * lookups are methods here so tests can replace them.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Config;

use RDCFE\Mcp\Abilities\AbstractWriteAbility;
use RDCFE\Mcp\Services\ConfigImpact;
use RDCFE\Mcp\Services\ConfigTypes;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AbstractConfigWriteAbility
 */
abstract class AbstractConfigWriteAbility extends AbstractWriteAbility {

	use ConfigTypeInput;

	/**
	 * Readable name of a type, for example "Post type".
	 *
	 * @param string $type Config type.
	 * @return string
	 */
	protected function type_label( string $type ): string {
		return ConfigTypes::get( $type )['label'] ?? $type;
	}

	/**
	 * Impact of creating a configuration.
	 *
	 * @param string               $type   Config type.
	 * @param string               $slug   Slug.
	 * @param array<string, mixed> $data   Data.
	 * @param string               $status publish or draft.
	 * @return array<int, string>
	 */
	protected function impact_create( string $type, string $slug, array $data, string $status = 'publish' ): array {
		return ConfigImpact::create( $type, $slug, $data, array( 'status' => $status ) );
	}

	/**
	 * Impact of a status change.
	 *
	 * @param string               $type   Config type.
	 * @param string               $slug   Slug.
	 * @param array<string, mixed> $data   Data.
	 * @param string               $status New status.
	 * @param int                  $id     Configuration id.
	 * @return array<int, string>
	 */
	protected function impact_status( string $type, string $slug, array $data, string $status, int $id = 0 ): array {
		return ConfigImpact::status( $type, $slug, $data, $status, array( 'id' => $id ) );
	}

	/**
	 * Impact of deleting a configuration.
	 *
	 * @param string               $type Config type.
	 * @param string               $slug Slug.
	 * @param array<string, mixed> $data Data.
	 * @param int                  $id   Configuration id.
	 * @return array<int, string>
	 */
	protected function impact_delete( string $type, string $slug, array $data, int $id = 0 ): array {
		return ConfigImpact::delete( $type, $slug, $data, array( 'id' => $id ) );
	}

	/**
	 * Impact of a slug change.
	 *
	 * @param string $type     Config type.
	 * @param string $old_slug Current slug.
	 * @param string $new_slug New slug.
	 * @param int    $id       Configuration id.
	 * @return array<int, string>
	 */
	protected function impact_slug_change( string $type, string $old_slug, string $new_slug, int $id = 0 ): array {
		return ConfigImpact::slug_change( $type, $old_slug, $new_slug, array( 'id' => $id ) );
	}
}
