import ctEvents from 'ct-events'
import { getCurrentScreen } from '../helpers/current-screen'
import { menuFitsIn } from '../header/menu-fits'

const loadMenuEntry = () => import('../header/menu')

const onlyWithSubmenus = (menu) =>
	menu.querySelector('.menu-item-has-children') ||
	menu.querySelector('.page_item_has_children')

let isResponsiveMenuRequested = false
let resizeObserver = null

const observedElements = new WeakSet()

const observeMenuLayout = (menus) => {
	if (!resizeObserver) {
		resizeObserver = new ResizeObserver(() => {
			ctEvents.trigger('ct:header:responsive-menu:refresh')
		})
	}

	menus
		.map((menu) => [
			menu.closest('[class*="ct-container"]'),
			...menu
				.closest('[data-row]')
				.querySelectorAll('[data-items] > [data-id]')
		])
		.flat()
		.filter((el) => el && !observedElements.has(el))
		.filter((el) => !el.dataset.id || el.dataset.id.indexOf('menu') === -1)
		.map((el) => {
			observedElements.add(el)
			resizeObserver.observe(el)
		})
}

const menuFits = (menu) => {
	const root = [...menu.children].find((el) => !el.matches('link, style'))

	if (!root) {
		return true
	}

	const items = [...root.children]
		.map((item) => item.getBoundingClientRect())
		.filter((rect) => rect.width > 0)

	if (items.length === 0) {
		return true
	}

	const first = items[0]
	const last = items[items.length - 1]

	return menuFitsIn({
		menu: {
			left: Math.min(first.left, last.left),
			right: Math.max(first.right, last.right)
		},
		parent: menu.parentElement.getBoundingClientRect(),
		neighbours: [
			...menu
				.closest('[data-row]')
				.querySelectorAll('[data-items] > [data-id]')
		]
			.filter((el) => el !== menu)
			.map((el) => el.getBoundingClientRect())
	})
}

export const menuEntryPoints = [
	{
		els: () =>
			[
				...document.querySelectorAll(
					'header [data-device="desktop"] [data-id*="menu"] > .menu'
				),
				...document.querySelectorAll('.ct-header-account > ul')
			].filter((menu) => onlyWithSubmenus(menu)),
		load: () => import('../header/sub-menu-open-logic'),
		events: ['ct:header:refresh-menu-submenus']
	},

	{
		els: () => [
			...document.querySelectorAll(
				'header [data-device="desktop"] [data-id^="menu"][data-responsive]'
			)
		],
		load: () => {
			isResponsiveMenuRequested = true

			return import('../header/responsive-desktop-menu')
		},
		events: ['ct:header:responsive-menu:refresh'],
		condition: ({ allEls }) => {
			observeMenuLayout(allEls)

			if (isResponsiveMenuRequested) {
				return true
			}

			if (getCurrentScreen() !== 'desktop') {
				return false
			}

			const overflowing = allEls.filter((menu) => !menuFits(menu))

			allEls
				.filter((menu) => !overflowing.includes(menu))
				.map((menu) => {
					menu.dataset.responsive = 'yes'
				})

			return overflowing.length > 0
		}
	}
]
