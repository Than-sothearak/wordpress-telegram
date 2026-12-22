<?php
namespace MetForm\Widgets;

use Elementor\Plugin;
use MetForm\Widgets\Form as Form_Widget;
use MetForm\Widgets\Form_Basic as Form_Basic_Widget;
use MetForm\Widgets\Button\Button as Button_Widget;
use MetForm\Widgets\Checkbox\Checkbox as Checkbox_Widget;
use MetForm\Widgets\Date\Date as Date_Widget;
use MetForm\Widgets\Email\Email as Email_Widget;
use MetForm\Widgets\File_Upload\File_Upload as File_Upload_Widget;
use MetForm\Widgets\Gdpr_Consent\Gdpr_Consent as Gdpr_Consent_Widget;
use MetForm\Widgets\Listing_Fname\Listing_Fname as Listing_Fname_Widget;
use MetForm\Widgets\Listing_Lname\Listing_Lname as Listing_Lname_Widget;
use MetForm\Widgets\Listing_Optin\Listing_Optin as Listing_Optin_Widget;
use MetForm\Widgets\Multi_Select\Multi_Select as Multi_Select_Widget;
use MetForm\Widgets\Number\Number as Number_Widget;
use MetForm\Widgets\Password\Password as Password_Widget;
use MetForm\Widgets\Radio\Radio as Radio_Widget;
use MetForm\Widgets\Range\Range as Range_Widget;
use MetForm\Widgets\Rating\Rating as Rating_Widget;
use MetForm\Widgets\Recaptcha\Recaptcha as Recaptcha_Widget;
use MetForm\Widgets\Select\Select as Select_Widget;
use MetForm\Widgets\Simple_Captcha\Simple_Captcha as Simple_Captcha_Widget;
use MetForm\Widgets\Simple_Message\Simple_Message as Simple_Message_Widget;
use MetForm\Widgets\Summary\Summary as Summary_Widget;
use MetForm\Widgets\Switch_Input\Switch_Input as Switch_Input_Widget;
use MetForm\Widgets\Telephone\Telephone as Telephone_Widget;
use MetForm\Widgets\Text\Text as Text_Widget;
use MetForm\Widgets\Textarea\Textarea as Textarea_Widget;
use MetForm\Widgets\Time\Time as Time_Widget;
use MetForm\Widgets\Url\Url as Url_Widget;

defined( 'ABSPATH' ) || exit;

Class Manifest{
	use \MetForm\Traits\Singleton;
	
	public function init() {
		add_action( 'elementor/elements/categories_registered', [ $this, 'add_metform_widget_categories' ]);
        add_filter('elementor/editor/localize_settings', [$this, 'promote_pro_widgets'], 1000);
		add_action( 'elementor/widgets/register', [ $this, 'register_widgets' ] );
	}

	/**
	 * Promote Pro Widgets
	 * 
	 * @param $settings
	 * @return void
	 */
	public function promote_pro_widgets( $settings ) {

		if( 'metform-form' != get_post_type() || class_exists( '\MetForm_Pro\Base\Package' ) ) {
			return $settings;
		}
		
		if(isset($settings['promotionWidgets']) && is_array($settings['promotionWidgets'])) {
			$promotion_widgets = $settings['promotionWidgets'];
		} else {
			$promotion_widgets = [];
		}

		$merged_metform_promotion_widgets = array_merge( $promotion_widgets, [
			[
				'name'       => 'mf-calculation',
				'title'      => esc_html__( 'Calculation', 'metform' ),
				'icon'       => 'icon-metform_calculation_field',
				'categories' => '["metform"]',
			],
			[
				'name'	 => 'mf-color-picker',
				'title' => esc_html__( 'Color Picker', 'metform' ),
				'icon' => 'icon-metform_color_picker',
				'categories' => '["metform"]',
			],
			[
				'name'	   => 'mf-credit-card',
				'title'      => esc_html__( 'Credit Card', 'metform' ),
				'icon'       => 'icon-metform_credit_card_field-1',
				'categories' => '["metform"]',
			],
			[
				'name'       => 'mf-image-select',
				'title'      => esc_html__( 'Image Select', 'metform' ),
				'icon'       => 'icon-metform_image_selector',
				'categories' => '["metform"]',
			],
			[
				'name'       => 'mf-like-dislike',
				'title'      => esc_html__( 'Like Dislike', 'metform' ),
				'icon'       => 'icon-metform_like_dislike',
				'categories' => '["metform"]',
			],
			[
				'name'       => 'mf-map-location',
				'title'      => esc_html__( 'Google Map Location', 'metform' ),
				'icon'       => 'icon-metform_map_location_picker',
				'categories' => '["metform"]',
			],
			[
				'name'       => 'mf-mobile',
				'title'      => esc_html__( 'Mobile Number', 'metform' ),
				'icon'       => 'icon-metform_mobile_number',
				'categories' => '["metform"]',
			],
			[
				'name'       => 'mf-next-step',
				'title'      => esc_html__( 'Next Step', 'metform' ),
				'icon'       => 'icon-metform_next_step',
				'categories' => '["metform"]',
			],
			[
				'name'       => 'mf-payment-method',
				'title'      => esc_html__( 'Payment Method', 'metform' ),
				'icon'       => 'icon-metform_payment_method',
				'categories' => '["metform"]',
			],
			[
				'name'       => 'mf-prev-step',
				'title'      => esc_html__( 'Prev Step', 'metform' ),
				'icon'       => 'icon-metform_previous_step',
				'categories' => '["metform"]',
			],
			[
				'name'       => 'mf-signature',
				'title'      => esc_html__( 'Signature', 'metform' ),
				'icon'       => 'icon-metform_signature_field',
				'categories' => '["metform"]',
			],
			[
				'name'       => 'mf-simple-repeater',
				'title'      => esc_html__( 'Simple Repeater', 'metform' ),
				'icon'       => 'icon-metform_simple_repeater',
				'categories' => '["metform"]',
			],
			[
				'name'       => 'mf-text-editor',
				'title'      => esc_html__( 'Text Editor', 'metform' ),
				'icon'       => 'icon-metform_text_editor',
				'categories' => '["metform"]',
			],
			[
				'name'       => 'mf-toggle-select',
				'title'      => esc_html__( 'Toggle Select', 'metform' ),
				'icon'       => 'icon-metform_toggle_switch',
				'categories' => '["metform"]',
			],
		]);
		
		$settings['promotionWidgets'] = $merged_metform_promotion_widgets;

		return $settings;
	}

	public function get_input_widgets(){
		
		$widget_list = [
			'mf-text',
			'mf-email',
			'mf-number',
			'mf-telephone',
			'mf-date',
			'mf-time',
			'mf-select',
			'mf-multi-select',
			'mf-textarea',
			'mf-checkbox',
			'mf-radio',
			'mf-switch',
			'mf-range',
			'mf-url',
			'mf-password',
			'mf-listing-fname',
			'mf-listing-lname',
			'mf-listing-optin',
			'mf-gdpr-consent',
			'mf-recaptcha',
			'mf-simple-captcha',
			'mf-rating',
			'mf-file-upload',
		];

		return apply_filters( 'metform/onload/input_widgets', $widget_list );
	}

	public function register_widgets() {

		Plugin::instance()->widgets_manager->register( new Form_Widget() );

		Plugin::instance()->widgets_manager->register( new Button_Widget() );
		Plugin::instance()->widgets_manager->register( new Text_Widget() );
		Plugin::instance()->widgets_manager->register( new Email_Widget() );
		Plugin::instance()->widgets_manager->register( new Number_Widget() );
		Plugin::instance()->widgets_manager->register( new Telephone_Widget() );
		Plugin::instance()->widgets_manager->register( new Date_Widget() );
		Plugin::instance()->widgets_manager->register( new Time_Widget() );
		Plugin::instance()->widgets_manager->register( new Select_Widget() );
		Plugin::instance()->widgets_manager->register( new Multi_Select_Widget() );
		Plugin::instance()->widgets_manager->register( new Textarea_Widget() );
		Plugin::instance()->widgets_manager->register( new Checkbox_Widget() );
		Plugin::instance()->widgets_manager->register( new Radio_Widget() );
		Plugin::instance()->widgets_manager->register( new Switch_Input_Widget() );
		Plugin::instance()->widgets_manager->register( new Range_Widget() );
		Plugin::instance()->widgets_manager->register( new Url_Widget() );
		Plugin::instance()->widgets_manager->register( new Password_Widget() );
		Plugin::instance()->widgets_manager->register( new Listing_Fname_Widget() );
		Plugin::instance()->widgets_manager->register( new Listing_Lname_Widget() );
		Plugin::instance()->widgets_manager->register( new Listing_Optin_Widget() );
		Plugin::instance()->widgets_manager->register( new Gdpr_Consent_Widget() );
		Plugin::instance()->widgets_manager->register( new Recaptcha_Widget() );
		Plugin::instance()->widgets_manager->register( new Simple_Captcha_Widget() );
		Plugin::instance()->widgets_manager->register( new Simple_Message_Widget() );
		Plugin::instance()->widgets_manager->register( new Rating_Widget() );
		Plugin::instance()->widgets_manager->register( new File_Upload_Widget() );
		Plugin::instance()->widgets_manager->register( new Summary_Widget() );
	}

	public function add_metform_widget_categories( $elements_manager ) {

		$elements_manager->add_category(
			'metform',
			[
				'title' => esc_html__( 'Metform', 'metform' ),
				'icon' => 'fa fa-plug',
			]
		);
	}

}

