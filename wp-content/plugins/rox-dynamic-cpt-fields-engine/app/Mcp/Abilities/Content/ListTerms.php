<?php
/**
 * MCP Tool: list-terms
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Mcp\Abilities\AbstractAbility;
use RDCFE\Mcp\Services\ContentFields;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ListTerms
 */
class ListTerms extends AbstractAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'list-terms';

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
		return __( 'List terms', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Lists the terms (categories, tags and custom taxonomy terms) of a taxonomy Dynamic Fields Engine manages. Without taxonomy: the taxonomies these tools work with and how many terms each has. With taxonomy: its terms (name, slug, parent, post count; search, parent filter, paging), plus `fields`, the fields a new term of that taxonomy takes, which is what create-term needs.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array(
			'taxonomy' => array(
				'type'        => 'string',
				'description' => 'Taxonomy slug, for example "restaurant_category". Omit to list the taxonomies.',
			),
			'search'   => array(
				'type'        => 'string',
				'description' => 'Words to look for in the term name.',
			),
			'parent'   => array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => 'Only the direct children of this term id; 0 for top-level terms.',
			),
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'per_page' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => 100,
				'description' => 'Terms per page, 50 by default.',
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

		$taxonomy = trim( (string) ( $input['taxonomy'] ?? '' ) );

		if ( '' === $taxonomy ) {
			$list = array();

			foreach ( $this->content()->taxonomies() as $slug => $label ) {
				$object = get_taxonomy( $slug );
				$list[] = array(
					'taxonomy'     => $slug,
					'label'        => $label,
					'hierarchical' => (bool) ( $object->hierarchical ?? false ),
					'post_types'   => array_values( (array) ( $object->object_type ?? array() ) ),
					'terms'        => (int) wp_count_terms( array( 'taxonomy' => $slug, 'hide_empty' => false ) ),
				);
			}

			return array(
				'taxonomies' => $list,
				'next_step'  => 'Call list-terms with a taxonomy to see its terms and the fields a term takes.',
			);
		}

		if ( ! $this->content()->taxonomy_allowed( $taxonomy ) ) {
			return $this->taxonomy_error( $taxonomy );
		}

		$per_page = (int) ( $input['per_page'] ?? 50 );
		$page     = (int) ( $input['page'] ?? 1 );
		$args     = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'orderby'    => 'name',
			'number'     => $per_page,
			'offset'     => ( $page - 1 ) * $per_page,
		);

		if ( '' !== trim( (string) ( $input['search'] ?? '' ) ) ) {
			$args['search'] = (string) $input['search'];
		}

		if ( isset( $input['parent'] ) ) {
			$args['parent'] = (int) $input['parent'];
		}

		$terms = get_terms( $args );

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$count_args = $args;
		unset( $count_args['number'], $count_args['offset'] );
		$total = (int) wp_count_terms( $count_args );

		$fields = array();

		foreach ( $this->content()->term_fields( $taxonomy, $this->content()->term_context( null, $taxonomy ) ) as $field ) {
			$fields[] = ContentFields::describe( $field );
		}

		return array(
			'taxonomy'     => $taxonomy,
			'hierarchical' => is_taxonomy_hierarchical( $taxonomy ),
			'items'        => array_map( fn( $term ) => $this->term_brief( $term ), (array) $terms ),
			'total'        => $total,
			'page'         => $page,
			'total_pages'  => (int) ceil( $total / $per_page ),
			'fields'       => $fields,
		);
	}
}
