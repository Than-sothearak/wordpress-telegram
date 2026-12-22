<?php
/**
 * REST routes behind the Typography control's Family dropdown.
 *
 * @package MetForm
 * @subpackage FormBuilder
 * @since 4.4.0
 */

namespace MetForm\Core\FormBuilder\Fonts;

use MetForm\Core\FormBuilder\Dynamic_Css\Css_File_Cache;
use MetForm\Traits\Singleton;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `GET metform/v1/form-builder/fonts/google` — the Google Fonts search
 * list (fetched by the builder on the first search keystroke) — and
 * `POST metform/v1/form-builder/fonts/google` — install chosen weights.
 *
 * Both need `edit_theme_options`, the capability Appearance › Fonts uses;
 * users without it only ever see the fonts already on the site. Also
 * flushes cached form stylesheets when Font Library fonts change.
 *
 * @since 4.4.0
 */
class Font_Rest {
	use Singleton;

	/**
	 * Registers the REST routes.
	 *
	 * @since 4.4.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		// Generated form stylesheets embed @font-face rules for the Font
		// Library fonts they use; when a font is added or removed, drop
		// them so each one is rebuilt on its form's next page view.
		add_action( 'save_post_wp_font_face', array( $this, 'flush_form_css' ) );
		add_action( 'before_delete_post', array( $this, 'flush_on_font_delete' ), 10, 2 );
	}

	/**
	 * Deletes every cached form stylesheet.
	 *
	 * @since 4.4.0
	 *
	 * @return void
	 */
	public function flush_form_css(): void {
		Css_File_Cache::instance()->delete_all();
	}

	/**
	 * Flushes form stylesheets when a font face or family is deleted.
	 *
	 * @since 4.4.0
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post being deleted.
	 * @return void
	 */
	public function flush_on_font_delete( $post_id, $post = null ): void {
		if ( $post instanceof WP_Post && in_array( $post->post_type, array( 'wp_font_face', 'wp_font_family' ), true ) ) {
			$this->flush_form_css();
		}
	}

	/**
	 * Registers the Google Fonts list and install routes.
	 *
	 * @since 4.4.0
	 *
	 * @return void
	 */
	public function register_rest_routes(): void {
		register_rest_route(
			'metform/v1',
			'/form-builder/fonts/google',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => array( Google_Fonts::class, 'can_install' ),
					'callback'            => array( $this, 'list_google_fonts' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( Google_Fonts::class, 'can_install' ),
					'callback'            => array( $this, 'install_google_font' ),
					'args'                => array(
						'slug'    => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_title',
						),
						'weights' => array(
							'type'     => 'array',
							'required' => true,
							'items'    => array(
								'type' => 'string',
								'enum' => array( '100', '200', '300', '400', '500', '600', '700', '800', '900' ),
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Returns the Google Fonts search list.
	 *
	 * @since 4.4.0
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_google_fonts() {
		$catalog = Google_Fonts::get_catalog();
		if ( is_wp_error( $catalog ) ) {
			return $catalog;
		}
		return new WP_REST_Response( $catalog );
	}

	/**
	 * Installs the chosen weights of a Google font.
	 *
	 * @since 4.4.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function install_google_font( WP_REST_Request $request ) {
		$weights = array_values( array_unique( array_map( 'strval', (array) $request['weights'] ) ) );
		$font    = Google_Fonts::install( (string) $request['slug'], $weights );
		if ( is_wp_error( $font ) ) {
			return $font;
		}
		return new WP_REST_Response( array( 'font' => $font ) );
	}
}
