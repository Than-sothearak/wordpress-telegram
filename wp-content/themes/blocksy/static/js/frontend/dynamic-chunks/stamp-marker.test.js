import {
	hashString,
	getCookieValues,
	getStampMarker,
	isStampMarkerKnown,
	readStampMarker
} from './stamp-marker'

const stamp = {
	key: 'blocksy:cache-sync:3fa91c:seen',
	value: 'adada4',
	idle: true,
	cookies: ['wish', 'compare'],
	events: []
}

describe('hashString', () => {
	test('returns the same output for the same input', () => {
		expect(hashString('12,34|56')).toBe(hashString('12,34|56'))
	})

	test('returns different outputs for different inputs', () => {
		expect(hashString('12,34|56')).not.toBe(hashString('12,34|57'))
	})

	test('returns a non-empty base 36 string', () => {
		expect(hashString('')).toMatch(/^[0-9a-z]+$/)
		expect(hashString('12,34|56')).toMatch(/^[0-9a-z]+$/)
	})
})

describe('getCookieValues', () => {
	test('reads the listed cookies in the order of the names', () => {
		expect(
			getCookieValues({
				cookie: 'a=1; b=x=y; c=',
				names: ['b', 'missing', 'a', 'c']
			})
		).toEqual(['x=y', '', '1', ''])
	})

	test('returns empty values for an empty cookie string', () => {
		expect(getCookieValues({ cookie: '', names: ['a', 'b'] })).toEqual([
			'',
			''
		])
	})
})

describe('getStampMarker', () => {
	test('combines the stamp value with a hash of the cookie values', () => {
		expect(
			getStampMarker({ stamp, cookie: 'wish=12; other=1; compare=34' })
		).toBe('adada4:' + hashString('12|34'))
	})

	test('changes when a listed cookie changes', () => {
		expect(
			getStampMarker({ stamp, cookie: 'wish=12; compare=34' })
		).not.toBe(getStampMarker({ stamp, cookie: 'wish=12; compare=35' }))
	})

	test('does not change when an unlisted cookie changes', () => {
		expect(
			getStampMarker({ stamp, cookie: 'wish=12; other=1; compare=34' })
		).toBe(
			getStampMarker({ stamp, cookie: 'wish=12; other=2; compare=34' })
		)
	})
})

describe('isStampMarkerKnown', () => {
	const cookie = 'wish=12'
	const marker = getStampMarker({ stamp, cookie })

	test('is known when the stored marker equals the page marker', () => {
		expect(
			isStampMarkerKnown({ stamp, marker, storedMarker: marker, cookie })
		).toBe(true)

		expect(
			isStampMarkerKnown({
				stamp: { ...stamp, idle: false },
				marker,
				storedMarker: marker,
				cookie
			})
		).toBe(true)
	})

	test('is not known when another marker is stored', () => {
		expect(
			isStampMarkerKnown({
				stamp,
				marker,
				storedMarker: 'adada4:other',
				cookie
			})
		).toBe(false)
	})

	test('is not known when an empty marker is stored', () => {
		expect(
			isStampMarkerKnown({ stamp, marker, storedMarker: '', cookie })
		).toBe(false)

		expect(
			isStampMarkerKnown({
				stamp,
				marker: getStampMarker({ stamp, cookie: '' }),
				storedMarker: '',
				cookie: ''
			})
		).toBe(false)
	})

	test('is not known when nothing is stored and the stamp is not idle', () => {
		expect(
			isStampMarkerKnown({
				stamp: { ...stamp, idle: false },
				marker: getStampMarker({ stamp, cookie: '' }),
				storedMarker: null,
				cookie: ''
			})
		).toBe(false)
	})

	test('is not known when nothing is stored and a cookie has a value', () => {
		expect(
			isStampMarkerKnown({ stamp, marker, storedMarker: null, cookie })
		).toBe(false)
	})

	test('is known when nothing is stored and no cookie has a value', () => {
		expect(
			isStampMarkerKnown({
				stamp,
				marker: getStampMarker({ stamp, cookie: 'wish=; other=1' }),
				storedMarker: null,
				cookie: 'wish=; other=1'
			})
		).toBe(true)
	})
})

describe('readStampMarker', () => {
	test('returns null when localStorage does not exist', () => {
		expect(readStampMarker(stamp.key)).toBe(null)
	})
})
