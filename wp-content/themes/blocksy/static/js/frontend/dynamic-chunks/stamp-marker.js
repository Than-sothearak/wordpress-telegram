export const hashString = (string) => {
	let hash = 5381

	for (let index = 0; index < string.length; index++) {
		hash = ((hash << 5) + hash + string.charCodeAt(index)) >>> 0
	}

	return hash.toString(36)
}

export const getCookieValues = ({ cookie, names }) => {
	const pairs = cookie.split('; ').map((pair) => {
		const separatorIndex = pair.indexOf('=')

		return [pair.slice(0, separatorIndex), pair.slice(separatorIndex + 1)]
	})

	return names.map((name) => {
		const pair = pairs.find(([pairName]) => pairName === name)

		if (!pair) {
			return ''
		}

		return pair[1]
	})
}

export const getStampMarker = ({ stamp, cookie }) =>
	stamp.value +
	':' +
	hashString(getCookieValues({ cookie, names: stamp.cookies }).join('|'))

export const isStampMarkerKnown = ({ stamp, marker, storedMarker, cookie }) => {
	if (storedMarker === marker) {
		return true
	}

	if (storedMarker !== null) {
		return false
	}

	if (!stamp.idle) {
		return false
	}

	return getCookieValues({ cookie, names: stamp.cookies }).every(
		(value) => value === ''
	)
}

export const readStampMarker = (key) => {
	try {
		return localStorage.getItem(key)
	} catch (error) {
		return null
	}
}
