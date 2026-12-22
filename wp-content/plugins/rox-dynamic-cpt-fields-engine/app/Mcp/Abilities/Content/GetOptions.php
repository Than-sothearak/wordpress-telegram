<?php
/**
 * MCP Tool: get-options
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Admin\OptionsPageStorage;
use RDCFE\Mcp\Abilities\AbstractAbility;
use RDCFE\Mcp\Services\ContentFields;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GetOptions
 */
class GetOptions extends AbstractAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'get-options';

	/**
	 * Needs the Content switch.
	 *
	 * @var string
	 */
	protected string $switch = 'mcp_content_enable';

	/**
	 * Values are shown as saved.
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
		return __( 'Get options page values', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Reads the saved values of an options page made with Dynamic Fields Engine (site-wide settings such as a phone number or a logo). Without menu_slug: the options pages and how many fields each has. With menu_slug: every field of the page with its label, type, where it comes from and its saved value. Use it before update-options. To change the page itself (its fields, title, menu), use the *-config tools with type options_page.';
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
				'description' => 'Menu slug of the options page. Omit to list the pages.',
			),
		);
	}

	/**
	 * Run the tool.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function run( array $input ): array|WP_Error {
		$this->content( true );

		$pages = $this->content()->options_pages();
		$slug  = trim( (string) ( $input['menu_slug'] ?? '' ) );

		if ( '' === $slug ) {
			$list = array();

			foreach ( $pages as $menu_slug => $config ) {
				$list[] = array(
					'menu_slug' => $menu_slug,
					'title'     => (string) ( $config['data']['page_title'] ?? $config['title'] ?? '' ),
					'fields'    => count( $this->content()->options_fields( $config, $menu_slug ) ),
				);
			}

			return array(
				'options_pages' => $list,
				'next_step'     => 'Call get-options with a menu_slug to see its fields and values.',
			);
		}

		$page = self::find_page( $pages, $slug );

		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$stored = OptionsPageStorage::read( $slug, (array) $page['data'] );
		$fields = array();

		foreach ( $this->content()->options_fields( $page, $slug ) as $name => $field ) {
			$fields[] = ContentFields::describe( $field ) + array( 'value' => ContentFields::display( $field, $stored[ $name ] ?? '' ) );
		}

		return array(
			'menu_slug' => $slug,
			'title'     => (string) ( $page['data']['page_title'] ?? $page['title'] ?? '' ),
			'fields'    => $fields,
			'edit_link' => admin_url( 'admin.php?page=' . rawurlencode( $slug ) ),
		);
	}

	/**
	 * The options page with this menu slug, if the user may change it.
	 *
	 * @param array<string, array<string, mixed>> $pages Pages by menu slug.
	 * @param string                              $slug  Menu slug.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function find_page( array $pages, string $slug ): array|WP_Error {
		if ( ! isset( $pages[ $slug ] ) ) {
			return new WP_Error(
				'rdcfe_mcp_not_found',
				sprintf(
					/* translators: 1: menu slug, 2: list of menu slugs */
					__( 'No published options page with the menu slug "%1$s". Options pages: %2$s.', 'rox-dynamic-cpt-fields-engine' ),
					$slug,
					implode( ', ', array_keys( $pages ) ) ?: 'none'
				)
			);
		}

		$capability = (string) ( $pages[ $slug ]['data']['capability'] ?? 'manage_options' );

		if ( ! current_user_can( '' !== $capability ? $capability : 'manage_options' ) ) {
			return new WP_Error( 'rdcfe_mcp_forbidden', __( 'You may not change this options page.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		return $pages[ $slug ];
	}
}
