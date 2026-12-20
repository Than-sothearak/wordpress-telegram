<?php

namespace Blocksy\I18n;

class WpmlProvider extends Provider {
	public function get_id() {
		return 'wpml';
	}

	public function is_active() {
		return function_exists( 'icl_object_id' ) && function_exists( 'icl_disp_language' );
	}

	public function get_current_language( $format = 'locale' ) {
		if ( 'slug' === $format ) {
			if ( class_exists( 'Sitepress' ) ) {
				return apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook
			}

			return self::NOT_KNOWN;
		}

		if (
			function_exists( 'icl_get_languages' )
			&&
			class_exists( 'Sitepress' )
		) {
			$all_languages    = icl_get_languages();
			$current_language = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook

			if ( isset( $all_languages[ $current_language ] ) ) {
				return $all_languages[ $current_language ]['default_locale'];
			}
		}

		return self::NOT_KNOWN;
	}

	public function get_languages() {
		$result = array();

		if ( function_exists( 'icl_get_languages' ) ) {
			$locales = icl_get_languages();

			foreach ( $locales as $locale ) {
				$result[] = array(
					'id'   => $locale['default_locale'],
					'name' => $locale['native_name'],
				);
			}
		}

		return $result;
	}

	public function translate_post_id( $post_id, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'language' => 'current',
			)
		);

		$language = null;

		if ( 'default' === $args['language'] ) {
			global $sitepress, $woocommerce_wpml;

			if (
				$sitepress
				&&
				$woocommerce_wpml
			) {
				$language = $sitepress->get_default_language();
			}
		}

		$post_type = get_post_type( $post_id );

		return apply_filters(
			'wpml_object_id', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook
			$post_id,
			$post_type,
			true,
			$language
		);
	}

	public function register_strings( $strings ) {
		foreach ( $strings as $single_key ) {
			if ( ! is_string( $single_key['value'] ) ) {
				continue;
			}

			do_action(
				'wpml_register_single_string', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook
				'Blocksy',
				$single_key['key'],
				$single_key['value']
			);
		}
	}

	public function get_switcher_descriptors( $args ) {
		$hide_missing_language = 0;

		if ( $args['hide_missing_language'] ) {
			$hide_missing_language = 1;
		}

		$languages = apply_filters(
			'wpml_active_languages', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook
			null,
			"skip_missing={$hide_missing_language}&orderby=custom&order=asc"
		);

		if ( empty( $languages ) ) {
			return array();
		}

		$descriptors = array();

		foreach ( $languages as $l ) {
			if ( $l['active'] ) {
				$descriptors['current'] = array(
					'url'              => $l['url'],
					'country_flag_url' => $l['country_flag_url'],
					'language_code'    => $l['language_code'],
					'native_name'      => $l['native_name'],
					'short_name'       => strtoupper( $l['language_code'] ),
				);

				continue;
			}

			$descriptors[] = array(
				'url'              => $l['url'],
				'country_flag_url' => $l['country_flag_url'],
				'language_code'    => $l['language_code'],
				'native_name'      => $l['native_name'],
				'short_name'       => strtoupper( $l['language_code'] ),
			);
		}

		return $descriptors;
	}

	public function supports_hide_missing_language() {
		return true;
	}
}
