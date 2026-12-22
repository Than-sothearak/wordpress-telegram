<?php
namespace MetForm\Traits;

defined( 'ABSPATH' ) || exit;

/*
* Extension point for per-widget conditional logic controls.
*
* MetForm itself registers no conditional logic controls. Every input widget
* calls input_conditional_control() at the place in its control stack where an
* extension may add its own section, and the extension hooks the action below.
*/

trait Conditional_Controls{

	public function input_conditional_control(){
		/**
		 * Fires where a MetForm input widget allows extra conditional controls.
		 *
		 * @since 4.3.4
		 *
		 * @param \Elementor\Widget_Base $widget The widget registering its controls.
		 */
		do_action( 'metform/widgets/conditional_controls/register', $this );
	}

}
