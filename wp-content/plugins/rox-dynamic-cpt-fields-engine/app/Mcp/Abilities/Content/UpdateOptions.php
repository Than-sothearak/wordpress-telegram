<?php
/**
 * MCP Tool: update-options
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Admin\OptionsPageStorage;
use RDCFE\Mcp\Abilities\AbstractWriteAbility;
use RDCFE\Mcp\Services\ContentFields;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class UpdateOptions
 */
class UpdateOptions extends AbstractWriteAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'update-options';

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
		return __( 'Update options page values', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Changes saved values of an options page made with Dynamic Fields Engine. Only the fields you send change; the others keep their values. Call get-options first. Works in two calls: the first checks the values and returns a preview (before and after for each field) and a confirm_token, and saves nothing. Call again with the same arguments plus confirm_token to save.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array(
			'menu_slug' => array(
				'type'        => 'string',
				'description' => 'Menu slug of the options page.',
			),
			'fields'    => array(
				'type'                 => 'object',
				'description'          => 'Values by field name, as get-options lists them. null or "" clears a field.',
				'additionalProperties' => true,
			),
		) + $this->token_property();
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'menu_slug', 'fields' );
	}

	/**
	 * Work out every change.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function plan( array $input ): array|WP_Error {
		$this->content( true );

		$slug = trim( (string) $input['menu_slug'] );
		$page = GetOptions::find_page( $this->content()->options_pages(), $slug );

		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$defs   = $this->content()->options_fields( $page, $slug );
		$fields = $this->check_fields( $defs, (array) ( $input['fields'] ?? array() ) );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$stored  = OptionsPageStorage::read( $slug, (array) $page['data'] );
		$changes = array();

		foreach ( $fields as $name => $value ) {
			$before = $stored[ $name ] ?? '';

			if ( ContentFields::same( $before, $value ) ) {
				unset( $fields[ $name ] );
				continue;
			}

			$changes[ $name ] = array(
				'before' => ContentFields::display( $defs[ $name ], $before ),
				'after'  => ContentFields::display( $defs[ $name ], $value ),
			);
		}

		if ( array() === $changes ) {
			return new WP_Error( 'rdcfe_mcp_no_changes', __( 'Nothing to do: the options page already has these values.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		return array(
			/* translators: 1: page title, 2: number of changes */
			'summary'     => sprintf( 'Update the options page "%1$s": %2$d change(s).', (string) ( $page['data']['page_title'] ?? $page['title'] ?? $slug ), count( $changes ) ),
			'preview'     => array(
				'menu_slug' => $slug,
				'changes'   => $changes,
			),
			'impact'      => array( __( 'These values are site-wide: everywhere the site shows them changes at once.', 'rox-dynamic-cpt-fields-engine' ) ),
			'warnings'    => array(),
			'fingerprint' => md5( (string) wp_json_encode( $stored ) ),
			'page'        => $page,
			'fields'      => $fields,
		);
	}

	/**
	 * Save the values, keeping every field that was not sent.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		$slug   = trim( (string) $input['menu_slug'] );
		$data   = (array) $plan['page']['data'];
		$values = array_merge( OptionsPageStorage::read( $slug, $data ), (array) $plan['fields'] );

		if ( ! OptionsPageStorage::write( $slug, $data, $values ) ) {
			return new WP_Error( 'rdcfe_mcp_failed', __( 'The values could not be saved.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		return array(
			'menu_slug' => $slug,
			'saved'     => array_keys( (array) $plan['fields'] ),
			'edit_link' => admin_url( 'admin.php?page=' . rawurlencode( $slug ) ),
		);
	}
}
