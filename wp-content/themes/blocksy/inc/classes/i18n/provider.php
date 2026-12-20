<?php

namespace Blocksy\I18n;

abstract class Provider {
	const NOT_KNOWN = '__NOT_KNOWN__';

	/**
	 * Provider id, e.g. 'wpml', 'polylang', 'translate-press', 'weglot'.
	 *
	 * @return string
	 */
	abstract public function get_id();

	/**
	 * Whether the multilingual plugin behind the provider is running.
	 * Called from `init` on.
	 *
	 * @return bool
	 */
	abstract public function is_active();

	/**
	 * Current language. Must work in admin and admin-ajax too.
	 *
	 * @param string $format 'locale' (en_US) or 'slug' (en).
	 *
	 * @return string self::NOT_KNOWN when unknown.
	 */
	abstract public function get_current_language( $format = 'locale' );

	/**
	 * All languages.
	 *
	 * @return array List of [ 'id' => <get_current_language( 'locale' ) value>, 'name' => string ].
	 */
	abstract public function get_languages();

	/**
	 * Languages for the language switcher.
	 *
	 * @param array $args [ 'hide_missing_language' => bool, 'atts' => array ].
	 *
	 * @return array [ 'current' => D, 0 => D, … ], D = [ 'url', 'country_flag_url'
	 *               ('' or false = none), 'language_code', 'native_name',
	 *               'short_name', 'flag_height' (optional int) ].
	 */
	abstract public function get_switcher_descriptors( $args );

	public function translate_string( $text, $key = null ) {
		if ( ! $key ) {
			return $text;
		}

		return apply_filters( 'wpml_translate_single_string', $text, 'Blocksy', $key ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook
	}

	/**
	 * @param int   $post_id Post ID.
	 * @param array $args    `language`: 'current' (the current language) or 'default' (the site's default language).
	 *
	 * @return int The input when there is no translation, never empty.
	 */
	public function translate_post_id( $post_id, $args = array() ) {
		return apply_filters( 'wpml_object_id', $post_id, get_post_type( $post_id ), true, null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook
	}

	public function get_strings_registration_hook() {
		return 'customize_save_after';
	}

	/**
	 * @param array $strings Entries [ 'key', 'value', 'multiline' (optional) ].
	 */
	public function register_strings( $strings ) {}

	/**
	 * Runs on `init` for the active provider.
	 */
	public function boot() {}

	public function supports_hide_missing_language() {
		return false;
	}

	public function supports_flag_shape() {
		return false;
	}
}
