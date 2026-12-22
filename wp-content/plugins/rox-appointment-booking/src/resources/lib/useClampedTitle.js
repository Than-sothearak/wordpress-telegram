/**
 * Full-name tooltip for a clamped card title.
 *
 * The card titles are clamped to two lines, so a long service name still ends
 * in an ellipsis and the visitor cannot read what they are picking. The native
 * `title` attribute does answer that, but it waits about a second before it
 * appears, paints in the OS's own style rather than the panel's, and never
 * shows on a touch device at all.
 *
 * Two things here are deliberate:
 *
 * - The tooltip is marked only when the name is REALLY cut off. A title that
 *   fits needs no tooltip, and showing one anyway puts a box over the card for
 *   every name on the grid.
 * - It renders into a fixed-position layer on <body>, not inside the card. The
 *   card grids are `row-capped-grid`, which is `overflow-y: auto`, so anything
 *   absolutely positioned within a card is clipped at the grid's edge — which
 *   is exactly where a tooltip on the last visible row needs to go.
 */

import {
	useCallback,
	useEffect,
	useRef,
	useState,
} from "@wordpress/element";
import { createPortal } from "react-dom";

/**
 * Is this element's text actually clipped?
 *
 * `scrollHeight > clientHeight` is the test for a multi-line clamp and
 * `scrollWidth > clientWidth` for a single-line ellipsis; the 1px allowance
 * absorbs the sub-pixel rounding that otherwise reports a perfectly fitting
 * title as overflowing at fractional zoom levels.
 *
 * @param {HTMLElement|null} el Element to measure.
 * @return {boolean} Whether the text is cut off.
 */
const isClamped = (el) =>
	!!el &&
	(el.scrollHeight - el.clientHeight > 1 ||
		el.scrollWidth - el.clientWidth > 1);

/**
 * Where the tooltip should sit for a given anchor.
 *
 * Above the element by default, flipped below when there is not room above, so
 * a card on the first row does not have its tooltip run off the top of the
 * viewport. Horizontally centred on the anchor and then clamped into the
 * viewport, which is what keeps a card at either edge of the grid readable.
 *
 * @param {DOMRect} rect Anchor's bounding box.
 * @return {{left:number, top:number, placement:string}} Fixed-position coords.
 */
const positionFor = (rect) => {
	const GAP = 8;
	const MARGIN = 8;
	// The tooltip's own box is not measured before it paints, so the clamp uses
	// its max width. A narrower tooltip then sits a little inside the margin,
	// which is harmless; the alternative is a frame of flicker while it is
	// measured and moved.
	const MAX_WIDTH = 280;

	const viewportW = window.innerWidth;
	const half = Math.min(MAX_WIDTH, viewportW - MARGIN * 2) / 2;
	const centre = rect.left + rect.width / 2;

	const above = rect.top > 96;

	return {
		left: Math.min(
			Math.max(centre, MARGIN + half),
			viewportW - MARGIN - half,
		),
		top: above ? rect.top - GAP : rect.bottom + GAP,
		placement: above ? "above" : "below",
	};
};

/**
 * Drives the tooltip for one clamped title.
 *
 * @param {string} text The full, unclamped text.
 * @return {{titleProps: Object, tooltip: Object|null}} Props to spread onto the
 *     element holding the clamped text, and the tooltip to render.
 */
export const useClampedTitle = (text) => {
	const ref = useRef(null);
	const [clamped, setClamped] = useState(false);
	const [coords, setCoords] = useState(null);

	const measure = useCallback(() => {
		setClamped(isClamped(ref.current));
	}, []);

	useEffect(() => {
		measure();

		// The same name clamps at one width and fits at another, so the answer
		// is remeasured as the card resizes — a column count that changes with
		// the viewport, or a panel inside a resizing area.
		if (typeof ResizeObserver === "undefined" || !ref.current) {
			return undefined;
		}

		const observer = new ResizeObserver(measure);
		observer.observe(ref.current);
		return () => observer.disconnect();
	}, [measure, text]);

	const show = useCallback(() => {
		if (!clamped || !ref.current) return;
		setCoords(positionFor(ref.current.getBoundingClientRect()));
	}, [clamped]);

	const hide = useCallback(() => setCoords(null), []);

	// A tooltip pinned to the viewport goes stale the moment the page moves
	// under it, and the grids themselves scroll. Hide rather than chase: the
	// pointer has left the card the tooltip described.
	useEffect(() => {
		if (!coords) return undefined;

		window.addEventListener("scroll", hide, true);
		window.addEventListener("resize", hide);
		return () => {
			window.removeEventListener("scroll", hide, true);
			window.removeEventListener("resize", hide);
		};
	}, [coords, hide]);

	const titleProps = {
		ref,
		onMouseEnter: show,
		onMouseLeave: hide,
		// Keyboard reaches the tooltip too, but only while there is one to
		// reach — a focus stop on every title that fits would be noise.
		onFocus: show,
		onBlur: hide,
		tabIndex: clamped ? 0 : undefined,
	};

	const tooltip =
		coords && typeof document !== "undefined"
			? createPortal(
					<span
						className={`rox-title-tip rox-title-tip--${coords.placement}`}
						style={{ left: `${coords.left}px`, top: `${coords.top}px` }}
						role="tooltip"
					>
						{text}
					</span>,
					document.body,
			  )
			: null;

	return { titleProps, tooltip };
};
