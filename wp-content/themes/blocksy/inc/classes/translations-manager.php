<?php

class Blocksy_Translations_Manager {
	public function init() {
		add_action(
			'init',
			function () {
				blocksy_get_i18n_provider()->boot();
			}
		);

		add_action(
			'admin_init',
			function () {
				$this->register_strings_for( 'admin_init' );
			}
		);

		add_action(
			'customize_save_after',
			function () {
				$this->register_strings_for( 'customize_save_after' );
			}
		);
	}

	public function register_strings_for( $hook ) {
		$provider = blocksy_get_i18n_provider();

		if ( $provider->get_strings_registration_hook() !== $hook ) {
			return;
		}

		$provider->register_strings( $this->get_all_translation_keys() );
	}

	public function get_all_translation_keys() {
		$builder_keys = Blocksy_Manager::instance()->builder->translation_keys();
		$all_cpt      = blocksy_manager()->post_types->get_all(
			array(
				'exclude_built_in' => true,
				'exclude_woo'      => true,
			)
		);

		$all_cpt_archive_keys = array();
		$all_cpt_single_keys  = array();

		foreach ( $all_cpt as $cpt ) {
			$all_cpt_archive_keys[] = $cpt . '_archive';
			$all_cpt_single_keys[]  = $cpt . '_single';
		}

		foreach (
			array_merge(
				array( 'blog', 'categories', 'search', 'author' ),
				$all_cpt_archive_keys
			) as $prefix
		) {
			$archive_order = blocksy_get_theme_mod( $prefix . '_archive_order', null );

			if ( ! $archive_order ) {
				continue;
			}

			foreach ( $archive_order as $single_archive_component ) {
				if ( 'read_more' !== $single_archive_component['id'] ) {
					continue;
				}

				if ( blocksy_akg( 'read_more_text', $single_archive_component ) ) {
					$builder_keys[] = array(
						'key'   => $prefix . '_archive_read_more_text',
						'value' => blocksy_akg(
							'read_more_text',
							$single_archive_component
						),
					);
				}
			}
		}

		$prefixes_with_hero = array_merge(
			array(
				'blog',
				'single_blog_post',
				'single_page',
			),
			$all_cpt_single_keys
		);

		foreach ( $prefixes_with_hero as $prefix ) {
			$hero_elements = blocksy_get_theme_mod( $prefix . '_hero_elements', null );

			if ( ! $hero_elements ) {
				continue;
			}

			foreach ( $hero_elements as $single_hero_component ) {
				if (
					'custom_meta' === $single_hero_component['id']
					&&
					is_array( $single_hero_component['meta_elements'] )
				) {
					foreach ( $single_hero_component['meta_elements'] as $single_meta_element ) {
						if ( empty( $single_meta_element['label'] ) ) {
							continue;
						}

						$builder_keys[] = array(
							'key'   => $prefix . '_hero_meta_' . $single_meta_element['id'] . '_label',
							'value' => $single_meta_element['label'],
						);
					}
				}

				if (
					'custom_title' === $single_hero_component['id']
					&&
					blocksy_akg( 'title', $single_hero_component )
				) {
					$builder_keys[] = array(
						'key'   => $prefix . '_hero_custom_title',
						'value' => blocksy_akg( 'title', $single_hero_component ),
					);
				}

				if (
					'custom_description' === $single_hero_component['id']
					&&
					blocksy_akg( 'description', $single_hero_component )
				) {
					$builder_keys[] = array(
						'key'   => $prefix . '_hero_custom_description',
						'value' => blocksy_akg( 'description', $single_hero_component ),
					);
				}
			}
		}

		$theme_mods_keys = array(
			'breadcrumb_home_text'     => false,
			'sale_badge_default_value' => false,
			'sale_badge_custom_value'  => false,
			'stock_badge_value'        => false,
		);

		foreach (
			array_merge(
				array( 'blog', 'search', 'woo_categories' ),
				$all_cpt_archive_keys
			) as $prefix
		) {
			$theme_mods_keys[ $prefix . '_load_more_label' ] = false;
		}

		/**
		 * Filters the theme mod texts registered with the active multilingual
		 * provider. A text is registered only when a value is stored for it.
		 *
		 * @since 2.1.64
		 *
		 * @param array $theme_mods_keys Theme mod id => whether the text is multiline.
		 */
		$theme_mods_keys = apply_filters(
			'blocksy:translations-manager:theme-mod-keys',
			$theme_mods_keys
		);

		foreach ( $theme_mods_keys as $key => $multiline ) {
			$value = blocksy_get_theme_mod( $key, '__empty__' );

			if ( '__empty__' === $value ) {
				continue;
			}

			$builder_keys[] = array(
				'key'       => $key,
				'value'     => $value,
				'multiline' => $multiline,
			);
		}

		/**
		 * Filters the strings Blocksy registers with the active multilingual
		 * provider.
		 *
		 * @since 1.8.4
		 * @since 2.1.64 Includes the stored theme mod texts (breadcrumbs home,
		 *               load more labels, sale and stock badges).
		 *
		 * @param array $builder_keys Entries [ 'key', 'value', 'multiline' (optional) ].
		 */
		return apply_filters(
			'blocksy:translations-manager:all-translation-keys',
			$builder_keys
		);
	}
}

function blocksy_get_i18n_provider() {
	static $providers = null;

	if ( ! $providers ) {
		$providers = new \Blocksy\I18n\Providers();
	}

	return $providers->get_active();
}

if ( ! function_exists( 'blocksy_get_all_i18n_languages' ) ) {
	function blocksy_get_all_i18n_languages() {
		return blocksy_get_i18n_provider()->get_languages();
	}
}

if ( ! function_exists( 'blocksy_get_current_language' ) ) {
	function blocksy_get_current_language( $format = 'locale' ) {
		return blocksy_get_i18n_provider()->get_current_language( $format );
	}
}

if ( ! function_exists( 'blocksy_translate_dynamic' ) ) {
	function blocksy_translate_dynamic( $text, $key = null ) {
		return blocksy_get_i18n_provider()->translate_string( $text, $key );
	}
}

/**
 * The ID of a post's translation, or the input when there is none.
 *
 * @since 2.1.64 `language` arg; `use_wpml_default_language_woo => true` still means `language => 'default'`.
 *
 * @param int   $post_id Post ID.
 * @param array $args    `language`: 'current' (default) or 'default' (the site's default language).
 */
function blocksy_translate_post_id( $post_id, $args = array() ) {
	if (
		! isset( $args['language'] )
		&&
		! empty( $args['use_wpml_default_language_woo'] )
	) {
		$args['language'] = 'default';
	}

	unset( $args['use_wpml_default_language_woo'] );

	$args = wp_parse_args(
		$args,
		array(
			'language' => 'current',
		)
	);

	return blocksy_get_i18n_provider()->translate_post_id( $post_id, $args );
}

function blocksy_safe_sprintf( $format, ...$args ) {
	$result = $format;

	$is_error = false;

	// vsprintf() triggers a warning on PHP < 8 and throws an exception on PHP 8+
	// We need to handle both.
	// https://www.php.net/manual/en/function.vsprintf.php#refsect1-function.vsprintf-errors

	set_error_handler(
		function () use ( &$is_error ) {
			$is_error = true;
		}
	);

	if ( interface_exists( 'Throwable' ) ) {
		try {
			$result = vsprintf( $format, $args );
		} catch ( \Throwable $e ) {
			$is_error = true;
		}
	} else {
		$result = vsprintf( $format, $args );
	}

	restore_error_handler();

	if ( $is_error ) {
		// TODO: maybe cleanup format from %s, %d, etc
		return $format;
	}

	return $result;
}

function blocksy_safe_sprintf_e( $format, ...$args ) {
	echo blocksy_safe_sprintf( $format, ...$args );
}
