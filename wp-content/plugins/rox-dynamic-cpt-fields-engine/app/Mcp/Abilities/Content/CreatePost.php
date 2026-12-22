<?php
/**
 * MCP Tool: create-post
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
 * Class CreatePost
 */
class CreatePost extends AbstractWriteAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'create-post';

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
		return __( 'Create a post', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Adds a post (content) to a post type Dynamic Fields Engine manages, with its field values, terms and featured image. Call list-posts with the post_type first to learn its fields and taxonomies. The post is a draft unless status says otherwise. Works in two calls: the first checks everything and returns a preview (what will be saved, terms that will be created) and a confirm_token, and saves nothing. Call again with the same arguments plus confirm_token to create it.';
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
				'description' => 'Post type slug, for example "restaurant".',
			),
		) + $this->post_properties() + $this->token_property();
	}

	/**
	 * Check one item for a bulk tool: the same checks as a single call.
	 *
	 * @param array<string, mixed> $input Validated input, without confirm_token.
	 * @return array<string, mixed>|WP_Error
	 */
	public function plan_item( array $input ): array|WP_Error {
		return $this->plan( $input );
	}

	/**
	 * Save one item for a bulk tool.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  Its plan.
	 * @return array<string, mixed>|WP_Error
	 */
	public function apply_item( array $input, array $plan ): array|WP_Error {
		return $this->apply( $input, $plan );
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'post_type', 'title' );
	}

	/**
	 * Check everything and describe the new post.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function plan( array $input ): array|WP_Error {
		$this->content( true );

		$post_type = (string) $input['post_type'];

		if ( ! $this->content()->is_allowed( $post_type ) ) {
			return $this->post_type_error( $post_type );
		}

		$object = get_post_type_object( $post_type );

		if ( ! $object || ! current_user_can( $object->cap->create_posts ) ) {
			/* translators: %s: post type */
			return new WP_Error( 'rdcfe_mcp_forbidden', sprintf( __( 'You may not create posts of "%s".', 'rox-dynamic-cpt-fields-engine' ), $post_type ) );
		}

		// Title, content and excerpt as they will be saved (unsafe HTML removed).
		$texts   = array();
		$cleaned = array();

		foreach ( array( 'title', 'content', 'excerpt' ) as $key ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}

			$raw           = (string) $input[ $key ];
			$texts[ $key ] = self::clean_post_text( $key, $raw );

			if ( $texts[ $key ] !== $raw ) {
				$cleaned[] = $key;
			}
		}

		$title = trim( (string) ( $texts['title'] ?? '' ) );

		if ( '' === $title ) {
			return new WP_Error( 'rdcfe_mcp_invalid_data', __( 'Nothing was saved. The title is empty.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$status = (string) ( $input['status'] ?? 'draft' );
		$denied = $this->check_status( $post_type, $status );

		if ( null !== $denied ) {
			return $denied;
		}

		$terms = $this->resolve_terms( $post_type, (array) ( $input['terms'] ?? array() ) );

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$image = isset( $input['featured_image'] ) ? (int) $input['featured_image'] : 0;
		$bad   = $this->check_image( $image, $post_type );

		if ( null !== $bad ) {
			return $bad;
		}

		$defs   = $this->content()->fields( $post_type, $this->content()->context_for_new( $post_type, $status, $terms['ids'] ) );
		$fields = $this->check_fields( $defs, (array) ( $input['fields'] ?? array() ) );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$warnings = array();
		$missing  = self::missing_required( $defs, $fields );

		if ( array() !== $missing ) {
			/* translators: %s: field labels */
			$warnings[] = sprintf( __( 'Required fields left empty: %s. The edit screen will ask for them the next time the post is saved there.', 'rox-dynamic-cpt-fields-engine' ), implode( ', ', $missing ) );
		}

		$cleaned_note = self::cleaned_warning( $cleaned );

		if ( null !== $cleaned_note ) {
			$warnings[] = $cleaned_note;
		}

		$empty = array_diff( array_keys( $defs ), array_keys( $fields ) );

		$impact = array();

		foreach ( $terms['create'] as $taxonomy => $names ) {
			/* translators: 1: term names, 2: taxonomy */
			$impact[] = sprintf( __( 'New terms will be created in "%2$s": %1$s.', 'rox-dynamic-cpt-fields-engine' ), implode( ', ', $names ), $taxonomy );
		}

		if ( 'publish' === $status ) {
			$impact[] = __( 'The post is published at once and visible on the site.', 'rox-dynamic-cpt-fields-engine' );
		}

		return array(
			'summary'     => sprintf( 'Create the %s "%s" (%s).', strtolower( (string) $object->labels->singular_name ), $title, $status ),
			'preview'     => array_filter(
				array(
					'post_type'      => $post_type,
					'title'          => $title,
					'status'         => $status,
					'slug'           => $input['slug'] ?? null,
					'excerpt'        => $texts['excerpt'] ?? null,
					'content'        => isset( $texts['content'] ) ? self::shorten( $texts['content'] ) : null,
					'featured_image' => $image > 0 ? $image : null,
					'terms'          => array_filter( $terms['names'] ) ?: null,
					'fields'         => $fields ?: null,
					'empty_fields'   => array_values( $empty ) ?: null,
				),
				static fn( $value ) => null !== $value
			),
			'impact'      => $impact,
			'warnings'    => $warnings,
			'fingerprint' => md5( (string) wp_json_encode( array( array_keys( $defs ), $terms['ids'], $terms['create'] ) ) ),
			'status'      => $status,
			'terms'       => $terms,
			'fields'      => $fields,
			'defs'        => $defs,
			'image'       => $image,
			'title'       => $title,
			'texts'       => $texts,
		);
	}

	/**
	 * Create the post.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		$postarr = array(
			'post_type'   => (string) $input['post_type'],
			'post_title'  => (string) $plan['title'],
			'post_status' => (string) $plan['status'],
			'post_author' => get_current_user_id(),
		);

		// Content and excerpt as cleaned in the plan, never the raw input.
		foreach ( array(
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
		) as $from => $to ) {
			if ( isset( $plan['texts'][ $from ] ) ) {
				$postarr[ $to ] = (string) $plan['texts'][ $from ];
			}
		}

		if ( isset( $input['slug'] ) ) {
			$postarr['post_name'] = (string) $input['slug'];
		}

		// wp_insert_post() expects slashed data.
		$id = wp_insert_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$id = (int) $id;

		foreach ( (array) $plan['fields'] as $name => $value ) {
			ContentFields::save( $id, $plan['defs'][ $name ], $value );
		}

		// The featured image before the terms, so a term failure cannot skip it.
		if ( (int) $plan['image'] > 0 ) {
			set_post_thumbnail( $id, (int) $plan['image'] );
		}

		$failed = $this->apply_terms( $id, $plan['terms'] );

		if ( null !== $failed ) {
			return new WP_Error(
				'rdcfe_mcp_partial',
				/* translators: 1: post id, 2: error */
				sprintf( __( 'The post was created (id %1$d) with its fields and featured image, but its terms could not be set: %2$s', 'rox-dynamic-cpt-fields-engine' ), $id, $failed->get_error_message() )
			);
		}

		$post = get_post( $id );

		return ( $post ? $this->brief( $post ) : array( 'id' => $id ) ) + array(
			'edit_link' => admin_url( 'post.php?post=' . $id . '&action=edit' ),
		);
	}
}
