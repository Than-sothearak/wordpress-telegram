<?php

namespace Blocksy\I18n;

class WeglotProvider extends Provider {
	public function get_id() {
		return 'weglot';
	}

	public function is_active() {
		return function_exists( 'weglot_get_current_language' );
	}

	public function get_current_language( $format = 'locale' ) {
		if ( 'slug' === $format ) {
			return self::NOT_KNOWN;
		}

		if ( function_exists( 'weglot_get_current_language' ) ) {
			return weglot_get_current_language();
		}

		return self::NOT_KNOWN;
	}

	public function get_languages() {
		$result = array();

		$languages_available   = array_values( (array) weglot_get_languages_available() )[0];
		$original_language     = weglot_get_original_language();
		$destination_languages = array_map(
			function ( $object ) {
				return $object['language_to'];
			},
			weglot_get_destination_languages()
		);
		$languages_to_display  = array_merge( array( $original_language ), $destination_languages );

		foreach ( $languages_to_display as $code ) {
			$result[] = array(
				'id'   => $languages_available[ $code ]->getExternalCode(),
				'name' => $languages_available[ $code ]->getLocalName(),
			);
		}

		return $result;
	}

	public function get_switcher_descriptors( $args ) {
		$languages_available = array_values( (array) weglot_get_languages_available() )[0];

		$current_language  = weglot_get_current_language();
		$original_language = weglot_get_original_language();

		$destination_languages = array_map(
			function ( $object ) {
				return $object['language_to'];
			},
			weglot_get_destination_languages()
		);

		$languages = array_merge( array( $original_language ), $destination_languages );

		if ( empty( $languages ) ) {
			return array();
		}

		$weglot_url = weglot_get_request_url_service()->get_weglot_url();

		$descriptors = array();

		foreach ( $languages as $code ) {
			$language = $languages_available[ $code ];

			$flag_code = $code;

			// TODO: need to solve this
			if ( 'en' === $flag_code ) {
				$flag_code = 'gb';
			}

			$flag_url = "https://cdn.weglot.com/flags/rectangle_mat/{$flag_code}.svg";

			if ( $code === $current_language ) {
				$descriptors['current'] = array(
					'url'              => $weglot_url->getForLanguage( $language, true ),
					'country_flag_url' => $flag_url,
					'language_code'    => $code,
					'native_name'      => $language->getLocalName(),
					'short_name'       => $language->getExternalCode(),
				);

				continue;
			}

			$descriptors[] = array(
				'url'              => $weglot_url->getForLanguage( $language, false ),
				'country_flag_url' => $flag_url,
				'language_code'    => $code,
				'native_name'      => $language->getLocalName(),
				'short_name'       => $language->getExternalCode(),
			);
		}

		return $descriptors;
	}
}
