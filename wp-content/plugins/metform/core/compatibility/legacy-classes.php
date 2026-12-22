<?php
/**
 * Legacy class-name compatibility.
 *
 * @package MetForm\Core\Compatibility
 */

namespace MetForm\Core\Compatibility;

use MetForm\Traits\Singleton;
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

/**
 * One place for every renamed class: resolves an old class name to its new
 * class lazily, on first use, through a single spl_autoload callback and
 * class_alias(). Nothing is loaded until an old name is actually requested.
 *
 * MetForm Pro registers its own renamed classes with register().
 *
 * Each map is temporary: keep an entry for one release after the rename,
 * then remove it.
 *
 * @since 4.3.5
 */
class Legacy_Classes {

	use Singleton;

	/**
	 * Widget classes were declared as `\Elementor\MetForm_*` (and briefly as
	 * `\MetForm\Widgets\MetForm_*`). Elementor identifies widgets by
	 * get_name(), so saved pages are unaffected; only code that referenced the
	 * PHP class names needs these aliases.
	 *
	 * Short legacy class name (lowercase) => new class.
	 */
	private const WIDGETS = [
		'widget_met_form'              => Form_Widget::class,
		'widget_met_form_basic'        => Form_Basic_Widget::class,
		'metform_input_button'         => Button_Widget::class,
		'metform_input_checkbox'       => Checkbox_Widget::class,
		'metform_input_date'           => Date_Widget::class,
		'metform_input_email'          => Email_Widget::class,
		'metform_input_file_upload'    => File_Upload_Widget::class,
		'metform_input_gdpr_consent'   => Gdpr_Consent_Widget::class,
		'metform_input_listing_fname'  => Listing_Fname_Widget::class,
		'metform_input_listing_lname'  => Listing_Lname_Widget::class,
		'metform_input_listing_optin'  => Listing_Optin_Widget::class,
		'metform_input_multi_select'   => Multi_Select_Widget::class,
		'metform_input_number'         => Number_Widget::class,
		'metform_input_password'       => Password_Widget::class,
		'metform_input_radio'          => Radio_Widget::class,
		'metform_input_range'          => Range_Widget::class,
		'metform_input_rating'         => Rating_Widget::class,
		'metform_input_recaptcha'      => Recaptcha_Widget::class,
		'metform_input_select'         => Select_Widget::class,
		'metform_input_simple_captcha' => Simple_Captcha_Widget::class,
		'metform_simple_message'       => Simple_Message_Widget::class,
		'metform_input_summary'        => Summary_Widget::class,
		'metform_input_switch'         => Switch_Input_Widget::class,
		'metform_input_telephone'      => Telephone_Widget::class,
		'metform_input_text'           => Text_Widget::class,
		'metform_input_textarea'       => Textarea_Widget::class,
		'metform_input_time'           => Time_Widget::class,
		'metform_input_url'            => Url_Widget::class,
	];

	/**
	 * Fully-qualified legacy class name (lowercase, no leading slash) => new class.
	 *
	 * @var array<string, string>
	 */
	private $map = [];

	/**
	 * Registers free's renamed classes and the autoload callback.
	 *
	 * @return void
	 */
	public function init() {
		foreach ( [ 'Elementor\\', 'MetForm\\Widgets\\' ] as $namespace ) {
			$this->register( self::WIDGETS, $namespace );
		}

		spl_autoload_register( [ $this, 'load' ] );
	}

	/**
	 * Adds renamed classes. Used by MetForm free and MetForm Pro.
	 *
	 * @param array<string, string> $classes   Legacy class name => new class.
	 * @param string                $namespace Namespace the legacy names lived in
	 *                                         (prepended to each key). Empty when
	 *                                         the keys are already fully qualified.
	 * @return void
	 */
	public function register( array $classes, $namespace = '' ) {
		foreach ( $classes as $legacy => $new ) {
			$this->map[ strtolower( ltrim( $namespace . $legacy, '\\' ) ) ] = ltrim( $new, '\\' );
		}
	}

	/**
	 * spl_autoload callback: aliases a legacy class name to its new class.
	 *
	 * @param string $class_name Requested class.
	 * @return void
	 */
	public function load( $class_name ) {
		$key = strtolower( ltrim( $class_name, '\\' ) );

		if ( isset( $this->map[ $key ] ) && class_exists( $this->map[ $key ] ) ) {
			class_alias( $this->map[ $key ], $class_name );
		}
	}
}
