<?php
/**
 * MCP Tool: create-term
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Mcp\Abilities\AbstractWriteAbility;
use RDCFE\Mcp\Services\ContentFields;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CreateTerm
 */
class CreateTerm extends AbstractWriteAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'create-term';

	/**
	 * Needs the Content switch (on top of Edit).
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
		return __( 'Create a term', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Adds a term to a taxonomy Dynamic Fields Engine manages, with its field values. Call list-terms with the taxonomy first to learn its fields. Works in two calls: the first checks everything and returns a preview and a confirm_token, and saves nothing. Call again with the same arguments plus confirm_token to create it. Terms cannot be deleted with these tools.';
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
				'description' => 'Taxonomy slug.',
			),
		) + self::term_properties() + $this->token_property();
	}

	/**
	 * Properties a create or update takes.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function term_properties(): array {
		return array(
			'name'        => array(
				'type'        => 'string',
				'description' => 'Term name.',
			),
			'slug'        => array(
				'type'        => 'string',
				'description' => 'URL slug. Made from the name when left out.',
			),
			'parent'      => array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => 'Parent term id (hierarchical taxonomies only); 0 for none.',
			),
			'description' => array(
				'type' => 'string',
			),
			'fields'      => array(
				'type'                 => 'object',
				'description'          => 'Field values by field name, as list-terms or get-term lists them. null or "" clears a field.',
				'additionalProperties' => true,
			),
		);
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'taxonomy', 'name' );
	}

	/**
	 * Check everything and describe the new term.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function plan( array $input ): array|WP_Error {
		$this->content( true );

		$taxonomy = (string) $input['taxonomy'];

		if ( ! $this->content()->taxonomy_allowed( $taxonomy ) ) {
			return $this->taxonomy_error( $taxonomy );
		}

		$object = get_taxonomy( $taxonomy );

		if ( ! $object || ! current_user_can( $object->cap->edit_terms ) ) {
			/* translators: %s: taxonomy */
			return new WP_Error( 'rdcfe_mcp_forbidden', sprintf( __( 'You may not add terms to "%s".', 'rox-dynamic-cpt-fields-engine' ), $taxonomy ) );
		}

		$name   = trim( (string) $input['name'] );
		$parent = (int) ( $input['parent'] ?? 0 );

		if ( '' === $name ) {
			return new WP_Error( 'rdcfe_mcp_invalid_data', __( 'Nothing was saved. The name is empty.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$bad_parent = self::check_parent( $taxonomy, $parent, 0 );

		if ( null !== $bad_parent ) {
			return $bad_parent;
		}

		// In a hierarchical taxonomy the same name may sit under another parent, so
		// check this parent only (0 = top level); a flat taxonomy allows a name once.
		$existing = term_exists( $name, $taxonomy, is_taxonomy_hierarchical( $taxonomy ) ? $parent : null );

		if ( $existing ) {
			$id = (int) ( is_array( $existing ) ? $existing['term_id'] : $existing );

			/* translators: 1: term name, 2: term id */
			return new WP_Error( 'rdcfe_mcp_term_exists', sprintf( __( 'Nothing was saved. A term "%1$s" already exists here (id %2$d). Use update-term to change it.', 'rox-dynamic-cpt-fields-engine' ), $name, $id ) );
		}

		$defs   = $this->content()->term_fields( $taxonomy, $this->content()->term_context( null, $taxonomy ) );
		$fields = $this->check_fields( $defs, (array) ( $input['fields'] ?? array() ) );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$missing  = self::missing_required( $defs, $fields );
		$warnings = array() === $missing ? array() : array(
			/* translators: %s: field labels */
			sprintf( __( 'Required fields left empty: %s.', 'rox-dynamic-cpt-fields-engine' ), implode( ', ', $missing ) ),
		);

		// The description as it will be saved (unsafe HTML removed).
		$description = null;

		if ( isset( $input['description'] ) ) {
			$raw         = (string) $input['description'];
			$description = self::clean_post_text( 'description', $raw );

			if ( $description !== $raw ) {
				$warnings[] = self::cleaned_warning( array( 'description' ) );
			}
		}

		return array(
			'summary'     => sprintf( 'Create the term "%s" in %s.', $name, $taxonomy ),
			'preview'     => array_filter(
				array(
					'taxonomy'    => $taxonomy,
					'name'        => $name,
					'slug'        => $input['slug'] ?? null,
					'parent'      => $parent ?: null,
					'description' => $description,
					'fields'      => $fields ?: null,
				),
				static fn( $value ) => null !== $value
			),
			'impact'      => array(),
			'warnings'    => $warnings,
			'fingerprint' => md5( (string) wp_json_encode( array_keys( $defs ) ) ),
			'fields'      => $fields,
			'defs'        => $defs,
			'description' => $description,
		);
	}

	/**
	 * Create the term.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		$args = array();

		if ( isset( $input['slug'] ) ) {
			$args['slug'] = (string) $input['slug'];
		}

		// The description as cleaned in the plan, never the raw input.
		if ( null !== $plan['description'] ) {
			$args['description'] = (string) $plan['description'];
		}

		if ( ! empty( $input['parent'] ) ) {
			$args['parent'] = (int) $input['parent'];
		}

		$made = wp_insert_term( wp_slash( trim( (string) $input['name'] ) ), (string) $input['taxonomy'], wp_slash( $args ) );

		if ( is_wp_error( $made ) ) {
			return $made;
		}

		$id = (int) $made['term_id'];

		foreach ( (array) $plan['fields'] as $name => $value ) {
			ContentFields::save_term( $id, $plan['defs'][ $name ], $value );
		}

		$term = get_term( $id );

		return $term instanceof \WP_Term ? $this->term_brief( $term ) : array( 'id' => $id );
	}

	/**
	 * Check a parent term id.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int    $parent   Parent id (0 for none).
	 * @param int    $self     The term's own id (0 for a new term).
	 * @return WP_Error|null
	 */
	public static function check_parent( string $taxonomy, int $parent, int $self ): ?WP_Error {
		if ( 0 === $parent ) {
			return null;
		}

		if ( ! is_taxonomy_hierarchical( $taxonomy ) ) {
			/* translators: %s: taxonomy */
			return new WP_Error( 'rdcfe_mcp_invalid_data', sprintf( __( 'Nothing was saved. "%s" is not hierarchical, so its terms have no parent.', 'rox-dynamic-cpt-fields-engine' ), $taxonomy ) );
		}

		$term = get_term( $parent, $taxonomy );

		if ( ! $term instanceof \WP_Term ) {
			/* translators: 1: term id, 2: taxonomy */
			return new WP_Error( 'rdcfe_mcp_invalid_data', sprintf( __( 'Nothing was saved. No term with id %1$d in "%2$s".', 'rox-dynamic-cpt-fields-engine' ), $parent, $taxonomy ) );
		}

		if ( $self > 0 && ( $parent === $self || in_array( $self, get_ancestors( $parent, $taxonomy, 'taxonomy' ), true ) ) ) {
			return new WP_Error( 'rdcfe_mcp_invalid_data', __( 'Nothing was saved. A term cannot be its own parent or the parent of one of its ancestors.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		return null;
	}
}
