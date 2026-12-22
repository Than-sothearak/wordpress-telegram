<?php
/**
 * MCP Server
 *
 * Built-in MCP server: JSON-RPC 2.0 over the Streamable HTTP transport, tools
 * only, stateless (no sessions, no event stream). It needs no add-on plugin.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Server;

use RDCFE\Mcp\Abilities\AbstractAbility;
use RDCFE\Mcp\McpBootstrap;
use RDCFE\Mcp\Services\ConfigTypes;
use RDCFE\Mcp\Services\McpSettings;
use RDCFE\REST\RestManager;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class McpServer
 */
class McpServer {

	/**
	 * Protocol revisions this server speaks, newest first.
	 */
	public const PROTOCOL_VERSIONS = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );

	/**
	 * Server id used in `serverInfo`.
	 */
	public const SERVER_ID = 'rox-dynamic-fields';

	/**
	 * Largest request body accepted, in bytes (enough for a large field group).
	 */
	public const MAX_BODY = 2097152;

	/**
	 * Most messages one batch may carry.
	 */
	public const MAX_BATCH = 20;

	private const PARSE_ERROR      = -32700;
	private const INVALID_REQUEST  = -32600;
	private const METHOD_NOT_FOUND = -32601;
	private const INVALID_PARAMS   = -32602;
	private const INTERNAL_ERROR   = -32603;

	/**
	 * Supplies the tool objects (tests pass their own).
	 *
	 * @var callable|null
	 */
	private $abilities_source;

	/**
	 * Constructor.
	 *
	 * @param callable|null $abilities_source Returns the tool objects. Defaults to the bootstrap list.
	 */
	public function __construct( ?callable $abilities_source = null ) {
		$this->abilities_source = $abilities_source;
	}

	/**
	 * Hook the route.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'json_rpc_parse_error' ), 10, 3 );
		// After core's rest_send_allow_header (priority 10), which lists every method the route takes.
		add_filter( 'rest_post_dispatch', array( $this, 'allow_post_only' ), 11, 3 );
	}

	/**
	 * A 405 from this route says "Allow: POST". The route also takes GET and DELETE,
	 * only to answer them with 405 as MCP's Streamable HTTP asks, so core's Allow
	 * header (GET, POST, DELETE) would be wrong.
	 *
	 * @param mixed $response Response.
	 * @param mixed $server   Server.
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public function allow_post_only( $response, $server, $request ) {
		if (
			$response instanceof WP_REST_Response
			&& 405 === $response->get_status()
			&& $request instanceof WP_REST_Request
			&& '/' . RestManager::NAMESPACE . '/' . McpSettings::SERVER_ROUTE === $request->get_route()
		) {
			$response->header( 'Allow', 'POST' );
		}

		return $response;
	}

	/**
	 * Answer a body that is not valid JSON with a JSON-RPC parse error.
	 *
	 * WordPress rejects such a body with its own `rest_invalid_json` error before the
	 * route's callback runs, and an MCP client cannot read that as a JSON-RPC reply.
	 *
	 * @param mixed           $response Response so far.
	 * @param mixed           $server   REST server.
	 * @param WP_REST_Request $request  The request.
	 * @return mixed
	 */
	public function json_rpc_parse_error( $response, $server, $request ) {
		// Read the error code from the data itself, not through as_error(): this route's own
		// JSON-RPC errors (400, 413) have no `code` key, and as_error() then logs PHP warnings.
		if (
			$response instanceof WP_REST_Response
			&& $response->is_error()
			&& $request instanceof WP_REST_Request
			&& '/' . RestManager::NAMESPACE . '/' . McpSettings::SERVER_ROUTE === $request->get_route()
			&& is_array( $response->get_data() )
			&& 'rest_invalid_json' === ( $response->get_data()['code'] ?? '' )
		) {
			return new WP_REST_Response( $this->error( null, self::PARSE_ERROR, 'Parse error' ), 400 );
		}

		return $response;
	}

	/**
	 * Register the endpoint only while the server switch is on, so it answers 404 otherwise.
	 *
	 * @return void
	 */
	public function register_route(): void {
		if ( ! McpSettings::is_on( 'mcp_server_enable' ) ) {
			return;
		}

		register_rest_route(
			RestManager::NAMESPACE,
			'/' . McpSettings::SERVER_ROUTE,
			array(
				'methods'             => array( 'GET', 'POST', 'DELETE' ),
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);
	}

	/**
	 * Only signed-in administrators may connect.
	 *
	 * @return bool|WP_Error
	 */
	public function check_permissions(): bool|WP_Error {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_not_logged_in',
				__( 'Sign in with an Application Password.', 'rox-dynamic-cpt-fields-engine' ),
				array( 'status' => 401 )
			);
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'This user may not use the MCP server.', 'rox-dynamic-cpt-fields-engine' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Handle one HTTP request.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response {
		// Stateless: there is no event stream to open and no session to end.
		if ( 'POST' !== $request->get_method() ) {
			$response = new WP_REST_Response( null, 405 );
			$response->header( 'Allow', 'POST' );

			return $response;
		}

		list( $status, $body ) = $this->process_body( (string) $request->get_body() );

		return new WP_REST_Response( $body, $status );
	}

	/**
	 * Turn a request body into the HTTP status and JSON-RPC reply.
	 *
	 * @param string $body Raw request body.
	 * @return array{0: int, 1: mixed} Status and body (null for a 202 with no body).
	 */
	public function process_body( string $body ): array {
		if ( strlen( $body ) > self::MAX_BODY ) {
			return array( 413, $this->error( null, self::INVALID_REQUEST, 'Request body too large' ) );
		}

		$message = json_decode( $body, true );

		if ( ! is_array( $message ) ) {
			// Broken JSON is a parse error; valid JSON that is not an object or a batch
			// (`5`, `"hi"`, `true`, `null`) is an invalid request.
			return JSON_ERROR_NONE === json_last_error()
				? array( 400, $this->error( null, self::INVALID_REQUEST, 'Invalid Request' ) )
				: array( 400, $this->error( null, self::PARSE_ERROR, 'Parse error' ) );
		}

		// A batch is a JSON array (an empty one too). `array_is_list()` is native from PHP 8.1
		// and polyfilled by WordPress 6.5+, which the plugin requires.
		if ( array_is_list( $message ) ) {
			if ( array() === $message || count( $message ) > self::MAX_BATCH ) {
				return array( 400, $this->error( null, self::INVALID_REQUEST, 'Invalid Request' ) );
			}

			$replies = array_values( array_filter( array_map( array( $this, 'safe_reply' ), $message ) ) );

			return array() !== $replies ? array( 200, $replies ) : array( 202, null );
		}

		$reply = $this->safe_reply( $message );

		return null !== $reply ? array( 200, $reply ) : array( 202, null );
	}

	/**
	 * Answer one message, turning anything that throws (a filter callback of another
	 * plugin, a broken tool definition) into a JSON-RPC internal error for that message,
	 * so the client always gets JSON it can read instead of an HTML error page.
	 *
	 * @param mixed $message Decoded message.
	 * @return array<string, mixed>|null
	 */
	private function safe_reply( mixed $message ): ?array {
		try {
			return $this->reply( $message );
		} catch ( Throwable $e ) {
			// A notification gets no reply, not even an error.
			if ( is_array( $message ) && ! array_key_exists( 'id', $message ) ) {
				return null;
			}

			return $this->error( is_array( $message ) ? ( $message['id'] ?? null ) : null, self::INTERNAL_ERROR, 'Internal error' );
		}
	}

	/**
	 * Answer one JSON-RPC message. Notifications and client responses get no reply.
	 *
	 * @param mixed $message Decoded message.
	 * @return array<string, mixed>|null
	 */
	private function reply( mixed $message ): ?array {
		if (
			! is_array( $message )
			|| '2.0' !== ( $message['jsonrpc'] ?? '' )
			|| ! isset( $message['method'] )
			|| ! is_string( $message['method'] )
		) {
			// A client response to us, which this server never asks for.
			if ( is_array( $message ) && ( isset( $message['result'] ) || isset( $message['error'] ) ) ) {
				return null;
			}

			return $this->error( is_array( $message ) ? ( $message['id'] ?? null ) : null, self::INVALID_REQUEST, 'Invalid Request' );
		}

		if ( ! array_key_exists( 'id', $message ) ) {
			return null;
		}

		$id     = $message['id'];
		$params = is_array( $message['params'] ?? null ) ? $message['params'] : array();

		switch ( $message['method'] ) {
			case 'initialize':
				return $this->result( $id, $this->initialize( $params ) );
			case 'ping':
				return $this->result( $id, new \stdClass() );
			case 'tools/list':
				return $this->result( $id, array( 'tools' => $this->list_tools() ) );
			case 'tools/call':
				return $this->call_tool( $id, $params );
			case 'resources/list':
				return $this->result( $id, array( 'resources' => array() ) );
			case 'resources/templates/list':
				return $this->result( $id, array( 'resourceTemplates' => array() ) );
			case 'prompts/list':
				return $this->result( $id, array( 'prompts' => array() ) );
			default:
				return $this->error( $id, self::METHOD_NOT_FOUND, 'Method not found: ' . $message['method'] );
		}
	}

	/**
	 * Result of the initialize handshake.
	 *
	 * @param array<string, mixed> $params Handshake params.
	 * @return array<string, mixed>
	 */
	private function initialize( array $params ): array {
		$requested = is_string( $params['protocolVersion'] ?? null ) ? $params['protocolVersion'] : '';

		return array(
			'protocolVersion' => in_array( $requested, self::PROTOCOL_VERSIONS, true ) ? $requested : self::PROTOCOL_VERSIONS[0],
			'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
			'serverInfo'      => array(
				'name'    => self::SERVER_ID,
				'title'   => 'Dynamic Fields Engine',
				'version' => defined( 'RDCFE_VERSION' ) ? RDCFE_VERSION : '',
			),
			'instructions'    => 'Tools to manage Dynamic Fields Engine configuration, one type at a time: ' . ConfigTypes::label_list( 'and' ) . '. When the site allows it, the content tools manage the content itself: posts (list-posts, get-post, create-post, update-post, trash-post; create-posts and update-posts for up to 25 at once; list-revisions, restore-revision), terms (list-terms, get-term, create-term, update-term), options page values (get-options, update-options) and images from a URL (import-media); with Pro also relation pairs (list-related, set-related). The *-config tools never change content. A tool that changes or deletes data returns a preview and a one-time confirmation token first. Show the preview to the user and ask before sending the token back. Never delete anything unless the user asked for it.',
		);
	}

	/**
	 * Tool objects.
	 *
	 * @return array<int, AbstractAbility>
	 */
	private function get_abilities(): array {
		return null !== $this->abilities_source
			? (array) call_user_func( $this->abilities_source )
			: McpBootstrap::abilities();
	}

	/**
	 * Tools the switches currently allow, keyed by wire name.
	 *
	 * @return array<string, AbstractAbility>
	 */
	private function tools(): array {
		$enabled = array();

		foreach ( $this->get_abilities() as $ability ) {
			if ( $ability instanceof AbstractAbility && $ability->is_enabled( AbstractAbility::CHANNEL_SERVER ) ) {
				$enabled[ $ability->id() ] = $ability;
			}
		}

		/**
		 * Filters the ids of the tools the MCP server exposes.
		 *
		 * @since 1.3.0
		 *
		 * @param array<int, string> $ids Ability ids, for example `rdcfe/list-configs`.
		 */
		$allowed = (array) apply_filters( 'rdcfe_mcp_tool_ids', array_keys( $enabled ) );

		$tools = array();

		foreach ( $allowed as $id ) {
			if ( isset( $enabled[ $id ] ) ) {
				$tools[ $enabled[ $id ]->name() ] = $enabled[ $id ];
			}
		}

		return $tools;
	}

	/**
	 * Tool definitions for `tools/list`.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function list_tools(): array {
		$list = array();

		foreach ( $this->tools() as $name => $ability ) {
			$hints = $ability->annotations();

			$list[] = array(
				'name'        => $name,
				'title'       => $ability->label(),
				'description' => $ability->description(),
				'inputSchema' => AbstractAbility::normalize_schema( $ability->input_schema() ),
				'annotations' => array(
					'title'           => $ability->label(),
					'readOnlyHint'    => $hints['readonly'],
					'destructiveHint' => $hints['destructive'],
					'idempotentHint'  => $hints['idempotent'],
					'openWorldHint'   => false,
				),
			);
		}

		return $list;
	}

	/**
	 * Run a tool. A failure inside the tool comes back as an `isError` result the model can read.
	 *
	 * @param mixed                $id     Request id.
	 * @param array<string, mixed> $params Call params.
	 * @return array<string, mixed>
	 */
	private function call_tool( mixed $id, array $params ): array {
		if ( ! is_string( $params['name'] ?? null ) ) {
			return $this->error( $id, self::INVALID_PARAMS, 'name must be a string' );
		}

		$name  = $params['name'];
		$tools = $this->tools();

		if ( ! isset( $tools[ $name ] ) ) {
			return $this->error( $id, self::INVALID_PARAMS, 'Unknown tool: ' . $name );
		}

		$ability = $tools[ $name ];
		$args    = $params['arguments'] ?? array();

		if ( ! is_array( $args ) ) {
			return $this->error( $id, self::INVALID_PARAMS, 'arguments must be an object' );
		}

		if ( ! $ability->permission( AbstractAbility::CHANNEL_SERVER ) ) {
			return $this->result( $id, $this->tool_error( __( 'Permission denied: your WordPress user is not allowed to do this.', 'rox-dynamic-cpt-fields-engine' ) ) );
		}

		// Arguments are arbitrary client JSON: a failure here is a bad request, never a fatal error.
		try {
			$input = $ability->prepare_input( $args );
		} catch ( Throwable $e ) {
			$input = new WP_Error( 'rdcfe_mcp_invalid_input', __( 'The arguments could not be read.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		if ( is_wp_error( $input ) ) {
			return $this->result( $id, $this->tool_error( $input->get_error_message() ) );
		}

		$output = $ability->execute( $input );

		if ( is_wp_error( $output ) ) {
			return $this->result( $id, $this->tool_error( $output->get_error_message() ) );
		}

		return $this->result(
			$id,
			array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => (string) wp_json_encode( $output ),
					),
				),
				'isError' => false,
			)
		);
	}

	/**
	 * Tool result that reports a failure.
	 *
	 * @param string $message Message for the model.
	 * @return array<string, mixed>
	 */
	private function tool_error( string $message ): array {
		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => $message,
				),
			),
			'isError' => true,
		);
	}

	/**
	 * JSON-RPC success envelope.
	 *
	 * @param mixed $id     Request id.
	 * @param mixed $result Result.
	 * @return array<string, mixed>
	 */
	private function result( mixed $id, mixed $result ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * JSON-RPC error envelope.
	 *
	 * @param mixed  $id      Request id.
	 * @param int    $code    JSON-RPC error code.
	 * @param string $message Message.
	 * @return array<string, mixed>
	 */
	private function error( mixed $id, int $code, string $message ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}
}
