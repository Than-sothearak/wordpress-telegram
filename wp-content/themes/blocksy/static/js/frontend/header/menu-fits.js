const EDGE_TOLERANCE = 0.5

export const menuFitsIn = ({ menu, parent, neighbours }) => {
	if (menu.left < parent.left - EDGE_TOLERANCE) {
		return false
	}

	if (menu.right > parent.right + EDGE_TOLERANCE) {
		return false
	}

	return !neighbours.some(
		(neighbour) =>
			neighbour.width > 0 &&
			neighbour.left < menu.right - EDGE_TOLERANCE &&
			neighbour.right > menu.left + EDGE_TOLERANCE
	)
}
