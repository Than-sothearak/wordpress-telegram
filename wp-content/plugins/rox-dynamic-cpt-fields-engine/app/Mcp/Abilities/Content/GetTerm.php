<?php
/**
 * MCP Tool: get-term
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
 * Class GetTerm
 */
class GetTerm extends AbstractAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'get-term';

	/**
	 * Needs the Content switch.
	 *
	 * @var string
	 */
	protected string $switch = 'mcp_content_enable';

	/**
	 * Field values are shown as saved.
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
		return __( 'Get a term', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Returns one term of a taxonomy Dynamic Fields Engine manages: name, slug, parent, description, post count, link, and every field of the term with its label, type, where it comes from and its saved value. Use it before update-term.';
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
				'description' => 'Term id, from list-terms.',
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

		$term = $this->find_term( (int) $input['id'] );

		if ( is_wp_error( $term ) ) {
			return $term;
		}

		$fields = array();

		foreach ( $this->content()->term_fields( $term->taxonomy, $this->content()->term_context( $term, $term->taxonomy ) ) as $name => $field ) {
			$fields[] = ContentFields::describe( $field ) + array( 'value' => ContentFields::display( $field, get_term_meta( $term->term_id, (string) $name, true ) ) );
		}

		return $this->term_brief( $term ) + array(
			'fields'    => $fields,
			'edit_link' => (string) get_edit_term_link( $term ),
		);
	}
}
