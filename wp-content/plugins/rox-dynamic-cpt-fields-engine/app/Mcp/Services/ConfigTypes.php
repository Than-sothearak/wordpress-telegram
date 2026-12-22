<?php
/**
 * MCP Config Types
 *
 * The configuration types the generic MCP tools work on, and the REST base each
 * one is served from. Pro adds its own types through the
 * `rdcfe_mcp_config_types` filter instead of shipping new CRUD tools.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Services;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ConfigTypes
 */
class ConfigTypes {

	/**
	 * All registered types, keyed by type slug.
	 *
	 * @return array<string, array{label: string, rest_base: string, heading?: string}>
	 */
	public static function all(): array {
		$types = array(
			'post_type'    => array(
				'label'     => __( 'Post type', 'rox-dynamic-cpt-fields-engine' ),
				'rest_base' => 'post-types',
			),
			'taxonomy'     => array(
				'label'     => __( 'Taxonomy', 'rox-dynamic-cpt-fields-engine' ),
				'rest_base' => 'taxonomies',
			),
			'field_group'  => array(
				'label'     => __( 'Field group', 'rox-dynamic-cpt-fields-engine' ),
				'rest_base' => 'field-groups',
				'heading'   => 'title',
			),
			'options_page' => array(
				'label'     => __( 'Options page', 'rox-dynamic-cpt-fields-engine' ),
				'rest_base' => 'options-pages',
				'heading'   => 'page_title',
			),
		);

		/**
		 * Filters the configuration types the MCP tools can work on.
		 *
		 * Each entry is keyed by the config type and needs a `label` and the
		 * `rest_base` of its REST endpoint under `rdcfe/v1`. Entries without
		 * both (or with an empty label) are dropped. Optional `heading`: the data key that holds the name
		 * shown on screen (field group `title`, options page `page_title`); the
		 * MCP tools fill it from the title on create and move it with a new title.
		 *
		 * @since 1.3.0
		 *
		 * @param array<string, array{label: string, rest_base: string, heading?: string}> $types Registered types.
		 */
		$filtered = apply_filters( 'rdcfe_mcp_config_types', $types );

		$clean = array();

		foreach ( (array) $filtered as $slug => $type ) {
			if (
				is_string( $slug ) && '' !== $slug
				&& is_array( $type )
				&& isset( $type['label'], $type['rest_base'] )
				&& is_string( $type['label'] )
				&& '' !== trim( $type['label'] )
				&& is_string( $type['rest_base'] )
				&& '' !== $type['rest_base']
			) {
				$clean[ $slug ] = array(
					'label'     => $type['label'],
					'rest_base' => $type['rest_base'],
				);

				if ( isset( $type['heading'] ) && is_string( $type['heading'] ) && '' !== $type['heading'] ) {
					$clean[ $slug ]['heading'] = $type['heading'];
				}
			}
		}

		return $clean;
	}

	/**
	 * The registered types in words, for tool texts: "post type, taxonomy, field group or options page".
	 *
	 * Built from the registry, so a type Pro adds is named too. Made from the type keys,
	 * not the translated labels: the tool texts it goes into are English for the AI
	 * client, whatever the site language.
	 *
	 * @param string $last Word before the last type ("or", "and").
	 * @return string
	 */
	public static function label_list( string $last = 'or' ): string {
		$labels = array_map(
			static fn( string $type ): string => str_replace( '_', ' ', $type ),
			self::slugs()
		);

		if ( count( $labels ) < 2 ) {
			return implode( '', $labels );
		}

		$final = array_pop( $labels );

		return implode( ', ', $labels ) . ' ' . $last . ' ' . $final;
	}

	/**
	 * Type slugs, for the `type` enum of the tools.
	 *
	 * @return array<int, string>
	 */
	public static function slugs(): array {
		return array_keys( self::all() );
	}

	/**
	 * Whether a type is registered.
	 *
	 * @param string $type Type slug.
	 * @return bool
	 */
	public static function has( string $type ): bool {
		return array_key_exists( $type, self::all() );
	}

	/**
	 * One type's definition.
	 *
	 * @param string $type Type slug.
	 * @return array{label: string, rest_base: string, heading?: string}|null
	 */
	public static function get( string $type ): ?array {
		return self::all()[ $type ] ?? null;
	}

	/**
	 * The data key that holds a type's on-screen name, for example `page_title`.
	 *
	 * @param string $type Type slug.
	 * @return string|null Null when the type shows its title.
	 */
	public static function heading( string $type ): ?string {
		return self::get( $type )['heading'] ?? null;
	}

	/**
	 * REST base of a type, for example `post-types`.
	 *
	 * @param string $type Type slug.
	 * @return string|null Null for an unknown type.
	 */
	public static function rest_base( string $type ): ?string {
		return self::get( $type )['rest_base'] ?? null;
	}
}
