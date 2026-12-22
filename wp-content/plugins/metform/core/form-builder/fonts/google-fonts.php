<?php
/**
 * Searches WordPress's Google Fonts collection and installs fonts from it.
 *
 * @package MetForm
 * @subpackage FormBuilder
 * @since 4.4.0
 */

namespace MetForm\Core\FormBuilder\Fonts;

use WP_Error;
use WP_Font_Library;
use WP_Font_Utils;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Wraps the `google-fonts` collection core registers for the Font Library
 * (Appearance › Fonts › Install Fonts).
 *
 * Installing works exactly like the Font Library's own installer: the
 * chosen weights are downloaded once to the site's fonts directory
 * (`wp-content/fonts`) and saved as `wp_font_family`/`wp_font_face`
 * posts, so the font also shows — and can be removed — in Appearance ›
 * Fonts. Visitors are always served the local copy; nothing on the
 * frontend ever requests Google's servers.
 *
 * @since 4.4.0
 */
final class Google_Fonts {

	/**
	 * Core's collection slug.
	 *
	 * @since 4.4.0
	 * @var string
	 */
	private const COLLECTION = 'google-fonts';

	/**
	 * Cache of the slimmed-down catalogue the builder searches.
	 *
	 * @since 4.4.0
	 * @var string
	 */
	private const CATALOG_TRANSIENT = 'metform_fb_google_fonts_catalog';

	/**
	 * Whether the current user may install fonts (same capability as
	 * Appearance › Fonts).
	 *
	 * @since 4.4.0
	 *
	 * @return bool
	 */
	public static function can_install(): bool {
		return current_user_can( 'edit_theme_options' ) && class_exists( WP_Font_Library::class );
	}

	/**
	 * Search list: name, slug, category and the normal-style weights of
	 * every Google font, without file URLs (cached for a day).
	 *
	 * @since 4.4.0
	 *
	 * Preview image URLs all follow `<previewBase><slug>/<slug>.svg`, so
	 * the base is sent once and each font only says whether it has one.
	 *
	 * @return array|WP_Error `{previewBase, fonts: [{slug, name, category, weights, preview: bool}]}`.
	 */
	public static function get_catalog() {
		$cached = get_site_transient( self::CATALOG_TRANSIENT );
		if ( is_array( $cached ) && ! empty( $cached['fonts'] ) ) {
			return $cached;
		}

		$families = self::get_collection_families();
		if ( is_wp_error( $families ) ) {
			return $families;
		}

		$preview_base = '';
		$catalog      = array();
		foreach ( $families as $family ) {
			$settings = $family['font_family_settings'] ?? array();
			if ( empty( $settings['slug'] ) || empty( $settings['name'] ) ) {
				continue;
			}
			$weights = array();
			foreach ( (array) ( $settings['fontFace'] ?? array() ) as $face ) {
				if ( 'normal' === ( $face['fontStyle'] ?? 'normal' ) && ! empty( $face['fontWeight'] ) ) {
					$weights[] = (string) $face['fontWeight'];
				}
			}
			if ( ! $weights ) {
				continue;
			}
			$weights = array_values( array_unique( $weights ) );
			sort( $weights, SORT_NUMERIC );

			$slug    = (string) $settings['slug'];
			$preview = isset( $settings['preview'] ) ? esc_url_raw( (string) $settings['preview'] ) : '';
			$suffix  = $slug . '/' . $slug . '.svg';
			if ( '' === $preview_base && '' !== $preview && str_ends_with( $preview, $suffix ) ) {
				$preview_base = substr( $preview, 0, -strlen( $suffix ) );
			}

			$catalog[] = array(
				'slug'     => $slug,
				'name'     => (string) $settings['name'],
				'category' => (string) ( $family['categories'][0] ?? '' ),
				'weights'  => $weights,
				'preview'  => '' !== $preview && $preview_base . $suffix === $preview,
			);
		}

		$catalog = array(
			'previewBase' => $preview_base,
			'fonts'       => $catalog,
		);
		set_site_transient( self::CATALOG_TRANSIENT, $catalog, DAY_IN_SECONDS );
		return $catalog;
	}

	/**
	 * Installs the given weights of a Google font into the Font Library.
	 * Weights the site already has are skipped, so this also adds more
	 * weights to a font installed earlier.
	 *
	 * @since 4.4.0
	 *
	 * @param string   $slug    Collection font slug, e.g. `lora`.
	 * @param string[] $weights E.g. `[ '400', '700' ]`.
	 * @return array|WP_Error The installed font's picker entry (see
	 *                        Font_Registry::get_fonts()) plus `css`.
	 */
	public static function install( string $slug, array $weights ) {
		$families = self::get_collection_families();
		if ( is_wp_error( $families ) ) {
			return $families;
		}

		$settings = null;
		foreach ( $families as $family ) {
			if ( ( $family['font_family_settings']['slug'] ?? '' ) === $slug ) {
				$settings = $family['font_family_settings'];
				break;
			}
		}
		if ( ! $settings ) {
			return new WP_Error( 'metform_font_not_found', __( 'That font is not in Google Fonts.', 'metform' ), array( 'status' => 404 ) );
		}

		$faces = array_values(
			array_filter(
				(array) ( $settings['fontFace'] ?? array() ),
				static function ( $face ) use ( $weights ) {
					return 'normal' === ( $face['fontStyle'] ?? 'normal' )
						&& in_array( (string) ( $face['fontWeight'] ?? '' ), $weights, true )
						&& ! empty( $face['src'] );
				}
			)
		);
		if ( ! $faces ) {
			return new WP_Error( 'metform_font_no_weights', __( 'Choose at least one weight this font has.', 'metform' ), array( 'status' => 400 ) );
		}

		$family_id = self::ensure_family_post( $settings );
		if ( is_wp_error( $family_id ) ) {
			return $family_id;
		}

		$installed = self::get_installed_weights( $family_id );
		foreach ( $faces as $face ) {
			$weight = (string) $face['fontWeight'];
			if ( in_array( $weight, $installed, true ) ) {
				continue;
			}
			$result = self::install_face( $family_id, (string) $settings['name'], $slug, $weight, (string) ( is_array( $face['src'] ) ? reset( $face['src'] ) : $face['src'] ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$font = Font_Registry::get_library_font( (string) get_post_field( 'post_name', $family_id ) );
		if ( ! $font ) {
			return new WP_Error( 'metform_font_install_failed', __( 'The font could not be added.', 'metform' ), array( 'status' => 500 ) );
		}
		$font['css'] = Font_Registry::faces_css( Font_Registry::get_library_families( array( $font['slug'] ) ) );
		return $font;
	}

	/**
	 * Raw family list of core's Google Fonts collection.
	 *
	 * @since 4.4.0
	 *
	 * @return array|WP_Error
	 */
	private static function get_collection_families() {
		if ( ! class_exists( WP_Font_Library::class ) ) {
			return new WP_Error( 'metform_font_library_missing', __( 'This WordPress version has no Font Library.', 'metform' ), array( 'status' => 501 ) );
		}
		$collection = WP_Font_Library::get_instance()->get_font_collection( self::COLLECTION );
		if ( ! $collection ) {
			return new WP_Error( 'metform_font_collection_missing', __( 'Google Fonts are not available on this site.', 'metform' ), array( 'status' => 501 ) );
		}
		$data = $collection->get_data();
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return (array) ( $data['font_families'] ?? array() );
	}

	/**
	 * Returns the Font Library family post for a collection font, creating
	 * it through core's own REST controller when it doesn't exist yet.
	 *
	 * @since 4.4.0
	 *
	 * @param array $settings Collection `font_family_settings`.
	 * @return int|WP_Error Post ID.
	 */
	private static function ensure_family_post( array $settings ) {
		$existing = get_posts(
			array(
				'post_type'      => 'wp_font_family',
				'post_status'    => 'publish',
				'name'           => sanitize_title( $settings['slug'] ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( $existing ) {
			return (int) $existing[0];
		}

		$family_settings = array(
			'name'       => (string) $settings['name'],
			'slug'       => (string) $settings['slug'],
			'fontFamily' => (string) $settings['fontFamily'],
		);
		if ( ! empty( $settings['preview'] ) ) {
			$family_settings['preview'] = (string) $settings['preview'];
		}

		$request = new WP_REST_Request( 'POST', '/wp/v2/font-families' );
		$request->set_param( 'font_family_settings', wp_json_encode( $family_settings ) );
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			return $response->as_error();
		}
		return (int) $response->get_data()['id'];
	}

	/**
	 * Weights (normal style) a Font Library family already has.
	 *
	 * @since 4.4.0
	 *
	 * @param int $family_id Font family post ID.
	 * @return string[]
	 */
	private static function get_installed_weights( int $family_id ): array {
		$weights = array();
		$faces   = get_posts(
			array(
				'post_type'      => 'wp_font_face',
				'post_status'    => 'publish',
				'post_parent'    => $family_id,
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);
		foreach ( $faces as $face ) {
			$settings = json_decode( $face->post_content, true );
			if ( is_array( $settings ) && 'normal' === ( $settings['fontStyle'] ?? 'normal' ) ) {
				$weights[] = (string) ( $settings['fontWeight'] ?? '' );
			}
		}
		return $weights;
	}

	/**
	 * Downloads one font file into the fonts directory and records it as a
	 * Font Library face (the same post + `_wp_font_face_file` meta core's
	 * uploader creates, so deleting the font in Appearance › Fonts also
	 * deletes the file).
	 *
	 * @since 4.4.0
	 *
	 * @param int    $family_id Font family post ID.
	 * @param string $name      Family name.
	 * @param string $slug      Family slug.
	 * @param string $weight    Font weight.
	 * @param string $src       Remote font file URL from the collection.
	 * @return true|WP_Error
	 */
	private static function install_face( int $family_id, string $name, string $slug, string $weight, string $src ) {
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$tmp = download_url( $src, 30 );
		if ( is_wp_error( $tmp ) ) {
			return new WP_Error( 'metform_font_download_failed', __( 'The font could not be downloaded. Check that this site can reach Google Fonts, or upload the font in Appearance › Fonts.', 'metform' ), array( 'status' => 502 ) );
		}

		$extension = strtolower( pathinfo( (string) wp_parse_url( $src, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		$extension = $extension ? $extension : 'woff2';
		$file      = array(
			'name'     => sanitize_file_name( $slug . '-' . $weight . '-normal.' . $extension ),
			'tmp_name' => $tmp,
		);
		$mimes     = WP_Font_Utils::get_allowed_font_mime_types();

		add_filter( 'upload_mimes', array( WP_Font_Utils::class, 'get_allowed_font_mime_types' ) );
		add_filter( 'upload_dir', '_wp_filter_font_directory' );
		$moved = wp_handle_sideload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => $mimes,
			)
		);
		remove_filter( 'upload_dir', '_wp_filter_font_directory' );
		remove_filter( 'upload_mimes', array( WP_Font_Utils::class, 'get_allowed_font_mime_types' ) );

		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		if ( isset( $moved['error'] ) || empty( $moved['file'] ) ) {
			return new WP_Error( 'metform_font_save_failed', isset( $moved['error'] ) ? (string) $moved['error'] : __( 'The font file could not be saved.', 'metform' ), array( 'status' => 500 ) );
		}

		$request = new WP_REST_Request( 'POST', '/wp/v2/font-families/' . $family_id . '/font-faces' );
		$request->set_param( 'font_family_id', $family_id );
		$request->set_param(
			'font_face_settings',
			wp_json_encode(
				array(
					'fontFamily' => $name,
					'fontStyle'  => 'normal',
					'fontWeight' => $weight,
					'src'        => $moved['url'],
				)
			)
		);
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			wp_delete_file( $moved['file'] );
			return $response->as_error();
		}

		$fonts_dir = wp_normalize_path( wp_get_font_dir()['basedir'] );
		$relative  = ltrim( str_replace( $fonts_dir, '', wp_normalize_path( $moved['file'] ) ), '/' );
		add_post_meta( (int) $response->get_data()['id'], '_wp_font_face_file', $relative );

		return true;
	}
}
