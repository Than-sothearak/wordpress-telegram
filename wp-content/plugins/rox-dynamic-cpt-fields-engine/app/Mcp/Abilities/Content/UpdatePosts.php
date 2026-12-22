<?php
/**
 * MCP Tool: update-posts (bulk)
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
 * Class UpdatePosts
 */
class UpdatePosts extends AbstractBulkPosts {

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'update-posts';

	/**
	 * The single tool.
	 *
	 * @var UpdatePost|null
	 */
	private ?UpdatePost $one = null;

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Update several posts', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Changes up to 25 posts in one go, each item with the same arguments as update-post (id plus only what changes). Every item is checked first; if any is wrong or changes nothing, nothing is saved and the errors name the items. Works in two calls: the first returns one preview of all changes (before and after) and a confirm_token; call again with the same items plus confirm_token to apply them all. Use it instead of many update-post calls, for example to set one field on many posts.';
	}

	/**
	 * The single tool.
	 *
	 * @return UpdatePost
	 */
	protected function single(): UpdatePost {
		if ( null === $this->one ) {
			$this->one = new UpdatePost();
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
		return sprintf( 'Update %d post(s).', $count );
	}
}
