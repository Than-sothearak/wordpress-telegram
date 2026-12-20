export const isSameOrigin = (url) =>
	new URL(url, location.href).origin === location.origin
