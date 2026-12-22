<?php
/**
 * MCP Tool: set-config-status
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Config;

use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SetConfigStatus
 */
class SetConfigStatus extends AbstractConfigWriteAbility {

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'set-config-status';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Enable or disable a configuration', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Enables (publish) or disables (draft) a saved configuration without deleting it. Disabling is the safe, reversible alternative to deleting: nothing is lost, and enabling brings it back. Works in two calls: the first returns a preview of the effect (for example how many posts become unreachable) and a confirm_token, and saves nothing. Call again with the same arguments plus confirm_token to apply.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array( 'type' => $this->type_property() )
			+ $this->identifier_properties()
			+ array(
				'status' => array(
					'type'        => 'string',
					'enum'        => array( 'publish', 'draft' ),
					'description' => 'publish to enable, draft to disable.',
				),
			)
			+ $this->token_property();
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'type', 'status' );
	}

	/**
	 * Work out the status change.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function plan( array $input ): array|WP_Error {
		$base = $this->rest_base( $input );

		if ( is_wp_error( $base ) ) {
			return $base;
		}

		$id = $this->resolve_id( $input );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$stored = $this->dispatch( 'GET', $base . '/' . $id );

		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		$type   = (string) $input['type'];
		$status = 'draft' === ( $input['status'] ?? '' ) ? 'draft' : 'publish';
		$old    = (string) ( $stored['status'] ?? '' );
		$title  = (string) ( $stored['title'] ?? '' );
		$slug   = self::registered_slug( $stored );

		if ( $old === $status ) {
			return new WP_Error(
				'rdcfe_mcp_no_changes',
				sprintf(
					/* translators: %s: status */
					__( 'Nothing to do: it is already %s.', 'rox-dynamic-cpt-fields-engine' ),
					'publish' === $status ? 'enabled (publish)' : 'disabled (draft)'
				)
			);
		}

		return array(
			'summary'     => sprintf( '%s %s "%s" (id %d).', 'publish' === $status ? 'Enable' : 'Disable', strtolower( $this->type_label( $type ) ), $title, $id ),
			'preview'     => array(
				'action' => 'set-status',
				'type'   => $type,
				'id'     => $id,
				'slug'   => $slug,
				'status' => array(
					'before' => $old,
					'after'  => $status,
				),
			),
			'impact'      => $this->impact_status( $type, $slug, is_array( $stored['data'] ?? null ) ? $stored['data'] : array(), $status, $id ),
			'warnings'    => array(),
			'fingerprint' => $old . '|' . ( $stored['updated_at'] ?? '' ),
			'base'        => $base,
			'id'          => $id,
			'status'      => $status,
		);
	}

	/**
	 * Change the status through the plugin's own route.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		return $this->dispatch( 'POST', $plan['base'] . '/' . $plan['id'] . '/status', array( 'status' => $plan['status'] ) );
	}
}
