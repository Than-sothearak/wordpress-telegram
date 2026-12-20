<?php
/**
 * REST bridge for the Free checkout field editor admin UI.
 *
 * @package woo-checkout-field-editor-pro
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class THWCFD_Admin_REST_Controller {
	const REST_NAMESPACE = 'thwcfd/v1';
	const CLASSIC_NOTICE_META_KEY = '_thwcfd_classic_checkout_notice_dismissed';

	public function register_routes() {
		register_rest_route( self::REST_NAMESPACE, '/admin/notices/classic-checkout/dismiss', array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => array( $this, 'dismiss_classic_checkout_notice' ),
			'permission_callback' => array( $this, 'permissions_check' ),
		) );
		register_rest_route( self::REST_NAMESPACE, '/admin/checkout-fields', array(
			array(
				'methods' => WP_REST_Server::READABLE,
				'callback' => array( $this, 'get_checkout_fields' ),
				'permission_callback' => array( $this, 'permissions_check' ),
			),
			array(
				'methods' => WP_REST_Server::CREATABLE,
				'callback' => array( $this, 'save_checkout_fields' ),
				'permission_callback' => array( $this, 'permissions_check' ),
			),
		) );
		// Keep the original routes available for existing callers.
		$routes = array(
			'classic-fields'    => 'get_classic_fields',
			'block-fields'      => 'get_block_fields',
			'advanced-settings' => 'get_advanced_settings',
		);
		foreach ( $routes as $route => $callback ) {
			register_rest_route(
				self::REST_NAMESPACE,
				'/admin/' . $route,
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, $callback ),
					'permission_callback' => array( $this, 'permissions_check' ),
				)
			);
		}
		register_rest_route( self::REST_NAMESPACE, '/admin/classic-fields', array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => array( $this, 'save_classic_field' ),
			'permission_callback' => array( $this, 'permissions_check' ),
		) );
		foreach ( array( 'table' => 'save_classic_table', 'reset' => 'reset_classic_fields' ) as $route => $callback ) {
			register_rest_route( self::REST_NAMESPACE, '/admin/classic-fields/' . $route, array(
				'methods' => WP_REST_Server::CREATABLE,
				'callback' => array( $this, $callback ),
				'permission_callback' => array( $this, 'permissions_check' ),
			) );
		}

		foreach ( array( '' => 'save_block_field', '/table' => 'save_block_table', '/reset' => 'reset_block_fields', '/section' => 'save_block_section' ) as $suffix => $callback ) {
			register_rest_route( self::REST_NAMESPACE, '/admin/block-fields' . $suffix, array(
				'methods' => WP_REST_Server::CREATABLE,
				'callback' => array( $this, $callback ),
				'permission_callback' => array( $this, 'permissions_check' ),
			) );
		}

		foreach ( array( '' => 'save_advanced_settings', '/reset' => 'reset_advanced_settings', '/import' => 'import_advanced_settings' ) as $suffix => $callback ) {
			register_rest_route( self::REST_NAMESPACE, '/admin/advanced-settings' . $suffix, array(
				'methods' => WP_REST_Server::CREATABLE,
				'callback' => array( $this, $callback ),
				'permission_callback' => array( $this, 'permissions_check' ),
			) );
		}

	}

	/** WordPress handles REST authentication, including cookie nonce validation. */
	public function permissions_check( $request ) {
		if ( ! current_user_can( THWCFD_Utils::wcfd_capability() ) ) {
			return new WP_Error(
				'thwcfd_rest_forbidden',
				__( 'You cannot manage checkout fields.', 'woo-checkout-field-editor-pro' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}
		return true;
	}

	/** Remember the dismissal for the current admin. */
	public function dismiss_classic_checkout_notice( $request ) {
		$permission = $this->admin_write_permissions( $request );
		if ( is_wp_error( $permission ) ) return $permission;
		$user_id = get_current_user_id();
		update_user_meta( $user_id, self::CLASSIC_NOTICE_META_KEY, '1' );
		if ( '1' !== get_user_meta( $user_id, self::CLASSIC_NOTICE_META_KEY, true ) ) {
			return new WP_Error( 'thwcfd_notice_dismiss_failed', __( 'Unable to dismiss the notice. Please try again.', 'woo-checkout-field-editor-pro' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'dismissed' => true ) );
	}

	/** Shared read endpoint; only the response is normalized, never stored settings. */
	public function get_checkout_fields( $request ) {
		$type = $request->get_param( 'checkout_type' ) ?? 'classic';
		return $this->prepare_checkout_fields_response( $type, null, $request );
	}

	/** Dispatch shared actions to Free's existing validated handlers. */
	public function save_checkout_fields( $request ) {
		$permission = $this->admin_write_permissions( $request );
		if ( is_wp_error( $permission ) ) return $permission;
		$params = $request->get_json_params();
		$type = $params['checkout_type'] ?? null;
		$action = $params['action'] ?? null;
		if ( ! in_array( $type, array( 'classic', 'block' ), true ) ) return $this->field_error( __( 'Invalid checkout type.', 'woo-checkout-field-editor-pro' ) );
		$handlers = array(
			'save_field' => 'save_' . $type . '_field',
			'save_table' => 'save_' . $type . '_table',
			'reset_fields' => 'reset_' . $type . '_fields',
		);
		if ( 'block' === $type ) $handlers['save_section'] = 'save_block_section';
		if ( ! is_string( $action ) || ! isset( $handlers[ $action ] ) ) return $this->field_error( __( 'Invalid checkout action.', 'woo-checkout-field-editor-pro' ) );
		$response = $this->{$handlers[ $action ]}( $request );
		return $this->prepare_checkout_fields_response( $type, $response );
	}

	/** Shared REST and initial page data, retaining Free's original properties. */
	public function prepare_checkout_fields_response( $type, $response = null, $request = null ) {
		if ( ! in_array( $type, array( 'classic', 'block' ), true ) ) return $this->field_error( __( 'Invalid checkout type.', 'woo-checkout-field-editor-pro' ) );
		if ( null === $response ) {
			$response = 'block' === $type ? $this->get_block_fields( $request ) : $this->get_classic_fields( $request );
		}
		if ( is_wp_error( $response ) ) return $response;
		$data = $response->get_data();
		$is_block = 'block' === $data['checkoutType'];
		$titles = array( 'billing' => __( 'Billing Details', 'woo-checkout-field-editor-pro' ), 'shipping' => __( 'Shipping Details', 'woo-checkout-field-editor-pro' ), 'additional' => __( 'Additional Details', 'woo-checkout-field-editor-pro' ) );
		foreach ( $data['sections'] as $name => &$section ) {
			$section['name'] = $name;
			$section['title'] = $section['title'] ?? ( $titles[ $name ] ?? $name );
			$section['subtitle'] = $section['subtitle'] ?? '';
			$section['custom'] = ! empty( $section['custom_section'] );
			$fields = array();
			foreach ( (array) ( $section['fields'] ?? array() ) as $field_name => $field ) {
				$validate = $field['validate'] ?? array();
				$restrictions = $field['restrictions'] ?? array( 'locked' => false, 'noDelete' => false );
				if ( ! $is_block ) {
					$restrictions['noDuplicate'] = in_array( strtolower( (string) ( $field['type'] ?? '' ) ), array( 'country', 'state', 'city' ), true );
				}
				$fields[ $field_name ] = array(
					'name' => $field_name,
					'type' => ! empty( $field['type'] ) ? $field['type'] : 'text',
					'label' => $is_block ? ( $field['title'] ?? '' ) : THWCFD_Utils::translate_dynamic_text( $field['label'] ?? '', 'label' ),
					'placeholder' => $is_block ? ( $field['placeholder'] ?? '' ) : THWCFD_Utils::translate_dynamic_text( $field['placeholder'] ?? '', 'placeholder' ),
					'validate' => is_array( $validate ) ? array_values( $validate ) : array_values( array_filter( explode( ',', (string) $validate ), 'strlen' ) ),
					'required' => in_array( $field['required'] ?? false, array( true, 1, '1', 'yes' ), true ),
					'enabled' => ! in_array( $field['enabled'] ?? true, array( false, 0, '0', '' ), true ),
					'custom' => ! empty( $field[ $is_block ? 'custom_field' : 'custom' ] ),
					'order' => count( $fields ),
					'restrictions' => $restrictions,
					'props' => $field,
				);
			}
			$section['fields'] = $fields;
		}
		unset( $section );
		return rest_ensure_response( $data );
	}

	public function get_classic_fields( $request ) {
		$sections = array();
		foreach ( array( 'billing', 'shipping', 'additional' ) as $name ) {
			// get_fields() prepares missing defaults in memory; it does not save them.
			$sections[ $name ] = array(
				'name'   => $name,
				'fields' => THWCFD_Utils::get_fields( $name ),
			);
		}
		return rest_ensure_response( array( 'checkoutType' => 'classic', 'sections' => $sections, 'fieldProps' => $this->translate_field_form_props( ( new THWCFD_Admin_Form_Field() )->get_field_form_props() ) ) );
	}

	/** Match the translations applied by the legacy form renderer. */
	private function translate_field_form_props( $props ) {
		foreach ( $props as $key => $prop ) {
			if ( 'checkbox' === $prop['type'] && ! empty( $prop['label'] ) ) {
				$props[ $key ]['label'] = THWCFD_Utils::translate_dynamic_text( $prop['label'], 'label' );
			}
			foreach ( $prop['options'] ?? array() as $value => $label ) {
				$props[ $key ]['options'][ $value ] = THWCFD_Utils::translate_dynamic_text( $label, 'option' );
			}
		}
		return $props;
	}

	/** Save Classic fields through the same handler as the existing editor. */
	public function save_classic_field( $request ) {
		$permission = $this->permissions_check( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		if ( ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return $this->nonce_error();
		}
		$params = $request->get_json_params();
		if ( ! is_array( $params ) || ! is_array( $params['field'] ?? null ) ) {
			return $this->field_error( __( 'Invalid field data.', 'woo-checkout-field-editor-pro' ) );
		}
		$section = $params['section'] ?? '';
		$mode = $params['mode'] ?? '';
		if ( ! in_array( $section, array( 'billing', 'shipping', 'additional' ), true ) || ! in_array( $mode, array( 'new', 'edit', 'copy' ), true ) ) {
			return $this->field_error( __( 'Invalid section or field action.', 'woo-checkout-field-editor-pro' ) );
		}
		$fields = THWCFD_Utils::get_fields( $section );
		$original_name = $params['originalName'] ?? '';
		if ( ! is_string( $original_name ) || ( 'new' !== $mode && ! isset( $fields[ $original_name ] ) ) ) {
			return $this->field_error( __( 'The field no longer exists. Reload the editor.', 'woo-checkout-field-editor-pro' ) );
		}
		$existing = 'new' === $mode ? array() : $fields[ $original_name ];
		if ( 'copy' === $mode && in_array( strtolower( (string) ( $existing['type'] ?? '' ) ), array( 'country', 'state', 'city' ), true ) ) {
			return $this->field_error( __( 'This field type cannot be duplicated.', 'woo-checkout-field-editor-pro' ) );
		}
		$props = ( new THWCFD_Admin_Form_Field() )->get_field_form_props();
		$values = array();
		foreach ( $props as $key => $prop ) {
			$values[ $key ] = $existing[ $key ] ?? ( 'checkbox' === $prop['type'] ? ! empty( $prop['checked'] ) : ( $prop['value'] ?? '' ) );
		}
		$values['type'] = ! empty( $existing['type'] ) ? $existing['type'] : 'text';
		$values['name'] = $existing['name'] ?? $original_name;
		$values['validate'] = (array) ( $existing['validate'] ?? array() );
		$values = array_replace( $values, array_intersect_key( $params['field'], $props ) );
		foreach ( $values as $key => $value ) {
			if ( 'validate' === $key ) {
				if ( ! is_array( $value ) || array_filter( $value, function ( $item ) { return ! is_string( $item ); } ) ) {
					return $this->field_error( __( 'Invalid validation options.', 'woo-checkout-field-editor-pro' ) );
				}
			} elseif ( 'class' === $key && is_array( $value ) && ! array_filter( $value, function ( $item ) { return ! is_string( $item ); } ) ) {
				$values[ $key ] = implode( ',', $value );
			} elseif ( ! is_scalar( $value ) ) {
				return $this->field_error( __( 'Invalid field property.', 'woo-checkout-field-editor-pro' ) );
			}
		}
		$name = $values['name'];
		$type = $values['type'];
		if ( ! is_string( $name ) || ! preg_match( '/^[a-z_][a-z0-9_]*$/', $name ) ) {
			return $this->field_error( __( 'Use a name starting with a lowercase letter or underscore, followed by lowercase letters, numbers or underscores.', 'woo-checkout-field-editor-pro' ) );
		}
		if ( isset( $fields[ $name ] ) && ( 'edit' !== $mode || $name !== $original_name ) ) {
			return $this->field_error( __( 'A field with this name already exists.', 'woo-checkout-field-editor-pro' ) );
		}
		$protected = 'edit' === $mode && empty( $existing['custom'] );
		if ( $protected && ( $name !== $original_name || $type !== ( ! empty( $existing['type'] ) ? $existing['type'] : 'text' ) ) ) {
			return $this->field_error( __( 'Default field names and types cannot be changed.', 'woo-checkout-field-editor-pro' ) );
		}
		if ( ! is_string( $type ) || ( ! isset( $props['type']['options'][ $type ] ) && ! ( $protected && in_array( $type, array( 'country', 'state', 'city' ), true ) ) ) ) {
			return $this->field_error( __( 'Invalid field type.', 'woo-checkout-field-editor-pro' ) );
		}
		if ( in_array( $type, array( 'heading', 'paragraph' ), true ) && '' === trim( (string) $values['label'] ) ) {
			return $this->field_error( 'heading' === $type ? __( 'Title is required', 'woo-checkout-field-editor-pro' ) : __( 'Content is required', 'woo-checkout-field-editor-pro' ) );
		}
		$options = $params['field']['options'] ?? null;
		if ( null === $options ) {
			$options = array();
			foreach ( (array) ( $existing['options'] ?? array() ) as $key => $label ) {
				$options[] = array( 'key' => (string) $key, 'text' => htmlspecialchars_decode( $label, ENT_QUOTES ) );
			}
		}
		if ( ! is_array( $options ) ) {
			return $this->field_error( __( 'Invalid field options.', 'woo-checkout-field-editor-pro' ) );
		}
		foreach ( $options as $option ) {
			if ( ! is_array( $option ) || ! is_string( $option['key'] ?? null ) || ! is_string( $option['text'] ?? null ) ) {
				return $this->field_error( __( 'Invalid field option.', 'woo-checkout-field-editor-pro' ) );
			}
		}
		if ( 'number' === $type && '' !== (string) $values['default'] && ! preg_match( '/^-?\d+$/', (string) $values['default'] ) ) {
			return $this->field_error( __( 'Default value must be a number.', 'woo-checkout-field-editor-pro' ) );
		}
		if ( in_array( $type, array( 'select', 'radio', 'multiselect', 'checkboxgroup' ), true ) && '' !== (string) $values['default'] ) {
			$keys = array_keys( THWCFD_Utils::prepare_options_array( rawurlencode( wp_json_encode( $options ) ), $type ) );
			$defaults = in_array( $type, array( 'multiselect', 'checkboxgroup' ), true ) ? array_map( 'trim', explode( ',', (string) $values['default'] ) ) : array( $values['default'] );
			foreach ( $defaults as $default ) {
				if ( ! in_array( (string) $default, array_map( 'strval', $keys ), true ) ) {
					return $this->field_error( __( 'Choose a default value from the field options.', 'woo-checkout-field-editor-pro' ) );
				}
			}
			$values['default'] = implode( ', ', $defaults );
		}

		if ( in_array( $type, array( 'hidden', 'heading', 'paragraph' ), true ) ) {
			$values['required'] = false;
		}
		if ( in_array( $type, array( 'hidden', 'checkbox', 'checkboxgroup', 'heading', 'paragraph', 'multiselect' ), true ) ) {
			$values['validate'] = array();
		}
		if ( 'password' === $type ) {
			$values['default'] = '';
		}
		if ( 'hidden' === $type ) {
			$values['placeholder'] = '';
		}
		$posted = array();
		foreach ( $props as $key => $prop ) {
			$value = $values[ $key ];
			$posted[ 'i_' . $key ] = 'checkbox' === $prop['type'] ? ( in_array( $value, array( true, 1, '1', 'yes' ), true ) ? '1' : '' ) : wp_slash( $value );
		}
		// Legacy default fields disable these controls; content fields omit them.
		if ( $protected || in_array( $type, array( 'heading', 'paragraph' ), true ) ) {
			$posted['i_show_in_email'] = '';
			$posted['i_show_in_order'] = '';
		}
		$posted['i_oname'] = 'edit' === $mode ? $original_name : '';
		$posted['i_otype'] = $existing['type'] ?? $type;
		$posted['i_priority'] = $existing['priority'] ?? '';
		$posted['i_custom'] = $existing['custom'] ?? 0;
		$posted['i_autocomplete'] = $existing['autocomplete'] ?? '';
		$posted['i_options_json'] = wp_slash( rawurlencode( wp_json_encode( $options ) ) );
		$result = ( new THWCFD_Admin_Settings_Handlers() )->execute( 'save_field', $posted, array(
			'nonce' => $request->get_header( 'X-WP-Nonce' ), 'checkout_type' => 'classic', 'section' => $section, 'action' => 'edit' === $mode ? 'edit' : 'new',
		) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 'updated' !== $result['notice_type'] ) {
			return $this->field_error( $result['notice'] ?: __( 'Unable to save the field. Please try again.', 'woo-checkout-field-editor-pro' ), 400 );
		}
		return $this->get_classic_fields( $request );
	}

	/** Validate the cookie-authenticated write before invoking any legacy handler. */
	private function admin_write_permissions( $request ) {
		$permission = $this->permissions_check( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ? true : $this->nonce_error();
	}

	/** Apply the full pending table state using Free's existing priority/save logic. */
	public function save_classic_table( $request ) {
		$permission = $this->admin_write_permissions( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$params = $request->get_json_params();
		$section = $params['section'] ?? '';
		$rows = $params['fields'] ?? null;
		if ( ! in_array( $section, array( 'billing', 'shipping', 'additional' ), true ) || ! is_array( $rows ) || ! $rows ) {
			return $this->field_error( __( 'Invalid checkout table.', 'woo-checkout-field-editor-pro' ) );
		}
		$fields = THWCFD_Utils::get_fields( $section );
		$names = array();
		$updated_fields = array();
		foreach ( array_values( $rows ) as $index => $row ) {
			$name = is_array( $row ) ? ( $row['name'] ?? null ) : null;
			if ( ! is_string( $name ) || sanitize_key( $name ) !== $name || ! isset( $fields[ $name ] ) || in_array( $name, $names, true ) || ! is_bool( $row['required'] ?? null ) || ! is_bool( $row['enabled'] ?? null ) || ! is_bool( $row['deleted'] ?? null ) ) {
				return $this->field_error( __( 'Invalid table data. Reload the editor and try again.', 'woo-checkout-field-editor-pro' ) );
			}
			$names[] = $name;
			if ( in_array( $fields[ $name ]['type'] ?? '', array( 'heading', 'paragraph' ), true ) && $row['required'] !== (bool) ( $fields[ $name ]['required'] ?? false ) ) {
				return $this->field_error( __( 'This field cannot be required.', 'woo-checkout-field-editor-pro' ) );
			}
			if ( $row['deleted'] ) continue;
			$field = $fields[ $name ];
			$field['priority'] = THWCFD_Utils::prepare_field_priority( $fields, $index, false );
			$field['required'] = 'hidden' === ( $field['type'] ?? '' ) ? 0 : ( $row['required'] ? 1 : 0 );
			$field['enabled'] = $row['enabled'] ? 1 : 0;
			$updated_fields[ $name ] = $field;
		}
		if ( count( $rows ) !== count( $fields ) ) {
			return $this->field_error( __( 'The field list has changed. Reload the editor before saving.', 'woo-checkout-field-editor-pro' ), 409 );
		}
		$updated_fields = THWCFD_Utils::sort_fields( $updated_fields );
		if ( ! THWCFD_Utils::update_fields( $section, $updated_fields ) ) return $this->field_error( __( 'Your changes were not saved due to an error (or you made none!).', 'woo-checkout-field-editor-pro' ) );
		THWCFD_Utils::setup_advanced_settings();
		return $this->get_classic_fields( $request );
	}

	/** The existing Free reset restores ALL three Classic sections. */
	public function reset_classic_fields( $request ) {
		$permission = $this->admin_write_permissions( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$params = $request->get_json_params();
		if ( true !== ( $params['confirmed'] ?? false ) ) {
			return $this->field_error( __( 'Confirm resetting all Classic checkout fields.', 'woo-checkout-field-editor-pro' ) );
		}
		$result = ( new THWCFD_Admin_Settings_Handlers() )->execute( 'reset_fields', array(), array( 'nonce' => $request->get_header( 'X-WP-Nonce' ), 'checkout_type' => 'classic' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		foreach ( array( 'billing', 'shipping', 'additional' ) as $section ) {
			if ( null !== get_option( 'wc_fields_' . $section, null ) ) {
				return $this->field_error( __( 'Unable to reset all fields. Please try again.', 'woo-checkout-field-editor-pro' ), 500 );
			}
		}
		return $this->get_classic_fields( $request );
	}

	private function field_error( $message, $status = 400 ) {
		return new WP_Error( 'thwcfd_invalid_field', $message, array( 'status' => $status ) );
	}

	private function nonce_error() {
		return new WP_Error( 'thwcfd_rest_invalid_nonce', __( 'Invalid REST nonce.', 'woo-checkout-field-editor-pro' ), array( 'status' => 403 ) );
	}

	public function get_block_fields( $request ) {
		// Preserve all existing section/field properties, names, ordering and values.
		// Convert model objects into response data without mutating cached options.
		$sections = THWCFD_Utils_Block::get_block_checkout_sections();
		$sections = $this->serialize_values( is_array( $sections ) ? $sections : array() );
		foreach ( $sections as $section_name => &$section ) {
			if ( ! is_array( $section['fields'] ?? null ) ) continue;
			foreach ( $section['fields'] as $name => &$field ) {
				$field['restrictions'] = $this->block_field_restrictions( $name );
				// Legacy copies require an editable name, which default Address fields do not have.
				$field['restrictions']['noDuplicate'] = $field['restrictions']['noDuplicate'] || ( 'address' === $section_name && empty( $field['custom_field'] ) );
			}
			unset( $field );
		}
		unset( $section );
		return rest_ensure_response(
			array(
				'checkoutType' => 'block',
				'fieldProps' => $this->translate_field_form_props( ( new THWCFD_Admin_Form_Block_Field() )->get_field_form_props() ),
				'sections'     => $sections,
			)
		);
	}


	/** Match Free's protected Block rows, including the existing ignore-fields filter. */
	private function block_field_restrictions( $name ) {
		$ignored = in_array( $name, (array) apply_filters( 'thwcfd_ignore_fields', array() ), true );
		return array( 'locked' => $ignored || 'email' === $name, 'noDelete' => $ignored || in_array( $name, array( 'email', 'country' ), true ), 'noDuplicate' => 'email' === $name );
	}

	private function block_section( $name ) {
		if ( ! in_array( $name, array( 'contact', 'address', 'additional_info' ), true ) ) return false;
		$section = THWCFD_Utils_Block::get_block_checkout_section( $name );
		return THWCFD_Utils_Section::is_valid_section( $section ) ? $section : false;
	}

	private function run_block_operation( $operation, $posted, $request, $context = array() ) {
		$result = ( new THWCFD_Admin_Settings_Handlers() )->execute( $operation, $posted, array_merge( $context, array( 'checkout_type' => 'block', 'nonce' => $request->get_header( 'X-WP-Nonce' ) ) ) );
		if ( is_wp_error( $result ) ) return $result;
		if ( 'updated' !== $result['notice_type'] ) return $this->field_error( $result['notice'] ?: __( 'Unable to save changes.', 'woo-checkout-field-editor-pro' ) );
		return $this->get_block_fields( $request );
	}

	public function save_block_field( $request ) {
		$permission = $this->admin_write_permissions( $request );
		if ( is_wp_error( $permission ) ) return $permission;
		$params = $request->get_json_params();
		$section = $this->block_section( $params['section'] ?? '' );
		$mode = $params['mode'] ?? '';
		$payload = $params['field'] ?? null;
		if ( ! $section || ! is_array( $payload ) || ! in_array( $mode, array( 'new', 'edit', 'copy' ), true ) ) return $this->field_error( __( 'Invalid field data.', 'woo-checkout-field-editor-pro' ) );
		$fields = THWCFD_Utils_Section::get_fields( $section );
		$original = $params['originalName'] ?? '';
		if ( ! is_string( $original ) || ( 'new' !== $mode && ! isset( $fields[ $original ] ) ) ) return $this->field_error( __( 'The field no longer exists. Reload the editor.', 'woo-checkout-field-editor-pro' ) );
		$existing = 'new' === $mode ? null : $fields[ $original ];
		if ( 'edit' === $mode && $this->block_field_restrictions( $original )['locked'] ) return $this->field_error( __( 'This field cannot be edited.', 'woo-checkout-field-editor-pro' ) );
		if ( 'copy' === $mode && $this->block_field_restrictions( $original )['noDuplicate'] ) return $this->field_error( __( 'This field cannot be duplicated.', 'woo-checkout-field-editor-pro' ) );
		if ( 'copy' === $mode && 'address' === $params['section'] && ! THWCFD_Utils_Field::is_custom_field( $existing ) ) return $this->field_error( __( 'Default address fields cannot be duplicated.', 'woo-checkout-field-editor-pro' ) );
		$props = ( new THWCFD_Admin_Form_Block_Field() )->get_field_form_props();
		$values = array();
		foreach ( $props as $key => $prop ) {
			$value = $existing ? $existing->get_property( $key ) : ( 'checkbox' === $prop['type'] ? ! empty( $prop['checked'] ) : ( $prop['value'] ?? '' ) );
			$values[ $key ] = array_key_exists( $key, $payload ) ? $payload[ $key ] : $value;
			if ( is_array( $values[ $key ] ) && ! array_filter( $values[ $key ], function ( $item ) { return ! is_scalar( $item ); } ) ) $values[ $key ] = implode( ',', $values[ $key ] );
			if ( ! is_scalar( $values[ $key ] ) && null !== $values[ $key ] ) return $this->field_error( __( 'Invalid field property.', 'woo-checkout-field-editor-pro' ) );
		}
		$name = $values['name'];
		$type = $values['type'];
		if ( ! is_string( $name ) || ! preg_match( '/^[a-z_][a-z0-9_-]*$/', $name ) || ! is_string( $type ) ) return $this->field_error( __( 'Invalid field name or type.', 'woo-checkout-field-editor-pro' ) );
		$protected = 'edit' === $mode && ! THWCFD_Utils_Field::is_custom_field( $existing );
		if ( $protected && ( $name !== $original || $type !== $existing->get_property( 'type' ) ) ) return $this->field_error( __( 'Default field names and types cannot be changed.', 'woo-checkout-field-editor-pro' ) );
		if ( ! isset( $props['type']['options'][ $type ] ) && ! ( $existing && $type === $existing->get_property( 'type' ) && in_array( $type, array( 'country', 'state', 'city', 'tel' ), true ) ) ) return $this->field_error( __( 'Invalid field type.', 'woo-checkout-field-editor-pro' ) );
		if ( in_array( $type, array( 'heading', 'paragraph' ), true ) && '' === trim( (string) $values['title'] ) ) return $this->field_error( 'heading' === $type ? __( 'Title is required', 'woo-checkout-field-editor-pro' ) : __( 'Content is required', 'woo-checkout-field-editor-pro' ) );
		foreach ( THWCFD_Utils_Block::get_block_checkout_sections() as $other_name => $other_section ) {
			$other_fields = THWCFD_Utils_Section::get_fields( $other_section );
			if ( isset( $other_fields[ $name ] ) && ! ( 'edit' === $mode && $other_name === $params['section'] && $name === $original ) ) return $this->field_error( __( 'A field with this name already exists.', 'woo-checkout-field-editor-pro' ) );
		}
		if ( in_array( $type, array( 'heading', 'paragraph' ), true ) ) {
			$values['required'] = false;
		}
		// Match legacy Block forms: types without a validation control submit no validation.
		if ( in_array( $type, array( 'checkbox', 'select', 'radio', 'number', 'url', 'textarea', 'heading', 'paragraph' ), true ) ) {
			$values['validate'] = '';
		}
		if ( 'checkbox' === $type ) {
			$values['value'] = '';
		}
		$options = $payload['options'] ?? ( $existing ? array_values( (array) $existing->get_property( 'options' ) ) : array() );
		if ( ! is_array( $options ) ) return $this->field_error( __( 'Invalid field options.', 'woo-checkout-field-editor-pro' ) );
		$clean_options = array();
		foreach ( $options as $option ) {
			if ( ! is_array( $option ) || ! is_string( $option['key'] ?? null ) || ! is_string( $option['text'] ?? null ) ) return $this->field_error( __( 'Invalid field option.', 'woo-checkout-field-editor-pro' ) );
			$clean_options[] = array( 'key' => sanitize_text_field( $option['key'] ), 'text' => wp_kses_post( $option['text'] ) );
		}
		$posted = array();
		foreach ( $props as $key => $prop ) {
			$value = $values[ $key ];
			$posted[ 'i_' . $key ] = 'checkbox' === $prop['type'] ? ( in_array( $value, array( true, 1, '1', 'yes' ), true ) ? 'yes' : '' ) : wp_slash( (string) $value );
		}
		$posted['i_name_old'] = 'edit' === $mode ? $original : '';
		// Legacy content forms omit metadata controls and disable Display Styles.
		if ( in_array( $type, array( 'heading', 'paragraph' ), true ) ) {
			foreach ( array( 'order_meta', 'user_meta', 'show_in_email', 'show_in_email_customer', 'show_in_order', 'show_in_thank_you_page' ) as $key ) {
				unset( $posted[ 'i_' . $key ] );
			}
		}
		$posted['i_original_type'] = $type;
		$posted['i_options'] = wp_slash( rawurlencode( wp_json_encode( $clean_options ) ) );
		return $this->run_block_operation( 'save_field', $posted, $request, array( 'section' => $params['section'], 'action' => 'edit' === $mode ? 'edit' : 'new' ) );
	}

	public function save_block_table( $request ) {
		$permission = $this->admin_write_permissions( $request );
		if ( is_wp_error( $permission ) ) return $permission;
		$params = $request->get_json_params();
		$section = $this->block_section( $params['section'] ?? '' );
		$rows = $params['fields'] ?? null;
		if ( ! $section || ! is_array( $rows ) || ! $rows ) return $this->field_error( __( 'Invalid checkout table.', 'woo-checkout-field-editor-pro' ) );
		$fields = THWCFD_Utils_Section::get_fields( $section );
		$names = array_keys( $fields );
		$seen_names = array();
		$validated_rows = array();
		foreach ( array_values( $rows ) as $index => $row ) {
			$name = is_array( $row ) ? ( $row['name'] ?? null ) : null;
			if ( ! is_string( $name ) || ! isset( $fields[ $name ] ) || in_array( $name, $seen_names, true ) || ! is_bool( $row['required'] ?? null ) || ! is_bool( $row['enabled'] ?? null ) || ! is_bool( $row['deleted'] ?? null ) ) return $this->field_error( __( 'Invalid table data.', 'woo-checkout-field-editor-pro' ) );
			$seen_names[] = $name;
			$restrictions = $this->block_field_restrictions( $name );
			$original_required = (bool) $fields[ $name ]->get_property( 'required' );
			if ( in_array( $fields[ $name ]->get_property( 'type' ), array( 'heading', 'paragraph' ), true ) && $row['required'] !== $original_required ) return $this->field_error( __( 'This field cannot be required.', 'woo-checkout-field-editor-pro' ) );
			if ( ( $restrictions['noDelete'] && $row['deleted'] ) || ( $restrictions['locked'] && ( $names[ $index ] !== $name || $row['required'] !== $original_required || $row['enabled'] !== (bool) $fields[ $name ]->get_property( 'enabled' ) ) ) ) return $this->field_error( __( 'Protected fields cannot be changed, removed or reordered.', 'woo-checkout-field-editor-pro' ) );
			$validated_rows[] = array( 'name' => $name, 'order' => $index, 'required' => $row['required'], 'enabled' => $row['enabled'], 'deleted' => $row['deleted'] );
		}
		if ( count( $rows ) !== count( $fields ) ) return $this->field_error( __( 'The field list has changed. Reload the editor before saving.', 'woo-checkout-field-editor-pro' ), 409 );
		$updated_fields = array();
		foreach ( $validated_rows as $row ) {
			if ( $row['deleted'] ) continue;
			$field = $fields[ $row['name'] ];
			$field->set_property( 'order', $row['order'] );
			$field->set_property( 'required', in_array( $field->get_property( 'type' ), array( 'heading', 'paragraph' ), true ) ? 0 : ( $row['required'] ? 1 : 0 ) );
			$field->set_property( 'enabled', $row['enabled'] ? 1 : 0 );
			$updated_fields[ $row['name'] ] = $field;
		}
		$section->set_property( 'fields', $updated_fields );
		$section = THWCFD_Utils_Section::sort_fields( $section );
		if ( ! ( new THWCFD_Admin_Settings_Block_Fields() )->update_block_section( $section ) ) return $this->field_error( __( 'Unable to save fields.', 'woo-checkout-field-editor-pro' ) );
		do_action( 'thwcfe-checkout-fields-updated' );
		return $this->get_block_fields( $request );
	}

	public function reset_block_fields( $request ) {
		$permission = $this->admin_write_permissions( $request );
		if ( is_wp_error( $permission ) ) return $permission;
		$params = $request->get_json_params();
		if ( true !== ( $params['confirmed'] ?? false ) ) return $this->field_error( __( 'Confirm resetting all Block checkout fields.', 'woo-checkout-field-editor-pro' ) );
		$response = $this->run_block_operation( 'reset_fields', array(), $request );
		if ( ! is_wp_error( $response ) && null !== get_option( THWCFD_Utils_Block::OPTION_KEY_BLOCK_SECTIONS, null ) ) return $this->field_error( __( 'Unable to reset fields.', 'woo-checkout-field-editor-pro' ), 500 );
		return $response;
	}

	public function save_block_section( $request ) {
		$permission = $this->admin_write_permissions( $request );
		if ( is_wp_error( $permission ) ) return $permission;
		$params = $request->get_json_params();
		$section = $this->block_section( $params['section'] ?? '' );
		if ( ! $section || ! THWCFD_Utils_Section::is_custom_section( $section ) || ! is_string( $params['title'] ?? null ) || '' === trim( $params['title'] ) || ! is_string( $params['subtitle'] ?? null ) || ! is_bool( $params['show_title'] ?? null ) ) return $this->field_error( __( 'Invalid section details.', 'woo-checkout-field-editor-pro' ) );
		$posted = array( 'i_name' => $params['section'], 'i_position' => $section->get_property( 'position' ), 'i_title' => wp_slash( wp_kses_post( $params['title'] ) ), 'i_subtitle' => wp_slash( wp_kses_post( $params['subtitle'] ) ), 'i_show_title' => $params['show_title'] ? 'yes' : '' );
		return $this->run_block_operation( 'save_section', $posted, $request );
	}

	public function get_advanced_settings( $request ) {
		$definitions = THWCFD_Admin_Settings_Advanced::instance()->get_advanced_settings_fields();
		$settings = THWCFD_Utils::get_advanced_settings();
		if ( ! is_array( $settings ) ) {
			$settings = array();
			foreach ( $definitions as $name => $definition ) {
				$settings[ $name ] = $definition['default'] ?? ( $definition['value'] ?? '' );
			}
		}
		// Do not call setup_advanced_settings(): reads must not initialize options.
		return rest_ensure_response( array( 'settings' => $settings, 'fields' => $definitions, 'backupData' => THWCFD_Admin_Settings_Advanced::instance()->prepare_plugin_settings() ) );
	}

	public function save_advanced_settings( $request ) {
		$permission = $this->admin_write_permissions( $request );
		if ( is_wp_error( $permission ) ) return $permission;
		$params = $request->get_json_params();
		$values = $params['settings'] ?? null;
		$definitions = THWCFD_Admin_Settings_Advanced::instance()->get_advanced_settings_fields();
		if ( ! is_array( $values ) || count( $values ) !== count( $definitions ) ) {
			return $this->field_error( __( 'Invalid settings data.', 'woo-checkout-field-editor-pro' ) );
		}
		$posted = array();
		foreach ( $definitions as $key => $definition ) {
			if ( ! array_key_exists( $key, $values ) || ! is_bool( $values[ $key ] ) ) return $this->field_error( __( 'Invalid setting value.', 'woo-checkout-field-editor-pro' ) );
			$posted[ 'i_' . $key ] = $values[ $key ] ? '1' : '';
		}
		return $this->run_advanced_operation( 'save_settings', $posted, $request );
	}

	public function reset_advanced_settings( $request ) {
		$permission = $this->admin_write_permissions( $request );
		if ( is_wp_error( $permission ) ) return $permission;
		return $this->run_advanced_operation( 'reset_settings', array(), $request );
	}

	public function import_advanced_settings( $request ) {
		$permission = $this->admin_write_permissions( $request );
		if ( is_wp_error( $permission ) ) return $permission;
		$params = $request->get_json_params();
		$value = $params['settingsData'] ?? null;
		if ( ! is_string( $value ) || '' === trim( $value ) ) return $this->field_error( __( 'Please enter plugin settings data.', 'woo-checkout-field-editor-pro' ) );
		$decoded = json_decode( base64_decode( $value, true ), true );
		$allowed = array( 'option_key_billing_fields', 'option_key_shipping_fields', 'option_key_additional_fields', 'option_key_advanced_settings' );
		if ( ! is_array( $decoded ) || ! $decoded || array_diff( array_keys( $decoded ), $allowed ) ) return $this->field_error( __( 'Invalid plugin settings data.', 'woo-checkout-field-editor-pro' ) );
		foreach ( $decoded as $settings ) {
			if ( ! is_array( $settings ) && false !== $settings ) return $this->field_error( __( 'Invalid plugin settings data.', 'woo-checkout-field-editor-pro' ) );
		}
		return $this->run_advanced_operation( 'import_settings', array( 'i_settings_data' => wp_slash( $value ) ), $request );
	}

	private function run_advanced_operation( $operation, $posted, $request ) {
		$result = ( new THWCFD_Admin_Settings_Handlers() )->execute( $operation, $posted, array( 'nonce' => $request->get_header( 'X-WP-Nonce' ) ) );
		if ( is_wp_error( $result ) ) return $result;
		if ( 'updated' !== $result['notice_type'] ) return $this->field_error( $result['notice'] ?: __( 'Unable to save settings.', 'woo-checkout-field-editor-pro' ) );
		return $this->get_advanced_settings( $request );
	}

	private function serialize_values( $value ) {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = $this->serialize_values( $item );
			}
		}
		return $value;
	}
}
