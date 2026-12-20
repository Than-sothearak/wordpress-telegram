import { menuFitsIn } from './menu-fits'

const rect = (left, right) => ({ left, right, width: right - left })

describe('menuFitsIn', () => {
	const parent = rect(100, 600)

	test('fits inside the parent with no neighbours', () => {
		expect(
			menuFitsIn({ menu: rect(200, 500), parent, neighbours: [] })
		).toBe(true)
	})

	test('fits when touching the parent edges', () => {
		expect(
			menuFitsIn({ menu: rect(100, 600), parent, neighbours: [] })
		).toBe(true)

		expect(
			menuFitsIn({ menu: rect(99.6, 600.4), parent, neighbours: [] })
		).toBe(true)
	})

	test('overflows past the parent edges', () => {
		expect(
			menuFitsIn({ menu: rect(200, 601), parent, neighbours: [] })
		).toBe(false)

		expect(
			menuFitsIn({ menu: rect(99, 500), parent, neighbours: [] })
		).toBe(false)
	})

	test('fits when a neighbour only touches the menu', () => {
		expect(
			menuFitsIn({
				menu: rect(200, 500),
				parent,
				neighbours: [rect(500, 560), rect(120, 200)]
			})
		).toBe(true)
	})

	test('overflows into a neighbour on either side', () => {
		expect(
			menuFitsIn({
				menu: rect(200, 500),
				parent,
				neighbours: [rect(480, 560)]
			})
		).toBe(false)

		expect(
			menuFitsIn({
				menu: rect(200, 500),
				parent,
				neighbours: [rect(120, 210)]
			})
		).toBe(false)
	})

	test('overflows when a neighbour sits inside the menu', () => {
		expect(
			menuFitsIn({
				menu: rect(200, 500),
				parent,
				neighbours: [rect(300, 340)]
			})
		).toBe(false)
	})

	test('overflows when a neighbour covers the whole menu', () => {
		expect(
			menuFitsIn({
				menu: rect(200, 500),
				parent,
				neighbours: [rect(150, 550)]
			})
		).toBe(false)
	})

	test('ignores hidden neighbours', () => {
		expect(
			menuFitsIn({
				menu: rect(200, 500),
				parent,
				neighbours: [{ left: 300, right: 300, width: 0 }]
			})
		).toBe(true)
	})
})
