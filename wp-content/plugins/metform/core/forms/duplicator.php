<?php
/**
 * Form duplication.
 *
 * @package MetForm\Core\Forms
 */

namespace MetForm\Core\Forms;

use MetForm\Core\FormBuilder\Document\Repository;
use MetForm\Core\FormBuilder\Dynamic_Css\Style_Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Duplicates `metform-form` posts (body, settings and per-form integration
 * options) and handles the Forms list "Duplicate" action.
 */
class Duplicator {

	use \MetForm\Traits\Singleton;

	/**
	 * Meta key recording which form a duplicate was copied from.
	 *
	 * Kept apart from Builder::META_CLONED_ID, which tracks remote-template origin.
	 *
	 * @since 4.3.8
	 * @var string
	 */
	const META_DUPLICATED_FROM = '_metform_duplicated_from';

	/**
	 * Form settings stored as their own post meta rows, outside the main
	 * settings array. Written in Api::post_update() (Zoho, LeadSquared),
	 * Api::setup_url_param_fields() and Api::setup_conditional_redirect()
	 * in core/forms/api.php.
	 *
	 * When a new per-form setting is saved there with update_post_meta(),
	 * add its key here, or duplicate_form() will silently drop it.
	 *
	 * @since 4.3.8
	 * @var string[]
	 */
	const STANDALONE_SETTING_META_KEYS = [
		'mf_redirect_params',
		'mf_redirect_params_status',
		'mf_conditional_redirect_status',
		'mf_conditional_redirect_rules',
		'mf_leadsquared_fields',
		'mf_leadsquared_static',
		'mf_zoho_fields',
	];

	/**
	 * Per-form integration settings stored in wp_options as `{prefix}{form_id}`.
	 * Written in Api::post_update() in core/forms/api.php (HubSpot, AWeber,
	 * Mailster, MailerLite, auth registration/login, post submission).
	 *
	 * When a new integration is saved there with
	 * update_option( 'prefix_' . $form_id ), add its prefix here, or
	 * duplicate_form() will silently drop it.
	 *
	 * @since 4.3.8
	 * @var string[]
	 */
	const PER_FORM_OPTION_PREFIXES = [
		'mf_hubspot_form_guid_',
		'mf_hubspot_form_portalId_',
		'mf_hubspot_form_data_',
		'mf_aweber_form_data_',
		'mf_mailster_form_data_',
		'mf_mailerlite_field_mapping_',
		'mf_auth_reg_settings_',
		'mf_auth_login_settings_',
		'mf_post_submission_',
		'mf_post_submission_custom_fields_',
	];

	/**
	 * Per-form caches that fill the integration dropdowns in Form Settings,
	 * as sprintf() formats where `%d` is the form ID. Written when the
	 * dropdown's sync button is used: Api::get_hubspot_forms() in
	 * core/forms/api.php, the GetResponse list in core/entries/api.php and
	 * the Mailchimp list in MetForm Pro.
	 *
	 * Without them the copy's dropdowns show empty until synced, and saving
	 * the copy's settings in that state can drop the selected list or form.
	 *
	 * Not listed on purpose: `wf_google_sheet_{id}` (Pro), the form's own
	 * spreadsheet, so a copy gets a new sheet instead of writing to the
	 * source's.
	 *
	 * @since 4.3.8
	 * @var string[]
	 */
	const PER_FORM_CACHE_OPTION_KEYS = [
		'hubsopt_forms_%d_',
		'wpmet_get_mailchimp_list_%d',
		'wpmet_get_response_list_%d',
	];

	/**
	 * Elementor editor meta copied alongside `_elementor_data` when
	 * duplicating a classic (Elementor) form.
	 *
	 * @since 4.3.8
	 * @var string[]
	 */
	const ELEMENTOR_EDITOR_META_KEYS = [
		'_wp_page_template',
		'_elementor_edit_mode',
		'_elementor_template_type',
		'_elementor_version',
		'_elementor_page_settings',
	];

	/**
	 * Register the duplicate action handler and its success notice.
	 *
	 * @since 4.3.8
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_action_metform-duplicate-form', [ $this, 'handle_request' ] );
		add_action( 'admin_notices', [ $this, 'render_notice' ] );
	}

	/**
	 * Gets the nonce-protected URL that duplicates a form.
	 *
	 * @since 4.3.8
	 *
	 * @param int $post_id Form post ID.
	 * @return string Duplicate URL (HTML-escaped by wp_nonce_url()).
	 */
	public static function get_duplicate_url( $post_id ) {
		return wp_nonce_url(
			admin_url( 'admin.php?action=metform-duplicate-form&post=' . absint( $post_id ) ),
			'metform-duplicate-form_' . absint( $post_id )
		);
	}

	/**
	 * Duplicates a form from the Forms list action and returns to the list.
	 *
	 * @since 4.3.8
	 *
	 * @return void
	 */
	public function handle_request() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;

		// This GET request creates a post, so it must carry a nonce to stop
		// cross-site requests from creating forms.
		check_admin_referer( 'metform-duplicate-form_' . $post_id );

		if ( ! Builder::can_create_forms() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to create forms.', 'metform' ), 403 );
		}

		$form_id = $this->duplicate_form( $post_id );

		if ( ! $form_id || is_wp_error( $form_id ) ) {
			$message = is_wp_error( $form_id ) ? $form_id->get_error_message() : __( 'Failed to duplicate form.', 'metform' );
			// duplicate_form()'s WP_Error messages are already escaped; decode first so they are escaped exactly once.
			wp_die( esc_html( wp_specialchars_decode( $message, ENT_QUOTES ) ), 500 );
		}

		wp_safe_redirect( add_query_arg( 'mf_duplicated', $form_id, admin_url( 'edit.php?post_type=metform-form' ) ) );
		exit;
	}

	/**
	 * Shows a success notice on the Forms list after a form is duplicated.
	 *
	 * @since 4.3.8
	 *
	 * @return void
	 */
	public function render_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag set by our own redirect.
		if ( ! $screen || 'edit-metform-form' !== $screen->id || empty( $_GET['mf_duplicated'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$form_id = absint( $_GET['mf_duplicated'] );

		if ( 'metform-form' !== get_post_type( $form_id ) ) {
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			sprintf(
				/* translators: %s: New form title. */
				esc_html__( 'Form duplicated: %s', 'metform' ),
				'<strong>' . esc_html( get_the_title( $form_id ) ) . '</strong>'
			)
		);
	}

	/**
	 * Duplicate a form: its body (sections and fields), its settings and its
	 * per-form integration options, into a new published form.
	 *
	 * Not copied: entries, view/entry counters, the template-origin marker,
	 * revisions, the slug and the generated CSS file.
	 *
	 * @since 4.3.8
	 *
	 * @param int $source_id ID of the form to copy.
	 * @return int|\WP_Error New form ID, or an error when the user may not
	 *                       create forms, the source is invalid, or insertion fails.
	 */
	public function duplicate_form( $source_id ) {
		// Duplicating creates a published form, so it uses the same gate as Builder::create_form().
		if ( ! Builder::can_create_forms() ) {
			return new \WP_Error(
				'metform_forbidden',
				esc_html__( 'You are not allowed to create forms.', 'metform' ),
				[ 'status' => 403 ]
			);
		}

		$source = get_post( absint( $source_id ) );

		if ( ! $source || Base::instance()->form->get_name() !== $source->post_type || 'trash' === $source->post_status ) {
			return new \WP_Error(
				'metform_form_not_found',
				esc_html__( 'The form to duplicate could not be found.', 'metform' ),
				[ 'status' => 404 ]
			);
		}

		/* translators: %s: Original form title. */
		$title = sprintf( __( '%s (Copy)', 'metform' ), $source->post_title );

		$form_id = wp_insert_post(
			[
				'post_author'  => get_current_user_id(),
				'post_content' => '',
				'post_title'   => $title,
				'post_status'  => 'publish',
				'post_type'    => $source->post_type,
			],
			true
		);

		if ( is_wp_error( $form_id ) ) {
			return $form_id;
		}

		if ( ! $form_id ) {
			return new \WP_Error(
				'metform_form_not_created',
				esc_html__( 'The form could not be created.', 'metform' ),
				[ 'status' => 500 ]
			);
		}

		$this->duplicate_settings( $source->ID, $form_id, $title );
		$this->duplicate_body( $source->ID, $form_id );

		update_post_meta( $form_id, self::META_DUPLICATED_FROM, $source->ID );

		return (int) $form_id;
	}

	/**
	 * Copy all settings stores from one form to another: the main settings
	 * array, the standalone setting meta, the per-form options and the
	 * integration dropdown caches.
	 *
	 * @since 4.3.8
	 *
	 * @param int    $source_id Source form ID.
	 * @param int    $form_id   New form ID.
	 * @param string $title     New form title.
	 * @return void
	 */
	private function duplicate_settings( $source_id, $form_id, $title ) {
		$settings_key = Base::instance()->form->get_key_form_settings();
		$settings     = get_post_meta( $source_id, $settings_key, true );

		if ( is_array( $settings ) ) {
			$settings['form_title'] = $title;
			// update_post_meta() unslashes recursively; slash so backslashes
			// in messages and validation patterns survive the copy.
			update_post_meta( $form_id, $settings_key, wp_slash( $settings ) );
		}

		foreach ( self::STANDALONE_SETTING_META_KEYS as $meta_key ) {
			if ( metadata_exists( 'post', $source_id, $meta_key ) ) {
				update_post_meta( $form_id, $meta_key, wp_slash( get_post_meta( $source_id, $meta_key, true ) ) );
			}
		}

		// update_option() does not unslash, so values are copied as-is.
		foreach ( self::PER_FORM_OPTION_PREFIXES as $prefix ) {
			$value = get_option( $prefix . $source_id, null );

			if ( null !== $value && '' !== $value ) {
				update_option( $prefix . $form_id, $value );
			}
		}

		foreach ( self::PER_FORM_CACHE_OPTION_KEYS as $format ) {
			$value = get_option( sprintf( $format, $source_id ), null );

			if ( null !== $value && '' !== $value ) {
				update_option( sprintf( $format, $form_id ), $value );
			}
		}
	}

	/**
	 * Copy the form body (every section, column and field) for whichever
	 * engine the source uses. Only that engine's meta is copied, so the
	 * duplicate opens in the same editor as its source.
	 *
	 * @since 4.3.8
	 *
	 * @param int $source_id Source form ID.
	 * @param int $form_id   New form ID.
	 * @return void
	 */
	private function duplicate_body( $source_id, $form_id ) {
		if ( Repository::is_builder_form( $source_id ) ) {
			// --- Standalone Builder ---
			$document = Repository::get( $source_id );

			if ( null === $document ) {
				Repository::initialize( $form_id );
				return;
			}

			update_post_meta( $form_id, '_metform_editor_mode', 'metform' );
			update_post_meta( $form_id, Repository::META_KEY, wp_slash( $document ) );
			Style_Engine::instance()->save_form_css( $form_id, $document );
			return;
		}

		// --- Classic Elementor ---
		foreach ( self::ELEMENTOR_EDITOR_META_KEYS as $meta_key ) {
			if ( metadata_exists( 'post', $source_id, $meta_key ) ) {
				update_post_meta( $form_id, $meta_key, wp_slash( get_post_meta( $source_id, $meta_key, true ) ) );
			}
		}

		// get_post_meta() returns the JSON unslashed. Re-slash the raw string
		// (as Builder::save_form_content() does) rather than decoding and
		// re-encoding it, so the element tree is copied byte for byte.
		$elementor_data = get_post_meta( $source_id, Builder::META_ELEMENTOR_DATA, true );

		if ( '' !== $elementor_data && null !== $elementor_data ) {
			update_post_meta( $form_id, Builder::META_ELEMENTOR_DATA, wp_slash( $elementor_data ) );
		}
	}
}
