<?php
/**
 * MCP Abstract Ability
 *
 * Base for one tool an AI client can call. The same object serves two ways in:
 * the WordPress Abilities API and the built-in MCP server. Both run the same
 * permission check, the same Edit/Delete switches and the same `run()`.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities;

use RDCFE\Mcp\Services\McpSettings;
use RDCFE\REST\RestManager;
use Throwable;
use WP_Error;
use WP_REST_Request;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AbstractAbility
 */
abstract class AbstractAbility {

	/**
	 * Ability category and id prefix.
	 */
	public const CATEGORY = 'rdcfe';

	/**
	 * Way in: the built-in MCP server.
	 */
	public const CHANNEL_SERVER = 'server';

	/**
	 * Way in: the WordPress Abilities API.
	 */
	public const CHANNEL_ABILITIES = 'abilities';

	/**
	 * Capability every tool needs.
	 */
	private const CAPABILITY = 'manage_options';

	/**
	 * Keys removed, at any depth, from the result of a tool that keeps `$redact_output` on
	 * (for example get-health and list-configs).
	 *
	 * Tools that return or change a saved configuration (get-config and the write tools)
	 * turn it off on purpose: they must show the data exactly as saved, or an update merged
	 * over it would drop the key. A configuration's own keys are settings, not site
	 * credentials; a key with one of these names inside a configuration is therefore shown.
	 */
	protected const HIDDEN_FIELDS = array( 'api_key', 'openai_api_key', 'api_secret', 'secret', 'password', 'license_key' );

	/**
	 * Tool name without the category prefix, for example `list-configs`.
	 *
	 * @var string
	 */
	protected string $name = '';

	/**
	 * Whether the tool only reads.
	 *
	 * @var bool
	 */
	protected bool $read_only = true;

	/**
	 * Whether the tool deletes data. This alone makes a tool `delete` level (it then needs
	 * the Delete switch and is announced as destructive): a delete tool is a write tool,
	 * built on AbstractWriteAbility or a subclass, with this set to true.
	 *
	 * @var bool
	 */
	protected bool $destructive = false;

	/**
	 * Switch this tool needs on top of its level, for example `mcp_content_enable`
	 * for the content tools. Empty for none.
	 *
	 * @var string
	 */
	protected string $switch = '';

	/**
	 * Whether repeating the same call changes nothing more.
	 *
	 * @var bool
	 */
	protected bool $idempotent = true;

	/**
	 * Whether keys in HIDDEN_FIELDS are removed from the result.
	 *
	 * A tool that returns a saved configuration as it is stored turns this off:
	 * dropping a key there would change the data, so an update merged over it
	 * would lose the key.
	 *
	 * @var bool
	 */
	protected bool $redact_output = true;

	/**
	 * What the last call did: `run` for a read tool, `preview` or `apply` for a write tool.
	 *
	 * @var string
	 */
	protected string $phase = 'run';

	/**
	 * Human-readable label.
	 *
	 * @return string
	 */
	abstract public function label(): string;

	/**
	 * Description written for the model: what it returns, when to use it, side effects.
	 *
	 * @return string
	 */
	abstract public function description(): string;

	/**
	 * JSON Schema `properties` of the input object.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	abstract protected function properties(): array;

	/**
	 * Run the tool for already validated input.
	 *
	 * Return an associative array (lists go under a key such as `items`), or a
	 * WP_Error to report a failure the model can read.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	abstract protected function run( array $input ): array|WP_Error;

	/**
	 * Required input properties.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array();
	}

	/**
	 * Full ability id, for example `rdcfe/list-configs`.
	 *
	 * @return string
	 */
	public function id(): string {
		return self::CATEGORY . '/' . $this->name;
	}

	/**
	 * Tool name on the wire, without the category prefix.
	 *
	 * @return string
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * Gating level: `read`, `edit` or `delete`.
	 *
	 * @return string
	 */
	public function level(): string {
		if ( $this->destructive ) {
			return 'delete';
		}

		return $this->read_only ? 'read' : 'edit';
	}

	/**
	 * Switch this tool needs on top of its level, or an empty string.
	 *
	 * @return string
	 */
	public function extra_switch(): string {
		return $this->switch;
	}

	/**
	 * Whether the switches currently let this tool be reached through a way in.
	 *
	 * @param string $channel `server` or `abilities`.
	 * @return bool
	 */
	public function is_enabled( string $channel = self::CHANNEL_SERVER ): bool {
		$way_in = self::CHANNEL_ABILITIES === $channel ? 'mcp_abilities_api_enable' : 'mcp_server_enable';

		if ( ! McpSettings::is_on( $way_in ) ) {
			return false;
		}

		if ( '' !== $this->switch && ! McpSettings::is_on( $this->switch ) ) {
			return false;
		}

		switch ( $this->level() ) {
			case 'delete':
				return McpSettings::is_on( 'mcp_delete_enable' );
			case 'edit':
				return McpSettings::is_on( 'mcp_edit_enable' );
			default:
				return true;
		}
	}

	/**
	 * Permission check: the switches first, then the signed-in user's capability.
	 *
	 * @param string $channel `server` or `abilities`.
	 * @return bool
	 */
	public function permission( string $channel = self::CHANNEL_SERVER ): bool {
		return is_user_logged_in()
			&& $this->is_enabled( $channel )
			&& current_user_can( self::CAPABILITY );
	}

	/**
	 * Input JSON Schema as PHP arrays.
	 *
	 * @return array<string, mixed>
	 */
	public function input_schema(): array {
		$schema = array(
			'type'                 => 'object',
			'properties'           => $this->properties(),
			'additionalProperties' => false,
		);

		if ( array() !== $this->required() ) {
			$schema['required'] = $this->required();
		}

		return $schema;
	}

	/**
	 * Behaviour hints, always concrete booleans (strict clients reject nulls).
	 *
	 * @return array{readonly: bool, destructive: bool, idempotent: bool}
	 */
	public function annotations(): array {
		return array(
			'readonly'    => $this->read_only && ! $this->destructive,
			'destructive' => $this->destructive,
			'idempotent'  => $this->idempotent,
		);
	}

	/**
	 * Validate and sanitize raw arguments against the input schema.
	 *
	 * @param array<string, mixed> $args Arguments from the client.
	 * @return array<string, mixed>|WP_Error
	 */
	public function prepare_input( array $args ): array|WP_Error {
		$schema = $this->input_schema();
		$valid  = rest_validate_value_from_schema( $args, $schema, 'arguments' );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		return (array) rest_sanitize_value_from_schema( $args, $schema, 'arguments' );
	}

	/**
	 * Execute the tool.
	 *
	 * Never throws: an unexpected failure becomes a generic error so no internal
	 * detail reaches the client. Hidden fields are stripped from the result.
	 *
	 * @param mixed $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( mixed $input = null ): array|WP_Error {
		$this->phase = 'run';

		try {
			$result = $this->run( is_array( $input ) ? $input : array() );
		} catch ( Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'RDCFE MCP tool ' . $this->name . ' failed: ' . $e->getMessage() );
			}

			$result = new WP_Error(
				'rdcfe_mcp_failed',
				__( 'The tool failed unexpectedly.', 'rox-dynamic-cpt-fields-engine' )
			);
		}

		$ok = ! is_wp_error( $result );

		/**
		 * Fires after an MCP tool ran, so a site can log what an AI client did.
		 *
		 * @since 1.3.0
		 *
		 * @param string $tool    Tool name.
		 * @param int    $user_id User the tool ran as.
		 * @param string $level   `read`, `edit` or `delete`.
		 * @param bool   $ok      Whether it succeeded.
		 * @param string $phase   `run` for a read tool; `preview` or `apply` for a write tool.
		 */
		try {
			do_action( 'rdcfe_mcp_tool_called', $this->name, get_current_user_id(), $this->level(), $ok, $this->phase );
		} catch ( Throwable $e ) {
			// A failing listener (a site's logger) must not change the answer: after an apply
			// the change is already saved, and its token is already used.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'RDCFE MCP rdcfe_mcp_tool_called listener failed: ' . $e->getMessage() );
			}
		}

		return $ok && $this->redact_output ? self::strip( $result ) : $result;
	}

	/**
	 * Arguments for `wp_register_ability()`.
	 *
	 * @return array<string, mixed>
	 */
	public function definition(): array {
		return array(
			'label'               => $this->label(),
			'description'         => $this->description(),
			'category'            => self::CATEGORY,
			'permission_callback' => function (): bool {
				return $this->permission( self::CHANNEL_ABILITIES );
			},
			'execute_callback'    => array( $this, 'execute' ),
			// `default` lets a client call a tool with no arguments at all. WordPress reads
			// `properties` as an array, so the `{}` form used for `tools/list` must not go in here.
			'input_schema'        => array_merge( $this->input_schema(), array( 'default' => array() ) ),
			'output_schema'       => array( 'type' => 'object' ),
			'meta'                => array(
				'show_in_rest' => true,
				// Abilities are private to MCP clients until they opt in. We opt in to MCP only.
				'mcp'          => array( 'public' => true ),
				'annotations'  => array_merge( $this->annotations(), array( 'openWorldHint' => false ) ),
			),
		);
	}

	/**
	 * Make a schema safe to encode: empty `properties` must be `{}`, not `[]`
	 * (strict clients drop every tool that has `[]`).
	 *
	 * @param array<string, mixed> $schema Schema.
	 * @return array<string, mixed>
	 */
	public static function normalize_schema( array $schema ): array {
		if ( array_key_exists( 'properties', $schema ) ) {
			if ( empty( $schema['properties'] ) ) {
				$schema['properties'] = new \stdClass();
			} elseif ( is_array( $schema['properties'] ) ) {
				foreach ( $schema['properties'] as $key => $property ) {
					if ( is_array( $property ) ) {
						$schema['properties'][ $key ] = self::normalize_schema( $property );
					}
				}
			}
		}

		if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
			$schema['items'] = self::normalize_schema( $schema['items'] );
		}

		return $schema;
	}

	/**
	 * Call one of the plugin's own REST routes as the current user.
	 *
	 * Going through the route keeps validation, hooks, rewrite flush and
	 * permission checks identical to the admin UI.
	 *
	 * @param string               $method GET, POST, PUT or DELETE.
	 * @param string               $route  Route below `rdcfe/v1`, for example `post-types/12`.
	 * @param array<string, mixed> $params Query (GET) or JSON body (others).
	 * @return array<string, mixed>|WP_Error
	 */
	protected function dispatch( string $method, string $route, array $params = array() ): array|WP_Error {
		$request = new WP_REST_Request( $method, '/' . RestManager::NAMESPACE . '/' . ltrim( $route, '/' ) );

		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $params ) );
		}

		$response = rest_do_request( $request );

		if ( $response->is_error() ) {
			$error = $response->as_error();

			return new WP_Error(
				(string) $error->get_error_code(),
				$this->error_message( $error ),
				array( 'status' => $response->get_status() )
			);
		}

		$data = $response->get_data();

		// Not redacted here: a tool that merges changes over stored data needs every key.
		// `execute()` redacts the final result for the tools that want it.
		return is_array( $data ) ? $data : array( 'result' => $data );
	}

	/**
	 * Error text for the model, with the validation details when the route gave any.
	 *
	 * @param WP_Error $error Error from a REST route.
	 * @return string
	 */
	private function error_message( WP_Error $error ): string {
		$message = $error->get_error_message();
		$data    = $error->get_error_data();
		$details = is_array( $data ) ? ( $data['details'] ?? null ) : null;

		if ( ! is_array( $details ) || empty( $details['errors'] ) || ! is_array( $details['errors'] ) ) {
			return $message;
		}

		$lines = array();

		foreach ( $details['errors'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['message'] ) ) {
				continue;
			}

			$where   = (string) ( $item['path'] ?? $item['field'] ?? '' );
			$lines[] = '' !== $where ? $where . ': ' . $item['message'] : (string) $item['message'];
		}

		return array() === $lines ? $message : $message . ' ' . implode( '; ', $lines );
	}

	/**
	 * Remove hidden keys at any depth.
	 *
	 * @param mixed $data Result data.
	 * @return mixed
	 */
	protected static function strip( mixed $data ): mixed {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && in_array( $key, self::HIDDEN_FIELDS, true ) ) {
				unset( $data[ $key ] );
				continue;
			}

			$data[ $key ] = self::strip( $value );
		}

		return $data;
	}
}
