/**
 * What order the booking panel asks its questions in.
 *
 * This plugin runs one order — Category → Services → Agents, with Location in
 * front of it where the site has that step — and owns no other. The two
 * questions below are therefore answered "no" here, and the surfaces that ask
 * them lay the panel out exactly as a plugin that never had the choice would,
 * which is what WordPress.org guideline 5 requires.
 *
 * They are asked through filters rather than answered inline so that an add-on
 * owning the alternative orders has a seam to answer on. A surface saved while
 * such an add-on was active falls back to this plugin's own order the moment it
 * is gone, rather than running an order nothing here implements — matching the
 * PHP side, where rox_appointment_booking_flow_order_value() resolves the same
 * way.
 */

import { applyFilters } from "@wordpress/hooks";

/**
 * Whether the panel asks for the agent before the service.
 *
 * @param {string} [flowOrder] The surface's stored order key.
 * @return {boolean} False unless something owns the alternative order.
 */
export const isAgentBeforeService = (flowOrder) =>
	Boolean(
		applyFilters(
			"roxAppointmentBooking.flowAgentFirst",
			false,
			flowOrder || "service-first",
		),
	);

/**
 * Whether the panel drops the Category step on the surface's instruction.
 *
 * Only that instruction: the panel's own habit of skipping the step when there
 * is a single category to choose from is this plugin's behaviour and is decided
 * by its caller, not here.
 *
 * @param {boolean} [skipCategory] The surface's stored switch.
 * @return {boolean} False unless something owns the skip.
 */
export const isCategorySkipped = (skipCategory) =>
	Boolean(
		applyFilters(
			"roxAppointmentBooking.flowSkipCategory",
			false,
			Boolean(skipCategory),
		),
	);
