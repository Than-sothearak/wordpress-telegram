<?php
namespace ElementsKit_Lite;

use ElementsKit_Lite\Libs\Framework\Attr;
use ElementsKit_Lite\Modules\Megamenu\Init;

defined( 'ABSPATH' ) || exit;

class Megamenu_Api extends Core\Handler_Api {

	public function config() {
		$this->prefix = 'megamenu';
	}

	private function current_user_can_save_menuitem_settings() {
		return current_user_can( 'manage_options' ) && ( is_multisite() ? is_super_admin() : current_user_can( 'unfiltered_html' ) );
	}

	private function sanitize_menuitem_settings( $settings ) {
		$settings = is_array( $settings ) ? wp_unslash( $settings ) : array();

		$sanitized = array(
			'menu_id'                         => isset( $settings['menu_id'] ) ? absint( $settings['menu_id'] ) : 0,
			'menu_has_child'                  => isset( $settings['menu_has_child'] ) ? sanitize_text_field( $settings['menu_has_child'] ) : '',
			'menu_enable'                     => empty( $settings['menu_enable'] ) ? 0 : 1,
			'vertical_megamenu_position_type' => isset( $settings['vertical_megamenu_position_type'] ) ? sanitize_key( $settings['vertical_megamenu_position_type'] ) : 'relative_position',
			'vertical_menu_width'             => isset( $settings['vertical_menu_width'] ) ? sanitize_text_field( $settings['vertical_menu_width'] ) : '',
			'megamenu_width_type'             => isset( $settings['megamenu_width_type'] ) ? sanitize_key( $settings['megamenu_width_type'] ) : 'default_width',
			'megamenu_ajax_load'              => isset( $settings['megamenu_ajax_load'] ) && 'yes' === $settings['megamenu_ajax_load'] ? 'yes' : 'no',
		);

		/**
		 * Filters the sanitized menu item settings before they are saved.
		 *
		 * Extensions that add their own fields to the menu item modal sanitize
		 * and add those fields here. Returned keys overwrite the stored ones;
		 * stored keys left out are kept as they are.
		 *
		 * @param array $sanitized Sanitized settings.
		 * @param array $settings  Raw, unslashed settings from the request.
		 */
		return apply_filters( 'elementskit/megamenu/sanitize_menuitem_settings', $sanitized, $settings );
	}

	public function get_save_menuitem_settings() {
		if ( ! $this->current_user_can_save_menuitem_settings() ) {
			// returning null here would leave the REST server with nothing to
			// encode, and it answers that with a bodyless 200 the browser can
			// only read as a successful save
			return new \WP_Error(
				'ekit_menuitem_settings_forbidden',
				esc_html__( 'You are not allowed to save these menu item settings.', 'elementskit-lite' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}
		$settings     = $this->sanitize_menuitem_settings( $this->request['settings'] );
		$menu_item_id = $settings['menu_id'];

		// keep stored values no active extension submitted this time (for
		// example icons saved while ElementsKit Pro was active), so saving
		// with the extension switched off does not wipe them
		$stored = json_decode( (string) get_post_meta( $menu_item_id, Init::$menuitem_settings_key, true ), true );
		if ( is_array( $stored ) ) {
			$settings = array_merge( $stored, $settings );
		}

		$menu_item_settings = wp_json_encode( $settings, JSON_UNESCAPED_UNICODE );
		update_post_meta( $menu_item_id, Init::$menuitem_settings_key, $menu_item_settings );

		return array(
			'saved'   => 1,
			'message' => esc_html__( 'Saved', 'elementskit-lite' ),
		);
	}

	public function get_get_menuitem_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'ekit_menuitem_settings_forbidden',
				esc_html__( 'You are not allowed to read these menu item settings.', 'elementskit-lite' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}
		$menu_item_id = $this->request['menu_id'];

		$data = get_post_meta( $menu_item_id, Init::$menuitem_settings_key, true );
		return (array) json_decode( $data );
	}

	/**
	 * Whether a post is the published mega menu content of a nav menu item with Mega Menu on.
	 *
	 * The content endpoint is public (ajax-loaded panels are fetched by visitors), so it must
	 * serve nothing else: without this, any published post, page or template (e.g. Elementor
	 * library templates, header / footer templates) could be read by its ID.
	 *
	 * Mirrors what the walker renders: an `elementskit_content` post whose slug is
	 * `dynamic-content-megamenu-menuitem{item ID}` (see Walker get_megamenu_content_post()),
	 * whose menu item has `menu_enable` on. With WPML the content belongs to the default-language
	 * item, which is the one checked here.
	 *
	 * The slug is checked rather than the title: the title can be edited, the slug of these
	 * hidden content posts is not exposed for editing.
	 *
	 * @param int $content_id Post ID of the content.
	 * @return bool
	 */
	private function is_megamenu_content( $content_id ) {
		if ( 'elementskit_content' !== get_post_type( $content_id )
			|| 'publish' !== get_post_status( $content_id )
			|| post_password_required( $content_id ) ) {
			return false;
		}

		if ( ! preg_match( '/^dynamic-content-megamenu-menuitem(\d+)$/', (string) get_post_field( 'post_name', $content_id, 'raw' ), $matches ) ) {
			return false;
		}

		$menu_item_id = (int) $matches[1];

		if ( 'nav_menu_item' !== get_post_type( $menu_item_id ) ) {
			return false;
		}

		$item_settings = json_decode( (string) get_post_meta( $menu_item_id, Init::$menuitem_settings_key, true ), true );

		return is_array( $item_settings ) && ! empty( $item_settings['menu_enable'] );
	}

	public function get_megamenu_content() {
		$content_id = absint( $this->request['id'] );

		if ( ! $this->is_megamenu_content( $content_id ) ) {
			return '';
		}

		// A REST request is neither an admin-ajax call nor a preview, so Elementor
		// would leave the panel CSS out and rely on the page that rendered the menu
		// having enqueued it already. Ask for the CSS inline so the response styles
		// itself wherever it is injected.
		// Elementor can print inline post CSS before returning the rendered content.
		// Discard that direct output so it cannot corrupt the REST JSON response.
		$buffer_level = ob_get_level();
		ob_start();

		try {
			$output = \ElementsKit_Lite\Utils::render_elementor_content( $content_id, true );
		} finally {
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
		}

		return $output;
	}
}
new Megamenu_Api();
