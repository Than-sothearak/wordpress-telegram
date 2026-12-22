<?php
/**
 * MCP Config Type Input
 *
 * Shared by the read and write tools that work on one configuration type: the
 * `type` input, finding a configuration by id or slug, and slug checks. The
 * lookups that touch storage are separate methods so tests can replace them.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Config;

use RDCFE\Config\ConfigRepository;
use RDCFE\Mcp\Services\ConfigTypes;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trait ConfigTypeInput
 */
trait ConfigTypeInput {

	/**
	 * The `type` input property, listing the types that exist right now (Pro adds its own).
	 *
	 * @return array<string, mixed>
	 */
	protected function type_property(): array {
		return array(
			'type'        => 'string',
			'enum'        => ConfigTypes::slugs(),
			'description' => 'Configuration type: one of the enum values. describe-config-type explains each one.',
		);
	}

	/**
	 * The `id` and `slug` input properties that pick one configuration.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function identifier_properties(): array {
		return array(
			'id'   => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'Configuration id.',
			),
			'slug' => array(
				'type'        => 'string',
				'description' => 'Configuration slug. Used when no id is given.',
			),
		);
	}

	/**
	 * The REST base of the requested type.
	 *
	 * @param array<string, mixed> $input Tool input.
	 * @return string|WP_Error
	 */
	protected function rest_base( array $input ): string|WP_Error {
		$base = ConfigTypes::rest_base( (string) ( $input['type'] ?? '' ) );

		if ( null === $base ) {
			return new WP_Error(
				'rdcfe_mcp_unknown_type',
				sprintf(
					/* translators: %s: comma separated list of config types */
					__( 'Unknown type. Use one of: %s.', 'rox-dynamic-cpt-fields-engine' ),
					implode( ', ', ConfigTypes::slugs() )
				)
			);
		}

		return $base;
	}

	/**
	 * The id the input points at: `id`, or the configuration with `slug`.
	 *
	 * @param array<string, mixed> $input Tool input.
	 * @return int|WP_Error
	 */
	protected function resolve_id( array $input ): int|WP_Error {
		$id = (int) ( $input['id'] ?? 0 );

		if ( $id > 0 ) {
			return $id;
		}

		$slug = trim( (string) ( $input['slug'] ?? '' ) );

		if ( '' === $slug ) {
			return new WP_Error(
				'rdcfe_mcp_missing_identifier',
				__( 'Give either id or slug.', 'rox-dynamic-cpt-fields-engine' )
			);
		}

		$found = $this->find_id_by_slug( (string) ( $input['type'] ?? '' ), $slug );

		if ( null === $found ) {
			return new WP_Error(
				'rdcfe_mcp_not_found',
				sprintf(
					/* translators: %s: slug */
					__( 'No configuration with the slug "%s" of this type. Use list-configs to see what exists.', 'rox-dynamic-cpt-fields-engine' ),
					$slug
				)
			);
		}

		return $found;
	}

	/**
	 * Id of the configuration with this slug.
	 *
	 * @param string $type Config type.
	 * @param string $slug Slug.
	 * @return int|null
	 */
	protected function find_id_by_slug( string $type, string $slug ): ?int {
		$found = $this->existing_by_slug( $type, $slug );

		return null === $found ? null : (int) $found['id'];
	}

	/**
	 * The saved configuration with this slug.
	 *
	 * @param string $type Config type.
	 * @param string $slug Slug.
	 * @return array<string, mixed>|null
	 */
	protected function existing_by_slug( string $type, string $slug ): ?array {
		return ( new ConfigRepository() )->get_by_slug( $type, $slug );
	}

	/**
	 * Whether another configuration of the type already uses the slug, so a preview
	 * refuses what saving would refuse.
	 *
	 * @param string   $type       Config type.
	 * @param string   $slug       Slug.
	 * @param int|null $exclude_id Configuration that may keep its own slug.
	 * @return bool
	 */
	protected function slug_taken( string $type, string $slug, ?int $exclude_id = null ): bool {
		return ( new ConfigRepository() )->slug_exists( $type, $slug, $exclude_id );
	}

	/**
	 * The slug of a stored configuration, see ConfigRepository::registered_slug().
	 *
	 * @param array<string, mixed> $stored Configuration as the REST route returns it.
	 * @return string
	 */
	protected static function registered_slug( array $stored ): string {
		return ConfigRepository::registered_slug( $stored );
	}
}
