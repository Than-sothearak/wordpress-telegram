<?php
/**
 * MCP Tool: update-post
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Mcp\Abilities\AbstractWriteAbility;
use RDCFE\Mcp\Services\ContentFields;
use WP_Error;
use WP_Post;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class UpdatePost
 */
class UpdatePost extends AbstractWriteAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'update-post';

	/**
	 * Needs the Content switch (on top of Edit).
	 *
	 * @var string
	 */
	protected string $switch = 'mcp_content_enable';

	/**
	 * Post columns the tool can change: input key => WP_Post property.
	 */
	private const COLUMNS = array(
		'title'   => 'post_title',
		'content' => 'post_content',
		'excerpt' => 'post_excerpt',
		'status'  => 'post_status',
		'slug'    => 'post_name',
	);

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Update a post', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Changes a post (content) of a post type Dynamic Fields Engine manages: any of title, content, excerpt, status, slug, featured image, terms and field values. Only what you send changes; send just the fields to change, not the whole post. Call get-post first. Works in two calls: the first returns a preview listing every change as before and after, and a confirm_token, and saves nothing. Call again with the same arguments plus confirm_token to apply.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return $this->id_property() + $this->post_properties() + $this->token_property();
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

		$post = $this->find_post( (int) $input['id'] );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'rdcfe_mcp_forbidden', __( 'You may not edit this post.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$changes = array();
		$columns = array();
		$cleaned = array();

		foreach ( self::COLUMNS as $key => $property ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			$after  = (string) $input[ $key ];
			$before = (string) $post->{$property};

			// Title, content and excerpt are saved without unsafe HTML.
			if ( in_array( $key, array( 'title', 'content', 'excerpt' ), true ) ) {
				$clean = self::clean_post_text( $key, $after );

				if ( $clean !== $after ) {
					$cleaned[] = $key;
				}

				$after = $clean;
			}

			if ( 'title' === $key && '' === trim( $after ) ) {
				return new WP_Error( 'rdcfe_mcp_invalid_data', __( 'Nothing was saved. The title cannot be empty.', 'rox-dynamic-cpt-fields-engine' ) );
			}

			if ( $after === $before ) {
				continue;
			}

			if ( 'status' === $key ) {
				$denied = $this->check_status( $post->post_type, $after );

				if ( null !== $denied ) {
					return $denied;
				}
			}

			$columns[ $property ] = $after;
			$changes[ $key ]      = array(
				'before' => 'content' === $key ? self::shorten( $before ) : $before,
				'after'  => 'content' === $key ? self::shorten( $after ) : $after,
			);
		}

		$image_before = (int) get_post_thumbnail_id( $post );
		$image        = null;

		if ( array_key_exists( 'featured_image', $input ) && (int) $input['featured_image'] !== $image_before ) {
			$image = (int) $input['featured_image'];
			$bad   = $this->check_image( $image, $post->post_type );

			if ( null !== $bad ) {
				return $bad;
			}

			$changes['featured_image'] = array(
				'before' => $image_before ?: null,
				'after'  => $image ?: null,
			);
		}

		$terms = $this->resolve_terms( $post->post_type, (array) ( $input['terms'] ?? array() ) );

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$current = $this->terms_of( $post );

		foreach ( $terms['ids'] as $taxonomy => $ids ) {
			$had = array_map( static fn( $term ) => $term['id'], $current[ $taxonomy ] ?? array() );
			sort( $had );
			$new = $ids;
			sort( $new );

			if ( $had === $new && empty( $terms['create'][ $taxonomy ] ) ) {
				unset( $terms['ids'][ $taxonomy ] );
				continue;
			}

			$changes[ 'terms.' . $taxonomy ] = array(
				'before' => array_map( static fn( $term ) => $term['name'], $current[ $taxonomy ] ?? array() ),
				'after'  => $terms['names'][ $taxonomy ],
			);
		}

		$status = (string) ( $columns['post_status'] ?? $post->post_status );
		$defs   = $this->content()->fields( $post->post_type, $this->content()->context_for_post( $post, $terms['ids'] ) );
		$fields = $this->check_fields( $defs, (array) ( $input['fields'] ?? array() ) );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$state = array();

		foreach ( $fields as $name => $value ) {
			$before         = get_post_meta( $post->ID, (string) $name, true );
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
			return new WP_Error( 'rdcfe_mcp_no_changes', __( 'Nothing to do: the post already has these values.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$impact = array();

		foreach ( $terms['create'] as $taxonomy => $names ) {
			/* translators: 1: term names, 2: taxonomy */
			$impact[] = sprintf( __( 'New terms will be created in "%2$s": %1$s.', 'rox-dynamic-cpt-fields-engine' ), implode( ', ', $names ), $taxonomy );
		}

		if ( isset( $columns['post_status'] ) ) {
			$impact[] = 'publish' === $status
				? __( 'The post becomes visible on the site.', 'rox-dynamic-cpt-fields-engine' )
				: ( 'publish' === $post->post_status ? __( 'The post is no longer visible on the site.', 'rox-dynamic-cpt-fields-engine' ) : '' );
		}

		if ( isset( $columns['post_name'] ) && 'publish' === $post->post_status ) {
			$impact[] = __( 'The post\'s address changes; links to the old address may stop working. WordPress adds a number if the slug is taken.', 'rox-dynamic-cpt-fields-engine' );
		}

		return array(
			/* translators: 1: post title, 2: post id, 3: number of changes */
			'summary'     => sprintf( 'Update "%1$s" (id %2$d): %3$d change(s).', $post->post_title, $post->ID, count( $changes ) ),
			'preview'     => array(
				'id'        => (int) $post->ID,
				'post_type' => $post->post_type,
				'changes'   => $changes,
			),
			'impact'      => array_values( array_filter( $impact ) ),
			'warnings'    => array_values( array_filter( array( self::cleaned_warning( $cleaned ) ) ) ),
			'fingerprint' => $post->post_modified . '|' . md5( (string) wp_json_encode( array( $state, $current, $image_before ) ) ),
			'post'        => $post,
			'columns'     => $columns,
			'image'       => $image,
			'terms'       => $terms,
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
		/** @var WP_Post $post */
		$post = $plan['post'];
		$id   = (int) $post->ID;

		if ( array() !== $plan['columns'] ) {
			// wp_update_post() expects slashed data.
			$done = wp_update_post( wp_slash( array( 'ID' => $id ) + $plan['columns'] ), true );

			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}

		foreach ( (array) $plan['fields'] as $name => $value ) {
			ContentFields::save( $id, $plan['defs'][ $name ], $value );
		}

		// The featured image before the terms, so a term failure cannot skip it.
		if ( null !== $plan['image'] ) {
			if ( (int) $plan['image'] > 0 ) {
				set_post_thumbnail( $id, (int) $plan['image'] );
			} else {
				delete_post_thumbnail( $id );
			}
		}

		$failed = $this->apply_terms( $id, $plan['terms'] );

		if ( null !== $failed ) {
			return new WP_Error(
				'rdcfe_mcp_partial',
				/* translators: %s: error */
				sprintf( __( 'The post, its fields and its featured image were saved, but its terms could not be set: %s', 'rox-dynamic-cpt-fields-engine' ), $failed->get_error_message() )
			);
		}

		$fresh = get_post( $id );

		return ( $fresh ? $this->brief( $fresh ) : array( 'id' => $id ) ) + array(
			'edit_link' => admin_url( 'post.php?post=' . $id . '&action=edit' ),
		);
	}
}
