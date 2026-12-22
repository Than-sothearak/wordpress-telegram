<?php
/**
 * Options Pages Endpoint
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\REST\Endpoints;

use RDCFE\REST\RestController;
use RDCFE\Config\ConfigPostType;
use RDCFE\Config\ConfigRepository;
use RDCFE\Schema\Validator;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;

/**
 * Class OptionsPagesEndpoint
 *
 * CRUD endpoints for options page configurations.
 */
class OptionsPagesEndpoint extends RestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected string $rest_base = 'options-pages';

	/**
	 * Config repository.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $repository;

	/**
	 * Schema validator.
	 *
	 * @var Validator
	 */
	private Validator $validator;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->repository = new ConfigRepository();
		$this->validator  = new Validator();
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// List all.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// Single item.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// Duplicate.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/duplicate',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'duplicate_item' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// Toggle status (enable/disable).
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/status',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'toggle_status' ),
					'permission_callback' => array( $this, 'check_permissions' ),
					'args'                => array(
						'status' => array(
							'description' => __( 'New status (publish or draft).', 'rox-dynamic-cpt-fields-engine' ),
							'type'        => 'string',
							'required'    => true,
							'enum'        => array( 'publish', 'draft' ),
						),
					),
				),
			)
		);
	}

	/**
	 * Get all options pages.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$status = $request->get_param( 'status' ) ?? 'all';
		$items  = $this->repository->get_all( 'options_page', $status );

		return $this->success( $items );
	}

	/**
	 * Get single options page.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = $this->validate_id( $request->get_param( 'id' ) );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$item = $this->repository->get( $id );

		if ( ! $item || 'options_page' !== $item['config_type'] ) {
			return $this->error( 'not_found', __( 'Options page not found.', 'rox-dynamic-cpt-fields-engine' ), 404 );
		}

		return $this->success( $item );
	}

	/**
	 * Free tier limit for options pages.
	 *
	 * @var int
	 */
	private const FREE_LIMIT = 1;

	/**
	 * Why a new options page cannot be created, or null when it can.
	 *
	 * The one place this rule lives: create_item() and the MCP create-config preview
	 * both ask it, so they cannot drift apart.
	 *
	 * @return WP_Error|null
	 */
	public static function free_limit_error(): ?WP_Error {
		/** This filter is documented in is_pro_active() below. */
		if ( (bool) apply_filters( 'rdcfe_is_pro_active', false ) ) {
			return null;
		}

		if ( ( new ConfigRepository() )->count( 'options_page' ) < self::FREE_LIMIT ) {
			return null;
		}

		return new WP_Error(
			'free_limit_reached',
			sprintf(
				/* translators: %d: free limit number */
				__( 'Free version is limited to %d options page. Upgrade to Pro for unlimited options pages.', 'rox-dynamic-cpt-fields-engine' ),
				self::FREE_LIMIT
			),
			array( 'status' => 403 )
		);
	}

	/**
	 * Error when another options page has this menu slug. Two pages with one menu slug
	 * are one admin page, and share their saved values.
	 *
	 * @param mixed    $data       Options page data.
	 * @param int|null $exclude_id The page being saved.
	 * @return WP_REST_Response|WP_Error|null
	 */
	private function menu_slug_error( mixed $data, ?int $exclude_id = null ): WP_REST_Response|WP_Error|null {
		$menu_slug = is_array( $data ) ? (string) ( $data['menu_slug'] ?? '' ) : '';

		return '' !== $menu_slug && in_array( $menu_slug, $this->menu_slugs( $exclude_id ), true )
			? $this->error( 'duplicate_menu_slug', __( 'Another options page already uses this menu slug.', 'rox-dynamic-cpt-fields-engine' ), 409 )
			: null;
	}

	/**
	 * Menu slugs of the saved options pages.
	 *
	 * @param int|null $exclude_id Page to leave out.
	 * @return array<int, string>
	 */
	private function menu_slugs( ?int $exclude_id = null ): array {
		$slugs = array();
		foreach ( $this->repository->get_all( 'options_page' ) as $page ) {
			if ( $exclude_id !== (int) $page['id'] ) {
				$slugs[] = (string) ( $page['data']['menu_slug'] ?? '' );
			}
		}

		return $slugs;
	}

	/**
	 * Create a new options page.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		// Check free limit (unless Pro is active).
		$limit = self::free_limit_error();

		if ( null !== $limit ) {
			return $this->error( $limit->get_error_code(), $limit->get_error_message(), 403 );
		}

		$body = $this->get_json_body( $request );

		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$title  = $body['title'] ?? $body['page_title'] ?? '';
		$data   = $body['data'] ?? $body;
		$status = $body['status'] ?? 'publish';

		// Validate.
		$validation = $this->validator->validate_for_save( 'options_page', $data );

		if ( ! $validation->is_valid() ) {
			return $this->error( 'validation_failed', __( 'Validation failed.', 'rox-dynamic-cpt-fields-engine' ), 400, $validation->to_array() );
		}

		$taken = $this->menu_slug_error( $data );
		if ( null !== $taken ) {
			return $taken;
		}

		$result = $this->repository->create( 'options_page', $title, $data, $status );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_code(), $result->get_error_message(), $result->get_error_data()['status'] ?? 400 );
		}

		return $this->success( $this->repository->get( $result ), 201 );
	}

	/**
	 * Check if Pro version is active.
	 *
	 * @return bool
	 */
	private function is_pro_active(): bool {
		/**
		 * Filter to check if Pro version is active.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $is_pro Whether Pro is active.
		 */
		return (bool) apply_filters( 'rdcfe_is_pro_active', false );
	}

	/**
	 * Update an options page.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = $this->validate_id( $request->get_param( 'id' ) );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$existing = $this->repository->get( $id );

		if ( ! $existing || 'options_page' !== $existing['config_type'] ) {
			return $this->error( 'not_found', __( 'Options page not found.', 'rox-dynamic-cpt-fields-engine' ), 404 );
		}

		$body   = $this->get_json_body( $request );
		$data   = $body['data'] ?? $body;
		$title  = $body['title'] ?? null;
		$status = $body['status'] ?? null;

		$validation = $this->validator->validate_for_save( 'options_page', $data );

		if ( ! $validation->is_valid() ) {
			return $this->error( 'validation_failed', __( 'Validation failed.', 'rox-dynamic-cpt-fields-engine' ), 400, $validation->to_array() );
		}

		// Pages that already share one can still be saved: only a new slug is checked.
		$taken = ( $data['menu_slug'] ?? '' ) === ( $existing['data']['menu_slug'] ?? '' ) ? null : $this->menu_slug_error( $data, $id );
		if ( null !== $taken ) {
			return $taken;
		}

		$result = $this->repository->update( $id, $data, $title, $status );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_code(), $result->get_error_message(), $result->get_error_data()['status'] ?? 400 );
		}

		return $this->success( $this->repository->get( $id ) );
	}

	/**
	 * Delete an options page.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = $this->validate_id( $request->get_param( 'id' ) );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$existing = $this->repository->get( $id );

		if ( ! $existing || 'options_page' !== $existing['config_type'] ) {
			return $this->error( 'not_found', __( 'Options page not found.', 'rox-dynamic-cpt-fields-engine' ), 404 );
		}

		$result = $this->repository->delete( $id );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_code(), $result->get_error_message(), $result->get_error_data()['status'] ?? 400 );
		}

		return $this->success( array( 'deleted' => true, 'id' => $id ) );
	}

	/**
	 * Duplicate an options page.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function duplicate_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = $this->validate_id( $request->get_param( 'id' ) );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		// Ensure the source is actually an options page.
		$existing = $this->repository->get( $id );

		if ( ! $existing || 'options_page' !== $existing['config_type'] ) {
			return $this->error( 'not_found', __( 'Options page not found.', 'rox-dynamic-cpt-fields-engine' ), 404 );
		}

		// Enforce free-tier limit (consistent with create_item).
		if ( ! $this->is_pro_active() ) {
			$current_count = $this->repository->count( 'options_page' );
			if ( $current_count >= self::FREE_LIMIT ) {
				return $this->error(
					'free_limit_reached',
					sprintf(
						/* translators: %d: free limit number */
						__( 'Free version is limited to %d options page. Upgrade to Pro for unlimited options pages.', 'rox-dynamic-cpt-fields-engine' ),
						self::FREE_LIMIT
					),
					403
				);
			}
		}

		$body      = $this->get_json_body( $request );
		$new_title = $body['title'] ?? '';

		$result = $this->repository->duplicate( $id, $new_title );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_code(), $result->get_error_message(), $result->get_error_data()['status'] ?? 400 );
		}

		// The copy is its own admin page with its own values. Saved under the new menu
		// slug straight away, so the values of the original are not moved to it.
		$copy = $this->repository->get( $result );
		$slug = (string) ( $copy['data']['menu_slug'] ?? '' );
		if ( '' !== $slug ) {
			$taken = $this->menu_slugs( $result );
			for ( $n = 2; in_array( "{$slug}-{$n}", $taken, true ); $n++ ) {
				continue;
			}
			$copy['data']['menu_slug'] = "{$slug}-{$n}";
			update_post_meta( $result, ConfigPostType::META_CONFIG_DATA, wp_slash( wp_json_encode( $copy['data'], JSON_UNESCAPED_UNICODE ) ) );
		}

		return $this->success( $this->repository->get( $result ), 201 );
	}

	/**
	 * Toggle options page status (enable/disable).
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function toggle_status( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = $this->validate_id( $request->get_param( 'id' ) );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$existing = $this->repository->get( $id );

		if ( ! $existing || 'options_page' !== $existing['config_type'] ) {
			return $this->error( 'not_found', __( 'Options page not found.', 'rox-dynamic-cpt-fields-engine' ), 404 );
		}

		$body   = $this->get_json_body( $request );
		$status = $body['status'] ?? 'publish';

		// Only allow valid status values.
		if ( ! in_array( $status, array( 'publish', 'draft' ), true ) ) {
			return $this->error(
				'invalid_status',
				__( 'Invalid status value. Must be publish or draft.', 'rox-dynamic-cpt-fields-engine' ),
				400
			);
		}

		$result = $this->repository->update_status( $id, $status );

		if ( is_wp_error( $result ) ) {
			return $this->error(
				$result->get_error_code(),
				$result->get_error_message(),
				$result->get_error_data()['status'] ?? 400
			);
		}

		return $this->success(
			array(
				'id'     => $id,
				'status' => $status,
			)
		);
	}
}

