<?php defined('ABSPATH') || exit; 

    $width = '760px';
    $bottom_margin = '20px';
    $bottom_spacing = has_action('after_confirmation_mail_to_user_switch') ? 'mf-form-bottom-spacing' : '';
    $refresh_icon_path = '<path fill="#4D4E50" d="M13.425 3.774A6.25 6.25 0 0 0 10.704.781 6.72 6.72 0 0 0 6.712.055 6.313 6.313 0 0 0 3.084 1.87L1.27 3.593V1.325A.715.715 0 0 0 .544.6C.091.6 0 .962 0 1.325v4.082c0 .09.09.09.09.09s0 .091.091.091l.091.091.09.09h4.083c.363 0 .725-.271.725-.634s-.362-.726-.725-.726H2.358l1.724-1.633c.726-.725 1.814-1.27 2.812-1.45 1.088-.182 2.177.09 3.175.543.907.545 1.723 1.361 2.177 2.359.453.998.544 2.086.272 3.175a5.26 5.26 0 0 1-1.633 2.72c-.816.817-1.905 1.27-2.993 1.27-1.089.091-2.177-.271-3.084-.816-.908-.635-1.633-1.45-1.996-2.54-.09-.272-.454-.544-.816-.362-.363.09-.545.544-.363.816.453 1.27 1.36 2.45 2.449 3.175 1.088.726 2.268 1.088 3.538 1.088h.362c1.361-.09 2.722-.634 3.72-1.542 1.088-.907 1.814-2.086 2.086-3.447a5.573 5.573 0 0 0-.363-3.99Z"/>';
    $close_icon = '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="none"><path stroke="#545558" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M11 1 1 11M1 1l10 10"/></svg>';

    if(!function_exists('metform_dummy_simple_input')){
        function metform_dummy_simple_input( $params ){
            ?>
            <div class="mf-input-group mf-form-bottom-spacing">
                <?php
                if ( isset( $params['label'] ) && ! empty( $params['label'] ) ) : ?>
                    <label style="color: #9D9EA1" for="attr-input-label" class="attr-input-label">
                        <?php echo esc_html( $params['label'] ); ?>
                    </label>
                <?php endif; ?>
                <input 
                    disabled
                    type="text" 
                    class="attr-form-control" 
                    placeholder="<?php echo isset( $params['placeholder'] ) && ! empty( $params['placeholder'] ) ? esc_attr( $params['placeholder'] ) : ''; ?>"
                >
                <?php if ( isset( $params['help'] ) && ! empty( $params['help'] ) ) : ?>
                <span class="mf-input-help">
                    <?php echo esc_html( $params['help'] ); ?>
                </span>
                <?php endif;  ?>
            </div>
            <?php
            }
        }

        if(!function_exists('metform_dummy_switch_input')){
            function metform_dummy_switch_input( $params ){
                ?>
                <div class="mf-input-group mf-box-style mf-setting-disabled-input-wrapper">
                    <div class="mf-pro-badge mf-pro-badge-wrapper">
                        <div class="mf-svg-container">
                            <div class="mf-svg-inner mf-upgrade-btn">
                                <svg xmlns="http://www.w3.org/2000/svg" width="13" height="14" viewBox="0 0 13 14" fill="none"><path d="M10.225 6.025h-8.4a1.2 1.2 0 0 0-1.2 1.2v4.2a1.2 1.2 0 0 0 1.2 1.2h8.4a1.2 1.2 0 0 0 1.2-1.2v-4.2a1.2 1.2 0 0 0-1.2-1.2m-7.2 0v-2.4a3 3 0 1 1 6 0v2.4" stroke="#E81454" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                <div class="mf-svg-text"><?php echo esc_html__('Upgrade', 'metform'); ?></div>
                            </div>
                        </div>
                        <div class="tooltip"><?php esc_html_e('Please upgrade to use this feature.', 'metform'); ?></div>
                    </div>
                    <label class="attr-input-label">
                        <input type="checkbox" disabled class="mf-admin-control-input">
                        <span>
                            <?php echo isset( $params['label'] ) && ! empty( $params['label'] ) ? esc_html( $params['label'] ) : ''; ?>
                        </span>
                    </label>
                    <span style="color: #9D9EA1" class='mf-input-help'><?php echo isset( $params['help'] ) && ! empty( $params['help'] ) ? esc_html( $params['help'] ) : ''; ?></span>
                </div>
                <?php
            }
        }

        if(!function_exists('metform_pro_setting_slot')){
            /**
             * Settings controls that MetForm Pro provides. Pro outputs the real
             * controls through `metform/form_settings/slot/{$slot}`; without it
             * the "Pro" placeholders are shown.
             *
             * @param string $slot
             * @param array  $placeholders Placeholder arguments, one per placeholder
             *                             ('type' => 'simple' renders a text input).
             * @param string $legacy_hook  Deprecated action that used to render
             *                             these controls (kept for one release).
             */
            function metform_pro_setting_slot( $slot, array $placeholders, $legacy_hook = '' ){
                $hook = 'metform/form_settings/slot/' . $slot;

                if ( has_action( $hook ) ) {
                    do_action( $hook );
                    return;
                }

                if ( $legacy_hook && has_action( $legacy_hook ) ) {
                    do_action_deprecated( $legacy_hook, [], '4.3.5', $hook );
                    return;
                }

                foreach ( $placeholders as $args ) {
                    if ( isset( $args['type'] ) && 'simple' === $args['type'] ) {
                        metform_dummy_simple_input( $args );
                    } else {
                        metform_dummy_switch_input( $args );
                    }
                }
            }
        }

        /*
         * Back-compat (deprecated): short-prefixed names kept as thin wrappers for one
         * release so older MetForm Pro / third-party callers keep working.
         */
        if(!function_exists('mf_dummy_simple_input')){
            /** @deprecated Use metform_dummy_simple_input(). */
            function mf_dummy_simple_input( $params ){
                metform_dummy_simple_input( $params );
            }
        }

        if(!function_exists('mf_dummy_switch_input')){
            /** @deprecated Use metform_dummy_switch_input(). */
            function mf_dummy_switch_input( $params ){
                metform_dummy_switch_input( $params );
            }
        }

        if(!function_exists('mf_pro_setting_slot')){
            /** @deprecated Use metform_pro_setting_slot(). */
            function mf_pro_setting_slot( $slot, array $placeholders, $legacy_hook = '' ){
                metform_pro_setting_slot( $slot, $placeholders, $legacy_hook );
            }
        }
?>

<div class="attr-modal attr-fade" id="metform_form_modal" tabindex="-1" role="dialog" aria-labelledby="metform_form_modalLabel" style="display:none;">
    <div class="attr-modal-dialog attr-modal-dialog-centered" style="width: <?php echo esc_attr($width); ?>"; id="metform-form-modalinput-form" role="document">
        <form action="" method="post" id="metform-form-modalinput-settings" data-open-editor="0" data-editor-url="<?php echo esc_url(get_admin_url()); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>">
            <input type="hidden" name="post_author" value="<?php echo esc_attr(get_current_user_id()); ?>">
            <div class="attr-modal-content">
                <div class="attr-modal-header">
                    <button type="button" class="attr-close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">
                        <?php \MetForm\Utils\Util::metform_content_renderer( $close_icon); ?>
                    </span></button>
                    <h4 class="attr-modal-title" id="metform_form_modalLabel">
                        <?php esc_html_e('Form Settings', 'metform'); ?></h4>
                        <div id="message" style="display:none" class="attr-alert attr-alert-success mf-success-msg"> 
                            <div class="mf-notification-close"></div>
                            <div class="mf-message-body"></div>
                        </div>
                    <ul class="attr-nav attr-nav-tabs" role="tablist">
                        <li role="presentation" class="attr-active"><a href="#mf-general" aria-controls="general" role="tab" data-toggle="tab"><?php esc_html_e('General', 'metform'); ?></a>
                        </li>
                        <li role="presentation"><a href="#mf-confirmation" aria-controls="confirmation" role="tab" data-toggle="tab"><?php esc_html_e('Confirmation', 'metform'); ?></a>
                        </li>
                        <li role="presentation"><a href="#mf-notification" aria-controls="notification" role="tab" data-toggle="tab"><?php esc_html_e('Notification', 'metform'); ?></a>
                        </li>
                        <li role="presentation"><a href="#mf-integration" aria-controls="integration" role="tab" data-toggle="tab"><?php esc_html_e('Integration', 'metform'); ?></a>
                        </li>
                        <li role="presentation"><a href="#mf-payment" aria-controls="payment" role="tab" data-toggle="tab"><?php esc_html_e('Payment', 'metform'); ?></a>
                        </li>
                        <li role="presentation"><a href="#mf-crm" aria-controls="crm" role="tab" data-toggle="tab"><?php esc_html_e('CRM', 'metform'); ?></a></li>
                        <?php if ( ! has_action('mf_form_settings_tab') ) : ?>
                        <li role="presentation"><a href="#mf-dummy-auth" aria-controls="dummy-auth" role="tab" data-toggle="tab"><?php esc_html_e('Auth', 'metform'); ?></a>
                        </li>
                        <li role="presentation"><a href="#mf-dummy-post" aria-controls="dummy-post" role="tab" data-toggle="tab"><?php esc_html_e('Post', 'metform'); ?></a>
                        </li>
                        <?php endif; ?>
                        <?php do_action('mf_form_settings_tab'); ?>
                    </ul>
                </div>

                <div class="attr-tab-content">
                    <div role="tabpanel" class="attr-tab-pane attr-active" id="mf-general">
                        <div class="attr-modal-body" id="metform_form_modal_body">
                            <div class="mf-input-group mf-form-bottom-spacing">
                                <label for="attr-input-label" class="attr-input-label"><?php esc_html_e('Title:', 'metform'); ?></label>
                                <input type="text" name="form_title" class="mf-form-modalinput-title attr-form-control" data-default-value="<?php echo esc_html__('New Form # ', 'metform') . esc_attr(time()); ?>">
                                <span class='mf-input-help'><?php esc_html_e('This is the form title', 'metform'); ?></span>
                            </div>

                            <div class="mf-input-group mf-form-bottom-spacing">
                                <label for="attr-input-label" class="attr-input-label"><?php esc_html_e('Success Message:', 'metform'); ?></label>
                                <input type="text" name="success_message" class="mf-form-modalinput-success_message attr-form-control" data-default-value="<?php esc_html_e('Thank you! Form submitted successfully.', 'metform'); ?>">
                                <span class='mf-input-help'><?php esc_html_e('This message will be shown after a successful submission.', 'metform'); ?></span>
                            </div>

                            <?php metform_pro_setting_slot('quiz_summary', [
                                [
                                    'label' => __('Show Quiz Summary', 'metform'),
                                    'help' => __('Quiz summary will be shown to user after form submission with success message.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('require_login', [
                                [
                                    'label' => __('Required Login', 'metform'),
                                    'help' => __('Without login, users can\'t submit the form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('capture_browser_data', [
                                [
                                    'label' => __('Capture User Browser Data', 'metform'),
                                    'help' => __('Store user\'s browser data (ip, browser name, etc)', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <div class="mf-input-group mf-box-style">
                                <label class="attr-input-label">
                                    <input type="checkbox" value="1" name="hide_form_after_submission" class="mf-admin-control-input mf-form-modalinput-hide_form_after_submission">
                                    <span><?php esc_html_e('Hide Form After Submission:', 'metform'); ?></span>
                                </label>
                                <span class='mf-input-help'><?php esc_html_e('After submission, hide the form for preventing multiple submission.', 'metform'); ?></span>
                            </div>

                            <div class="mf-box-style">
                                <div class="mf-input-group">
                                    <label class="attr-input-label">
                                        <input type="checkbox" value="1" name="store_entries" class="mf-admin-control-input mf-form-modalinput-store_entries">
                                        <span><?php esc_html_e('Store Entries:', 'metform'); ?></span>
                                    </label>
                                    <span class='mf-input-help'><?php esc_html_e('Save submitted form data to database.', 'metform'); ?></span>
                                </div>

                                <div class="mf-input-group mf-entry-title">
                                    <label for="attr-input-label" class="attr-input-label"><?php esc_html_e('Entry Title', 'metform'); ?></label>
                                    <input type="text" name="entry_title" class="mf-entry-title-input attr-form-control" placeholder="Entry Title">
                                    <span class="mf-input-help"><?php esc_html_e('Enter here title of this form entries.', 'metform'); ?></span>
                                </div>
                            </div>

                            <?php metform_pro_setting_slot('limit_total_entries', [
                                [
                                    'label' => __('Limit Total Entries', 'metform'),
                                    'help' => __('Limit the total number of submissions for this form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>
                            <?php metform_pro_setting_slot('form_scheduling', [
                                [
                                    'label' => __('Form scheduling', 'metform'),
                                    'help' => __('Start end time scheduling for form availability.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>
                            <?php metform_pro_setting_slot('count_views', [
                                [
                                    'label' => __('Count views', 'metform'),
                                    'help' => __('Track form views.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('submission_error_log', [
                                [
                                    'label' => __('Enable Submission Failure Log', 'metform'),
                                    'help' => __('Record failed form submissions so you can see them into every form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('stop_vertical_scrolling', [
                                [
                                    'label' => __('Stop Vertical Scrolling', 'metform'),
                                    'help' => __('Stop scrolling effect when submitting the form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <div class="mf-input-group mf-form-top-spacing" style="margin-bottom: <?php echo esc_attr($bottom_margin); ?>";>
                                <label for="attr-input-label" class="attr-input-label"><?php esc_html_e('Redirect To:', 'metform'); ?></label>
                                <input type="text" name="redirect_to" class="mf-form-modalinput-redirect_to attr-form-control" placeholder="<?php esc_html_e('Redirection link', 'metform'); ?>">
                                <span class='mf-input-help'><?php esc_html_e('Users will be redirected to the this link after submission.', 'metform'); ?></span>
                            </div>

                            <?php metform_pro_setting_slot('conditional_redirect', [
                                [
                                    'label' => __('Conditional Redirect', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ], 'mf_add_conditional_redirect_input'); ?>

                            <?php metform_pro_setting_slot('redirect_form_data', [
                                [
                                    'label' => __('Redirect form data', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ], 'mf_add_url_databypass_input'); ?>

                        </div>
                    </div>
                    <div role="tabpanel" class="attr-tab-pane" id="mf-confirmation">
                        <div class="attr-modal-body" id="metform_form_modal_body">
                            <?php metform_pro_setting_slot('user_confirmation', [
                                [
                                    'label' => __('Confirmation mail to user', 'metform'),
                                    'help' => __('Want to send a submission copy to user by email? Active this one. This form must include at least one required Email field.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                                [
                                    'label' => __('Want to send a copy of submitted form to user ?', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('email_verification', [
                                [
                                    'label' => __('Email verification:', 'metform'),
                                    'help' => __('Want to send an email verification mail to the user by email? Active this one. This form must include at least one required Email field.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ], 'get_metform_email_verification_settings'); ?>
                        </div>
                    </div>
                    <div role="tabpanel" class="attr-tab-pane" id="mf-notification">
                        <div class="attr-modal-body" id="metform_form_modal_body">
                            <div class="mf-input-group mf-box-style">
                                <label class="attr-input-label">
                                    <input type="checkbox" value="1" name="enable_admin_notification" class="mf-admin-control-input mf-form-admin-enable">
                                    <span><?php esc_html_e('Notification mail to admin :', 'metform'); ?></span>
                                </label>
                                <span class='mf-input-help'><?php esc_html_e('Want to send a submission copy to admin by email? Active this one.', 'metform'); ?></span>
                            </div>

                            <div class="mf-input-group mf-form-admin-notification mf-form-bottom-spacing mf-form-top-spacing">
                                <label for="attr-input-label" class="attr-input-label"><?php esc_html_e('Email Subject:', 'metform'); ?></label>
                                <input type="text" name="admin_email_subject" class="mf-form-admin-email-subject attr-form-control" placeholder="<?php esc_html_e('Email subject', 'metform'); ?>">
                                <span class='mf-input-help'><?php esc_html_e('Enter here email subject.', 'metform'); ?></span>
                            </div>

                            <div class="mf-input-group mf-form-admin-notification mf-form-bottom-spacing">
                                <label for="attr-input-label" class="attr-input-label"><?php esc_html_e('Email To:', 'metform'); ?></label>
                                <input type="text" name="admin_email_to" class="mf-form-admin-email-to attr-form-control" placeholder="<?php esc_html_e('example@mail.com, example@email.com', 'metform'); ?>">
                                <span class='mf-input-help'><?php esc_html_e('Enter admin email where you want to send mail.', 'metform'); ?><strong><?php esc_html_e(' for multiple email addresses please use "," separator.', 'metform'); ?></strong></span>
                            </div>

                            <div class="mf-input-group mf-form-admin-notification mf-form-bottom-spacing">
                                <label for="attr-input-label" class="attr-input-label"><?php esc_html_e('Email From:', 'metform'); ?></label>
                                <input type="text" name="admin_email_from" class="mf-form-admin-email-from attr-form-control" placeholder="<?php esc_html_e('Email from', 'metform'); ?>">
                                <span class='mf-input-help'><?php esc_html_e('Enter the email by which you want to send email to admin.', 'metform'); ?></span>
                            </div>

                            <div class="mf-input-group mf-form-admin-notification mf-form-bottom-spacing">
                                <label for="attr-input-label" class="attr-input-label"><?php esc_html_e('Email Reply To:', 'metform'); ?></label>
                                <input type="text" name="admin_email_reply_to" class="mf-form-admin-reply-to attr-form-control" placeholder="<?php esc_html_e('Email reply to', 'metform'); ?>">
                                <span class='mf-input-help'><?php esc_html_e('Enter email where admin can reply/ you want to get reply.', 'metform'); ?></span>
                            </div>

                            <div class="mf-input-group mf-form-admin-notification mf-form-bottom-spacing">
                                <label for="attr-input-label" class="attr-input-label"><?php esc_html_e('Admin Note : ', 'metform'); ?></label>
                                <textarea name="admin_email_body" class="mf-form-admin-email-body attr-form-control" cols="30" rows="3" placeholder="<?php esc_html_e('Admin note!', 'metform'); ?>"></textarea>
                                <span class='mf-input-help'><?php esc_html_e('Enter here your email body. Which will be send to admin.', 'metform'); ?></span>
                            </div>
                        </div>

                    </div>
                    <div role="tabpanel" class="attr-tab-pane" id="mf-integration">
                        <div class="attr-modal-body" id="metform_form_modal_body">
                            <div class="mf-input-group mf-box-style">
                                <label class="attr-input-label">
                                    <input type="checkbox" value="1" name="mf_hubspot_forms" class="mf-admin-control-input mf-hubspot-forms">
                                    <span><?php esc_html_e('HubSpot Forms:', 'metform'); ?></span>
                                </label>
                                <span class='mf-input-help'><?php esc_html_e('Integrate hubspot with this form. ', 'metform'); ?><a target="_blank" href="<?php echo esc_url(get_dashboard_url()) . 'admin.php?page=metform-menu-settings#mf_crm'; ?>"><?php esc_html_e('Configure HubSpot.', 'metform'); ?></a></span>

                                <div class="hubspot_forms_section" style="margin-bottom: 4px;">

                                    <label class="attr-input-label">
                                        <span><?php esc_html_e('Fetch HubSpot Forms', 'metform'); ?></span>
                                        <span class="refresh-icon">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="13" fill="none" class="metfrom-btn-refresh-hubsopt-list">
                                                <?php \MetForm\Utils\Util::metform_content_renderer( $refresh_icon_path); ?>
                                            </svg>
                                        </span>
                                    </label>
                                    <select name='hubspot_forms' class="attr-form-control hubspot_forms"></select>
                                    <input type="hidden" class="mf_hubspot_form_guid" name="mf_hubspot_form_guid">
                                    <input type="hidden" class="mf_hubspot_form_portalId" name="mf_hubspot_form_portalId">
                                    <div id="mf-hubsopt-fileds"></div>
                                </div>
                            </div>

                            <div class="mf-input-group">
                                <label class="attr-input-label mf-hubsopt-contact-label" style="margin-top: 0px;">
                                    <input type="checkbox" value="1" name="mf_hubspot" class="mf-admin-control-input mf-hubsopt">
                                    <span><?php esc_html_e('HubSpot Contact:', 'metform'); ?></span>
                                </label>
                            </div>

                            <!-- MailerLite Integration with tier check -->
                            <?php metform_pro_setting_slot('mailerlite', [
                                [
                                    'label' => __('MailerLite:', 'metform'),
                                    'help' => __('Integrate MailerLite with this form. This form must include at least one required Email field.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('mailchimp', [
                                [
                                    'label' => __('Mail Chimp:', 'metform'),
                                    'help' => __('Integrate mailchimp with this form. This form must include at least one required Email field.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('slack', [
                                [
                                    'label' => __('Slack:', 'metform'),
                                    'help' => __('Integrate slack with this form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>
                            <?php metform_pro_setting_slot('rest_api', [
                                [
                                    'label' => __('REST API:', 'metform'),
                                    'help' => __('Send entry data to third party api/webhook.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('google_sheet', [
                                [
                                    'label' => __('Google Sheet:', 'metform'),
                                    'help' => __('Integrate google sheet with this form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>
                            
                            <?php metform_pro_setting_slot('dropbox', [
                                [
                                    'label' => __('Dropbox:', 'metform'),
                                    'help' => __('Integrate dropbox with this form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>
                            <?php metform_pro_setting_slot('google_drive', [
                                [
                                    'label' => __('Google Drive:', 'metform'),
                                    'help' => __('Integrate google drive file upload', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>
                            <?php metform_pro_setting_slot('mailpoet', [
                                [
                                    'label' => __('MailPoet:', 'metform'),
                                    'help' => __('Integrate MailPoet with this form. This form must include at least one required Email field.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('aweber', [
                                [
                                    'label' => __('Aweber:', 'metform'),
                                    'help' => __('Integrate aweber with this form. This form must include at least one required Email field.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('convert_kit', [
                                [
                                    'label' => __('ConvertKit:', 'metform'),
                                    'help' => __('Integrate convertKit with this form. This form must include at least one required Email field.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php do_action('get_automixy_settings_content'); ?>

                            <?php metform_pro_setting_slot('getresponse', [
                                [
                                    'label' => __('GetResponse:', 'metform'),
                                    'help' => __('Integrate GetResponse with this form. This form must include at least one required Email field.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('active_campaign', [
                                [
                                    'label' => __('ActiveCampaign:', 'metform'),
                                    'help' => __('Integrate ActiveCampaign with this form. This form must include at least one required Email field.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('mailster', [
                            ]); ?>

                            <?php metform_pro_setting_slot('zapier', [
                                [
                                    'label' => __('Zapier:', 'metform'),
                                    'help' => __('Integrate zapier with this form. This form must include at least one required Email field.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('sms', [
                                [
                                    'label' => __('SMS Integrations (Twilio):', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                                [
                                    'label' => __('SMS User:', 'metform'),
                                    'help' => __('Integrate SMS confirmation with this form.The form must have at least one mobile number widget and it should be required.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                                [
                                    'label' => __('SMS Admin:', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>
                        </div>
                    </div>

                    <div role="tabpanel" class="attr-tab-pane" id="mf-payment">
                        <div class="attr-modal-body" id="metform_form_modal_body">
                            <?php metform_pro_setting_slot('payment', [
                                [
                                    'label' => __('Default Currency', 'metform'),
                                    'type' => 'simple',
                                    'badge' => __('Pro', 'metform'),
                                ],
                                [
                                    'label' => __('Paypal:', 'metform'),
                                    'help' => __('Integrate paypal payment with this form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                                [
                                    'label' => __('Stripe:', 'metform'),
                                    'help' => __('Integrate stripe payment with this form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>
                            </div>
                        </div>

                    <div role="tabpanel" class="attr-tab-pane" id="mf-crm">
                        <div class="attr-modal-body" id="metform_form_modal_body">
                            <?php metform_pro_setting_slot('zoho', [
                                [
                                    'label' => __('Zoho Contact:', 'metform'),
                                    'help' => __('Integrate Zoho Contact with this form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('helpscout', [
                                [
                                    'label' => __('Helpscout:', 'metform'),
                                    'help' => __('Integrate Helpscout with this form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('leadsquared', [
                                [
                                    'label' => __('LeadSquared:', 'metform'),
                                    'help' => __('Integrate LeadSquared CRM with this form.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>

                            <?php metform_pro_setting_slot('fluent_crm', [
                                [
                                    'label' => __('Fluent:', 'metform'),
                                    'help' => __('Integrate fluent with this form.This form must include at least one required Email field.', 'metform'),
                                    'badge' => __('Pro', 'metform'),
                                ],
                            ]); ?>
                        </div>
                    </div>
                    <?php if ( ! has_action('mf_form_settings_tab_content') ) : ?>
                        <div role="tabpanel" class="attr-tab-pane" id="mf-dummy-auth">
                            <div class="attr-modal-body" id="metform_form_modal_body">
                                <?php
                                    metform_dummy_switch_input([
                                        'label' => __('Login', 'metform'),
                                        'help' => __('Enable or disable login system.', 'metform'),
                                    ]);
                                    metform_dummy_switch_input([
                                        'label' => __('Registration', 'metform'),
                                        'help' => __('Enable or disable user registration.', 'metform'),
                                    ]);
                                ?>
                            </div>
                        </div>
                        <div role="tabpanel" class="attr-tab-pane" id="mf-dummy-post">
                            <div class="attr-modal-body" id="metform_form_modal_body">
                                <?php
                                    metform_dummy_switch_input([
                                        'label' => __('Form to Post', 'metform'),
                                        'help' => __('Create a post from form entries.', 'metform'),
                                    ]); 
                                    ?>
                            </div>
                        </div>
                    <?php endif;  ?>

                    <?php do_action('mf_form_settings_tab_content'); ?>
                </div>

                <div class="attr-modal-footer">
                    <div class="footer-btn-group">
                        <button type="button" class="attr-btn attr-btn-default metform-form-save-btn-editor" data-builder-type="elementor">
                            <span class="mf-editor-btn-icon mf-editor-btn-icon--elementor">
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none"><path fill="#fff" d="M10 0C4.477 0 0 4.477 0 10c0 5.522 4.477 10 10 10s10-4.477 10-10c-.002-5.523-4.478-10-10-10ZM7.5 14.165H5.835V5.833H7.5v8.332Zm6.665 0H9.166V12.5h5v1.665Zm0-3.333H9.166V9.166h5v1.666Zm0-3.333H9.166V5.833h5v1.666Z"/></svg>
                            </span>
                            <span class="mf-editor-btn-icon mf-editor-btn-icon--metform" style="display:none;">
                                <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="2.5" y="3.5" width="15" height="13" rx="1.5" stroke="#fff" stroke-width="1.2"/><path d="M2.5 7.25h15M6.25 7.25v9.25M9.25 10.25h5.25M9.25 13.25h3.5" stroke="#fff" stroke-width="1.2" stroke-linecap="round"/></svg>
                            </span>
                            <span class="mf-editor-btn-text"><?php esc_html_e('Edit with Elementor', 'metform'); ?></span>
                        </button>
                        <button type="submit" class="attr-btn attr-btn-primary metform-form-save-btn"><?php esc_html_e('Save changes', 'metform'); ?></button>
                    </div>
                </div>

                <div class="mf-spinner"></div>
            </div>
        </form>
    </div>
</div>
