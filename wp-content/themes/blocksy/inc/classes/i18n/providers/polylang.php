<?php

namespace Blocksy\I18n;

class PolylangProvider extends Provider {
	public function get_id() {
		return 'polylang';
	}

	public function is_active() {
		return function_exists( 'pll_the_languages' );
	}

	public function get_current_language( $format = 'locale' ) {
		if ( 'slug' === $format ) {
			if (
				function_exists( 'pll_current_language' )
				&&
				function_exists( 'PLL' )
			) {
				$current_language = pll_current_language();

				if ( ! $current_language ) {
					return self::NOT_KNOWN;
				}

				return $current_language;
			}

			return self::NOT_KNOWN;
		}

		if (
			function_exists( 'pll_current_language' )
			&&
			function_exists( 'PLL' )
		) {
			$current_language = pll_current_language( 'locale' );

			if ( ! $current_language ) {
				return self::NOT_KNOWN;
			}

			return $current_language;
		}

		return self::NOT_KNOWN;
	}

	public function get_languages() {
		$result = array();

		$has_polylang_api = (
			function_exists( 'pll_languages_list' )
			&&
			function_exists( 'PLL' )
		);

		if ( $has_polylang_api ) {
			$locales = pll_languages_list( array( 'fields' => '' ) );

			foreach ( $locales as $locale ) {
				$result[] = array(
					'id'   => $locale->locale,
					'name' => $locale->name,
				);
			}
		}

		return $result;
	}

	public function translate_string( $text, $key = null ) {
		if ( function_exists( 'pll__' ) ) {
			return pll__( $text ); // PHPCS:ignore WordPress.WP.I18n
		}

		return parent::translate_string( $text, $key );
	}

	public function get_strings_registration_hook() {
		return 'admin_init';
	}

	public function register_strings( $strings ) {
		if ( ! function_exists( 'pll_register_string' ) ) {
			return;
		}

		$theme_mods_keys = $this->get_theme_mods_keys();

		foreach ( $strings as $single_key ) {
			if ( ! is_string( $single_key['value'] ) ) {
				continue;
			}

			if ( in_array( $single_key['key'], $theme_mods_keys, true ) ) {
				continue;
			}

			$multiline = false;

			if ( isset( $single_key['multiline'] ) ) {
				$multiline = $single_key['multiline'];
			}

			pll_register_string(
				$single_key['key'],
				$single_key['value'],
				'Blocksy',
				$multiline
			);
		}
	}

	public function boot() {
		// Only need to register customizer keys for polylang. WPML will
		// auto-discover all strings from the customizer without registering
		// them in the wpml-config.xml file.
		if (
			! class_exists( 'PLL_Translate_Option' )
			||
			! function_exists( 'PLL' )
		) {
			return;
		}

		$theme_mods_keys = $this->get_theme_mods_keys();

		$all_keys = array();

		foreach ( $theme_mods_keys as $single_key ) {
			$all_keys[ $single_key ] = 1;
		}

		if ( empty( $all_keys ) ) {
			return;
		}

		new \PLL_Translate_Option( 'theme_mods_blocksy', $all_keys );
		if ( is_child_theme() ) {
			new \PLL_Translate_Option( 'theme_mods_' . basename( get_stylesheet_directory() ), $all_keys );
		}

		blocksy_manager()->db->wipe_cache();
	}

	public function get_switcher_descriptors( $args ) {
		$hide_missing_language = $args['hide_missing_language'];
		$atts                  = $args['atts'];

		$hide_if_no_translation = 0;

		if ( $hide_missing_language ) {
			$hide_if_no_translation = 1;
		}

		$languages = pll_the_languages(
			array(
				'hide_if_empty'          => false,
				'hide_if_no_translation' => $hide_if_no_translation,
				'raw'                    => 1,
			)
		);

		if ( empty( $languages ) ) {
			return array();
		}

		$descriptors = array();
		$flag_height = 12;

		if ( '1x1' === blocksy_akg( 'ls_flag_aspect_ratio', $atts, '4x3' ) ) {
			$flag_height = 18;
		}

		foreach ( $languages as $l ) {
			if (
				$hide_missing_language
				&& is_front_page()
				&& is_page()
				&& ! pll_get_post( get_queried_object_id(), $l['slug'] )
				&& pll_home_url( $l['slug'] ) === $l['url']
			) {
				continue;
			}

			if ( $l['current_lang'] ) {
				$descriptors['current'] = array(
					'url'              => $l['url'],
					'country_flag_url' => $l['flag'],
					'flag_height'      => $flag_height,
					'language_code'    => $l['locale'],
					'native_name'      => $l['name'],
					'short_name'       => strtoupper( $l['slug'] ),
				);

				continue;
			}

			$descriptors[] = array(
				'url'              => $l['url'],
				'country_flag_url' => $l['flag'],
				'flag_height'      => $flag_height,
				'language_code'    => $l['locale'],
				'native_name'      => $l['name'],
				'short_name'       => strtoupper( $l['slug'] ),
			);
		}

		return $descriptors;
	}

	public function supports_hide_missing_language() {
		return true;
	}

	public function supports_flag_shape() {
		return true;
	}

	private function get_theme_mods_keys() {
		$keys = array(
			'blog_load_more_label',
			'woo_load_more_label',
			'single_blog_post_related_label',
			'trending_block_label',
			'cookie_consent_content',
			'cookie_consent_button_text',
			'cookie_consent_decline_button_text',
			'forms_cookie_consent_content',
			'facebook',
			'twitter',
			'instagram',
			'pinterest',
			'dribbble',
			'behance',
			'unsplash',
			'five-hundred-px',
			'linkedin',
			'word' . 'press',
			'parler',
			'mastodon',
			'medium',
			'slack',
			'codepen',
			'reddit',
			'twitch',
			'tiktok',
			'snapchat',
			'spotify',
			'soundcloud',
			'apple_podcast',
			'patreon',
			'alignable',
			'skype',
			'github',
			'gitlab',
			'youtube',
			'vimeo',
			'dtube',
			'facebook_group',
			'discord',
			'tripadvisor',
			'foursquare',
			'yelp',
			'vk',
			'ok',
			'rss',
			'xing',
			'whatsapp',
			'viber',
			'telegram',
			'line',
			'weibo',
			'tumblr',
			'qq',
			'wechat',
			'strava',
			'flickr',
			'phone',
			'email',
			'free_not_enought_message',
			'free_enought_message',
			'breadcrumb_home_text',
			'woo_reserved_timer_message',
		);

		$prefixes = blocksy_manager()->screen->get_single_prefixes();

		foreach ( $prefixes as $prefix ) {
			$related_label = blocksy_get_theme_mod(
				$prefix . '_related_label',
				'__empty__'
			);

			if ( '__empty__' !== $related_label ) {
				$keys[] = $prefix . '_related_label';
			}

			$share_box_title = blocksy_get_theme_mod(
				$prefix . '_share_box_title',
				'__empty__'
			);

			if ( '__empty__' !== $share_box_title ) {
				$keys[] = $prefix . '_share_box_title';
			}
		}

		return $keys;
	}
}
