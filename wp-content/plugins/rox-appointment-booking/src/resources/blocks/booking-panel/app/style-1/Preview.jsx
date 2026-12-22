/**
 * Style 1's editor preview.
 *
 * The booking panel's first step (selection sidebar + its cards), rendered
 * live from the real frontend components so the canvas matches the published
 * page. Only the on-page layout is drawn here: in popup mode the shell shows the
 * shared trigger preview instead, and the interactive panel itself is mounted on
 * the public side by BookingPanelBlock::renderBlock().
 */

import { useRef } from "@wordpress/element";
import { Spinner } from "@wordpress/components";
import { __ } from "@wordpress/i18n";

import SelectionSidebar from "../../../../components/BookingService/SelectionSidebar.jsx";
import CategoryCards from "../../../../components/BookingService/CategoryCards.jsx";
import Employees from "../../../../components/BookingService/Employees.jsx";
import Location from "../../../../components/BookingService/Location.jsx";
import NavButtonsPreview from "../../../shared/NavButtonsPreview.jsx";
import { navButtonVars } from "../../../../lib/navButtonVars.js";
import {
	isAgentBeforeService,
	isCategorySkipped,
} from "../../../../lib/bookingFlow.js";

import { selectedFontFor, useWebFont } from "../common/font.js";

// Reuse the real frontend look so the editor preview matches the first step
// rendered on the published page.
import "../../../../components/BookingService/bookingstyle.scss";

const Style1Preview = ({ attributes, availability }) => {
	const {
		hideNavigation,
		hideInfo,
		showBackground,
		backgroundColor,
		accentColor,
		fontFamily,
		categoryIds,
		flowOrder = "service-first",
		skipCategory: skipCategoryAttr = false,
	} = attributes;

	const { structure, categories, agents, services, locations, loading } =
		availability;

	// Read through the shared helpers, as the live panel does, so the canvas
	// draws the step the visitor would really land on: neither order is one
	// this plugin owns, so without an add-on answering both are no and the
	// preview opens on Category, whatever a surface stored.
	const agentBeforeService = isAgentBeforeService(flowOrder);
	const skipCategory = isCategorySkipped(skipCategoryAttr);
	// Location leads only when the visitor would really be asked: the panel
	// auto-selects a lone location and drops the step, so previewing it there
	// would promise a screen that never comes. Two or more is a real choice.
	const locationLeads = Boolean(structure?.location) && locations.length > 1;

	const chooseStep = !skipCategory
		? "Category"
		: agentBeforeService
		? "Agents"
		: "Services";

	const previewStep = locationLeads ? "Location" : chooseStep;

	// Each step names itself rather than reusing the structure endpoint's title.
	// That title describes whichever step the live panel opens on, so on a site
	// with one location it says "Location Selection" while this canvas draws
	// categories — the step the visitor really lands on once the lone location
	// is auto-selected.
	const stepCopy = {
		Location: {
			title: __("Location Selection", "rox-appointment-booking"),
			subTitle: __(
				"Select the location where you'd like to book your appointment.",
				"rox-appointment-booking",
			),
		},
		Category: {
			title: __("Category Selection", "rox-appointment-booking"),
			subTitle: __(
				"Select the category you'd like to book your appointment for.",
				"rox-appointment-booking",
			),
		},
		Agents: {
			title: __("Agent Selection", "rox-appointment-booking"),
			subTitle: __(
				"Select the agent you'd like to book your appointment with.",
				"rox-appointment-booking",
			),
		},
		Services: {
			title: __("Service Selection", "rox-appointment-booking"),
			subTitle: __(
				"Select the service you'd like to book your appointment for.",
				"rox-appointment-booking",
			),
		},
	};

	const previewSidebar = { ...structure, ...stepCopy[previewStep] };

	// The preview node, used to reach the document the editor canvas renders
	// in — an iframe of its own, whose <head> is where a web font must land.
	const previewRef = useRef(null);
	const selectedFont = selectedFontFor(fontFamily);

	useWebFont(previewRef, selectedFont);

	// What the preview's category step will actually offer. Ids left over from a
	// deleted category resolve to nothing, and an empty result means the panel
	// falls back to showing everything — mirrored here so the preview matches.
	const previewCategories = (() => {
		if (!categoryIds?.length) return categories;
		const picked = categories.filter((category) =>
			categoryIds.includes(category.id),
		);
		return picked.length > 0 ? picked : categories;
	})();

	return (
		/* Static preview: clicks are disabled so the editor stays inert. */
		<div
			ref={previewRef}
			className={`service-layout-outer rox-booking-panel-preview${
				showBackground ? "" : " no-background"
			}`}
			style={{
				pointerEvents: "none",
				...(showBackground && backgroundColor
					? { backgroundColor }
					: {}),
				// Read by every font-family rule in the panel stylesheet,
				// which falls back to Heebo when it is unset.
				...(selectedFont?.stack
					? { "--rox-font-family": selectedFont.stack }
					: {}),
				// The accent every other panel colour is derived from.
				// PHP sets it on the mount node for the published page;
				// the preview root stands in for that here.
				...(accentColor ? { "--rox-accent": accentColor } : {}),
				// The Back / Next styling. On the published page PHP sets
				// these on the mount node; here the preview root stands in
				// for it, and the panel stylesheet reads them the same way.
				...navButtonVars(attributes),
			}}
		>
			<div className="service-layout">
				{!hideNavigation && (
					<div className="service-sidebar selection-step">
						{structure ? (
							<SelectionSidebar sidebarDetails={previewSidebar} />
						) : null}
					</div>
				)}

				<div className="main with-navigation">
					<div className="main-content">
						{loading ? (
							<div className="rox-booking-panel-preview__loading">
								<Spinner />
							</div>
						) : previewStep === "Location" ? (
							/* Two or more locations: the published panel opens
							   here, so the canvas draws the same grid. Location
							   needs no booking store either. */
							<Location
								locations={locations}
								onLocationSelect={() => {}}
								selectedLocationId={null}
								onRefresh={() => {}}
								onContactSupport={() => {}}
							/>
						) : previewStep === "Category" ? (
							<CategoryCards
								categories={previewCategories}
								onCategorySelect={() => {}}
								selectedCategoryId={null}
							/>
						) : previewStep === "Agents" ? (
							/* Agent-first opens here, so the canvas draws the
							   real agent list exactly as the published panel
							   does. Employees needs no booking store, so it
							   renders standalone in the editor. */
							<Employees
								employeeList={agents}
								onEmployeeSelect={() => {}}
								selectedEmployee={null}
								onViewDetails={() => {}}
								onChangeService={() => {}}
								onRefresh={() => {}}
							/>
						) : (
							/* Skip-category opens on every service at once. The
							   panel's own AvailableServices reads the booking
							   store for its currency, which the editor has no
							   instance of, so the same card markup is drawn
							   here against the plain list instead. */
							<div className="main-content-container">
								<span className="main-page-header-title">
									{__("Available Services", "rox-appointment-booking")}
								</span>
								<div className="services-grid">
									{services.map((service) => (
										<div
											className="base-card service-card"
											key={service.id}
										>
											<div className="service-info">
												<span className="service-icon">
													{service.iconPath ? (
														<img
															src={service.iconPath}
															alt={service.name}
															width={18}
															height={16}
														/>
													) : null}
												</span>
												<span className="service-title">
													{service.name}
												</span>
											</div>
										</div>
									))}
								</div>
							</div>
						)}
					</div>

					{/* Shown on every step that has somewhere to go back to, so
					    the two style panels have something to preview. */}
					<NavButtonsPreview />
				</div>

				{!hideInfo && <div className="right-sidebar-content" />}
			</div>
		</div>
	);
};

export default Style1Preview;
