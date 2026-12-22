<?php
/**
 * MCP Tool: update-term
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Mcp\Abilities\AbstractWriteAbility;
use RDCFE\Mcp\Services\ContentFields;
use WP_Error;
use WP_Term;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class UpdateTerm
 */
class UpdateTerm extends AbstractWriteAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'update-term';

	/**
	 * Needs the Content switch (on top of Edit).
	 *
	 * @var string
	 */
	protected string $switch = 'mcp_content_enable';

	/**
	 * Term columns the tool can change.
	 */
	private const COLUMNS = array( 'name', 'slug', 'parent', 'description' );

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Update a term', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Changes a term of a taxonomy Dynamic Fields Engine manages: any of name, slug, parent, description and field values. Only what you send changes. Call get-term first. Works in two calls: the first returns a preview with every change as before and after, and a confirm_token, and saves nothing. Call again with the same arguments plus confirm_token to apply.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array(
			'id' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'Term id, from list-terms.',
			),
		) + CreateTerm::term_properties() + $this->token_property();
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'id' );
	}

	/**
	 * Work out every change.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function plan( array $input ): array|WP_Error {
		$this->content( true );

		$term = $this->find_term( (int) $input['id'] );

		if ( is_wp_error( $term ) ) {
			return $term;
		}

		if ( ! current_user_can( 'edit_term', $term->term_id ) ) {
			return new WP_Error( 'rdcfe_mcp_forbidden', __( 'You may not edit this term.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$changes = array();
		$columns = array();
		$cleaned = false;

		foreach ( self::COLUMNS as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			$after  = 'parent' === $key ? (int) $input[ $key ] : trim( (string) $input[ $key ] );
			$before = 'parent' === $key ? (int) $term->parent : (string) $term->{$key};

			// WordPress stores a name with & < > as entities ("&amp;"); compare the plain text.
			if ( 'name' === $key ) {
				$before = html_entity_decode( $before, ENT_QUOTES, get_bloginfo( 'charset' ) );
			}

			// The description is saved without unsafe HTML.
			if ( 'description' === $key ) {
				$clean   = self::clean_post_text( 'description', $after );
				$cleaned = $clean !== $after;
				$after   = $clean;
			}

			if ( 'name' === $key && '' === $after ) {
				return new WP_Error( 'rdcfe_mcp_invalid_data', __( 'Nothing was saved. The name cannot be empty.', 'rox-dynamic-cpt-fields-engine' ) );
			}

			if ( $after === $before ) {
				continue;
			}

			if ( 'parent' === $key ) {
				$bad = CreateTerm::check_parent( $term->taxonomy, (int) $after, (int) $term->term_id );

				if ( null !== $bad ) {
					return $bad;
				}
			}

			$columns[ $key ] = $after;
			$changes[ $key ] = array(
				'before' => $before,
				'after'  => $after,
			);
		}

		$defs   = $this->content()->term_fields( $term->taxonomy, $this->content()->term_context( $term, $term->taxonomy ) );
		$fields = $this->check_fields( $defs, (array) ( $input['fields'] ?? array() ) );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$state = array();

		foreach ( $fields as $name => $value ) {
			$before         = get_term_meta( $term->term_id, (string) $name, true );
			$state[ $name ] = $before;

			if ( ContentFields::same( $before, $value ) ) {
				unset( $fields[ $name ] );
				continue;
			}

			$changes[ 'fields.' . $name ] = array(
				'before' => ContentFields::display( $defs[ $name ], $before ),
				'after'  => ContentFields::display( $defs[ $name ], $value ),
			);
		}

		if ( array() === $changes ) {
			return new WP_Error( 'rdcfe_mcp_no_changes', __( 'Nothing to do: the term already has these values.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$impact = array();

		if ( isset( $columns['slug'] ) ) {
			$impact[] = __( 'The term\'s address changes; links to the old address may stop working.', 'rox-dynamic-cpt-fields-engine' );
		}

		if ( isset( $columns['name'] ) && $term->count > 0 ) {
			/* translators: %d: number of posts */
			$impact[] = sprintf( __( 'The new name shows on its %d post(s) at once.', 'rox-dynamic-cpt-fields-engine' ), (int) $term->count );
		}

		return array(
			/* translators: 1: term name, 2: term id, 3: number of changes */
			'summary'     => sprintf( 'Update the term "%1$s" (id %2$d): %3$d change(s).', $term->name, $term->term_id, count( $changes ) ),
			'preview'     => array(
				'id'       => (int) $term->term_id,
				'taxonomy' => $term->taxonomy,
				'changes'  => $changes,
			),
			'impact'      => $impact,
			'warnings'    => $cleaned ? array( self::cleaned_warning( array( 'description' ) ) ) : array(),
			'fingerprint' => md5( (string) wp_json_encode( array( $term->name, $term->slug, $term->parent, $term->description, $state ) ) ),
			'term'        => $term,
			'columns'     => $columns,
			'fields'      => $fields,
			'defs'        => $defs,
		);
	}

	/**
	 * Apply the changes.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		/** @var WP_Term $term */
		$term = $plan['term'];

		if ( array() !== $plan['columns'] ) {
			$done = wp_update_term( (int) $term->term_id, $term->taxonomy, wp_slash( $plan['columns'] ) );

			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}

		foreach ( (array) $plan['fields'] as $name => $value ) {
			ContentFields::save_term( (int) $term->term_id, $plan['defs'][ $name ], $value );
		}

		$fresh = get_term( (int) $term->term_id );

		return $fresh instanceof WP_Term ? $this->term_brief( $fresh ) : array( 'id' => (int) $term->term_id );
	}
}
