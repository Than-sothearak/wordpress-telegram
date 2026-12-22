<?php
namespace MetForm\Core\Entries;

defined('ABSPATH') || exit;

class Hooks
{
    use \MetForm\Traits\Singleton;

    public function __construct()
    {

        add_filter('manage_metform-entry_posts_columns', [$this, 'set_columns']);
        add_action('manage_metform-entry_posts_custom_column', [$this, 'render_column'], 10, 2);
        add_filter('post_row_actions', [$this, 'remove_row_actions'], 10, 2);
        add_filter('parse_query', [$this, 'query_filter']);
        add_filter('wp_mail_from_name', [$this, 'wp_mail_from']);
        add_filter('upload_mimes', [$this, 'metfom_additional_upload_mimes']);
        add_filter('wp_untrash_post_status', [$this, 'untrash_to_previous_status'], 10, 3);


        // Check if file deletion is enabled in settings
        $settings = get_option('metform_option__settings');
        
       if (isset($settings['mf_enable_entry_file_delete']) && $settings['mf_enable_entry_file_delete'] == '1') {
            // Add hooks to delete uploaded files when entries are deleted
            add_action('before_delete_post', [$this, 'delete_entry_files'], 10, 2);
        }
       
        
    }

    public function set_columns($columns)
    {

        $date_column = $columns['date'];

        unset($columns['date']);

		$columns['form_name'] = esc_html__('Form Name', 'metform');
		
        $columns['referral'] = esc_html__('Referral','metform');

        $columns['date'] = esc_html($date_column);
        $columns['actions'] = esc_html__('Actions', 'metform');

        /**
         * Filters the Entries list columns. Free registers no upgrade/Pro
         * columns; MetForm Pro adds its own (e.g. "Email Verified").
         *
         * @param array $columns
         */
        return apply_filters('metform/entries/list/columns', $columns);
    }

    public function render_column($column, $post_id)
    {
        switch ($column) {
            case 'form_name':
                $form_id = (int) get_post_meta( $post_id, 'metform_entries__form_id', true );
                $form_name = get_post( $form_id );
                $post_title = isset( $form_name->post_title ) ? $form_name->post_title : '';

                global $wp;
                $current_url = add_query_arg( $wp->query_string . '&mf_form_id=' . $form_id, '', home_url( $wp->request ) );

                \MetForm\Utils\Util::metform_content_renderer( '<a data-metform-form-id="' . esc_attr( $form_id ) . '" class="mf-entry-filter mf-entry-flter-form_id" href="' . esc_url( $current_url ) . '">' . esc_html( $post_title ) . '</a>' );
                break;

            case 'referral':
                $page_id = (int) get_post_meta( $post_id, 'mf_page_id', true );

                global $wp;
                $current_url = add_query_arg( $wp->query_string . '&mf_ref_id=' . $page_id, '', home_url( $wp->request ) );

                \MetForm\Utils\Util::metform_content_renderer( '<a class="mf-entry-filter mf-entry-flter-form_id" href="' . esc_url( $current_url ) . '">' . esc_html( get_the_title( $page_id ) ) . '</a>' );
                break;
            
            case 'actions':
                $view_url    = admin_url( 'post.php?post=' . $post_id . '&action=edit' );
                $trash_url   = wp_nonce_url( admin_url( 'post.php?post=' . $post_id . '&action=trash' ), 'trash-post_' . $post_id );

                $view_icon     = '<svg width="20" height="20" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M14.3628 7.36325C14.5655 7.64745 14.6668 7.78959 14.6668 7.99992C14.6668 8.21025 14.5655 8.35239 14.3628 8.63659C13.4521 9.91365 11.1263 12.6666 8.00016 12.6666C4.87402 12.6666 2.54823 9.91365 1.63752 8.63659C1.43484 8.35239 1.3335 8.21025 1.3335 7.99992C1.3335 7.78959 1.43484 7.64745 1.63752 7.36325C2.54823 6.08621 4.87402 3.33325 8.00016 3.33325C11.1263 3.33325 13.4521 6.08621 14.3628 7.36325Z" stroke="#585960" stroke-width="1.2"/><path d="M10 8C10 6.8954 9.1046 6 8 6C6.8954 6 6 6.8954 6 8C6 9.1046 6.8954 10 8 10C9.1046 10 10 9.1046 10 8Z" stroke="#585960" stroke-width="1.2"/></svg>';
                $trash_icon    = '<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M15 5.66675L14.4093 15.4141C14.3666 16.1178 13.7834 16.6667 13.0783 16.6667H6.92164C6.21659 16.6667 5.6334 16.1178 5.59075 15.4141L5 5.66675" stroke="#A32D2D" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 5.66659H7.33333M7.33333 5.66659L8.16017 3.73731C8.26522 3.49219 8.50625 3.33325 8.77293 3.33325H11.2271C11.4937 3.33325 11.7348 3.49219 11.8398 3.73731L12.6667 5.66659M7.33333 5.66659H12.6667M16 5.66659H12.6667" stroke="#A32D2D" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/><path d="M8.3335 13V9" stroke="#A32D2D" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/><path d="M11.6665 13V9" stroke="#A32D2D" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';

                // Trashed entries can't be viewed or re-trashed; offer Restore / Delete Permanently instead.
                if ( get_post_status( $post_id ) === 'trash' ) {
                    $restore_url = wp_nonce_url( admin_url( 'post.php?post=' . $post_id . '&action=untrash' ), 'untrash-post_' . $post_id );
                    $delete_url  = get_delete_post_link( $post_id, '', true );
                    $restore_icon = '<svg width="20" height="20" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M2 8a6 6 0 1 0 1.76-4.24L2 5.5" stroke="#585960" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/><path d="M2 2v3.5h3.5" stroke="#585960" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';

                    $output  = '<div class="mf-entry-actions">';
                    $output .= '<a href="' . esc_url( $restore_url ) . '" class="mf-entry-action-btn mf-entry-action-restore" data-mf-tooltip="' . esc_attr__( 'Restore', 'metform' ) . '">' . $restore_icon . '</a>';
                    if ( $delete_url ) {
                        $output .= '<a href="' . esc_url( $delete_url ) . '" class="mf-entry-action-btn mf-entry-action-trash" data-mf-tooltip="' . esc_attr__( 'Delete Permanently', 'metform' ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this entry permanently? This cannot be undone.', 'metform' ) ) . '\')">' . $trash_icon . '</a>';
                    }
                    $output .= '</div>';
                    \MetForm\Utils\Util::metform_content_renderer( $output );
                    break;
                }

                $output  = '<div class="mf-entry-actions">';
                $output .= '<a href="' . esc_url( $view_url ) . '" class="mf-entry-action-btn mf-entry-action-view" data-mf-tooltip="' . esc_attr__( 'View', 'metform' ) . '">' . $view_icon . '</a>';

                /**
                 * Filters extra action buttons for an entry row (MetForm Pro adds
                 * "Export PDF"). Free adds none.
                 *
                 * @param string $html    Default ''.
                 * @param int    $post_id Entry ID.
                 */
                $output .= (string) apply_filters( 'metform/entries/list/row_actions', '', $post_id );

                $output .= '<a href="' . esc_url( $trash_url ) . '" class="mf-entry-action-btn mf-entry-action-trash" data-mf-tooltip="' . esc_attr__( 'Move to Trash', 'metform' ) . '" onclick="return confirm(\'' . esc_js( __( 'Move this entry to trash?', 'metform' ) ) . '\')">' . $trash_icon . '</a>';
                $output .= '</div>';
                \MetForm\Utils\Util::metform_content_renderer( $output );
                break;

            default:
                /**
                 * Renders columns added through `metform/entries/list/columns`.
                 *
                 * @param string $column
                 * @param int    $post_id
                 */
                do_action( 'metform/entries/list/render_column', $column, $post_id );
                break;
        }
    }

    public function remove_row_actions( $actions, $post ) {
        if ( isset( $post->post_type ) && $post->post_type === 'metform-entry' ) {
            return [];
        }
        return $actions;
    }

    /**
     * Restore trashed entries to their pre-trash status instead of WP's default 'draft'.
     *
     * @param string $new_status
     * @param int    $post_id
     * @param string $previous_status
     * @return string
     */
    public function untrash_to_previous_status( $new_status, $post_id, $previous_status ) {
        if ( get_post_type( $post_id ) === 'metform-entry' && ! empty( $previous_status ) ) {
            return $previous_status;
        }
        return $new_status;
    }

    public function query_filter($query)
    {
        global $pagenow;
        //phpcs:ignore WordPress.Security.NonceVerification -- Ignore because of This is CPT page
        $current_page = isset($_GET['post_type']) ? sanitize_key($_GET['post_type']) : '';
        if (
            is_admin()
            && 'metform-entry' == $current_page
            && 'edit.php' == $pagenow
            && $query->query_vars['post_type'] == 'metform-entry'
            && isset($_GET['mf_form_id']) //phpcs:ignore WordPress.Security.NonceVerification
            && $_GET['mf_form_id'] != 'all' //phpcs:ignore WordPress.Security.NonceVerification
        ) {

            $form_id = sanitize_key($_GET['mf_form_id']); //phpcs:ignore WordPress.Security.NonceVerification
            $query->query_vars['meta_key'] = 'metform_entries__form_id';
            $query->query_vars['meta_value'] = $form_id;
            $query->query_vars['meta_compare'] = '=';
        }

        if (
            is_admin()
            && 'metform-entry' == $current_page
            && 'edit.php' == $pagenow
            && $query->query_vars['post_type'] == 'metform-entry'
            && isset($_GET['mf_ref_id']) //phpcs:ignore WordPress.Security.NonceVerification
            && $_GET['mf_ref_id'] != 'all' //phpcs:ignore WordPress.Security.NonceVerification
        ) {

            $page_id = sanitize_key($_GET['mf_ref_id']); //phpcs:ignore WordPress.Security.NonceVerification
            $query->query_vars['meta_key'] = 'mf_page_id';
            $query->query_vars['meta_value'] = $page_id;
            $query->query_vars['meta_compare'] = '=';
        }
    }

    public function wp_mail_from($name)
    {
        return get_bloginfo('name');
    }

    /**
     * Metform Additional Upload Mimes
     * 
     * @since 3.8.9
     * @access public
     * @param array $mimes
     * @return array
     */
    public function metfom_additional_upload_mimes( $mimes )
    {
        
        $mimes['stl'] = 'application/octet-stream';
        $mimes['psd'] = 'image/vnd.adobe.photoshop';
        $mimes['stp'] = 'text/plain; charset=us-ascii';

        return $mimes;
    }

    /**
     * Delete uploaded files when entry is deleted
     * 
     * @since 4.1.3
     * @param int $post_id
     * @param object $post
     */
    public function delete_entry_files($post_id, $post)
    {
        // Only process metform entries
        if (!isset($post->post_type) || $post->post_type !== 'metform-entry') {
            return;
        }

        // Check if entry has any uploaded files first
        $has_files = get_post_meta($post_id, 'metform_entries__file_upload_new', true) || get_post_meta($post_id, 'metform_entries__file_upload', true);
        
        if (empty($has_files)) {
            return; // No files uploaded in this entry, skip deletion
        }

        // Get upload directory info
        $upload_dir = wp_upload_dir();
        
        // Process both old and new file metadata formats
        $file_metas = [
            get_post_meta($post_id, 'metform_entries__file_upload_new', true),
            get_post_meta($post_id, 'metform_entries__file_upload', true)
        ];

        foreach ($file_metas as $file_meta) {
            if (!is_array($file_meta)) continue;
            
            foreach ($file_meta as $files) {
                if (!is_array($files)) {
                    $files = [$files]; // Handle single file
                }
                
                foreach ($files as $file) {
                    if (!is_array($file)) continue;
                    
                    // Try stored path first
                    $file_path = isset($file['file']) ? wp_normalize_path($file['file']) : false;
                    
                    // Reconstruct from URL if path doesn't exist
                    if ((!$file_path || !file_exists($file_path)) && isset($file['url'])) {
                        $file_path = str_replace(
                            wp_normalize_path($upload_dir['baseurl']),
                            wp_normalize_path($upload_dir['basedir']),
                            wp_normalize_path($file['url'])
                        );
                    }
                    
                    // Delete file if exists
                    if ($file_path && file_exists($file_path)) {
                        @unlink($file_path);
                    }
                }
            }
        }
    }
}
