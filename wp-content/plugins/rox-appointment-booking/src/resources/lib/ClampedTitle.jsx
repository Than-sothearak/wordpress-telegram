/**
 * A card title that shows its full text in a tooltip when the card clamps it.
 *
 * A component rather than a bare hook because every call site is inside a
 * `.map()` over the cards, where a hook cannot be called. Each title renders
 * one of these and owns its own measurement and tooltip.
 *
 * See useClampedTitle.js for why the tooltip is portalled and when it shows,
 * and _title-tip.scss for how it is drawn.
 */

import { useClampedTitle } from "./useClampedTitle.js";

/**
 * @param {Object} props
 * @param {string} props.text      The full title text.
 * @param {string} [props.as]      Element to render; defaults to `span`.
 * @param {string} [props.className] Class for the title element.
 * @return {JSX.Element} The title, plus its tooltip when one is showing.
 */
const ClampedTitle = ({ text, as: Tag = "span", className }) => {
	const { titleProps, tooltip } = useClampedTitle(text);

	return (
		<>
			<Tag className={className} {...titleProps}>
				{text}
			</Tag>
			{tooltip}
		</>
	);
};

export default ClampedTitle;
