<?php
/**
 * MCP Bootstrap
 *
 * Holds the list of tools and registers them with the WordPress Abilities API
 * (WordPress 6.9 and later) while that switch is on.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp;

use RDCFE\Mcp\Abilities\AbstractAbility;
use RDCFE\Mcp\Services\ConfigTypes;
use RDCFE\Mcp\Services\McpSettings;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class McpBootstrap
 */
class McpBootstrap {

	/**
	 * Tool objects, built once per request.
	 *
	 * @var array<int, AbstractAbility>|null
	 */
	private static ?array $abilities = null;

	/**
	 * Hook into the Abilities API.
	 *
	 * Both hooks are added unconditionally and check the switch when they run:
	 * the Abilities API may load after this plugin, and the switch can change.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Every tool, whatever the switches say.
	 *
	 * @return array<int, AbstractAbility>
	 */
	public static function abilities(): array {
		if ( null === self::$abilities ) {
			/**
			 * Filters the MCP tools. Pro and other add-ons append their own here.
			 *
			 * @since 1.3.0
			 *
			 * @param array<int, AbstractAbility> $abilities Tool objects.
			 */
			$list = apply_filters(
				'rdcfe_mcp_abilities',
				array(
					new Abilities\Config\ListConfigs(),
					new Abilities\Config\GetConfig(),
					new Abilities\Config\DescribeConfigType(),
					new Abilities\System\ListFieldTypes(),
					new Abilities\System\GetHealth(),
					new Abilities\Config\CreateConfig(),
					new Abilities\Config\UpdateConfig(),
					new Abilities\Config\SetConfigStatus(),
					new Abilities\Config\DeleteConfig(),
					new Abilities\Content\ListPosts(),
					new Abilities\Content\GetPost(),
					new Abilities\Content\CreatePost(),
					new Abilities\Content\UpdatePost(),
					new Abilities\Content\CreatePosts(),
					new Abilities\Content\UpdatePosts(),
					new Abilities\Content\TrashPost(),
					new Abilities\Content\ListRevisions(),
					new Abilities\Content\RestoreRevision(),
					new Abilities\Content\ListTerms(),
					new Abilities\Content\GetTerm(),
					new Abilities\Content\CreateTerm(),
					new Abilities\Content\UpdateTerm(),
					new Abilities\Content\GetOptions(),
					new Abilities\Content\UpdateOptions(),
					new Abilities\Content\ImportMedia(),
				)
			);

			self::$abilities = array_values(
				array_filter(
					(array) $list,
					static function ( $ability ): bool {
						return $ability instanceof AbstractAbility;
					}
				)
			);
		}

		return self::$abilities;
	}

	/**
	 * Forget the built list (tests, or a filter added late).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$abilities = null;
	}

	/**
	 * Register the ability category. Must run before any ability that uses it:
	 * an ability with an unregistered category is dropped without an error.
	 *
	 * @return void
	 */
	public function register_category(): void {
		if ( ! McpSettings::is_on( 'mcp_abilities_api_enable' ) || ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			AbstractAbility::CATEGORY,
			array(
				'label'       => __( 'Dynamic Fields Engine', 'rox-dynamic-cpt-fields-engine' ),
				/* translators: %s: configuration type keys, for example "post_type, taxonomy, field_group, options_page". */
				'description' => sprintf( __( 'Manage configurations of these types: %s; and, when allowed, the posts of the post types it manages.', 'rox-dynamic-cpt-fields-engine' ), implode( ', ', ConfigTypes::slugs() ) ),
			)
		);
	}

	/**
	 * Register only the tools the switches allow, so the others stay invisible.
	 *
	 * @return void
	 */
	public function register_abilities(): void {
		if ( ! McpSettings::is_on( 'mcp_abilities_api_enable' ) || ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		foreach ( self::abilities() as $ability ) {
			if ( $ability->is_enabled( AbstractAbility::CHANNEL_ABILITIES ) ) {
				wp_register_ability( $ability->id(), $ability->definition() );
			}
		}
	}
}
