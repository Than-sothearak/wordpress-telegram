<?php
defined( 'ABSPATH' ) || exit;

final class TMC_Cambodia {
	/** ISO 3166-2:KH province codes and provincial centres. */
	private const LOCATIONS = array(
		'KH-1'  => array( 'Banteay Meanchey', 'Sisophon', 'Poipet' ),
		'KH-2'  => array( 'Battambang', 'Battambang' ),
		'KH-3'  => array( 'Kampong Cham', 'Kampong Cham' ),
		'KH-4'  => array( 'Kampong Chhnang', 'Kampong Chhnang' ),
		'KH-5'  => array( 'Kampong Speu', 'Chbar Mon' ),
		'KH-6'  => array( 'Kampong Thom', 'Kampong Thom', 'Stung Sen' ),
		'KH-7'  => array( 'Kampot', 'Kampot' ),
		'KH-8'  => array( 'Kandal', 'Ta Khmau' ),
		'KH-9'  => array( 'Koh Kong', 'Koh Kong', 'Khemarak Phoumin' ),
		'KH-10' => array( 'Kratie', 'Kratie' ),
		'KH-11' => array( 'Mondulkiri', 'Sen Monorom' ),
		'KH-12' => array( 'Phnom Penh', 'Phnom Penh' ),
		'KH-13' => array( 'Preah Vihear', 'Tbeng Meanchey' ),
		'KH-14' => array( 'Prey Veng', 'Prey Veng' ),
		'KH-15' => array( 'Pursat', 'Pursat' ),
		'KH-16' => array( 'Ratanakiri', 'Banlung' ),
		'KH-17' => array( 'Siem Reap', 'Siem Reap' ),
		'KH-18' => array( 'Preah Sihanouk', 'Sihanoukville' ),
		'KH-19' => array( 'Stung Treng', 'Stung Treng' ),
		'KH-20' => array( 'Svay Rieng', 'Svay Rieng', 'Bavet' ),
		'KH-21' => array( 'Takeo', 'Takeo', 'Doun Kaev' ),
		'KH-22' => array( 'Oddar Meanchey', 'Samraong' ),
		'KH-23' => array( 'Kep', 'Kep' ),
		'KH-24' => array( 'Pailin', 'Pailin' ),
		'KH-25' => array( 'Tbong Khmum', 'Suong' ),
	);

	public static function init() {
		add_filter( 'woocommerce_states', array( __CLASS__, 'states' ) );
		add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'locale' ), 2000 );
		add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'billing_fields' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_shipping_fields', array( __CLASS__, 'shipping_fields' ), PHP_INT_MAX, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
	}

	public static function states( $states ) {
		$provinces = array();
		foreach ( self::LOCATIONS as $code => $location ) {
			$provinces[ $code ] = $location[0];
		}
		asort( $provinces );
		$states['KH'] = $provinces;
		return $states;
	}

	public static function locale( $locale ) {
		$locale['KH']['state'] = array_merge( $locale['KH']['state'] ?? array(), array( 'label' => 'Province / Capital', 'required' => true, 'hidden' => false ) );
		return $locale;
	}

	public static function billing_fields( $fields, $country ) {
		return self::address_fields( $fields, $country, 'billing_' );
	}

	public static function shipping_fields( $fields, $country ) {
		return self::address_fields( $fields, $country, 'shipping_' );
	}

	private static function address_fields( $fields, $country, $prefix ) {
		if ( 'KH' !== $country || ! isset( $fields[ $prefix . 'city' ] ) ) {
			return $fields;
		}
		$key = $prefix . 'state';
		// Restore the province field after ThemeHigh's disabled field filter.
		$fields[ $key ] = array_merge( $fields[ $key ] ?? array(), array(
			'type' => 'state',
			'label' => 'Province / Capital',
			'required' => true,
			'hidden' => false,
			'class' => array( 'form-row-wide', 'address-field', 'validate-required' ),
			'validate' => array( 'state' ),
			'country' => 'KH',
			'country_field' => $prefix . 'country',
			'priority' => max( 1, (int) ( $fields[ $prefix . 'city' ]['priority'] ?? 70 ) - 1 ),
			'autocomplete' => 'address-level1',
		) );
		return $fields;
	}

	public static function enqueue() {
		if ( ! function_exists( 'is_checkout' ) || ! ( is_checkout() || is_wc_endpoint_url( 'edit-address' ) ) || is_order_received_page() ) {
			return;
		}
		$cities = array();
		foreach ( self::LOCATIONS as $code => $location ) {
			$cities[ $code ] = array_slice( $location, 1 );
		}
		wp_enqueue_script( 'tmc-cambodia', plugins_url( 'assets/js/cambodia-address.js', TMC_LOGIN_FILE ), array( 'wp-data' ), TMC_LOGIN_VERSION, true );
		wp_localize_script( 'tmc-cambodia', 'TMCCambodia', array(
			'cities' => $cities,
			'defaultCountry' => WC()->countries->get_base_country(),
		) );
	}
}
