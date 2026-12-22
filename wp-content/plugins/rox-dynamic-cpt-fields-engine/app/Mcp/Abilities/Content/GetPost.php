<?php
/**
 * MCP Tool: get-post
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
 * Class GetPost
 */
class GetPost extends AbstractAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'get-post';

	/**
	 * Needs the Content switch.
	 *
	 * @var string
	 */
	protected string $switch = 'mcp_content_enable';

	/**
	 * Field values are shown as saved; nothing is removed from them.
	 *
	 * @var bool
	 */
	protected bool $redact_output = false;

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Get a post', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Returns one post of a post type Dynamic Fields Engine manages: title, slug, status, dates, link, content, excerpt, featured image, terms by taxonomy, and every field of the post with its label, type, where it comes from (the post type or a field group) and its saved value. Use it before update-post, so you change only what the user asked for.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return $this->id_property();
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
	 * Run the tool.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function run( array $input ): array|WP_Error {
		$this->content( true );

		$post = $this->find_post( (int) ( $input['id'] ?? 0 ), true );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( ! current_user_can( 'read_post', $post->ID ) ) {
			return new WP_Error( 'rdcfe_mcp_forbidden', __( 'You may not read this post.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$fields = array();

		foreach ( $this->content()->fields( $post->post_type, $this->content()->context_for_post( $post ) ) as $name => $field ) {
			$fields[] = ContentFields::describe( $field ) + array( 'value' => ContentFields::display( $field, get_post_meta( $post->ID, (string) $name, true ) ) );
		}

		$image = (int) get_post_thumbnail_id( $post );

		return $this->brief( $post ) + array(
			'content'        => $post->post_content,
			'excerpt'        => $post->post_excerpt,
			'featured_image' => $image > 0 ? array(
				'id'  => $image,
				'url' => (string) wp_get_attachment_image_url( $image, 'full' ),
			) : null,
			'terms'          => $this->terms_of( $post ),
			'fields'         => $fields,
			'edit_link'      => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
		);
	}
}
