<?php
/**
 * Lists the fonts available to the Form Builder and builds their @font-face CSS.
 *
 * @package MetForm
 * @subpackage FormBuilder
 * @since 4.4.0
 */

namespace MetForm\Core\FormBuilder\Fonts;

use WP_Font_Face_Resolver;

defined( 'ABSPATH' ) || exit;

/**
 * One source of truth for "which fonts can a form use": the theme's
 * theme.json fonts, every font installed in the WordPress Font Library
 * (Appearance › Fonts, activated or not) and a short list of system fonts.
 *
 * Theme fonts and activated Font Library fonts are already printed by core
 * (`wp_print_font_faces()` on `wp_head`). Fonts that are installed but not
 * activated are not, so this class emits their @font-face rules itself —
 * into the form's generated stylesheet, only for the families that form
 * actually uses. Browsers download a face only when text uses it, so a
 * family's full rule set costs nothing for weights the form doesn't use.
 *
 * @since 4.4.0
 */
final class Font_Registry {

	/**
	 * Fonts every device already has: no download.
	 *
	 * @since 4.4.0
	 * @var array<int, array{0: string, 1: string}> [ name, CSS font stack ]
	 */
	private const SYSTEM_FONTS = array(
		array( 'Arial', 'Arial, Helvetica, sans-serif' ),
		array( 'Courier New', '"Courier New", Courier, monospace' ),
		array( 'Georgia', 'Georgia, serif' ),
		array( 'Helvetica', 'Helvetica, Arial, sans-serif' ),
		array( 'System UI', 'system-ui, sans-serif' ),
		array( 'Tahoma', 'Tahoma, Geneva, sans-serif' ),
		array( 'Times New Roman', '"Times New Roman", Times, serif' ),
		array( 'Trebuchet MS', '"Trebuchet MS", Helvetica, sans-serif' ),
		array( 'Verdana', 'Verdana, Geneva, sans-serif' ),
	);

	/**
	 * Every weight the Typography control offers.
	 *
	 * @since 4.4.0
	 * @var string[]
	 */
	private const ALL_WEIGHTS = array( '100', '200', '300', '400', '500', '600', '700', '800', '900' );

	/**
	 * Data the builder's Family dropdown needs, localized on the editor page.
	 *
	 * @since 4.4.0
	 *
	 * @return array{items: array, css: string, canInstall: bool, googleUrl: string}
	 */
	public static function get_editor_data(): array {
		return array(
			'items'      => self::get_fonts(),
			// Lets the editor document render each font name in its own
			// font; faces only download for names actually on screen.
			'css'        => self::get_all_faces_css(),
			'canInstall' => Google_Fonts::can_install(),
			'googleUrl'  => rest_url( 'metform/v1/form-builder/fonts/google' ),
		);
	}

	/**
	 * Every font a form can use, sorted by name, one entry per family.
	 *
	 * @since 4.4.0
	 *
	 * @return array<int, array{name: string, slug: string, value: string, source: string, weights: string[]}>
	 *               `value` is the CSS font stack stored in the typography
	 *               setting; an empty `weights` list means "any weight".
	 */
	public static function get_fonts(): array {
		$fonts = array();

		foreach ( self::get_library_families() as $family ) {
			$fonts[ strtolower( $family['name'] ) ] = array(
				'name'    => $family['name'],
				'slug'    => $family['slug'],
				'value'   => $family['fontFamily'],
				'source'  => 'library',
				'weights' => self::weights_from_faces( $family['faces'] ),
			);
		}

		// Theme fonts win over a Font Library copy of the same family.
		foreach ( self::get_theme_families() as $family ) {
			$fonts[ strtolower( $family['name'] ) ] = $family;
		}

		foreach ( self::SYSTEM_FONTS as $system ) {
			$key = strtolower( $system[0] );
			if ( ! isset( $fonts[ $key ] ) ) {
				$fonts[ $key ] = array(
					'name'    => $system[0],
					'slug'    => sanitize_title( $system[0] ),
					'value'   => $system[1],
					'source'  => 'system',
					'weights' => array(),
				);
			}
		}

		ksort( $fonts, SORT_NATURAL );
		return array_values( $fonts );
	}

	/**
	 * Picker entry for one Font Library family, e.g. right after installing it.
	 *
	 * @since 4.4.0
	 *
	 * @param string $slug Font family slug.
	 * @return array|null Same shape as a get_fonts() item, or null.
	 */
	public static function get_library_font( string $slug ): ?array {
		foreach ( self::get_library_families() as $family ) {
			if ( $family['slug'] === $slug ) {
				return array(
					'name'    => $family['name'],
					'slug'    => $family['slug'],
					'value'   => $family['fontFamily'],
					'source'  => 'library',
					'weights' => self::weights_from_faces( $family['faces'] ),
				);
			}
		}
		return null;
	}

	/**
	 * Font Library families with their faces.
	 *
	 * @since 4.4.0
	 *
	 * @param string[] $slugs Only these families; empty for all.
	 * @return array<int, array{name: string, slug: string, fontFamily: string, faces: array}>
	 */
	public static function get_library_families( array $slugs = array() ): array {
		if ( ! post_type_exists( 'wp_font_family' ) ) {
			return array();
		}

		$args = array(
			'post_type'              => 'wp_font_family',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);
		if ( $slugs ) {
			$args['post_name__in'] = $slugs;
		}
		$posts = get_posts( $args );
		if ( ! $posts ) {
			return array();
		}

		$faces_by_family = array();
		$face_posts      = get_posts(
			array(
				'post_type'              => 'wp_font_face',
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'post_parent__in'        => wp_list_pluck( $posts, 'ID' ),
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $face_posts as $face_post ) {
			$settings = json_decode( $face_post->post_content, true );
			if ( is_array( $settings ) ) {
				$faces_by_family[ $face_post->post_parent ][] = $settings;
			}
		}

		$families = array();
		foreach ( $posts as $post ) {
			$settings   = json_decode( $post->post_content, true );
			$name       = (string) $post->post_title;
			$families[] = array(
				'name'       => $name,
				'slug'       => (string) $post->post_name,
				'fontFamily' => ! empty( $settings['fontFamily'] ) ? (string) $settings['fontFamily'] : $name,
				'faces'      => $faces_by_family[ $post->ID ] ?? array(),
			);
		}
		return $families;
	}

	/**
	 * The fonts theme.json and Global Styles define (core prints their faces).
	 *
	 * @since 4.4.0
	 *
	 * @return array<int, array{name: string, slug: string, value: string, source: string, weights: string[]}>
	 */
	private static function get_theme_families(): array {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return array();
		}
		$by_origin = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
		if ( ! is_array( $by_origin ) ) {
			return array();
		}

		$families = array();
		foreach ( array( 'theme', 'custom' ) as $origin ) {
			foreach ( (array) ( $by_origin[ $origin ] ?? array() ) as $family ) {
				if ( empty( $family['name'] ) || empty( $family['fontFamily'] ) ) {
					continue;
				}
				$families[] = array(
					'name'    => (string) $family['name'],
					'slug'    => (string) ( $family['slug'] ?? sanitize_title( $family['name'] ) ),
					'value'   => (string) $family['fontFamily'],
					'source'  => 'theme',
					'weights' => self::weights_from_faces( (array) ( $family['fontFace'] ?? array() ) ),
				);
			}
		}
		return $families;
	}

	/**
	 * Lower-cased names of the families core already prints @font-face for.
	 *
	 * @since 4.4.0
	 *
	 * @return string[]
	 */
	private static function get_core_printed_names(): array {
		$names = array();
		foreach ( self::get_theme_families() as $family ) {
			$names[] = strtolower( $family['name'] );
			$names[] = strtolower( self::primary_family( $family['value'] ) );
		}
		return array_unique( $names );
	}

	/**
	 * @font-face CSS for the Font Library families a form document uses
	 * that core doesn't already print.
	 *
	 * @since 4.4.0
	 *
	 * @param array $document Saved form document.
	 * @return string
	 */
	public static function get_document_css( array $document ): string {
		$used = self::get_used_family_names( $document );
		if ( ! $used ) {
			return '';
		}
		$skip     = self::get_core_printed_names();
		$families = array();
		foreach ( self::get_library_families() as $family ) {
			$name = strtolower( $family['name'] );
			$main = strtolower( self::primary_family( $family['fontFamily'] ) );
			if ( ( in_array( $name, $used, true ) || in_array( $main, $used, true ) ) && ! in_array( $name, $skip, true ) ) {
				$families[] = $family;
			}
		}
		return self::faces_css( $families );
	}

	/**
	 * @font-face CSS for every Font Library family that core doesn't print
	 * (the builder canvas, where any font may be picked at any moment).
	 *
	 * @since 4.4.0
	 *
	 * @return string
	 */
	public static function get_library_css(): string {
		$skip     = self::get_core_printed_names();
		$families = array_filter(
			self::get_library_families(),
			static function ( $family ) use ( $skip ) {
				return ! in_array( strtolower( $family['name'] ), $skip, true );
			}
		);
		return self::faces_css( $families );
	}

	/**
	 * @font-face CSS for theme fonts plus all Font Library fonts (the editor
	 * page, which doesn't run `wp_head`).
	 *
	 * @since 4.4.0
	 *
	 * @return string
	 */
	private static function get_all_faces_css(): string {
		$css = self::get_library_css();
		if ( class_exists( WP_Font_Face_Resolver::class ) ) {
			foreach ( WP_Font_Face_Resolver::get_fonts_from_theme_json() as $faces ) {
				foreach ( (array) $faces as $face ) {
					$css .= self::face_rule(
						(string) ( $face['font-family'] ?? '' ),
						(array) ( $face['src'] ?? array() ),
						(string) ( $face['font-weight'] ?? '400' ),
						(string) ( $face['font-style'] ?? 'normal' )
					);
				}
			}
		}
		return $css;
	}

	/**
	 * @font-face CSS for the given Font Library families.
	 *
	 * @since 4.4.0
	 *
	 * @param array $families Items from get_library_families().
	 * @return string
	 */
	public static function faces_css( array $families ): string {
		$css = '';
		foreach ( $families as $family ) {
			foreach ( $family['faces'] as $face ) {
				$css .= self::face_rule(
					(string) ( $face['fontFamily'] ?? $family['name'] ),
					(array) ( $face['src'] ?? array() ),
					(string) ( $face['fontWeight'] ?? '400' ),
					(string) ( $face['fontStyle'] ?? 'normal' )
				);
			}
		}
		return $css;
	}

	/**
	 * One @font-face rule.
	 *
	 * @since 4.4.0
	 *
	 * @param string $family Family name (quotes are stripped and re-added).
	 * @param array  $srcs   Font file URLs.
	 * @param string $weight `400` or a variable range like `100 900`.
	 * @param string $style  `normal`, `italic` or `oblique`.
	 * @return string Empty when nothing usable is left after sanitizing.
	 */
	private static function face_rule( string $family, array $srcs, string $weight, string $style ): string {
		$family = trim( str_replace( array( '"', "'", '\\', ';', '{', '}', '<', '>' ), '', self::primary_family( $family ) ) );
		$urls   = array();
		foreach ( $srcs as $src ) {
			$url = esc_url_raw( (string) $src );
			if ( '' === $url ) {
				continue;
			}
			$url    = str_replace( array( '"', "'", '(', ')', '\\' ), '', $url );
			$format = self::format_for( $url );
			$urls[] = 'url("' . $url . '")' . ( $format ? ' format("' . $format . '")' : '' );
		}
		if ( '' === $family || ! $urls ) {
			return '';
		}
		$weight = preg_match( '/^\d{1,3}( \d{1,3})?$/', trim( $weight ) ) ? trim( $weight ) : '400';
		$style  = in_array( $style, array( 'normal', 'italic', 'oblique' ), true ) ? $style : 'normal';

		return '@font-face{font-family:"' . $family . '";font-style:' . $style . ';font-weight:' . $weight . ';font-display:swap;src:' . implode( ',', $urls ) . ";}\n";
	}

	/**
	 * CSS `format()` hint from a font file URL.
	 *
	 * @since 4.4.0
	 *
	 * @param string $url Font file URL.
	 * @return string
	 */
	private static function format_for( string $url ): string {
		$extension = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		$formats   = array(
			'woff2' => 'woff2',
			'woff'  => 'woff',
			'ttf'   => 'truetype',
			'otf'   => 'opentype',
		);
		return $formats[ $extension ] ?? '';
	}

	/**
	 * Lists the weights a family's faces cover (normal style), expanding a
	 * variable range like `100 900` into 100-steps.
	 *
	 * @since 4.4.0
	 *
	 * @param array $faces Face settings (`fontWeight`/`fontStyle` keys).
	 * @return string[] Empty when the faces don't say.
	 */
	private static function weights_from_faces( array $faces ): array {
		$weights = array();
		foreach ( $faces as $face ) {
			if ( isset( $face['fontStyle'] ) && 'normal' !== $face['fontStyle'] ) {
				continue;
			}
			$raw = trim( (string) ( $face['fontWeight'] ?? '' ) );
			if ( preg_match( '/^(\d{1,3})\s+(\d{1,3})$/', $raw, $range ) ) {
				foreach ( self::ALL_WEIGHTS as $weight ) {
					if ( (int) $weight >= (int) $range[1] && (int) $weight <= (int) $range[2] ) {
						$weights[] = $weight;
					}
				}
			} elseif ( in_array( $raw, self::ALL_WEIGHTS, true ) ) {
				$weights[] = $raw;
			}
		}
		$weights = array_values( array_unique( $weights ) );
		sort( $weights, SORT_NUMERIC );
		return $weights;
	}

	/**
	 * First family name of a CSS font stack, without quotes.
	 *
	 * @since 4.4.0
	 *
	 * @param string $stack E.g. `"Source Sans 3", sans-serif`.
	 * @return string E.g. `Source Sans 3`.
	 */
	public static function primary_family( string $stack ): string {
		$first = explode( ',', $stack )[0];
		return trim( str_replace( array( '"', "'" ), '', $first ) );
	}

	/**
	 * Lower-cased primary family names used by any typography setting in a
	 * document (every element's props, at any depth).
	 *
	 * @since 4.4.0
	 *
	 * @param array $document Saved form document.
	 * @return string[]
	 */
	private static function get_used_family_names( array $document ): array {
		$names = array();
		$walk  = static function ( $value ) use ( &$walk, &$names ) {
			if ( ! is_array( $value ) ) {
				return;
			}
			foreach ( $value as $key => $item ) {
				if ( 'fontFamily' === $key && is_string( $item ) && '' !== trim( $item ) ) {
					$names[] = strtolower( self::primary_family( $item ) );
				} elseif ( is_array( $item ) ) {
					$walk( $item );
				}
			}
		};
		foreach ( (array) ( $document['elements'] ?? array() ) as $element ) {
			if ( is_array( $element ) ) {
				$walk( $element['props'] ?? $element['settings'] ?? array() );
			}
		}
		return array_values( array_unique( $names ) );
	}
}
