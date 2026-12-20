<?php
/**
 * Bridge to Free's existing settings handlers without changing the legacy screens.
 *
 * @package woo-checkout-field-editor-pro
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class THWCFD_Admin_Settings_Handlers {
	/**
	 * Invoke an allowlisted legacy operation, capturing its notice instead of HTML.
	 *
	 * Like Pro's private-handler adapter, request globals are scoped to the call.
	 * The legacy screen continues to call the same underlying methods directly.
	 * No routes or hooks are registered here.
	 *
	 * @param string $operation save_field, save_fields, reset_fields, save_section,
	 *                          save_settings, reset_settings or import_settings.
	 * @param array  $posted    Existing form keys with WordPress-slashed values.
	 *                         REST callers must map and validate their payload first.
	 * @param array  $context  nonce (required: wp_rest or the operation's form nonce),
	 *                         checkout_type (classic/block), section (section key),
	 *                         action (new/edit for save_field).
	 * @return array|WP_Error Raw legacy return value and plain-text notice/type.
	 *                        A null return is normal for void legacy handlers;
	 *                        never interpret it as proof of persistence success.
	 */
	public function execute( $operation, array $posted, array $context = array() ) {
		if ( ! current_user_can( THWCFD_Utils::wcfd_capability() ) ) {
			return new WP_Error( 'thwcfd_forbidden', 'You cannot manage checkout fields.', array( 'status' => 403 ) );
		}

		$type = isset( $context['checkout_type'] ) ? $context['checkout_type'] : 'classic';
		if ( ! in_array( $type, array( 'classic', 'block' ), true ) ) {
			return new WP_Error( 'thwcfd_invalid_checkout_type', 'Invalid checkout type.' );
		}
		$block = 'block' === $type;
		$operations = array(
			'save_field'      => array( 'save_or_update_field', $block ? 'thwcfd_security_manage_block_field' : 'thwcfd_security_manage_field', $block ? 'thwcfd_block_field_form' : 'thwcfd_field_form' ),
			'save_fields'     => array( 'save_fields', $block ? 'thwcfd_security_manage_block_fields' : 'thwcfd_security_manage_fields', $block ? 'thwcfd_section_block_fields' : 'thwcfd_section_fields' ),
			'reset_fields'    => array( 'reset_to_default', $block ? 'thwcfd_security_manage_block_fields' : 'thwcfd_security_manage_fields', $block ? 'thwcfd_section_block_fields' : 'thwcfd_section_fields' ),
			'save_section'    => array( 'edit_section', 'thwcfd_security_manage_block_fields', 'thwcfd_block_section_form' ),
			'save_settings'   => array( 'save_settings', 'thwcfd_security_advanced_settings', 'thwcfd_advanced_settings' ),
			'reset_settings'  => array( 'reset_settings', 'thwcfd_security_advanced_settings', 'thwcfd_advanced_settings' ),
			'import_settings' => array( 'save_plugin_settings', 'import_wcfd_nonce', 'import_wcfd_settings' ),
		);
		if ( ! is_string( $operation ) || ! isset( $operations[ $operation ] ) || ( 'save_section' === $operation && ! $block ) ) {
			return new WP_Error( 'thwcfd_invalid_operation', 'Invalid settings operation.' );
		}
		list( $method_name, $nonce_key, $nonce_action ) = $operations[ $operation ];
		$nonce = isset( $context['nonce'] ) && is_string( $context['nonce'] ) ? $context['nonce'] : '';
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) && ! wp_verify_nonce( $nonce, $nonce_action ) ) {
			return new WP_Error( 'thwcfd_invalid_nonce', 'Invalid settings request.', array( 'status' => 403 ) );
		}

		$advanced = in_array( $operation, array( 'save_settings', 'reset_settings', 'import_settings' ), true );
		$handler = $advanced ? new THWCFD_Admin_Settings_Advanced() : ( $block ? new THWCFD_Admin_Settings_Block_Fields() : new THWCFD_Admin_Settings_General() );
		$args = array();
		if ( in_array( $operation, array( 'save_field', 'save_fields' ), true ) ) {
			$section_name = isset( $context['section'] ) ? $context['section'] : ( $block ? 'contact' : 'billing' );
			if ( ! is_string( $section_name ) ) {
				return new WP_Error( 'thwcfd_invalid_section', 'Invalid checkout section.' );
			}
			$section = $block ? THWCFD_Utils_Block::get_block_checkout_section( $section_name ) : $section_name;
			if ( $block ? ! THWCFD_Utils_Section::is_valid_section( $section ) : ! in_array( $section, array( 'billing', 'shipping', 'additional' ), true ) ) {
				return new WP_Error( 'thwcfd_invalid_section', 'Invalid checkout section.' );
			}
			$args[] = $section;
			if ( 'save_field' === $operation ) {
				$action = isset( $context['action'] ) ? $context['action'] : 'edit';
				if ( ! in_array( $action, array( 'new', 'edit' ), true ) ) {
					return new WP_Error( 'thwcfd_invalid_action', 'Invalid field action.' );
				}
				$args[] = $action;
				// init() also renders the page; prepare only the metadata it supplies.
				$form = $block ? new THWCFD_Admin_Form_Block_Field() : new THWCFD_Admin_Form_Field();
				$property = new ReflectionProperty( $handler, 'field_form_props' );
				$property->setAccessible( true );
				$property->setValue( $handler, $form->get_field_form_props() );
			}
		}
		if ( 'save_section' === $operation ) {
			$name = isset( $posted['i_name'] ) && is_string( $posted['i_name'] ) ? $posted['i_name'] : '';
			if ( ! THWCFD_Utils_Section::is_valid_section( THWCFD_Utils_Block::get_block_checkout_section( $name ) ) ) {
				return new WP_Error( 'thwcfd_invalid_section', 'Invalid checkout section.' );
			}
		}

		$method = new ReflectionMethod( $handler, $method_name );
		$method->setAccessible( true );
		$previous_post = $_POST;
		$previous_request = $_REQUEST;
		$buffer_level = ob_get_level();
		try {
			// Authorization above must precede creating the internal form nonce.
			$posted[ $nonce_key ] = wp_create_nonce( $nonce_action );
			$_POST = $posted;
			$_REQUEST = $posted;
			ob_start();
			$result = $method->invokeArgs( $handler, $args );
			$output = ob_get_contents();
			return array(
				'result' => $result,
				'notice' => trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES, get_bloginfo( 'charset' ) ) ) ),
				'notice_type' => preg_match( '/class="[^"]*\berror\b/', $output ) ? 'error' : ( preg_match( '/class="[^"]*\bupdated\b/', $output ) ? 'updated' : null ),
			);
		} catch ( Throwable $exception ) {
			return new WP_Error( 'thwcfd_settings_failed', 'Your changes were not saved due to an error.', array( 'status' => 500 ) );
		} finally {
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
			$_POST = $previous_post;
			$_REQUEST = $previous_request;
		}
	}
}
