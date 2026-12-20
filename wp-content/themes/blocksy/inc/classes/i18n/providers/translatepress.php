<?php

namespace Blocksy\I18n;

class TranslatePressProvider extends Provider {
	public function get_id() {
		return 'translate-press';
	}

	public function is_active() {
		return class_exists( 'TRP_Translate_Press' );
	}

	public function get_current_language( $format = 'locale' ) {
		if ( 'slug' === $format ) {
			return self::NOT_KNOWN;
		}

		global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- TranslatePress global

		if (
			class_exists( 'TRP_Translate_Press' )
			&&
			isset( $TRP_LANGUAGE ) // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- TranslatePress global
		) {
			return $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- TranslatePress global
		}

		return self::NOT_KNOWN;
	}

	public function get_languages() {
		$result = array();

		$settings       = new \TRP_Settings();
		$settings_array = $settings->get_settings();

		$trp = \TRP_Translate_Press::get_trp_instance();

		$trp_languages = $trp->get_component( 'languages' );

		if (
			current_user_can(
				apply_filters( 'trp_translating_capability', 'manage_options' ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- TranslatePress hook
			)
		) {
			$languages_to_display = $settings_array['translation-languages'];
		} else {
			$languages_to_display = $settings_array['publish-languages'];
		}

		$languages_info = $trp_languages->get_language_names(
			$languages_to_display
		);

		foreach ( $languages_to_display as $code ) {
			$result[] = array(
				'id'   => $code,
				'name' => $languages_info[ $code ],
			);
		}

		return $result;
	}

	public function get_switcher_descriptors( $args ) {
		global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- TranslatePress global

		$atts = $args['atts'];

		$settings = new \TRP_Settings();

		$settings_array = $settings->get_settings();

		$trp = \TRP_Translate_Press::get_trp_instance();

		new \TRP_Language_Switcher(
			$settings->get_settings(),
			\TRP_Translate_Press::get_trp_instance()
		);

		$trp_languages = $trp->get_component( 'languages' );

		$translating_capability = apply_filters( 'trp_translating_capability', 'manage_options' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- TranslatePress hook

		if ( current_user_can( $translating_capability ) ) {
			$languages_to_display = $settings_array['translation-languages'];
		} else {
			$languages_to_display = $settings_array['publish-languages'];
		}

		$url_converter = $trp->get_component( 'url_converter' );

		$languages = $trp_languages->get_language_names(
			$languages_to_display
		);

		if ( empty( $languages ) ) {
			return array();
		}

		$descriptors = array();

		$ls_flag_aspect_ratio = blocksy_akg( 'ls_flag_aspect_ratio', $atts, '4x3' );

		foreach ( $languages as $code => $lang ) {

			$flags_path     = TRP_PLUGIN_URL . 'assets/images/flags/';
			$flag_file_name = $code . '.png';
			$flag_height    = 12;

			if ( file_exists( TRP_PLUGIN_DIR . 'assets/flags/' . $ls_flag_aspect_ratio . '/' . $code . '.svg' ) ) {
				$flags_path     = TRP_PLUGIN_URL . 'assets/flags/' . $ls_flag_aspect_ratio . '/';
				$flag_file_name = $code . '.svg';
				$flag_height    = 14;

				if ( '1x1' === $ls_flag_aspect_ratio ) {
					$flag_height = 18;
				}
			}

			$flags_path     = apply_filters( 'trp_flags_path', $flags_path, $code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- TranslatePress hook
			$flag_file_name = apply_filters( 'trp_flag_file_name', $flag_file_name, $code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- TranslatePress hook

			if ( $code === $TRP_LANGUAGE ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- TranslatePress global
				$descriptors['current'] = array(
					'url'              => $url_converter->get_url_for_language( $code, false ),
					'country_flag_url' => esc_url( $flags_path . $flag_file_name ),
					'flag_height'      => $flag_height,
					'language_code'    => str_replace( '_', '-', $code ),
					'native_name'      => $lang,
					'short_name'       => strtoupper(
						$url_converter->get_url_slug( $code, false )
					),
				);

				continue;
			}

			$descriptors[] = array(
				'url'              => $url_converter->get_url_for_language( $code, false ),
				'country_flag_url' => esc_url( $flags_path . $flag_file_name ),
				'flag_height'      => $flag_height,
				'language_code'    => str_replace( '_', '-', $code ),
				'native_name'      => $lang,
				'short_name'       => strtoupper(
					$url_converter->get_url_slug( $code, false )
				),
			);
		}

		return $descriptors;
	}

	public function supports_flag_shape() {
		return true;
	}
}
