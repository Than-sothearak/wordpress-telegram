<?php
/**
 * MCP Tool: restore-revision
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Mcp\Abilities\AbstractWriteAbility;
use WP_Error;
use WP_Post;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class RestoreRevision
 */
class RestoreRevision extends AbstractWriteAbility {

	use RevisionHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'restore-revision';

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
		return __( 'Restore a revision', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Puts a post back to one of its revisions (from list-revisions): title, content and excerpt. Field values, terms and the featured image are not part of revisions and stay as they are. WordPress first saves the current state as a new revision, so a restore can itself be undone. Works in two calls: the first returns a preview of what changes and a confirm_token, and changes nothing; call again with the same arguments plus confirm_token to restore.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array(
			'id'          => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'Post id.',
			),
			'revision_id' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'Revision id, from list-revisions.',
			),
		) + $this->token_property();
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'id', 'revision_id' );
	}

	/**
	 * Work out what changes.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function plan( array $input ): array|WP_Error {
		$this->content( true );

		$post = $this->revision_parent( (int) $input['id'] );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		// wp_get_post_revision() takes its argument by reference, so pass a variable.
		$revision_id = (int) $input['revision_id'];
		$revision    = wp_get_post_revision( $revision_id );

		if ( ! $revision instanceof WP_Post || (int) $revision->post_parent !== (int) $post->ID ) {
			/* translators: 1: revision id, 2: post id */
			return new WP_Error( 'rdcfe_mcp_not_found', sprintf( __( '%1$d is not a revision of post %2$d. Call list-revisions.', 'rox-dynamic-cpt-fields-engine' ), (int) $input['revision_id'], (int) $post->ID ) );
		}

		$changes = array();

		foreach ( array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
		) as $key => $field ) {
			if ( (string) $post->{$field} !== (string) $revision->{$field} ) {
				$changes[ $key ] = array(
					'before' => 'content' === $key ? self::shorten( (string) $post->{$field} ) : (string) $post->{$field},
					'after'  => 'content' === $key ? self::shorten( (string) $revision->{$field} ) : (string) $revision->{$field},
				);
			}
		}

		if ( array() === $changes ) {
			return new WP_Error( 'rdcfe_mcp_no_changes', __( 'Nothing to do: the post already has this revision\'s title, content and excerpt.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$impact = array( __( 'Field values, terms and the featured image are not part of revisions and stay as they are.', 'rox-dynamic-cpt-fields-engine' ) );

		if ( 'publish' === $post->post_status ) {
			$impact[] = __( 'The post is published, so the change shows on the site at once.', 'rox-dynamic-cpt-fields-engine' );
		}

		return array(
			/* translators: 1: post title, 2: revision date */
			'summary'     => sprintf( 'Restore "%1$s" to its revision of %2$s.', $post->post_title, $revision->post_date ),
			'preview'     => array(
				'id'          => (int) $post->ID,
				'revision_id' => (int) $revision->ID,
				'changes'     => $changes,
			),
			'impact'      => $impact,
			'warnings'    => array(),
			'fingerprint' => $post->post_modified . '|' . md5( (string) $post->post_content ),
			'revision'    => $revision,
		);
	}

	/**
	 * Restore it.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		$done = wp_restore_post_revision( (int) $plan['revision']->ID );

		if ( ! $done || is_wp_error( $done ) ) {
			return is_wp_error( $done ) ? $done : new WP_Error( 'rdcfe_mcp_failed', __( 'WordPress did not restore the revision.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$post = get_post( (int) $input['id'] );

		return array(
			'id'       => (int) $input['id'],
			'title'    => $post ? $post->post_title : '',
			'modified' => $post ? $post->post_modified : '',
			'note'     => 'The state before the restore is now a revision too.',
		);
	}
}
