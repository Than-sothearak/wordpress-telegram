<?php
/**
 * MCP Content Helpers
 *
 * Shared by the content tools: finding a post, reading its terms, and checking the
 * terms, fields, featured image and status a create or update asks for.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Mcp\Services\ContentFields;
use WP_Error;
use WP_Post;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trait ContentHelpers
 */
trait ContentHelpers {

	/**
	 * Fields service for the current call.
	 *
	 * @var ContentFields|null
	 */
	private ?ContentFields $content = null;

	/**
	 * Fields service, built fresh for each call (configurations can change between calls).
	 *
	 * @param bool $fresh Start a new one.
	 * @return ContentFields
	 */
	protected function content( bool $fresh = false ): ContentFields {
		if ( $fresh || null === $this->content ) {
			$this->content = new ContentFields();
		}

		return $this->content;
	}

	/**
	 * The `id` input property.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function id_property(): array {
		return array(
			'id' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'Post id, from list-posts.',
			),
		);
	}

	/**
	 * Input properties a create or update takes, besides post_type / id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function post_properties(): array {
		return array(
			'title'          => array(
				'type'        => 'string',
				'description' => 'Post title.',
			),
			'content'        => array(
				'type'        => 'string',
				'description' => 'Post content (HTML or block markup), saved as sent.',
			),
			'excerpt'        => array(
				'type'        => 'string',
				'description' => 'Short summary.',
			),
			'status'         => array(
				'type'        => 'string',
				'enum'        => ContentFields::STATUSES,
				'description' => 'publish, draft, pending or private.',
			),
			'slug'           => array(
				'type'        => 'string',
				'description' => 'URL slug. Made from the title when left out on create; WordPress makes it unique.',
			),
			'featured_image' => array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => 'Id of an image already in the Media Library; 0 removes it. Uploading is not possible here.',
			),
			'terms'          => array(
				'type'                 => 'object',
				'description'          => 'Terms by taxonomy, for example {"restaurant_category": ["Italian", 12]}: term ids, slugs or names. A name that does not exist yet is created. Each taxonomy sent replaces that taxonomy\'s terms; an empty list removes them all.',
				'additionalProperties' => array(
					'type'  => 'array',
					// string first: WordPress keeps the first type that fits, so "2024" stays a
					// name (resolve_terms() still tries a digit-only text as an id) and 12 an id.
					'items' => array( 'type' => array( 'string', 'integer' ) ),
				),
			),
			'fields'         => array(
				'type'                 => 'object',
				'description'          => 'Field values by field name, for example {"phone": "+880 1711-000000"}. The names and types are listed by list-posts (for a post type) and get-post (for a post). Image and file fields take Media Library ids; choice fields take the choice key. null or "" clears a field.',
				'additionalProperties' => true,
			),
		);
	}

	/**
	 * A post the content tools may work with.
	 *
	 * @param int  $id          Post id.
	 * @param bool $allow_trash Whether a trashed post is fine.
	 * @return WP_Post|WP_Error
	 */
	protected function find_post( int $id, bool $allow_trash = false ): WP_Post|WP_Error {
		$post = $id > 0 ? get_post( $id ) : null;

		if ( ! $post instanceof WP_Post || 'auto-draft' === $post->post_status ) {
			/* translators: %d: post id */
			return new WP_Error( 'rdcfe_mcp_not_found', sprintf( __( 'No post with id %d.', 'rox-dynamic-cpt-fields-engine' ), $id ) );
		}

		if ( ! $this->content()->is_allowed( $post->post_type ) ) {
			return new WP_Error(
				'rdcfe_mcp_post_type_not_allowed',
				sprintf(
					/* translators: 1: post id, 2: post type */
					__( 'Post %1$d is a "%2$s", which the content tools do not manage: only post types made with Dynamic Fields Engine, or that one of its field groups targets. Call list-posts without arguments for the list.', 'rox-dynamic-cpt-fields-engine' ),
					$id,
					$post->post_type
				)
			);
		}

		if ( ! $allow_trash && 'trash' === $post->post_status ) {
			/* translators: %d: post id */
			return new WP_Error( 'rdcfe_mcp_trashed', sprintf( __( 'Post %d is in the Trash. Restore it in the WordPress admin first.', 'rox-dynamic-cpt-fields-engine' ), $id ) );
		}

		return $post;
	}

	/**
	 * A term the term tools may work with.
	 *
	 * @param int $id Term id.
	 * @return \WP_Term|WP_Error
	 */
	protected function find_term( int $id ): \WP_Term|WP_Error {
		$term = $id > 0 ? get_term( $id ) : null;

		if ( ! $term instanceof \WP_Term ) {
			/* translators: %d: term id */
			return new WP_Error( 'rdcfe_mcp_not_found', sprintf( __( 'No term with id %d.', 'rox-dynamic-cpt-fields-engine' ), $id ) );
		}

		if ( ! $this->content()->taxonomy_allowed( $term->taxonomy ) ) {
			return $this->taxonomy_error( $term->taxonomy );
		}

		return $term;
	}

	/**
	 * Error for a taxonomy the term tools do not manage.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return WP_Error
	 */
	protected function taxonomy_error( string $taxonomy ): WP_Error {
		return new WP_Error(
			'rdcfe_mcp_taxonomy_not_allowed',
			sprintf(
				/* translators: 1: taxonomy, 2: list of taxonomies */
				__( 'The term tools do not manage the taxonomy "%1$s". They manage: %2$s.', 'rox-dynamic-cpt-fields-engine' ),
				$taxonomy,
				implode( ', ', array_keys( $this->content()->taxonomies() ) ) ?: '(none yet)'
			)
		);
	}

	/**
	 * Short description of a term.
	 *
	 * @param \WP_Term $term Term.
	 * @return array<string, mixed>
	 */
	protected function term_brief( \WP_Term $term ): array {
		$link = get_term_link( $term );

		return array(
			'id'          => (int) $term->term_id,
			'taxonomy'    => $term->taxonomy,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'parent'      => (int) $term->parent,
			'description' => $term->description,
			'count'       => (int) $term->count,
			'link'        => is_wp_error( $link ) ? '' : (string) $link,
		);
	}

	/**
	 * Error for a post type the content tools do not manage.
	 *
	 * @param string $post_type Post type.
	 * @return WP_Error
	 */
	protected function post_type_error( string $post_type ): WP_Error {
		return new WP_Error(
			'rdcfe_mcp_post_type_not_allowed',
			sprintf(
				/* translators: 1: post type, 2: list of post types */
				__( 'The content tools do not manage the post type "%1$s". They manage: %2$s.', 'rox-dynamic-cpt-fields-engine' ),
				$post_type,
				implode( ', ', array_keys( $this->content()->post_types() ) ) ?: '(none yet)'
			)
		);
	}

	/**
	 * Short description of a post.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	protected function brief( WP_Post $post ): array {
		return array(
			'id'        => (int) $post->ID,
			'post_type' => $post->post_type,
			'title'     => $post->post_title,
			'slug'      => $post->post_name,
			'status'    => $post->post_status,
			'date'      => $post->post_date,
			'modified'  => $post->post_modified,
			'link'      => (string) get_permalink( $post ),
		);
	}

	/**
	 * Current terms of a post, by taxonomy.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, array<int, array{id: int, name: string, slug: string}>>
	 */
	protected function terms_of( WP_Post $post ): array {
		$out = array();

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomy );

			if ( is_wp_error( $terms ) ) {
				continue;
			}

			$out[ $taxonomy ] = array_map(
				static fn( $term ) => array(
					'id'   => (int) $term->term_id,
					'name' => (string) $term->name,
					'slug' => (string) $term->slug,
				),
				$terms
			);
		}

		return $out;
	}

	/**
	 * Taxonomies of a post type, slug => label.
	 *
	 * @param string $post_type Post type.
	 * @return array<string, string>
	 */
	protected function taxonomies_of( string $post_type ): array {
		$out = array();

		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $slug => $taxonomy ) {
			if ( ! empty( $taxonomy->show_ui ) ) {
				$out[ (string) $slug ] = (string) $taxonomy->label;
			}
		}

		return $out;
	}

	/**
	 * Work out the terms asked for.
	 *
	 * @param string               $post_type Post type.
	 * @param array<string, mixed> $wanted    `terms` input.
	 * @return array{ids: array<string, int[]>, create: array<string, string[]>, names: array<string, string[]>}|WP_Error
	 */
	protected function resolve_terms( string $post_type, array $wanted ): array|WP_Error {
		$allowed = $this->taxonomies_of( $post_type );
		$out     = array(
			'ids'    => array(),
			'create' => array(),
			'names'  => array(),
		);
		$errors  = array();

		foreach ( $wanted as $taxonomy => $items ) {
			$taxonomy = (string) $taxonomy;

			if ( ! isset( $allowed[ $taxonomy ] ) ) {
				/* translators: 1: taxonomy, 2: post type, 3: list of taxonomies */
				$errors[] = sprintf( __( '"%1$s" is not a taxonomy of %2$s (it has: %3$s).', 'rox-dynamic-cpt-fields-engine' ), $taxonomy, $post_type, implode( ', ', array_keys( $allowed ) ) ?: 'none' );
				continue;
			}

			$object = get_taxonomy( $taxonomy );

			if ( ! $object || ! current_user_can( $object->cap->assign_terms ) ) {
				/* translators: %s: taxonomy */
				$errors[] = sprintf( __( 'You may not assign terms of "%s".', 'rox-dynamic-cpt-fields-engine' ), $taxonomy );
				continue;
			}

			$out['ids'][ $taxonomy ]   = array();
			$out['names'][ $taxonomy ] = array();

			foreach ( (array) $items as $item ) {
				$term = null;

				if ( is_int( $item ) ) {
					$term = get_term( $item, $taxonomy );

					if ( ! $term || is_wp_error( $term ) ) {
						/* translators: 1: term id, 2: taxonomy */
						$errors[] = sprintf( __( 'No term with id %1$d in "%2$s".', 'rox-dynamic-cpt-fields-engine' ), $item, $taxonomy );
						continue;
					}
				} else {
					$label = trim( (string) $item );

					if ( '' === $label ) {
						continue;
					}

					// A slug or name first, so a term named "2024" is found by name; a
					// digit-only text that is no slug or name is then tried as an id.
					$term = get_term_by( 'slug', sanitize_title( $label ), $taxonomy ) ?: get_term_by( 'name', $label, $taxonomy );

					if ( ! $term && ctype_digit( $label ) ) {
						$by_id = get_term( (int) $label, $taxonomy );
						$term  = $by_id instanceof \WP_Term ? $by_id : false;
					}

					if ( ! $term ) {
						if ( ! current_user_can( $object->cap->edit_terms ) ) {
							/* translators: 1: term name, 2: taxonomy */
							$errors[] = sprintf( __( 'The term "%1$s" does not exist in "%2$s", and you may not create terms there.', 'rox-dynamic-cpt-fields-engine' ), $label, $taxonomy );
							continue;
						}

						$out['create'][ $taxonomy ][] = $label;
						$out['names'][ $taxonomy ][]  = $label . ' (new)';
						continue;
					}
				}

				if ( ! in_array( (int) $term->term_id, $out['ids'][ $taxonomy ], true ) ) {
					$out['ids'][ $taxonomy ][]   = (int) $term->term_id;
					$out['names'][ $taxonomy ][] = (string) $term->name;
				}
			}
		}

		if ( array() !== $errors ) {
			return new WP_Error( 'rdcfe_mcp_invalid_terms', __( 'Nothing was saved.', 'rox-dynamic-cpt-fields-engine' ) . ' ' . implode( ' ', $errors ) );
		}

		return $out;
	}

	/**
	 * Create the new terms and set every taxonomy that was sent.
	 *
	 * @param int                                                                                    $post_id Post id.
	 * @param array{ids: array<string, int[]>, create: array<string, string[]>, names: array<string, string[]>} $terms Resolved terms.
	 * @return WP_Error|null
	 */
	protected function apply_terms( int $post_id, array $terms ): ?WP_Error {
		foreach ( $terms['ids'] as $taxonomy => $ids ) {
			foreach ( $terms['create'][ $taxonomy ] ?? array() as $name ) {
				$made = wp_insert_term( $name, $taxonomy );

				if ( is_wp_error( $made ) ) {
					$existing = $made->get_error_data( 'term_exists' );

					if ( ! $existing ) {
						return $made;
					}

					$made = array( 'term_id' => (int) $existing );
				}

				$ids[] = (int) $made['term_id'];
			}

			$set = wp_set_object_terms( $post_id, array_values( array_unique( array_map( 'intval', $ids ) ) ), $taxonomy );

			if ( is_wp_error( $set ) ) {
				return $set;
			}
		}

		return null;
	}

	/**
	 * Check the field values asked for.
	 *
	 * @param array<string, array<string, mixed>> $defs   Fields of the post.
	 * @param array<string, mixed>                $wanted `fields` input.
	 * @return array<string, mixed>|WP_Error Checked values by field name.
	 */
	protected function check_fields( array $defs, array $wanted ): array|WP_Error {
		$clean  = array();
		$errors = array();

		foreach ( $wanted as $name => $value ) {
			$name = (string) $name;

			if ( ! isset( $defs[ $name ] ) ) {
				$guess    = self::closest( $name, array_keys( $defs ) );
				$errors[] = null === $guess
					/* translators: %s: field name */
					? sprintf( __( '"%s" is not a field of this post.', 'rox-dynamic-cpt-fields-engine' ), $name )
					/* translators: 1: field name, 2: suggestion */
					: sprintf( __( '"%1$s" is not a field of this post (did you mean "%2$s"?).', 'rox-dynamic-cpt-fields-engine' ), $name, $guess );
				continue;
			}

			$checked = $this->content()->check( $defs[ $name ], $value );

			if ( is_wp_error( $checked ) ) {
				$errors[] = $checked->get_error_message();
				continue;
			}

			$clean[ $name ] = $checked;
		}

		if ( array() !== $errors ) {
			$fields = array_keys( $defs );

			return new WP_Error(
				'rdcfe_mcp_invalid_fields',
				__( 'Nothing was saved.', 'rox-dynamic-cpt-fields-engine' ) . ' ' . implode( ' ', $errors )
				/* translators: %s: list of field names */
				. ' ' . sprintf( __( 'Fields of this post: %s.', 'rox-dynamic-cpt-fields-engine' ), implode( ', ', $fields ) ?: 'none' )
			);
		}

		return $clean;
	}

	/**
	 * Required fields that would still be empty.
	 *
	 * @param array<string, array<string, mixed>> $defs   Fields of the post.
	 * @param array<string, mixed>                $values Values the post will have.
	 * @return array<int, string> Labels.
	 */
	protected static function missing_required( array $defs, array $values ): array {
		$missing = array();

		foreach ( $defs as $name => $field ) {
			if ( ! empty( $field['required'] ) && ContentFields::is_empty( $values[ $name ] ?? null ) ) {
				$missing[] = (string) ( $field['label'] ?? $name );
			}
		}

		return $missing;
	}

	/**
	 * Check a featured image id.
	 *
	 * @param int    $id        Attachment id; 0 removes the image.
	 * @param string $post_type Post type.
	 * @return WP_Error|null
	 */
	protected function check_image( int $id, string $post_type ): ?WP_Error {
		if ( 0 === $id ) {
			return null;
		}

		if ( ! post_type_supports( $post_type, 'thumbnail' ) ) {
			/* translators: %s: post type */
			return new WP_Error( 'rdcfe_mcp_no_thumbnail', sprintf( __( 'Nothing was saved. The post type "%s" has no featured image.', 'rox-dynamic-cpt-fields-engine' ), $post_type ) );
		}

		if ( ! wp_attachment_is_image( $id ) ) {
			/* translators: %d: attachment id */
			return new WP_Error( 'rdcfe_mcp_not_image', sprintf( __( 'Nothing was saved. %d is not an image in the Media Library.', 'rox-dynamic-cpt-fields-engine' ), $id ) );
		}

		return null;
	}

	/**
	 * Check that the user may give a post of this type this status.
	 *
	 * @param string $post_type Post type.
	 * @param string $status    Status.
	 * @return WP_Error|null
	 */
	protected function check_status( string $post_type, string $status ): ?WP_Error {
		$object = get_post_type_object( $post_type );

		if ( in_array( $status, array( 'publish', 'private' ), true ) && ( ! $object || ! current_user_can( $object->cap->publish_posts ) ) ) {
			/* translators: %s: post type */
			return new WP_Error( 'rdcfe_mcp_forbidden', sprintf( __( 'You may not publish posts of "%s". Use draft or pending.', 'rox-dynamic-cpt-fields-engine' ), $post_type ) );
		}

		return null;
	}

	/**
	 * Post or term text as MCP may save it: no scripts or event handlers, even for a
	 * user with unfiltered_html. The text comes from an AI client, and content the AI
	 * reads elsewhere can steer it (prompt injection), so it is never trusted as raw HTML.
	 * A title or term description keeps the basic tags WordPress allows there for
	 * other users; content and excerpt keep post HTML.
	 *
	 * @param string $key   title, content, excerpt or description.
	 * @param string $value Text as sent.
	 * @return string
	 */
	protected static function clean_post_text( string $key, string $value ): string {
		return in_array( $key, array( 'title', 'description' ), true ) ? wp_kses_data( $value ) : wp_kses_post( $value );
	}

	/**
	 * A warning naming the texts whose unsafe HTML was removed, or null.
	 *
	 * @param array<int, string> $keys Keys that changed when cleaned.
	 * @return string|null
	 */
	protected static function cleaned_warning( array $keys ): ?string {
		if ( ! $keys ) {
			return null;
		}

		/* translators: %s: list of parts, e.g. "title, content" or "description" */
		return sprintf( __( 'Unsafe HTML (such as scripts or event handlers) is removed from: %s. The preview shows the text as it will be saved.', 'rox-dynamic-cpt-fields-engine' ), implode( ', ', $keys ) );
	}

	/**
	 * Long text cut for a preview, without breaking a multibyte character.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	protected static function shorten( string $text ): string {
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );

		if ( $length <= 300 ) {
			return $text;
		}

		$cut = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 300 ) : wp_html_excerpt( $text, 300 );

		return $cut . '… (' . $length . ' characters)';
	}

	/**
	 * Closest name, for "did you mean".
	 *
	 * @param string             $name    Name sent.
	 * @param array<int, string> $choices Known names.
	 * @return string|null
	 */
	private static function closest( string $name, array $choices ): ?string {
		$best  = null;
		$score = PHP_INT_MAX;

		foreach ( $choices as $choice ) {
			$distance = levenshtein( strtolower( $name ), strtolower( (string) $choice ) );

			if ( $distance < $score ) {
				$score = $distance;
				$best  = (string) $choice;
			}
		}

		return null !== $best && $score <= max( 2, (int) floor( strlen( $name ) / 3 ) ) ? $best : null;
	}
}
