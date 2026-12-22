<?php
namespace MetForm\Core\Admin;

use MetForm\Core\Integrations\Onboard\Onboard;

defined( 'ABSPATH' ) || exit;

/**
 * Metform settings related all functionalities.
 *
 * @version 1.1.8
 */
class Base {
    use \MetForm\Traits\Singleton;
    private $key_settings_option;

    public function __construct(){
        $this->key_settings_option = 'metform_option__settings';
    }

    public static function parent_slug(){
        return 'metform-menu';
    }

    public function init(){
        add_action('admin_menu', [$this, 'register_settings'], 999);
        add_action('admin_init', [$this, 'register_actions'], 999);
        add_action('admin_init', [$this, 'handle_settings_page_redirects']);
        add_action('wp_ajax_metform_admin_settings', [$this, 'mf_setting_data_save']);
    }

    /**
     * Save settings data via ajax.
     *
     * @since 3.9.9
     * @return void
     */
    public function mf_setting_data_save(){

        if ( ! current_user_can( 'manage_options' ) || ! isset( $_SERVER['HTTP_X_WP_NONCE'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) ), 'wp_rest' ) ) {

            wp_send_json_error('You are not allowed to do this.');
            wp_die();
        }

        // Values are sanitized per key in Forms\Action::sanitize() (via store()).
        $request = isset($_POST['form_data']) ? wp_unslash($_POST['form_data']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $fields_in_form = isset($_POST['fields_in_form']) ? array_map('sanitize_key', (array) wp_unslash($_POST['fields_in_form'])) : [];

        if (empty($request)) {
            wp_send_json_error('No data provided');
            wp_die();
        }

        //get existing settings
        $settings = get_option($this->key_settings_option, []);

        $checkboxes = array('mf_save_progress', 'mf_field_name_show', 'mf_paypal_sandbox', 'mf_enable_entry_file_delete', 'mf_delete_data_on_uninstall', 'mf_stripe_sandbox', 'mf_enable_form_analytics');

        //if checkbox is in the submitted form but not set, unset it from settings that was set previously.
        foreach ($checkboxes as $key) {
            if (in_array($key, $fields_in_form) && !isset($request[$key])) {
                if ($key === 'mf_enable_form_analytics') {
                    $request[$key] = '0';
                    continue;
                }

                if (isset($settings[$key])) {
                    unset($settings[$key]);
                }
            }
        }

        $settings = is_array($request) ? array_merge($settings, $request) : $settings;
        $status = \MetForm\Core\Forms\Action::instance()->store( -1, $settings);

        wp_send_json_success($status);
        exit;
    }

    public function register_settings(){
        add_submenu_page( self::parent_slug(), esc_html__( 'Settings', 'metform' ), esc_html__( 'Settings', 'metform' ), 'manage_options', self::parent_slug().'-settings', [$this, 'register_settings_contents__settings'], 11);
    }

    public function register_settings_contents__settings(){

        if(isset($_GET['met-onboard-steps']) && $_GET['met-onboard-steps'] == 'loaded' && isset($_GET['met-onboard-steps-nonce'])  && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['met-onboard-steps-nonce'])),'met-onboard-steps-action')) {
            Onboard::instance()->views();
        } else {
            /**
             * Fires before the settings page renders (e.g. OAuth code exchanges
             * that do not redirect). MetForm Pro hooks this for its integrations.
             *
             * @since 4.3.5
             */
            do_action( 'metform/admin/settings/before_render' );

            include( 'views/settings.php' );
        }
    }

    public function get_settings_option($key = null , $default = null){
        if($key != null){
            $this->key_settings_option = $key;
        }
        return get_option($this->key_settings_option);
    }

    public function set_option($key, $default = null){
    }

    /**
     * OAuth callbacks / disconnect links on the settings page that end in a
     * redirect. Runs on admin_init so wp_safe_redirect() happens before any
     * output (these used to print an inline `location.href` script).
     *
     * @return void
     */
    public function handle_settings_page_redirects(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- OAuth provider callbacks cannot carry a WP nonce.
        if ( ! isset( $_GET['page'] ) || self::parent_slug() . '-settings' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
            return;
        }

        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        /**
         * Fires on admin_init for the MetForm settings page, before output, so
         * integrations can handle OAuth callbacks / disconnect links and
         * wp_safe_redirect(). MetForm Pro hooks this for AWeber, Dropbox and Google.
         *
         * @since 4.3.5
         *
         * @param string $settings_url Settings page URL to redirect back to.
         */
        do_action( 'metform/admin/settings/handle_request', admin_url( 'admin.php?page=' . self::parent_slug() . '-settings' ) );
    }

    public function register_actions(){

        if(isset( $_POST['mf_settings_page_action'])) {
            // run a quick security check
            if( !current_user_can('manage_options') || !check_admin_referer('metform-settings-page', 'metform-settings-page')){
                return;
            }
            // Values are sanitized per key in Forms\Action::sanitize().
            $request = wp_unslash($_POST); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

            $status = \MetForm\Core\Forms\Action::instance()->store( -1, $request);

            return $status;

        }
    }
}
