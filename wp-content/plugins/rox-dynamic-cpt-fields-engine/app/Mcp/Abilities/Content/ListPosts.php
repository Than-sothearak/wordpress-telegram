<?php
/**
 * MCP Tool: list-posts
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Mcp\Abilities\AbstractAbility;
use RDCFE\Mcp\Services\ContentFields;
use WP_Error;
use WP_Query;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ListPosts
 */
class ListPosts extends AbstractAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'list-posts';

	/**
	 * Needs the Content switch.
	 *
	 * @var string
	 */
	protected string $switch = 'mcp_content_enable';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'List posts', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Lists the posts (content, not configuration) of a post type that Dynamic Fields Engine manages. Without post_type: the post types these content tools work with, and how many posts each has. With post_type: its posts (newest first; search, status, a term filter and paging), plus `fields` (every field a new post of this type takes, with name, label, type, required and choices) and `taxonomies`, which is what create-post needs. Call get-post for one post\'s field values.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array(
			'post_type' => array(
				'type'        => 'string',
				'description' => 'Post type slug, for example "restaurant". Omit to list the post types.',
			),
			'search'    => array(
				'type'        => 'string',
				'description' => 'Words to look for in the title and content.',
			),
			'status'    => array(
				'type'        => 'string',
				'enum'        => array( 'any', 'publish', 'draft', 'pending', 'private', 'trash' ),
				'description' => 'any (default: every status except trash), or one status.',
			),
			'taxonomy'  => array(
				'type'        => 'string',
				'description' => 'With term: only posts that have this term of this taxonomy.',
			),
			'term'      => array(
				'type'        => array( 'integer', 'string' ),
				'description' => 'Term id, slug or name, used with taxonomy.',
			),
			'orderby'   => array(
				'type'        => 'string',
				'enum'        => array( 'date', 'modified', 'title', 'menu_order' ),
				'description' => 'Sort order; date by default.',
			),
			'order'     => array(
				'type' => 'string',
				'enum' => array( 'ASC', 'DESC' ),
			),
			'page'      => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'per_page'  => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => 50,
				'description' => 'Posts per page, 20 by default.',
			),
		);
	}

	/**
	 * Run the tool.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function run( array $input ): array|WP_Error {
		$this->content( true );

		$post_type = trim( (string) ( $input['post_type'] ?? '' ) );

		if ( '' === $post_type ) {
			$types = array();

			foreach ( $this->content()->post_types() as $slug => $label ) {
				$counts  = (array) wp_count_posts( $slug );
				$types[] = array(
					'post_type' => $slug,
					'label'     => $label,
					'posts'     => array_sum( array_map( 'intval', array_intersect_key( $counts, array_flip( ContentFields::STATUSES ) ) ) ),
				);
			}

			return array(
				'post_types' => $types,
				'next_step'  => 'Call list-posts with a post_type to see its posts and the fields a post of that type takes.',
			);
		}

		if ( ! $this->content()->is_allowed( $post_type ) ) {
			return $this->post_type_error( $post_type );
		}

		$per_page = (int) ( $input['per_page'] ?? 20 );
		$page     = (int) ( $input['page'] ?? 1 );
		$status   = (string) ( $input['status'] ?? 'any' );
		$args     = array(
			'post_type'              => $post_type,
			'post_status'            => 'any' === $status ? ContentFields::STATUSES : $status,
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'orderby'                => (string) ( $input['orderby'] ?? 'date' ),
			'order'                  => (string) ( $input['order'] ?? ( 'title' === ( $input['orderby'] ?? '' ) ? 'ASC' : 'DESC' ) ),
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
		);

		if ( '' !== trim( (string) ( $input['search'] ?? '' ) ) ) {
			$args['s'] = (string) $input['search'];
		}

		$taxonomy = (string) ( $input['taxonomy'] ?? '' );

		if ( '' !== $taxonomy ) {
			if ( ! isset( $this->taxonomies_of( $post_type )[ $taxonomy ] ) ) {
				/* translators: 1: taxonomy, 2: post type */
				return new WP_Error( 'rdcfe_mcp_invalid_terms', sprintf( __( '"%1$s" is not a taxonomy of %2$s.', 'rox-dynamic-cpt-fields-engine' ), $taxonomy, $post_type ) );
			}

			$term = $input['term'] ?? '';
			$term = is_int( $term ) ? get_term( $term, $taxonomy ) : ( get_term_by( 'slug', sanitize_title( (string) $term ), $taxonomy ) ?: get_term_by( 'name', (string) $term, $taxonomy ) );

			if ( ! $term || is_wp_error( $term ) ) {
				/* translators: %s: taxonomy */
				return new WP_Error( 'rdcfe_mcp_invalid_terms', sprintf( __( 'No such term in "%s".', 'rox-dynamic-cpt-fields-engine' ), $taxonomy ) );
			}

			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => array( (int) $term->term_id ),
				),
			);
		}

		$query = new WP_Query( $args );
		$items = array();

		foreach ( $query->posts as $post ) {
			if ( $post instanceof \WP_Post ) {
				$items[] = $this->brief( $post );
			}
		}

		$fields = array();

		foreach ( $this->content()->fields( $post_type, $this->content()->context_for_new( $post_type, 'publish' ) ) as $field ) {
			$fields[] = ContentFields::describe( $field );
		}

		return array(
			'post_type'   => $post_type,
			'items'       => $items,
			'total'       => (int) $query->found_posts,
			'page'        => $page,
			'total_pages' => (int) $query->max_num_pages,
			'fields'      => $fields,
			'taxonomies'  => $this->taxonomies_of( $post_type ),
			'supports'    => array(
				'featured_image' => post_type_supports( $post_type, 'thumbnail' ),
				'excerpt'        => post_type_supports( $post_type, 'excerpt' ),
			),
			'note'        => 'fields lists what a new post with no terms gets. A field group whose rules depend on terms or other details may add fields; get-post shows the exact list for a saved post.',
		);
	}
}
