<?php
/**
 * MCP: shared by the revision tools.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use WP_Error;
use WP_Post;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trait RevisionHelpers
 */
trait RevisionHelpers {

	use ContentHelpers;

	/**
	 * A post whose revisions the tools may read and restore.
	 *
	 * A post the content tools manage, or any post an add-on allows through
	 * `rdcfe_mcp_revision_post_allowed` (Pro: the pages that hold a template's design).
	 *
	 * @param int $id Post id.
	 * @return WP_Post|WP_Error
	 */
	protected function revision_parent( int $id ): WP_Post|WP_Error {
		$post = $id > 0 ? get_post( $id ) : null;

		if ( ! $post instanceof WP_Post || in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) ) {
			/* translators: %d: post id */
			return new WP_Error( 'rdcfe_mcp_not_found', sprintf( __( 'No post with id %d (or it is in the Trash).', 'rox-dynamic-cpt-fields-engine' ), $id ) );
		}

		/**
		 * Filters whether the revision tools may work with a post the content tools do not manage.
		 *
		 * @since 1.3.0
		 *
		 * @param bool    $allowed Whether it is allowed.
		 * @param WP_Post $post    Post.
		 */
		$allowed = $this->content()->is_allowed( $post->post_type ) || (bool) apply_filters( 'rdcfe_mcp_revision_post_allowed', false, $post );

		if ( ! $allowed ) {
			/* translators: 1: post id, 2: post type */
			return new WP_Error( 'rdcfe_mcp_post_type_not_allowed', sprintf( __( 'Post %1$d is a "%2$s", which these tools do not manage.', 'rox-dynamic-cpt-fields-engine' ), $id, $post->post_type ) );
		}

		if ( ! post_type_supports( $post->post_type, 'revisions' ) ) {
			/* translators: %s: post type */
			return new WP_Error( 'rdcfe_mcp_no_revisions', sprintf( __( 'The post type "%s" does not keep revisions (it does not support them, so there is nothing to restore). Add "revisions" to its supports to start keeping them.', 'rox-dynamic-cpt-fields-engine' ), $post->post_type ) );
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'rdcfe_mcp_forbidden', __( 'You may not edit this post.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		return $post;
	}

	/**
	 * Short description of a revision.
	 *
	 * @param WP_Post $revision Revision.
	 * @return array<string, mixed>
	 */
	protected function revision_brief( WP_Post $revision ): array {
		$author = get_userdata( (int) $revision->post_author );

		return array(
			'id'       => (int) $revision->ID,
			'date'     => $revision->post_date,
			'author'   => $author ? $author->display_name : '',
			'autosave' => wp_is_post_autosave( $revision ) ? true : false,
			'title'    => $revision->post_title,
			'excerpt'  => self::shorten( wp_strip_all_tags( (string) $revision->post_content ) ),
		);
	}
}
