<?php
/**
 * MCP Tool: trash-post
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
 * Class TrashPost
 */
class TrashPost extends AbstractWriteAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'trash-post';

	/**
	 * Delete level: needs the Delete switch (and the Content switch).
	 *
	 * @var bool
	 */
	protected bool $destructive = true;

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
		return __( 'Move a post to the Trash', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Moves a post (content) of a post type Dynamic Fields Engine manages to the Trash. Its fields and terms are kept, and it can be restored from the Trash in the WordPress admin; nothing is deleted for good. Only do this when the user asked for it. To just hide a post, prefer update-post with status draft. Works in two calls: the first returns a preview and a confirm_token, and changes nothing. Call again with the same arguments plus confirm_token to move it.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return $this->id_property() + $this->token_property();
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
	 * Describe the move.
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

		if ( ! current_user_can( 'delete_post', $post->ID ) ) {
			return new WP_Error( 'rdcfe_mcp_forbidden', __( 'You may not move this post to the Trash.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		if ( ! EMPTY_TRASH_DAYS ) {
			return new WP_Error( 'rdcfe_mcp_no_trash', __( 'This site has the Trash turned off (EMPTY_TRASH_DAYS is 0), so moving a post there would delete it for good. Nothing was changed; delete it in the WordPress admin if that is really wanted.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$warnings = array();

		if ( (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			$warnings[] = __( 'This is the site\'s front page.', 'rox-dynamic-cpt-fields-engine' );
		}

		if ( (int) get_option( 'page_for_posts' ) === (int) $post->ID ) {
			$warnings[] = __( 'This is the site\'s posts page.', 'rox-dynamic-cpt-fields-engine' );
		}

		$impact = array(
			/* translators: %d: days */
			sprintf( __( 'It can be restored from the Trash in the WordPress admin; WordPress empties the Trash after %d days.', 'rox-dynamic-cpt-fields-engine' ), (int) EMPTY_TRASH_DAYS ),
		);

		if ( 'publish' === $post->post_status ) {
			$impact[] = __( 'It disappears from the site at once, and links to it stop working.', 'rox-dynamic-cpt-fields-engine' );
		}

		return array(
			'summary'     => sprintf( 'Move "%s" (id %d) to the Trash.', $post->post_title, $post->ID ),
			'preview'     => $this->brief( $post ),
			'impact'      => $impact,
			'warnings'    => $warnings,
			'fingerprint' => $post->post_status . '|' . $post->post_modified,
			'post'        => $post,
		);
	}

	/**
	 * Move it.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		/** @var WP_Post $post */
		$post   = $plan['post'];
		$result = wp_trash_post( (int) $post->ID );

		if ( ! $result instanceof WP_Post ) {
			return new WP_Error( 'rdcfe_mcp_failed', __( 'WordPress did not move the post to the Trash.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		return array(
			'id'     => (int) $post->ID,
			'title'  => $post->post_title,
			'status' => 'trash',
			'note'   => 'Restore it from the Trash in the WordPress admin if needed.',
		);
	}
}
