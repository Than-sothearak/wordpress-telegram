<?php
/**
 * Field values in the REST API: the "REST API" switch of a field.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Fields;

use RDCFE\Config\ConfigPostType;
use RDCFE\Config\ConfigRepository;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the fields whose switch is on under `meta` of their posts and terms.
 *
 * Runs only when a REST request is served, so it costs nothing elsewhere.
 */
final class MetaRegistration {

	/**
	 * Set once the switches from before they worked have been turned off.
	 */
	private const REVIEWED_OPTION = 'rdcfe_rest_switches_reviewed';

	/**
	 * Labels of the fields that were turned off, by config ID, until the owner has seen them.
	 */
	private const SWITCHED_OFF_OPTION = 'rdcfe_rest_switched_off';

	/**
	 * Wire the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		// Before WordPress makes its post and term routes (99).
		add_action( 'rest_api_init', array( self::class, 'register' ), 5 );
		add_action( 'rdcfe_ai_schema_applied', array( self::class, 'after_ai_apply' ) );
	}

	/**
	 * Register the fields that are shown.
	 *
	 * @return void
	 */
	public static function register(): void {
		self::review();

		$repository = new ConfigRepository();

		foreach ( $repository->get_all( 'post_type', 'publish' ) as $config ) {
			self::register_fields( 'post', array( (string) ( $config['data']['slug'] ?? '' ) ), $config['data']['meta_fields'] ?? array() );
		}
		foreach ( $repository->get_all( 'taxonomy', 'publish' ) as $config ) {
			self::register_fields( 'term', array( (string) ( $config['data']['slug'] ?? '' ) ), $config['data']['meta_fields'] ?? array() );
		}

		$groups = array_column( $repository->get_all( 'field_group', 'publish' ), 'data' );
		if ( class_exists( '\RDCFE_Local_Store' ) ) {
			$groups = array_merge( $groups, array_values( \RDCFE_Local_Store::get_field_groups() ) );
		}
		foreach ( $groups as $group ) {
			$targets = self::targets( is_array( $group['location'] ?? null ) ? $group['location'] : array() );
			self::register_fields( 'post', $targets['post_type'], $group['fields'] ?? array() );
			self::register_fields( 'term', $targets['taxonomy'], $group['fields'] ?? array() );
		}
	}

	/**
	 * Register one list of fields.
	 *
	 * @param string             $object_type `post` or `term`.
	 * @param array<int, string> $subtypes    Post types or taxonomies.
	 * @param mixed              $fields      Field list.
	 * @return void
	 */
	private static function register_fields( string $object_type, array $subtypes, mixed $fields ): void {
		$registry = FieldTypeRegistry::get_instance();

		foreach ( is_array( $fields ) ? $fields : array() as $field ) {
			// Only a switch that is on. A layout row or a field whose type is missing has no value to give.
			if ( ! is_array( $field ) || empty( $field['show_in_rest'] ) || empty( $field['name'] ) || ! $registry->can_save_field( $field ) ) {
				continue;
			}

			$type       = self::type_of( $field );
			$field_type = $registry->get( (string) ( $field['type'] ?? 'text' ) );

			foreach ( $subtypes as $subtype ) {
				$exists = 'post' === $object_type ? post_type_exists( $subtype ) : taxonomy_exists( $subtype );
				if ( ! $exists ) {
					continue;
				}

				// WordPress gives `meta` only for post types with this support.
				if ( 'post' === $object_type ) {
					add_post_type_support( $subtype, 'custom-fields' );
				}

				register_meta(
					$object_type,
					(string) $field['name'],
					array(
						'object_subtype'    => $subtype,
						'type'              => $type,
						'description'       => (string) ( $field['label'] ?? '' ),
						'single'            => true,
						'show_in_rest'      => self::normalize_show_in_rest( $field['show_in_rest'], $type ),
						// What the edit screen does with a value, for one written through REST.
						'sanitize_callback' => static fn( $value ) => $field_type->sanitize( $value, $field ),
						'auth_callback'     => static fn( $allowed, $key, $id ) => current_user_can( "edit_{$object_type}", (int) $id ),
					)
				);
			}
		}
	}

	/**
	 * Type of the stored value. Pro's lists and rows are stored as text.
	 *
	 * @param array<string, mixed> $field Field configuration.
	 * @return string
	 */
	private static function type_of( array $field ): string {
		$multiple = ! empty( $field['multiple'] );

		return match ( (string) ( $field['type'] ?? 'text' ) ) {
			'number'   => 'number',
			'toggle'   => 'boolean',
			'checkbox' => 'array',
			'select'   => $multiple ? 'array' : 'string',
			'image'    => $multiple ? 'string' : 'integer',
			'file'     => 'integer',
			default    => 'string',
		};
	}

	/**
	 * Post types and taxonomies a field group is for.
	 *
	 * @param array<mixed> $location Location rules.
	 * @return array{post_type: array<int, string>, taxonomy: array<int, string>}
	 */
	private static function targets( array $location ): array {
		$targets = array(
			'post_type' => array(),
			'taxonomy'  => array(),
		);

		foreach ( LocationMatcher::normalize_location_groups( $location ) as $rules ) {
			foreach ( $rules as $rule ) {
				$param = (string) ( $rule['param'] ?? '' );
				$value = (string) ( $rule['value'] ?? '' );
				if ( isset( $targets[ $param ] ) && '==' === ( $rule['operator'] ?? '' ) && '' !== $value ) {
					$targets[ $param ] = 'all' === $value && 'post_type' === $param
						? array_merge( $targets[ $param ], array_values( get_post_types( array( 'public' => true ) ) ) )
						: array_merge( $targets[ $param ], array( $value ) );
				}
			}
		}

		return array_map( 'array_unique', $targets );
	}

	/**
	 * The switch did nothing before, and the AI turned it on, also on fields that
	 * were there already. So a switch that is on says nothing about what the owner
	 * wants to publish: turn all of them off once, before any value can be shown,
	 * and let the owner choose (see RestFieldsNotice).
	 *
	 * @return void
	 */
	private static function review(): void {
		if ( get_option( self::REVIEWED_OPTION ) ) {
			return;
		}

		$switched_off = self::turn_off();
		if ( array() !== $switched_off ) {
			update_option( self::SWITCHED_OFF_OPTION, $switched_off + self::switched_off(), false );
		}

		update_option( self::REVIEWED_OPTION, 1 );
	}

	/**
	 * Turn the switch off in the saved configurations.
	 *
	 * @param bool $only_ai Only on the fields made by the AI.
	 * @return array<int, array<int, string>> Labels of those fields, by config ID.
	 */
	private static function turn_off( bool $only_ai = false ): array {
		$switched_off = array();

		foreach ( ( new ConfigRepository() )->get_all_configs() as $config ) {
			$labels = array();
			$data   = self::without_rest( $config['data'], $only_ai, $labels );

			if ( array() !== $labels ) {
				update_post_meta( $config['id'], ConfigPostType::META_CONFIG_DATA, wp_slash( wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) ) );
				$switched_off[ $config['id'] ] = $labels;
			}
		}

		return $switched_off;
	}

	/**
	 * Configuration data with the switch of its fields off.
	 *
	 * @param array<string, mixed> $data    Configuration data.
	 * @param bool                 $only_ai Only on the fields made by the AI.
	 * @param array<int, string>   $labels  Receives the labels of the fields it was on for.
	 * @return array<string, mixed>
	 */
	public static function without_rest( array $data, bool $only_ai = false, array &$labels = array() ): array {
		foreach ( array( 'meta_fields', 'fields' ) as $list ) {
			foreach ( is_array( $data[ $list ] ?? null ) ? $data[ $list ] : array() as $i => $field ) {
				if ( ! is_array( $field ) || empty( $field['show_in_rest'] ) || ( $only_ai && ! str_starts_with( (string) ( $field['id'] ?? '' ), 'ai_' ) ) ) {
					continue;
				}

				$data[ $list ][ $i ]['show_in_rest'] = false;

				$label    = (string) ( $field['label'] ?? '' );
				$labels[] = '' !== $label ? $label : (string) ( $field['name'] ?? '' );
			}
		}

		return $data;
	}

	/**
	 * Fields that were turned off and not seen by the owner yet.
	 *
	 * @return array<int, array<int, string>> Field labels by config ID.
	 */
	public static function switched_off(): array {
		return array_filter( (array) get_option( self::SWITCHED_OFF_OPTION, array() ), 'is_array' );
	}

	/**
	 * The owner has seen them.
	 *
	 * @return void
	 */
	public static function forget_switched_off(): void {
		delete_option( self::SWITCHED_OFF_OPTION );
	}

	/**
	 * A Pro from before this still turns the switch on for the fields its AI makes.
	 *
	 * @return void
	 */
	public static function after_ai_apply(): void {
		/** This filter is documented in AdminAssets. */
		$settings = (array) ( apply_filters( 'rdcfe_pro_features', array() )['settings'] ?? array() );

		if ( ! in_array( 'private_ai_fields', $settings, true ) ) {
			self::turn_off( true );
		}
	}

	/**
	 * Build a valid `show_in_rest` value for register_meta().
	 *
	 * @param mixed  $show_in_rest Field flag or custom REST args from field config.
	 * @param string $meta_type    WP meta `type`: string, boolean, integer, number, array, object.
	 * @return bool|array<string, mixed>
	 */
	public static function normalize_show_in_rest( mixed $show_in_rest, string $meta_type ): bool|array {
		if ( ! $show_in_rest ) {
			return false;
		}

		if ( 'array' !== $meta_type ) {
			return is_array( $show_in_rest ) ? $show_in_rest : true;
		}

		if ( is_array( $show_in_rest ) ) {
			if ( ! isset( $show_in_rest['schema'] ) || ! is_array( $show_in_rest['schema'] ) ) {
				$show_in_rest['schema'] = array();
			}
			if ( ! isset( $show_in_rest['schema']['items'] ) || ! is_array( $show_in_rest['schema']['items'] ) ) {
				$show_in_rest['schema']['type']  = 'array';
				$show_in_rest['schema']['items'] = array(
					'type' => 'string',
				);
			}
			return $show_in_rest;
		}

		return array(
			'schema' => array(
				'type'  => 'array',
				'items' => array(
					'type' => 'string',
				),
			),
		);
	}
}
