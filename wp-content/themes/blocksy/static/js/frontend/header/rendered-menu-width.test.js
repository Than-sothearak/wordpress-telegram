import { getRenderedMenuWidth } from './rendered-menu-width'

describe('getRenderedMenuWidth', () => {
	const itemsWidth = [100, 120, 80]

	test('full width before the menu was mounted', () => {
		expect(
			getRenderedMenuWidth({
				itemsWidth,
				moreItemWidth: 70,
				renderedFitCount: null
			})
		).toBe(300)
	})

	test('full width when every item fits', () => {
		expect(
			getRenderedMenuWidth({
				itemsWidth,
				moreItemWidth: 70,
				renderedFitCount: 3
			})
		).toBe(300)
	})

	test('fitting items plus More when some items moved into More', () => {
		expect(
			getRenderedMenuWidth({
				itemsWidth,
				moreItemWidth: 70,
				renderedFitCount: 1
			})
		).toBe(170)
	})

	test('only More when nothing fits', () => {
		expect(
			getRenderedMenuWidth({
				itemsWidth,
				moreItemWidth: 70,
				renderedFitCount: 0
			})
		).toBe(70)
	})
})
