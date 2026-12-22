<?php

namespace MetForm\Core\Forms;

use MetForm\Core\FormBuilder\Document\Repository;
use MetForm\Core\FormBuilder\Editor\Controller as Editor_Controller;

defined('ABSPATH') || exit;

Class Action {

	use \MetForm\Traits\Singleton;

	private $key_form_settings;
	private $key_option_settings;
	private $key_form_count_views;
	private $post_type;

	private $fields;
	private $form_id;
	private $form_setting;
	private $title;
	private $response = [];

	public function __construct() {

		$this->key_form_settings = Base::instance()->form->get_key_form_settings();
		$this->key_option_settings = 'metform_option__settings';
		$this->key_form_count_views = 'metform_form__count_views';
		$this->post_type = Base::instance()->form->get_name();

		$this->response = [
			'saved'  => false,
			'status' => esc_html__("Something went wrong.", 'metform'),
			'data'   => [
			],
		];
	}

	public function store($form_id, $form_setting) {

		$this->fields = $this->get_fields();
		$this->sanitize($form_setting);
		$this->form_id = $form_id;

		if(isset($form_setting['mf_zapier']) && isset($form_setting['mf_zapier_webhook']) && $form_setting['mf_zapier_webhook'] != '') {

			$map_data = \MetForm\Core\Entries\Action::instance()->get_fields($form_id);
			$email_name = \MetForm\Core\Entries\Action::instance()->get_input_name_by_widget_type('mf-email', $map_data);

			$existing_settings = \MetForm\Core\Forms\Action::instance()->get_all_data($this->form_id);
			$zapier = new \MetForm_Pro\Core\Integrations\Zapier();

			$url = $form_setting['mf_zapier_webhook'];

			if(!empty($existing_settings) && ($existing_settings['mf_zapier_webhook'] != $form_setting['mf_zapier_webhook'])) {
				$this->response['data']['zapier'] = $zapier->call_webhook($form_data[] = null, ['url' => $url, 'email_name' => $email_name]);
			} elseif(empty($existing_settings)) {
				$this->response['data']['zapier'] = $zapier->call_webhook($form_data[] = null, ['url' => $url, 'email_name' => $email_name]);
			}

		}

		if($this->form_id == -1) {
			$this->update_option_settings();
		} else {
			if($this->form_id == 0) {
				$this->insert();
			} else {
				$this->update();
			}
		}

		return $this->response;
	}

	public function update_option_settings() {
		$status = update_option($this->key_option_settings, $this->form_setting);
		if($status) {
			$this->response['saved'] = true;
			$this->response['status'] = esc_html__('Form settings inserted', 'metform');
			$this->response['key'] = $this->key_option_settings;
			$this->response['data'] = $this->form_setting;
		}
	}

	public function insert() {

		$this->title = ($this->form_setting['form_title'] != '') ? $this->form_setting['form_title'] : 'New Form # ' . time();

		$defaults = [
			'post_title'  => $this->title,
			'post_status' => 'publish',
			'post_type'   => $this->post_type,
		];

		$this->form_id = wp_insert_post($defaults);

		update_post_meta($this->form_id, $this->key_form_settings, $this->form_setting);
		update_post_meta($this->form_id, '_wp_page_template', 'elementor_canvas');

		$this->response['saved'] = true;
		$this->response['status'] = esc_html__('Form settings inserted', 'metform');

		if((!array_key_exists('store_entries', $this->form_setting)) && (!array_key_exists('enable_user_notification', $this->form_setting)) && (!array_key_exists('enable_admin_notification', $this->form_setting)) && (!array_key_exists('mf_mail_chimp', $this->form_setting)) && (!array_key_exists('mf_zapier', $this->form_setting))) {
			$this->response['saved'] = false;
			$this->response['status'] = esc_html__('You must enable at least one of these: "Store entries", "Confirmation" or "Notification".', 'metform');
		}
		if((array_key_exists('mf_paypal', $this->form_setting)) && (!array_key_exists('store_entries', $this->form_setting))) {
			$this->response['saved'] = false;
			$this->response['status'] = esc_html__('You must enable "store entries" for integrating payment method.', 'metform');
		}

		$this->response['data']['id'] = $this->form_id;
		$this->response['data']['title'] = $this->title;
		$this->response['data']['type'] = $this->post_type;
	}

	public function update() {

		$this->title = ($this->form_setting['form_title'] != '') ? $this->form_setting['form_title'] : 'Form # ' . time();

		if(isset($this->form_setting['form_title'])) {
			$update_post = [
				'ID'         => $this->form_id,
				'post_title' => $this->title,
			];
			wp_update_post($update_post);
		}

		update_post_meta($this->form_id, $this->key_form_settings, $this->form_setting);
		update_post_meta($this->form_id, '_wp_page_template', 'elementor_canvas');

		$this->response['saved'] = true;
		$this->response['status'] = esc_html__('Form settings updated', 'metform');

		if((!array_key_exists('store_entries', $this->form_setting)) && (!array_key_exists('enable_user_notification', $this->form_setting)) && (!array_key_exists('enable_admin_notification', $this->form_setting)) && (!array_key_exists('mf_mail_chimp', $this->form_setting)) && (!array_key_exists('mf_zapier', $this->form_setting)) && (!array_key_exists('mf_rest_api', $this->form_setting)) && (!array_key_exists('mf_slack', $this->form_setting))) {
			$this->response['saved'] = false;
			$this->response['status'] = esc_html__('You must enable at least one of these: "Store entries", "Confirmation" or "Notification".', 'metform');
		}
		if((array_key_exists('mf_paypal', $this->form_setting)) && (!array_key_exists('store_entries', $this->form_setting))) {
			$this->response['saved'] = false;
			$this->response['status'] = esc_html__('You must enable "store entries" for integrating payment method.', 'metform');
		}

		$this->response['data']['id'] = $this->form_id;
		$this->response['data']['title'] = $this->title;
		$this->response['data']['type'] = $this->post_type;
		$is_builder = Repository::is_builder_form( $this->form_id );
		$this->response['data']['is_builder_form'] = $is_builder;
		$this->response['data']['builder_type']    = $is_builder ? 'metform' : 'elementor';
		$this->response['data']['editor_url']      = Editor_Controller::get_editor_url( $this->form_id );
	}

	public function get_fields() {
		
		return Base::instance()->form->get_form_settings_fields();
	}

	public function sanitize($form_setting, $fields = null) {
		if($fields == null) {
			$fields = $this->fields;
		}
		foreach($form_setting as $key => $value) {

			if(isset($fields[$key])) {
				$this->form_setting[$key] = $this->sanitize_value($key, $value);
			}

		}
	}

	/**
	 * Sanitize type for each settings key. Keys not listed are plain text
	 * (sanitize_text_field, applied recursively to arrays).
	 *
	 * @return array<string,string> key => html|textarea|email|url|int|yesno|secret|json
	 */
	public function get_sanitize_types() {
		$types = [
			// Fields that legitimately hold HTML.
			'success_message'                    => 'html',
			'user_email_body'                    => 'html',
			'admin_email_body'                   => 'html',
			'mf_scheduling_form_waiting_message' => 'html',
			'mf_scheduling_form_expired_message' => 'html',

			// Email header fields. May contain comma lists and [mf-*] shortcodes,
			// so they are not run through sanitize_email().
			'user_email_from'      => 'email',
			'user_email_reply_to'  => 'email',
			'admin_email_from'     => 'email',
			'admin_email_to'       => 'email',
			'admin_email_reply_to' => 'email',
			'mf_paypal_email'      => 'email',

			'redirect_to'            => 'url',
			'success_url'            => 'url',
			'failed_cancel_url'      => 'url',
			'mf_rest_api_url'        => 'url',
			'mf_zapier_webhook'      => 'url',
			'mf_slack_webhook'       => 'url',
			'mf_fluent_webhook'      => 'url',
			'mf_stripe_image_url'    => 'url',
			'mf_active_campaign_url' => 'url',

			'limit_total_entries' => 'int',

			'mf_conditional_redirect_rules' => 'json',
			'mf_mailster_fields'            => 'json',
			'mf_leadsquared_fields'         => 'json',
			'mf_leadsquared_static'         => 'json',
		];

		// API keys, secrets and tokens: keep exact characters, drop whitespace/markup.
		$secret_keys = [
			'mf_get_reponse_api_key', 'mf_automizy_api_token', 'mf_mailchimp_api_key',
			'mf_active_campaign_api_key', 'mf_paypal_token', 'mf_stripe_live_publishiable_key',
			'mf_stripe_live_secret_key', 'mf_stripe_test_publishiable_key', 'mf_stripe_test_secret_key',
			'mf_stripe_live_webhook_secret', 'mf_stripe_test_webhook_secret', 'mf_google_map_api_key',
			'mf_recaptcha_site_key', 'mf_recaptcha_secret_key', 'mf_recaptcha_site_key_v3',
			'mf_recaptcha_secret_key_v3', 'mf_ckit_api_key', 'mf_ckit_sec_key', 'mf_mailerlite_api_key',
			'mf_aweber_dev_api_key', 'mf_aweber_dev_api_sec', 'mf_hubsopt_token', 'mf_hubsopt_refresh_token',
			'mf_zoho_token', 'mf_helpscout_app_id', 'mf_helpscout_app_secret', 'mf_helpscout_token',
			'mf_google_sheet_client_id', 'mf_google_sheet_client_secret', 'mf_dropbox_app_id',
			'mf_dropbox_app_secret',
		];
		foreach ($secret_keys as $secret_key) {
			$types[$secret_key] = 'secret';
		}

		/**
		 * Filter the per-key sanitize types for form / global settings.
		 *
		 * @param array<string,string> $types
		 */
		return apply_filters('metform/form_settings/sanitize_types', $types);
	}

	/**
	 * Sanitize one settings value according to its key's type.
	 *
	 * @param string $key
	 * @param mixed  $value
	 * @return mixed
	 */
	public function sanitize_value($key, $value) {
		static $types = null;
		if (null === $types) {
			$types = $this->get_sanitize_types();
		}
		$type = isset($types[$key]) ? $types[$key] : 'text';

		if (is_array($value)) {
			if ('json' === $type) {
				$type = 'text';
			}
			$clean = [];
			foreach ($value as $k => $v) {
				$clean[sanitize_text_field((string) $k)] = $this->sanitize_scalar($type, $v);
			}
			return $clean;
		}

		if ('json' === $type) {
			if (!is_string($value) || '' === $value) {
				return is_scalar($value) ? sanitize_text_field((string) $value) : '';
			}
			$decoded = json_decode($value, true);
			if (!is_array($decoded)) {
				return sanitize_text_field($value);
			}
			return wp_json_encode($this->sanitize_scalar('text', $decoded));
		}

		return $this->sanitize_scalar($type, $value);
	}

	/**
	 * @param string $type
	 * @param mixed  $value Scalar or nested array.
	 * @return mixed
	 */
	private function sanitize_scalar($type, $value) {
		if (is_array($value)) {
			$clean = [];
			foreach ($value as $k => $v) {
				$clean[sanitize_text_field((string) $k)] = $this->sanitize_scalar($type, $v);
			}
			return $clean;
		}

		if (is_bool($value) || is_int($value) || is_float($value)) {
			return 'int' === $type ? (int) $value : $value;
		}

		if (!is_string($value)) {
			return '';
		}

		switch ($type) {
			case 'html':
				return wp_kses_post($value);
			case 'textarea':
				return sanitize_textarea_field($value);
			case 'email':
				// Strip control chars (header injection) and real HTML tags, but
				// keep "Name <a@b.com>" and [mf-*] shortcodes intact.
				$value = preg_replace('/[\x00-\x1F\x7F]+/', '', $value);
				$value = preg_replace('#</?[a-z][a-z0-9-]*(\s[^>]*)?/?>#i', '', $value);
				return trim($value);
			case 'url':
				return esc_url_raw(trim($value));
			case 'int':
				return '' === trim($value) ? '' : absint($value);
			case 'yesno':
				return 'yes' === $value ? 'yes' : 'no';
			case 'secret':
				return preg_replace('/[\x00-\x20\x7F<>"\']+/', '', $value);
			default:
				return sanitize_text_field($value);
		}
	}


	/**
	 *
	 * @param $post_id
	 *
	 * @return array|null
	 */
	public function get_all_data($post_id) {
		$post_id = absint( $post_id );

		// this hide all the response after form submission 
        // if(!current_user_can('manage_options')) {
		// 	return;
		// }

		$post = get_post($post_id);
		if(!is_object($post)) {
			return null;
		}

		if(!property_exists($post, 'ID')) {
			return null;
		}

		$settings = get_post_meta($post->ID, $this->key_form_settings, true);

		$settings = (is_array($settings) ? $settings : []);
		$settings['entry_title'] = (!isset($settings['entry_title']) ? 'Entry # [mf_id]' : $settings['entry_title']);
		
        $settings['mf_scheduling_submission_starts'] = !empty($settings['mf_scheduling_submission_starts']) ? $settings['mf_scheduling_submission_starts'] : '';
		$settings['mf_scheduling_submission_ends'] = !empty($settings['mf_scheduling_submission_ends']) ? $settings['mf_scheduling_submission_ends'] : '';
        // scheduling submission message waiting and expired
        $settings['mf_scheduling_form_waiting_message'] = !empty($settings['mf_scheduling_form_waiting_message']) ? $settings['mf_scheduling_form_waiting_message'] : '';
        $settings['mf_scheduling_form_expired_message'] = !empty($settings['mf_scheduling_form_expired_message']) ? $settings['mf_scheduling_form_expired_message'] : '';
		
		$global_settings = \MetForm\Core\Admin\Base::instance()->get_settings_option();
		$global_settings = (is_array($global_settings) ? $global_settings : []);

		$cKitCache = [];
		$awbCache = [];
		$mpCache = [];

		if(class_exists('\MetForm_Pro\Core\Integrations\Convert_Kit')) {

			$cKitCache = get_option(\MetForm_Pro\Core\Integrations\Convert_Kit::CKIT_FORMS_CACHE_KEY);
		}

		if(class_exists('\MetForm_Pro\Core\Integrations\Aweber')) {

			$awbCache = get_option(\MetForm_Pro\Core\Integrations\Aweber::AWEBER_LISTS_CACHE_KEY);
		}

		if(class_exists('\MetForm_Pro\Core\Integrations\Mail_Poet')) {

			$mpCache = get_option(\MetForm_Pro\Core\Integrations\Mail_Poet::MAIL_POET_LISTS_CACHE_KEY);
		}


		if(empty($global_settings)) {
			$all_settings = $settings;
			$all_settings['mf_recaptcha_version'] = 'recaptcha-v2';
		} else {
			$all_settings = array_merge($settings, $global_settings);
		}

		$all_settings['form_title'] = get_the_title($post_id);

		$map_data = \MetForm\Core\Entries\Action::instance()->get_fields($post_id);

		\MetForm\Core\Entries\Metform_Shortcode::instance()->set_all_keys($map_data);
		$formated_keys = \MetForm\Core\Entries\Metform_Shortcode::instance()->get_all_keys();

		$all_settings['input_names'] = (!empty($formated_keys) ? implode(' ', $formated_keys) : 'Example: [mf-inputname]');

		$all_settings['ckit_opt'] = $cKitCache;
		$all_settings['aweber_opt'] = $awbCache;
		$all_settings['mp_opt'] = $mpCache;

		// Attach hubspot form fields settings with the form settings
		$hubspot_settings = get_option( 'mf_hubspot_form_data_' . $post_id );
		if(!empty($hubspot_settings)){
			foreach($hubspot_settings as $hubspot_setting){
				if(is_array($hubspot_setting)){
					foreach($hubspot_setting as $kay => $value){
						$all_settings[$kay] = $value;
					}
				}
			}
		}

		// Attach Aweber custom fields settings with the form settings
		$aweber_custom_field_settings = get_option( 'mf_aweber_form_data_' . $post_id );
		if(!empty($aweber_custom_field_settings)){
			foreach($aweber_custom_field_settings as $aweber_field_setting){
				if(is_array($aweber_field_setting)){
					foreach($aweber_field_setting as $kay => $value){
						$all_settings[$kay] = $value;
					}
				}
			}
		}

		$mf_redirect_params_status = get_post_meta($post_id, 'mf_redirect_params_status', true);
		
		$mf_url_params_data = get_post_meta($post_id, 'mf_redirect_params', true);

		if($mf_url_params_data && $mf_redirect_params_status){
			$mf_url_params_data = json_decode($mf_url_params_data);
			array_push($all_settings, ['mf_redirect_params'=>$mf_url_params_data]);
			$all_settings['mf_redirect_params'] = $mf_url_params_data;
		}

		$all_settings['mf_redirect_params_status'] = $mf_redirect_params_status;

		// Attach conditional redirect settings with the form settings
		
		$mf_cr_status = get_post_meta( $post_id, 'mf_conditional_redirect_status', true );
		$mf_cr_rules  = get_post_meta( $post_id, 'mf_conditional_redirect_rules', true );

		$all_settings['mf_conditional_redirect_status'] = $mf_cr_status;

		if ( $mf_cr_status === 'true' && ! empty( $mf_cr_rules ) ) {
			$decoded = json_decode( $mf_cr_rules, true );
			$all_settings['mf_conditional_redirect_rules'] = is_array( $decoded ) ? $decoded : [];
		}

		// Attach LeadSquared field mapping meta
		$ls_fields = get_post_meta( $post_id, 'mf_leadsquared_fields', true );
		if ( ! empty( $ls_fields ) ) {
			$all_settings['mf_leadsquared_fields'] = $ls_fields;
		}

		$ls_static = get_post_meta( $post_id, 'mf_leadsquared_static', true );
		if ( ! empty( $ls_static ) ) {
			$all_settings['mf_leadsquared_static'] = $ls_static;
		}
		
		$is_builder = Repository::is_builder_form( $post_id );
		$all_settings['is_builder_form'] = $is_builder;
		$all_settings['builder_type']    = $is_builder ? 'metform' : 'elementor';
		$all_settings['editor_url']      = Editor_Controller::get_editor_url( $post_id );

		return $all_settings;
	}

	public function get_count_views($form_id) {
		return get_post_meta($form_id, $this->key_form_count_views, true);
	}
}
