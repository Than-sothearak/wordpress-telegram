<?php
/**
 * MCP Tool: delete-config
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
 * Class DeleteConfig
 *
 * The plugin deletes a configuration permanently (no trash) and does not check
 * what still uses it. So the preview spells out what stays behind, and the
 * result returns the whole deleted configuration, ready for create-config.
 */
class DeleteConfig extends AbstractConfigWriteAbility {

	/**
	 * Delete level: reachable only while the Delete switch is on.
	 *
	 * @var bool
	 */
	protected bool $destructive = true;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'delete-config';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Delete a configuration', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Permanently deletes a saved configuration (there is no trash). Only use it when the user asked to delete. Prefer set-config-status with draft, which disables it and can be undone. Posts, terms and saved field values are not deleted, but they can no longer be reached. Works in two calls: the first returns a preview of what is deleted and what stays behind, and a confirm_token, and deletes nothing. Show that to the user and get a clear yes; then call again with the same arguments plus confirm_token. The result contains `recreate`: the arguments for create-config that bring the configuration back (it gets a new id).';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array( 'type' => $this->type_property() )
			+ $this->identifier_properties()
			+ $this->token_property();
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'type' );
	}

	/**
	 * Work out the deletion.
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

		$type  = (string) $input['type'];
		$title = (string) ( $stored['title'] ?? '' );
		$slug  = self::registered_slug( $stored );
		$data  = is_array( $stored['data'] ?? null ) ? $stored['data'] : array();

		$recreate = array(
			'type'   => $type,
			'title'  => $title,
			'status' => (string) ( $stored['status'] ?? 'publish' ),
			'data'   => $data,
		);

		return array(
			'summary'     => sprintf( 'Permanently delete %s "%s" (id %d, slug "%s").', strtolower( $this->type_label( $type ) ), $title, $id, $slug ),
			'preview'     => array(
				'action' => 'delete',
				'type'   => $type,
				'id'     => $id,
				'slug'   => $slug,
				'title'  => $title,
				'status' => $recreate['status'],
			),
			'impact'      => $this->impact_delete( $type, $slug, $data, $id ),
			'warnings'    => array( 'This cannot be undone from the trash: the configuration is deleted permanently. Disabling it with set-config-status is reversible.' ),
			// The plan stands only while the saved configuration is the one shown.
			'fingerprint' => md5( (string) wp_json_encode( array( $data, $title, $recreate['status'], $stored['updated_at'] ?? '' ) ) ),
			'base'        => $base,
			'id'          => $id,
			'recreate'    => $recreate,
		);
	}

	/**
	 * Delete through the plugin's own route, and hand back what was deleted.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		$result = $this->dispatch( 'DELETE', $plan['base'] . '/' . $plan['id'] );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'deleted'  => true,
			'id'       => $plan['id'],
			'recreate' => $plan['recreate'],
		);
	}
}
