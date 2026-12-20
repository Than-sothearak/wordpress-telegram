<?php
defined( 'ABSPATH' ) || exit;

final class TMC_Checkout_Country {
	public static function init() {
		add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'billing_fields' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_shipping_fields', array( __CLASS__, 'shipping_fields' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_checkout_get_value', array( __CLASS__, 'checkout_value' ), 20, 2 );
		add_filter( 'woocommerce_process_checkout_field_billing_country', array( __CLASS__, 'billing_value' ) );
		add_filter( 'woocommerce_process_checkout_field_shipping_country', array( __CLASS__, 'shipping_value' ) );
	}

	/** A disabled ThemeHigh country selector implies the store's country. */
	private static function disabled( $section ) {
		if ( ! class_exists( 'THWCFD_Utils' ) ) {
			return false;
		}
		$fields = (array) get_option( 'wc_fields_' . $section, array() );
		$field = $fields[ $section . '_country' ] ?? null;
		return is_array( $field ) && array_key_exists( 'enabled', $field ) && ! $field['enabled'];
	}

	private static function default_country( $section ) {
		$country = WC()->countries->get_base_country();
		$allowed = 'shipping' === $section ? WC()->countries->get_shipping_countries() : WC()->countries->get_allowed_countries();
		return isset( $allowed[ $country ] ) ? $country : '';
	}

	public static function billing_fields( $fields, $country ) {
		return self::address_fields( $fields, 'billing' );
	}

	public static function shipping_fields( $fields, $country ) {
		return self::address_fields( $fields, 'shipping' );
	}

	private static function address_fields( $fields, $section ) {
		if ( ! self::disabled( $section ) ) {
			return $fields;
		}
		$country = self::default_country( $section );
		// If the store country is disallowed, the customer must be able to choose an allowed country.
		$fields[ $section . '_country' ] = array(
			'type' => $country ? 'hidden' : 'country',
			'label' => __( 'Country / Region', 'woocommerce' ),
			'required' => true,
			'default' => $country,
			'priority' => 40,
			'class' => array( 'form-row-wide', 'address-field' ),
		);
		return $fields;
	}

	public static function checkout_value( $value, $input ) {
		if ( 'billing_country' === $input ) {
			return self::billing_value( $value );
		}
		if ( 'shipping_country' === $input ) {
			return self::shipping_value( $value );
		}
		return $value;
	}

	public static function billing_value( $value ) {
		return self::disabled( 'billing' ) ? ( self::default_country( 'billing' ) ?: $value ) : $value;
	}

	public static function shipping_value( $value ) {
		return self::disabled( 'shipping' ) ? ( self::default_country( 'shipping' ) ?: $value ) : $value;
	}
}
