<?php

/**
 * Booking-flow helper functions — Booking Engine
 *
 * The booking panel normally runs Category → Services → Agents. Two Pro
 * controls can change that: the step order may put Agents before Services —
 * either keeping the Category step or dropping it so the panel opens on
 * Agents — and the Category step may be dropped on its own so the panel
 * opens on Services.
 *
 * Several surfaces need the same answer about whether those controls may be
 * offered at all — the booking-panel block editor and the Elementor widget,
 * which both decide whether to show the controls — so the checks live here
 * instead of being repeated per surface, exactly as the location-step helpers
 * in location_step.php do.
 *
 * @package RoxAppointmentBooking
 * @subpackage Functions
 * @since 1.0.0
 */

if (! defined('ABSPATH')) exit; // Exit if accessed directly

if (!function_exists('rox_appointment_booking_flow_order_choice_available')) {

    /**
     * Whether a surface should offer the "Booking flow" order control.
     *
     * Nothing in this plugin owns the alternative order, so the answer is no
     * unless an add-on says otherwise. With none the control is never rendered
     * and the panel runs its own Category → Services → Agents order, behaving
     * exactly like a plugin that never had the choice — which is what
     * WordPress.org guideline 5 requires.
     *
     * @return bool
     */
    function rox_appointment_booking_flow_order_choice_available(): bool
    {
        /**
         * Filter whether the booking-flow order choice is available on this site.
         *
         * @param bool $supported False unless something owns the feature.
         */
        return (bool) apply_filters('rox_appointment_booking_flow_order_supported', false);
    }
}

if (!function_exists('rox_appointment_booking_skip_category_choice_available')) {

    /**
     * Whether a surface should offer the "Skip the Category step" control.
     *
     * Owned by an add-on in the same way the order choice is. Note the panel
     * already drops the Category step on its own when exactly one category
     * exists (it auto-selects it) — that is this plugin's own behaviour and
     * stays whatever answers here; this control is about forcing the step away
     * even with several categories to choose from.
     *
     * @return bool
     */
    function rox_appointment_booking_skip_category_choice_available(): bool
    {
        /**
         * Filter whether the Category-step skip is available on this site.
         *
         * @param bool $supported False unless something owns the feature.
         */
        return (bool) apply_filters('rox_appointment_booking_skip_category_supported', false);
    }
}

if (!function_exists('rox_appointment_booking_flow_order_labels')) {

    /**
     * The "Booking flow" control's option labels, naming each order's steps.
     *
     * Built from the steps the panel would really run rather than fixed
     * strings: with the Location step on, EVERY order opens on Location, so a
     * hardcoded "Category → Services → Agents" would misdescribe the flow.
     * Only the choosing steps are named — the tail from Date & Time on never
     * varies between the orders, so listing it would only crowd the control.
     *
     * Mirrors fullStepKeys() in resources/lib/panelSteps.js, which builds the
     * same lists for the block editor.
     *
     * @param bool $skip_category Whether the panel is set to skip Category.
     * @return array<string, string> Label keyed by order value.
     */
    function rox_appointment_booking_flow_order_labels(bool $skip_category = false): array
    {
        // The Location step reaches the visitor only under the same conditions
        // the location helpers already answer for — module on, Pro active and
        // at least one location saved.
        $has_location = function_exists('rox_appointment_booking_location_module_enabled')
            && rox_appointment_booking_location_module_enabled()
            && rox_appointment_booking_location_count() > 0;

        $location = $has_location
            ? [esc_html__('Location', 'rox-appointment-booking')]
            : [];

        $category = esc_html__('Category', 'rox-appointment-booking');
        $services = esc_html__('Services', 'rox-appointment-booking');
        $agents   = esc_html__('Agents', 'rox-appointment-booking');

        // Category is dropped from every label when the panel is set to skip
        // it: the step really does not run then, so naming it here would
        // describe a screen the visitor never reaches.
        $lead = $skip_category ? [] : [$category];

        return [
            'service-first'          => implode(' → ', array_merge($location, $lead, [$services, $agents])),
            'category-agent-service' => implode(' → ', array_merge($location, $lead, [$agents, $services])),
        ];
    }
}

if (!function_exists('rox_appointment_booking_flow_order_description')) {

    /**
     * The sentence under the "Booking flow" control, describing the
     * non-default order.
     *
     * Follows the Skip switcher for the same reason the labels do: the
     * sentence names the Category step, so while that step is skipped a
     * sentence promising it would contradict the labels right above it.
     *
     * Lives here beside the labels so the two editors cannot word the same
     * control differently — Elementor renders this once in PHP and its
     * editor script rewrites it from the same source.
     *
     * @param bool $skip_category Whether the panel is set to skip Category.
     * @return string Description for the control.
     */
    function rox_appointment_booking_flow_order_description(bool $skip_category = false): string
    {
        return $skip_category
            ? esc_html__("The second order asks for the agent first, then shows only that agent's services.", 'rox-appointment-booking')
            : esc_html__("The second order keeps the Category step but asks for the agent after it, then shows only that agent's services.", 'rox-appointment-booking');
    }
}

if (!function_exists('rox_appointment_booking_flow_order_value')) {

    /**
     * Normalise a stored booking-flow order to one of the supported values.
     *
     * Only the orders the panel can actually run are supported, deliberately:
     * 'service-first' (the default Category → Services → Agents) and
     * 'category-agent-service' (Category → Agents → Services). Anything else —
     * an empty setting, an older saved surface, or a value from a surface saved
     * while Pro was active but read back without it — resolves to the default,
     * so the panel never renders an order it cannot actually run.
     *
     * @param mixed $value Raw stored value.
     * @return string One of the supported order keys.
     */
    function rox_appointment_booking_flow_order_value($value): string
    {
        $supported = ['category-agent-service'];

        if (in_array($value, $supported, true) && rox_appointment_booking_flow_order_choice_available()) {
            return $value;
        }

        return 'service-first';
    }
}
