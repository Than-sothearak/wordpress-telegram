<?php
/**
 * MCP Tool: create-config
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Config;

use RDCFE\Config\ConfigRepository;
use RDCFE\Mcp\Services\ConfigTypes;
use RDCFE\REST\Endpoints\OptionsPagesEndpoint;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CreateConfig
 */
class CreateConfig extends AbstractConfigWriteAbility {

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'create-config';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Create a configuration', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Creates a configuration: a ' . ConfigTypes::label_list() . '. Call describe-config-type first to see which keys `data` takes. Works in two calls: the first returns a preview (what will be created, side effects, warnings) and a confirm_token, and saves nothing. Show that to the user; if they agree, call again with the same arguments plus confirm_token to create it. Unknown keys, invalid values, a slug that another configuration of the same type already uses, and a second options page in the free version are refused in the preview. For a type that shows a name from its data (for example data.title of a field group or data.page_title of an options page), a `title` alone also fills that name.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array(
			'type'   => $this->type_property(),
			'title'  => array(
				'type'        => 'string',
				'description' => 'Name shown in the plugin. Defaults to the label (or title, page_title or name) in data.',
			),
			'data'   => array(
				'type'        => 'object',
				'description' => 'The configuration settings. See describe-config-type for the keys of this type.',
			),
			'status' => array(
				'type'        => 'string',
				'enum'        => array( 'publish', 'draft' ),
				'default'     => 'publish',
				'description' => 'publish (active) or draft (saved but disabled).',
			),
		) + $this->token_property();
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'type', 'data' );
	}

	/**
	 * Work out the creation.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function plan( array $input ): array|WP_Error {
		$base = $this->rest_base( $input );

		if ( is_wp_error( $base ) ) {
			return $base;
		}

		$type = (string) $input['type'];
		$data = (array) ( $input['data'] ?? array() );

		// A rule of the create route that is not about the data (the free options-page limit):
		// refused here, or the preview would hand out a token the route then refuses.
		$blocked = $this->create_blocked( $type );

		if ( null !== $blocked ) {
			return new WP_Error( $blocked->get_error_code(), __( 'Nothing was saved.', 'rox-dynamic-cpt-fields-engine' ) . ' ' . $blocked->get_error_message() );
		}

		$unknown = $this->check_keys( $type, $data );

		if ( null !== $unknown ) {
			return $unknown;
		}

		$title = trim( (string) ( $input['title'] ?? '' ) );

		if ( '' === $title ) {
			// A relation (Pro) names itself in data.name, and its route takes the title from there.
			$title = trim( (string) ( $data['label'] ?? $data['title'] ?? $data['page_title'] ?? $data['name'] ?? '' ) );
		}

		if ( '' === $title ) {
			return new WP_Error( 'rdcfe_mcp_missing_title', __( 'Nothing was saved. Give a title, or a label in data.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		// The field group route copies the title into data.title when it is missing; do the
		// same before validating, or the validator refuses a title the route would accept.
		// Every type that shows a name from its data (ConfigTypes "heading": an options
		// page's page_title, a Pro relation's name) is filled from a bare title the same way.
		$heading = ConfigTypes::heading( $type );

		if ( null !== $heading && '' === trim( (string) ( $data[ $heading ] ?? '' ) ) ) {
			$data[ $heading ] = $title;
		}

		$warnings = $this->validate_data( $type, $data );

		if ( is_wp_error( $warnings ) ) {
			return $warnings;
		}

		// The repository's own rule: the slug in data, otherwise one made from the title.
		$slug = ConfigRepository::slug_for( $title, $data );

		if ( $this->slug_taken( $type, $slug ) ) {
			return new WP_Error(
				'rdcfe_mcp_slug_taken',
				sprintf(
					/* translators: 1: config type, 2: slug */
					__( 'Nothing was saved. A %1$s with the slug "%2$s" already exists. Pick another slug, or use update-config to change the existing one.', 'rox-dynamic-cpt-fields-engine' ),
					$type,
					$slug
				)
			);
		}

		$problem = $this->slug_problem( $slug );

		if ( null !== $problem ) {
			return new WP_Error( 'rdcfe_mcp_slug_taken', __( 'Nothing was saved.', 'rox-dynamic-cpt-fields-engine' ) . ' ' . $problem );
		}

		$status = 'draft' === ( $input['status'] ?? 'publish' ) ? 'draft' : 'publish';

		return array(
			'summary'     => sprintf( 'Create %s "%s" (slug "%s"), status %s.', strtolower( $this->type_label( $type ) ), $title, $slug, $status ),
			'preview'     => array(
				'action' => 'create',
				'type'   => $type,
				'title'  => $title,
				'slug'   => $slug,
				'status' => $status,
				'data'   => $data,
			),
			'impact'      => $this->impact_create( $type, $slug, $data, $status ),
			'warnings'    => $warnings,
			'fingerprint' => '',
			'base'        => $base,
			'title'       => $title,
			'status'      => $status,
			'data'        => $data,
		);
	}

	/**
	 * Create it through the plugin's own route.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		$params = array(
			'title'  => $plan['title'],
			'data'   => $plan['data'],
			'status' => $plan['status'],
		);

		// A relation (Pro) may reuse the slug of a deleted one that left pairs. The
		// preview said they reconnect, and the user confirmed it; the route asks.
		if ( 'relation' === $input['type'] ) {
			$params['existing_pairs'] = 'keep';
		}

		return $this->dispatch( 'POST', $plan['base'], $params );
	}

	/**
	 * Why the create route would refuse any new configuration of this type, or null.
	 *
	 * @param string $type Config type.
	 * @return WP_Error|null
	 */
	protected function create_blocked( string $type ): ?WP_Error {
		return 'options_page' === $type ? OptionsPagesEndpoint::free_limit_error() : null;
	}
}
