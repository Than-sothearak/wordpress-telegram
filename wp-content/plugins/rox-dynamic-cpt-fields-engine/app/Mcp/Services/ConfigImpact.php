<?php
/**
 * MCP Config Impact
 *
 * Plain sentences about what a change to a configuration does beyond the
 * configuration itself: posts or terms that stay behind, field groups that
 * point at a post type. Shown in the preview so the user can decide.
 *
 * It only reads.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Services;

use RDCFE\Config\ConfigRepository;
use RDCFE\Fields\LocationMatcher;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ConfigImpact
 */
class ConfigImpact {

	/**
	 * What creating a configuration does.
	 *
	 * @param string               $type    Config type.
	 * @param string               $slug    Slug it will get.
	 * @param array<string, mixed> $data    Its data.
	 * @param array<string, mixed> $context `status` (publish or draft) it is created with.
	 * @return array<int, string>
	 */
	public static function create( string $type, string $slug, array $data, array $context = array() ): array {
		$context += array( 'status' => 'publish' );
		$own      = 'draft' === $context['status']
			? self::own_create_draft( $type )
			: self::own_create( $type, $slug, $data );

		return self::filtered( $own, 'create', $type, $slug, $data, $context );
	}

	/**
	 * The plugin's own line for a configuration created as a draft: its types register nothing.
	 *
	 * A type the plugin does not know may still do something on a draft (a Pro listing
	 * creates its linked page whatever the status), so it gets no line here; its owner
	 * adds its own through the filter.
	 *
	 * @param string $type Config type.
	 * @return array<int, string>
	 */
	private static function own_create_draft( string $type ): array {
		return in_array( $type, array( 'post_type', 'taxonomy', 'field_group', 'options_page' ), true )
			? array( 'Saved as draft: nothing is registered until it is enabled.' )
			: array();
	}

	/**
	 * The plugin's own lines for create().
	 *
	 * @param string               $type Config type.
	 * @param string               $slug Slug.
	 * @param array<string, mixed> $data Data.
	 * @return array<int, string>
	 */
	private static function own_create( string $type, string $slug, array $data ): array {
		switch ( $type ) {
			case 'post_type':
				return array( sprintf( 'Registers the post type "%s" (it appears in the admin menu). Permalinks are refreshed.', $slug ) );
			case 'taxonomy':
				$post_types = (array) ( $data['post_types'] ?? $data['object_type'] ?? array() );
				return array( sprintf( 'Registers the taxonomy "%s" on: %s. Permalinks are refreshed.', $slug, implode( ', ', array_map( 'strval', $post_types ) ) ) );
			case 'field_group':
				return array( 'Shows its fields on: ' . self::describe_location( (array) ( $data['location'] ?? array() ) ) . '.' );
			case 'options_page':
				return array( sprintf( 'Adds the admin page "%s".', (string) ( $data['menu_slug'] ?? $slug ) ) );
			default:
				return array();
		}
	}

	/**
	 * What disabling (draft) or enabling (publish) a configuration does.
	 *
	 * @param string               $type    Config type.
	 * @param string               $slug    Slug.
	 * @param array<string, mixed> $data    Its data.
	 * @param string               $status  New status.
	 * @param array<string, mixed> $context `id` of the configuration.
	 * @return array<int, string>
	 */
	public static function status( string $type, string $slug, array $data, string $status, array $context = array() ): array {
		return self::filtered( self::own_status( $type, $slug, $data, $status ), 'status', $type, $slug, $data, array( 'status' => $status ) + $context );
	}

	/**
	 * The plugin's own lines for status().
	 *
	 * @param string               $type   Config type.
	 * @param string               $slug   Slug.
	 * @param array<string, mixed> $data   Data.
	 * @param string               $status New status.
	 * @return array<int, string>
	 */
	private static function own_status( string $type, string $slug, array $data, string $status ): array {
		$enable = 'publish' === $status;

		switch ( $type ) {
			case 'post_type':
				$count = self::post_count( $slug );
				return array(
					$enable
						? sprintf( 'Registers the post type "%s" again. Its %d saved posts become reachable again.', $slug, $count )
						: sprintf( 'Stops registering the post type "%s". Its %d saved posts stay in the database but cannot be reached in the admin or on the site until it is enabled again.', $slug, $count ),
				);
			case 'taxonomy':
				$count = self::term_count( $slug );
				return array(
					$enable
						? sprintf( 'Registers the taxonomy "%s" again. Its %d terms become reachable again.', $slug, $count )
						: sprintf( 'Stops registering the taxonomy "%s". Its %d terms stay in the database but are not shown until it is enabled again.', $slug, $count ),
				);
			case 'field_group':
				return array(
					$enable
						? 'Its fields show again on: ' . self::describe_location( (array) ( $data['location'] ?? array() ) ) . '.'
						: 'Its fields stop showing on edit screens. Saved values stay in the database.',
				);
			case 'options_page':
				return array(
					$enable
						? 'The admin page appears again.'
						: 'The admin page disappears from the menu. Saved values stay in the database.',
				);
			default:
				return array();
		}
	}

	/**
	 * What deleting a configuration does. Only the configuration goes; content stays.
	 *
	 * @param string               $type    Config type.
	 * @param string               $slug    Slug.
	 * @param array<string, mixed> $data    Its data.
	 * @param array<string, mixed> $context `id` of the configuration.
	 * @return array<int, string>
	 */
	public static function delete( string $type, string $slug, array $data, array $context = array() ): array {
		return self::filtered( self::own_delete( $type, $slug, $data ), 'delete', $type, $slug, $data, $context );
	}

	/**
	 * The plugin's own lines for delete().
	 *
	 * @param string               $type Config type.
	 * @param string               $slug Slug.
	 * @param array<string, mixed> $data Data.
	 * @return array<int, string>
	 */
	private static function own_delete( string $type, string $slug, array $data ): array {
		switch ( $type ) {
			case 'post_type':
				$lines = array(
					sprintf( 'Stops registering the post type "%s". Its %d saved posts stay in the database but can no longer be reached in the admin or on the site.', $slug, self::post_count( $slug ) ),
				);
				$groups = self::field_groups_on_post_type( $slug );
				if ( array() !== $groups ) {
					$lines[] = sprintf( 'These field groups point at "%s" and will show nowhere: %s.', $slug, implode( ', ', $groups ) );
				}
				$taxonomies = self::taxonomies_on_post_type( $slug );
				if ( array() !== $taxonomies ) {
					$lines[] = sprintf( 'These taxonomies list "%s" and keep doing so: %s.', $slug, implode( ', ', $taxonomies ) );
				}
				return $lines;
			case 'taxonomy':
				return array( sprintf( 'Stops registering the taxonomy "%s". Its %d saved terms stay in the database but are no longer shown.', $slug, self::term_count( $slug ) ) );
			case 'field_group':
				return array( 'Its fields stop showing on: ' . self::describe_location( (array) ( $data['location'] ?? array() ) ) . '. Saved field values stay in the database.' );
			case 'options_page':
				return array( sprintf( 'The admin page "%s" disappears. Its saved values stay in the database.', (string) ( $data['menu_slug'] ?? $slug ) ) );
			default:
				return array();
		}
	}

	/**
	 * Lets the owner of a type add or change the impact lines.
	 *
	 * @param array<int, string>   $lines   The plugin's own lines.
	 * @param string               $action  create, status, delete or slug_change.
	 * @param string               $type    Config type.
	 * @param string               $slug    Slug (the current one for slug_change).
	 * @param array<string, mixed> $data    Data (empty for slug_change).
	 * @param array<string, mixed> $context id (not on create), status (create, status), new_slug (slug_change).
	 * @return array<int, string>
	 */
	private static function filtered( array $lines, string $action, string $type, string $slug, array $data, array $context = array() ): array {
		/**
		 * Filters what a preview says a change does beyond the configuration itself.
		 *
		 * Pro uses it for its own types, for example the listings that use a query
		 * that is about to be deleted. Only non-empty strings are kept.
		 *
		 * @since 1.3.0
		 *
		 * @param array<int, string>   $lines   Lines so far (empty for a type the plugin does not know).
		 * @param string               $action  create, status, delete or slug_change.
		 * @param string               $type    Config type.
		 * @param string               $slug    Slug (the current one for slug_change).
		 * @param array<string, mixed> $data    Data (empty for slug_change).
		 * @param array<string, mixed> $context `id` of the configuration (status, delete, slug_change),
		 *                                      `status` publish|draft (create, status), `new_slug` (slug_change).
		 */
		$filtered = apply_filters( 'rdcfe_mcp_config_impact', $lines, $action, $type, $slug, $data, $context );

		// A callback that returns something other than a list does not wipe the plugin's own lines.
		if ( ! is_array( $filtered ) ) {
			$filtered = $lines;
		}

		return array_values(
			array_filter(
				$filtered,
				static fn( $line ): bool => is_string( $line ) && '' !== trim( $line )
			)
		);
	}

	/**
	 * Slugs of the plugin's taxonomies that are attached to a post type.
	 *
	 * @param string $post_type Post type key.
	 * @return array<int, string>
	 */
	public static function taxonomies_on_post_type( string $post_type ): array {
		$slugs = array();

		foreach ( ( new ConfigRepository() )->get_all( 'taxonomy', 'all' ) as $taxonomy ) {
			$on = (array) ( $taxonomy['data']['post_types'] ?? $taxonomy['data']['object_type'] ?? array() );

			if ( in_array( $post_type, $on, true ) ) {
				// The slug it registers (data.slug); post_name only when that is missing.
				$registered = (string) ( $taxonomy['data']['slug'] ?? '' );
				$slugs[]    = '' !== $registered ? $registered : (string) $taxonomy['slug'];
			}
		}

		return $slugs;
	}

	/**
	 * What changing the slug of a configuration does.
	 *
	 * @param string               $type     Config type.
	 * @param string               $old_slug Current slug.
	 * @param string               $new_slug New slug.
	 * @param array<string, mixed> $context  `id` of the configuration.
	 * @return array<int, string>
	 */
	public static function slug_change( string $type, string $old_slug, string $new_slug, array $context = array() ): array {
		return self::filtered( self::own_slug_change( $type, $old_slug, $new_slug ), 'slug_change', $type, $old_slug, array(), array( 'new_slug' => $new_slug ) + $context );
	}

	/**
	 * The plugin's own lines for slug_change().
	 *
	 * @param string $type     Config type.
	 * @param string $old_slug Current slug.
	 * @param string $new_slug New slug.
	 * @return array<int, string>
	 */
	private static function own_slug_change( string $type, string $old_slug, string $new_slug ): array {
		switch ( $type ) {
			case 'post_type':
				$lines = array(
					sprintf( 'The %d saved posts of type "%s" keep that type: they will not show under "%s".', self::post_count( $old_slug ), $old_slug, $new_slug ),
				);
				$groups = self::field_groups_on_post_type( $old_slug );
				if ( array() !== $groups ) {
					$lines[] = sprintf( 'These field groups point at "%s" and will not follow the new slug: %s.', $old_slug, implode( ', ', $groups ) );
				}
				return $lines;
			case 'taxonomy':
				return array( sprintf( 'The %d saved terms of "%s" keep that taxonomy: they will not show under "%s".', self::term_count( $old_slug ), $old_slug, $new_slug ) );
			default:
				return array();
		}
	}

	/**
	 * Saved posts of a post type, in any status except auto-draft.
	 *
	 * Counted in the database, because a disabled post type is not registered.
	 *
	 * @param string $post_type Post type key.
	 * @return int
	 */
	public static function post_count( string $post_type ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only count for a preview.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'auto-draft'",
				$post_type
			)
		);
	}

	/**
	 * Saved terms of a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy key.
	 * @return int
	 */
	public static function term_count( string $taxonomy ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only count for a preview.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s",
				$taxonomy
			)
		);
	}

	/**
	 * Titles of the field groups with a location rule "post type is <slug>".
	 *
	 * @param string $post_type Post type key.
	 * @return array<int, string>
	 */
	public static function field_groups_on_post_type( string $post_type ): array {
		$titles = array();

		foreach ( ( new ConfigRepository() )->get_all( 'field_group', 'all' ) as $group ) {
			foreach ( LocationMatcher::normalize_location_groups( (array) ( $group['data']['location'] ?? array() ) ) as $rules ) {
				foreach ( (array) $rules as $rule ) {
					if (
						is_array( $rule )
						&& 'post_type' === ( $rule['param'] ?? '' )
						&& '==' === ( $rule['operator'] ?? '' )
						&& $post_type === ( $rule['value'] ?? '' )
					) {
						$titles[] = (string) $group['title'];
						continue 3;
					}
				}
			}
		}

		return $titles;
	}

	/**
	 * Location rules in words, for example "post_type == book, or page_template == default".
	 *
	 * @param array<int, mixed> $location OR-ed groups of AND-ed rules.
	 * @return string
	 */
	public static function describe_location( array $location ): string {
		$groups = array();

		// Every stored shape (a flat rule list, a single rule) as OR-ed groups of rules.
		foreach ( LocationMatcher::normalize_location_groups( $location ) as $rules ) {
			$parts = array();

			foreach ( (array) $rules as $rule ) {
				if ( is_array( $rule ) ) {
					$parts[] = trim( (string) ( $rule['param'] ?? '' ) . ' ' . (string) ( $rule['operator'] ?? '' ) . ' ' . (string) ( $rule['value'] ?? '' ) );
				}
			}

			if ( array() !== $parts ) {
				$groups[] = implode( ' and ', $parts );
			}
		}

		return array() === $groups ? 'no location' : implode( ', or ', $groups );
	}
}
