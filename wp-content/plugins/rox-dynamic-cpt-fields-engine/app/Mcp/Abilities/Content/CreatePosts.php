<?php
/**
 * MCP Tool: create-posts (bulk)
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CreatePosts
 */
class CreatePosts extends AbstractBulkPosts {

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'create-posts';

	/**
	 * The single tool.
	 *
	 * @var CreatePost|null
	 */
	private ?CreatePost $one = null;

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Create several posts', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Adds up to 25 posts in one go, each item with the same arguments as create-post (post_type, title, fields, terms and so on; types may differ). Every item is checked first; if any is wrong, nothing is saved and the errors name the items. Works in two calls: the first returns one preview of all items and a confirm_token; call again with the same items plus confirm_token to create them all. Use it instead of many create-post calls.';
	}

	/**
	 * The single tool.
	 *
	 * @return CreatePost
	 */
	protected function single(): CreatePost {
		if ( null === $this->one ) {
			$this->one = new CreatePost();
		}

		return $this->one;
	}

	/**
	 * Summary line.
	 *
	 * @param int $count Items.
	 * @return string
	 */
	protected function bulk_summary( int $count ): string {
		return sprintf( 'Create %d post(s).', $count );
	}
}
