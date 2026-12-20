const sum = (widths) => widths.reduce((total, width) => total + width, 0)

export const getRenderedMenuWidth = ({
	itemsWidth,
	moreItemWidth,
	renderedFitCount
}) => {
	if (renderedFitCount === null || renderedFitCount >= itemsWidth.length) {
		return sum(itemsWidth)
	}

	return sum(itemsWidth.slice(0, renderedFitCount)) + moreItemWidth
}
