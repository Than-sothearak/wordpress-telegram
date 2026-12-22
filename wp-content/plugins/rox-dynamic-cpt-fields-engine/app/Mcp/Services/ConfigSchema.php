<?php
/**
 * MCP Config Schema
 *
 * The keys a configuration's `data` may hold, per type. It is the one source of
 * truth for two things: `describe-config-type` (what an AI client may send) and,
 * with the write tools, the rejection of unknown keys. `Validator` checks the
 * values of known keys but does not reject unknown ones, so a typo such as
 * `hasarchive` would otherwise be saved and silently do nothing.
 *
 * Pro adds keys and whole types through the `rdcfe_mcp_config_schemas` filter.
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
 * Class ConfigSchema
 */
class ConfigSchema {

	/**
	 * Schemas of every known type, keyed by type slug.
	 *
	 * Each schema holds `required` (keys), `keys` (key => definition), `notes`
	 * and `example`. A key definition holds a `type` and a `description`, and
	 * optionally an `enum`, a `default` and `legacy` (accepted, but old).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		$schemas = array(
			'post_type'    => self::post_type(),
			'taxonomy'     => self::taxonomy(),
			'field_group'  => self::field_group(),
			'options_page' => self::options_page(),
		);

		/**
		 * Filters the key schemas of the configuration types.
		 *
		 * @since 1.3.0
		 *
		 * @param array<string, array<string, mixed>> $schemas Schemas keyed by type slug.
		 */
		$filtered = apply_filters( 'rdcfe_mcp_config_schemas', $schemas );

		return is_array( $filtered ) ? $filtered : $schemas;
	}

	/**
	 * One type's schema.
	 *
	 * @param string $type Type slug.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $type ): ?array {
		$schema = self::all()[ $type ] ?? null;

		return is_array( $schema ) && isset( $schema['keys'] ) && is_array( $schema['keys'] ) ? $schema : null;
	}

	/**
	 * Names of the keys a type accepts.
	 *
	 * @param string $type Type slug.
	 * @return array<int, string> Empty for an unknown type.
	 */
	public static function key_names( string $type ): array {
		$schema = self::get( $type );

		return null === $schema ? array() : array_map( 'strval', array_keys( $schema['keys'] ) );
	}

	/**
	 * Keys in a payload that the type does not accept, each with a close match when there is one.
	 *
	 * @param string               $type Type slug.
	 * @param array<string, mixed> $data Configuration data.
	 * @return array<string, string|null> Unknown key => suggested key (or null).
	 */
	public static function unknown_keys( string $type, array $data ): array {
		$allowed = self::key_names( $type );
		$unknown = array();

		foreach ( array_keys( $data ) as $key ) {
			$key = (string) $key;

			if ( in_array( $key, $allowed, true ) ) {
				continue;
			}

			$unknown[ $key ] = self::closest( $key, $allowed );
		}

		return $unknown;
	}

	/**
	 * The description handed to an AI client by `describe-config-type`.
	 *
	 * @param string $type Type slug.
	 * @return array<string, mixed>|null Null for an unknown type.
	 */
	public static function describe( string $type ): ?array {
		$schema = self::get( $type );

		if ( null === $schema ) {
			return null;
		}

		$keys   = array();
		$legacy = array();

		foreach ( $schema['keys'] as $name => $definition ) {
			$entry = array( 'key' => (string) $name ) + (array) $definition;

			if ( ! empty( $definition['legacy'] ) ) {
				unset( $entry['legacy'] );
				$legacy[] = $entry;
			} else {
				$keys[] = $entry;
			}
		}

		return array(
			'type'        => $type,
			'label'       => ConfigTypes::get( $type )['label'] ?? $type,
			'required'    => array_values( (array) ( $schema['required'] ?? array() ) ),
			'keys'        => $keys,
			'legacy_keys' => $legacy,
			'notes'       => (string) ( $schema['notes'] ?? '' ),
			'example'     => $schema['example'] ?? new \stdClass(),
		);
	}

	/**
	 * The allowed key nearest to a mistyped one.
	 *
	 * @param string             $key     Mistyped key.
	 * @param array<int, string> $allowed Allowed keys.
	 * @return string|null Null when nothing is close enough to be a likely typo.
	 */
	private static function closest( string $key, array $allowed ): ?string {
		$best      = null;
		$best_dist = PHP_INT_MAX;

		foreach ( $allowed as $candidate ) {
			$distance = levenshtein( $key, $candidate );

			if ( $distance < $best_dist ) {
				$best      = $candidate;
				$best_dist = $distance;
			}
		}

		// One edit per three characters of the key, at least two (so two swapped letters,
		// "lable" for "label", still count as a typo) and never more than three.
		return null !== $best && $best_dist <= min( 3, max( 2, intdiv( strlen( $key ), 3 ) ) ) ? $best : null;
	}

	/**
	 * Post type schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function post_type(): array {
		$bool = static function ( string $description, ?bool $default = null ): array {
			$definition = array(
				'type'        => 'boolean',
				'description' => $description,
			);

			// Only a default the registrar really applies is stated.
			if ( null !== $default ) {
				$definition['default'] = $default;
			}

			return $definition;
		};

		return array(
			'required' => array( 'slug', 'label' ),
			'keys'     => array(
				'slug'                => array(
					'type'        => 'string',
					'description' => 'Post type key. Lowercase letters, numbers and underscores, up to 20 characters, and not a name WordPress reserves.',
				),
				'label'               => array(
					'type'        => 'string',
					'description' => 'Plural name shown in the admin menu, for example "Books".',
				),
				'singular_label'      => array(
					'type'        => 'string',
					'description' => 'Singular name, for example "Book".',
				),
				'description'         => array(
					'type'        => 'string',
					'description' => 'Short description of the post type.',
				),
				'public'              => $bool( 'Whether the post type is visible on the front end and in the admin.', true ),
				'hierarchical'        => $bool( 'Whether posts can have parents, like pages.', false ),
				'has_archive'         => $bool( 'Whether the post type has an archive page.', true ),
				'show_in_rest'        => $bool( 'Whether it is exposed in the REST API and the block editor.', true ),
				'show_ui'             => $bool( 'Whether the admin screens are shown.', true ),
				'show_in_menu'        => $bool( 'Whether it appears in the admin menu.', true ),
				'show_in_nav_menus'   => $bool( 'Whether it can be added to navigation menus.' ),
				'show_in_admin_bar'   => $bool( 'Whether it appears in the admin bar "New" menu.' ),
				'exclude_from_search' => $bool( 'Whether it is left out of front-end search results.', false ),
				'publicly_queryable'  => $bool( 'Whether it can be queried on the front end. Follows `public` when unset.' ),
				'can_export'          => $bool( 'Whether it can be exported with the WordPress exporter.' ),
				'map_meta_cap'        => $bool( 'Whether to map meta capabilities for this post type.', true ),
				'query_var'           => $bool( 'Whether the post type key works as a URL query variable.', true ),
				'rewrite'             => array(
					'type'        => 'boolean|object',
					'description' => 'Pretty permalinks: true, false, or a rewrite settings object.',
				),
				'rewrite_slug'        => array(
					'type'        => 'string',
					'description' => 'URL base used in permalinks. Empty means the post type key.',
				),
				'rewrite_with_front'  => $bool( 'Whether permalinks keep the front base set in Settings > Permalinks.', true ),
				'rewrite_feeds'       => $bool( 'Whether the post type has feeds. Follows `has_archive` when unset.' ),
				'rewrite_pages'       => $bool( 'Whether archive URLs support pagination.' ),
				'delete_with_user'    => $bool( 'Whether posts are deleted when their author is deleted.' ),
				'supports'            => array(
					'type'        => 'array<string>',
					'description' => 'Editor features: title, editor, author, thumbnail, excerpt, trackbacks, custom-fields, comments, revisions, page-attributes, post-formats.',
					'default'     => array( 'title', 'editor', 'thumbnail' ),
				),
				'menu_icon'           => array(
					'type'        => 'string',
					'description' => 'Dashicon class such as "dashicons-book", or an icon URL.',
					'default'     => 'dashicons-admin-post',
				),
				'menu_position'       => array(
					'type'        => 'integer',
					'description' => 'Position in the admin menu (5 is below Posts, 20 below Pages, 25 below Comments).',
				),
				'capability_type'     => array(
					'type'        => 'string|array<string>',
					'description' => 'Capability base: a string such as "post", or [singular, plural].',
					'default'     => 'post',
				),
				'rest_base'           => array(
					'type'        => 'string',
					'description' => 'REST API route base. Letters, numbers, underscores and hyphens.',
				),
				'labels'              => array(
					'type'        => 'object',
					'description' => 'Overrides for the interface labels (new_item, all_items, ...), keyed by WordPress label name.',
				),
				'admin_columns'       => array(
					'type'        => 'array',
					'description' => 'Extra columns for the admin list table. A Pro feature; ignored without Pro.',
				),
				'admin_filters'       => array(
					'type'        => 'array',
					'description' => 'Filters for the admin list table. A Pro feature; ignored without Pro.',
				),
				'taxonomies'          => array(
					'type'        => 'array<string>',
					'description' => 'Taxonomy keys to attach to this post type.',
				),
				'meta_fields'         => array(
					'type'        => 'array<object>',
					'description' => 'Custom fields attached to this post type directly. Each item is a field (see the field notes). A field group with a location rule is the usual alternative.',
				),
				'plural'              => array(
					'type'        => 'string',
					'description' => 'Older name for label.',
					'legacy'      => true,
				),
				'singular'            => array(
					'type'        => 'string',
					'description' => 'Older name for singular_label.',
					'legacy'      => true,
				),
			),
			'notes'    => 'Create with `title` (shown in the plugin) and `data` holding these keys. Only `slug` and `label` are required; a key left out uses the default shown, or the WordPress default when none is shown. Changing `slug` later does not move existing posts: they keep the old post type.',
			'example'  => array(
				'slug'           => 'book',
				'label'          => 'Books',
				'singular_label' => 'Book',
				'public'         => true,
				'has_archive'    => true,
				'show_in_rest'   => true,
				'supports'       => array( 'title', 'editor', 'thumbnail' ),
				'menu_icon'      => 'dashicons-book',
			),
		);
	}

	/**
	 * Taxonomy schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function taxonomy(): array {
		$bool = static function ( string $description, ?bool $default = null ): array {
			$definition = array(
				'type'        => 'boolean',
				'description' => $description,
			);

			// Only a default the registrar really applies is stated.
			if ( null !== $default ) {
				$definition['default'] = $default;
			}

			return $definition;
		};

		return array(
			'required' => array( 'slug', 'label', 'post_types' ),
			'keys'     => array(
				'slug'               => array(
					'type'        => 'string',
					'description' => 'Taxonomy key. Lowercase letters, numbers and underscores, up to 32 characters, and not a name WordPress reserves.',
				),
				'label'              => array(
					'type'        => 'string',
					'description' => 'Plural name, for example "Genres".',
				),
				'singular_label'     => array(
					'type'        => 'string',
					'description' => 'Singular name, for example "Genre".',
				),
				'description'        => array(
					'type'        => 'string',
					'description' => 'Short description of the taxonomy.',
				),
				'post_types'         => array(
					'type'        => 'array<string>',
					'description' => 'Post type keys the taxonomy applies to. At least one.',
				),
				'public'             => $bool( 'Whether the taxonomy is visible on the front end and in the admin.', true ),
				'hierarchical'       => $bool( 'Whether terms can have parents (like categories) or not (like tags).', true ),
				'show_in_rest'       => $bool( 'Whether it is exposed in the REST API and the block editor.', true ),
				'show_admin_column'  => $bool( 'Whether it gets a column in the post list table.', true ),
				'show_tagcloud'      => $bool( 'Whether it can be used in the tag cloud widget.', true ),
				'publicly_queryable' => $bool( 'Whether it can be queried on the front end. Follows `public` when unset.' ),
				'show_ui'            => $bool( 'Whether the admin screens are shown.', true ),
				'show_in_menu'       => $bool( 'Whether it appears in the admin menu. Follows `show_ui` when unset.' ),
				'show_in_nav_menus'  => $bool( 'Whether it can be added to navigation menus.', true ),
				'show_in_quick_edit' => $bool( 'Whether it appears in Quick Edit.', true ),
				'rewrite'            => array(
					'type'        => 'boolean|object',
					'description' => 'Pretty permalinks: true, false, or a rewrite settings object.',
				),
				'rewrite_slug'       => array(
					'type'        => 'string',
					'description' => 'URL base used in permalinks. Empty means the taxonomy key.',
				),
				'query_var'          => $bool( 'Whether the taxonomy key works as a URL query variable.', true ),
				'rewrite_with_front' => $bool( 'Whether permalinks keep the front base set in Settings > Permalinks.' ),
				'rest_base'          => array(
					'type'        => 'string',
					'description' => 'REST API route base.',
				),
				'default_term'       => array(
					'type'        => 'string|object',
					'description' => 'Term assigned to posts that have none: a name, or an object with name, slug and description.',
				),
				'labels'             => array(
					'type'        => 'object',
					'description' => 'Overrides for the interface labels (all_items, add_new_item, ...), keyed by WordPress label name.',
				),
				'meta_fields'        => array(
					'type'        => 'array<object>',
					'description' => 'Custom fields on each term. Each item is a field.',
				),
				'plural'             => array(
					'type'        => 'string',
					'description' => 'Older name for label.',
					'legacy'      => true,
				),
				'plural_label'       => array(
					'type'        => 'string',
					'description' => 'Older name for label.',
					'legacy'      => true,
				),
				'title'              => array(
					'type'        => 'string',
					'description' => 'Older name for label.',
					'legacy'      => true,
				),
				'singular'           => array(
					'type'        => 'string',
					'description' => 'Older name for singular_label.',
					'legacy'      => true,
				),
				'object_type'        => array(
					'type'        => 'array<string>',
					'description' => 'Older name for post_types.',
					'legacy'      => true,
				),
			),
			'notes'    => 'Create with `title` and `data` holding these keys. `slug`, `label` and at least one entry in `post_types` are required.',
			'example'  => array(
				'slug'         => 'genre',
				'label'        => 'Genres',
				'post_types'   => array( 'book' ),
				'hierarchical' => true,
				'show_in_rest' => true,
			),
		);
	}

	/**
	 * Field group schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function field_group(): array {
		return array(
			'required' => array( 'title', 'location' ),
			'keys'     => array(
				'title'                 => array(
					'type'        => 'string',
					'description' => 'Name of the field group.',
				),
				'description'           => array(
					'type'        => 'string',
					'description' => 'Short description, for admins.',
				),
				'location'              => array(
					'type'        => 'array<array<object>>',
					'description' => 'Where the group shows. A list of OR-ed rule groups; each is a list of AND-ed rules shaped {"param": "post_type", "operator": "==", "value": "book"}. Must not be empty.',
				),
				'fields'                => array(
					'type'        => 'array<object>',
					'description' => 'The fields. Each item needs a type (see list-field-types), a name (the meta key) and a label. Common keys: id, name, label, type, description, placeholder, default_value, required, field_width, show_in_rest (true makes the saved values public at /wp-json for posts anyone can read; leave it out unless asked), conditional_logic, options (choice fields), return_format. Further keys depend on the field type.',
				),
				'position'              => array(
					'type'        => 'string',
					'description' => 'Where the box sits on the edit screen: normal (main column) or side (sidebar). acf_after_title is accepted for compatibility but shown as normal.',
					'enum'        => array( 'normal', 'side' ),
					'default'     => 'normal',
				),
				'style'                 => array(
					'type'        => 'string',
					'description' => 'Box style.',
					'enum'        => array( 'default', 'seamless' ),
					'default'     => 'default',
				),
				'label_placement'       => array(
					'type'        => 'string',
					'description' => 'Where field labels go, for example "top" or "left".',
					'default'     => 'top',
				),
				'instruction_placement' => array(
					'type'        => 'string',
					'description' => 'Where field instructions go, for example "field" (under the field) or "label".',
					'default'     => 'field',
				),
				'active'                => array(
					'type'        => 'boolean',
					'description' => 'Whether the group is in use.',
					'default'     => true,
				),
				'match_priority'        => array(
					'type'        => 'integer',
					'description' => 'Order when several groups match the same screen, 0 to 100. Higher shows first (above the others); equal values keep their saved order.',
					'default'     => 10,
					'minimum'     => 0,
					'maximum'     => 100,
				),
				'slug'                  => array(
					'type'        => 'string',
					'description' => 'Key of this field group. Defaults to a slug made from the title; the plugin stores it here when the group is created.',
				),
			),
			'notes'    => 'Create with `title` and `data` holding these keys. `title` and a non-empty `location` are required. The fields live in `fields` (post types and taxonomies use `meta_fields` instead). An empty `fields` list is allowed.',
			'example'  => array(
				'title'    => 'Book details',
				'location' => array(
					array(
						array(
							'param'    => 'post_type',
							'operator' => '==',
							'value'    => 'book',
						),
					),
				),
				'fields'   => array(
					array(
						'type'  => 'text',
						'name'  => 'isbn',
						'label' => 'ISBN',
					),
				),
			),
		);
	}

	/**
	 * Options page schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function options_page(): array {
		return array(
			'required' => array( 'page_title', 'menu_slug' ),
			'keys'     => array(
				'page_title'     => array(
					'type'        => 'string',
					'description' => 'Heading of the options page.',
				),
				'menu_title'     => array(
					'type'        => 'string',
					'description' => 'Name in the admin menu. Defaults to the page title.',
				),
				'menu_slug'      => array(
					'type'        => 'string',
					'description' => 'URL key of the page. Lowercase letters, numbers and hyphens, up to 32 characters.',
				),
				'capability'     => array(
					'type'        => 'string',
					'description' => 'Capability needed to open the page, for example "manage_options".',
					'default'     => 'manage_options',
				),
				'position'       => array(
					'type'        => 'integer',
					'description' => 'Position in the admin menu.',
				),
				'icon_url'       => array(
					'type'        => 'string',
					'description' => 'Dashicon class such as "dashicons-admin-generic", or an icon URL.',
				),
				'parent_slug'    => array(
					'type'        => 'string',
					'description' => 'Menu slug of a parent page, to make this a sub-page. Empty for a top-level page.',
				),
				'redirect'       => array(
					'type'        => 'boolean',
					'description' => 'For a parent page: whether the menu item goes straight to its first sub-page.',
					'default'     => true,
				),
				'meta_fields'    => array(
					'type'        => 'array<object>',
					'description' => 'The fields on the page. Each item is a field.',
				),
				'description'    => array(
					'type'        => 'string',
					'description' => 'Short description shown on the page.',
				),
				'labels'         => array(
					'type'        => 'object',
					'description' => 'Interface texts: update_button and updated_message.',
				),
				'storage'        => array(
					'type'        => 'string',
					'description' => 'Where values are saved.',
					'enum'        => array( 'options', 'custom' ),
					'default'     => 'options',
				),
				'custom_storage' => array(
					'type'        => 'string',
					'description' => 'Only with storage "custom": the object the values belong to, as an ID or "type_ID".',
				),
				'autoload'       => array(
					'type'        => 'boolean',
					'description' => 'Whether the saved options are autoloaded.',
					'default'     => false,
				),
				'slug'           => array(
					'type'        => 'string',
					'description' => 'Key of this configuration. Defaults to a slug made from the title.',
				),
			),
			'notes'    => 'Create with `title` and `data` holding these keys. `page_title` and `menu_slug` are required.',
			'example'  => array(
				'page_title' => 'Site settings',
				'menu_slug'  => 'site-settings',
				'capability' => 'manage_options',
				'icon_url'   => 'dashicons-admin-generic',
			),
		);
	}
}
