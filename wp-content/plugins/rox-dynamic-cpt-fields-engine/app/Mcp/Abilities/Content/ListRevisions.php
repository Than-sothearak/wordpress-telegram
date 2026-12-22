<?php
/**
 * MCP Tool: list-revisions
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Mcp\Abilities\AbstractAbility;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ListRevisions
 */
class ListRevisions extends AbstractAbility {

	use RevisionHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'list-revisions';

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
		return __( 'List revisions', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Lists the saved revisions of a post (newest first): id, date, author, title and the start of the content. Also works for the page that holds a Gutenberg template\'s design (its id is in get-template-design). WordPress revisions keep only title, content and excerpt; field values, terms and the featured image are not in them. Use restore-revision to go back to one.';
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
				'description' => 'Post id.',
			),
		);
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

		$post = $this->revision_parent( (int) $input['id'] );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$items = array();

		foreach ( wp_get_post_revisions( $post->ID, array( 'order' => 'DESC' ) ) as $revision ) {
			$items[] = $this->revision_brief( $revision );
		}

		return array(
			'post'      => array(
				'id'       => (int) $post->ID,
				'title'    => $post->post_title,
				'modified' => $post->post_modified,
			),
			'revisions' => $items,
			'note'      => array() === $items ? 'No revisions yet: WordPress saves one each time the post is changed.' : 'Revisions hold title, content and excerpt only.',
		);
	}
}
