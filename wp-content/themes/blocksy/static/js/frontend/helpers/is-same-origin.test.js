/** @jest-environment jsdom */

import { isSameOrigin } from './is-same-origin'

describe('isSameOrigin', () => {
	it('accepts a URL on the same origin', () => {
		expect(isSameOrigin('http://localhost/blog/page/2/')).toBe(true)
	})

	it('accepts a relative path', () => {
		expect(isSameOrigin('/blog/page/2/')).toBe(true)
		expect(isSameOrigin('?paged=2')).toBe(true)
	})

	it('rejects another host', () => {
		expect(isSameOrigin('http://example.com/page/2/')).toBe(false)
		expect(isSameOrigin('//example.com/page/2/')).toBe(false)
	})

	it('rejects another port', () => {
		expect(isSameOrigin('http://localhost:8080/page/2/')).toBe(false)
	})

	it('rejects another scheme', () => {
		expect(isSameOrigin('https://localhost/page/2/')).toBe(false)
	})
})
