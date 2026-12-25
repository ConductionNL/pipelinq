/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mobile timer's optional location (time-entry-mobile-offline 2.4,
 * REQ-004). The switch is per device, because the browser's location
 * permission is: it lives in this browser's localStorage. When it is on and
 * the browser grants the position, the coordinates go into the capture's
 * note, which is the TimeManager entry's description; pipelinq adds no
 * schema field for them.
 *
 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.4
 */

const KEY = 'pipelinq-timer-location'

/**
 * This browser's localStorage, or null where there is none or it refuses.
 *
 * @return {Storage|null}
 */
function storage() {
	try {
		return typeof window !== 'undefined' && window.localStorage
			? window.localStorage
			: null
	} catch {
		return null
	}
}

/**
 * Whether the user switched the location on for this device.
 *
 * @return {boolean}
 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.4
 */
export function isLocationOn() {
	try {
		return storage()?.getItem(KEY) === 'on'
	} catch {
		return false
	}
}

/**
 * Switch the location on or off for this device.
 *
 * @param {boolean} on Whether to attach the location.
 * @return {boolean} Whether the choice was kept.
 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.4
 */
export function setLocationOn(on) {
	const store = storage()
	if (store === null) {
		return false
	}
	try {
		if (on) {
			store.setItem(KEY, 'on')
		} else {
			store.removeItem(KEY)
		}
		return true
	} catch {
		return false
	}
}

/**
 * The device's position, or null when there is no geolocation, the user
 * refuses it or it does not answer in time.
 *
 * @param {Geolocation|undefined} geo The geolocation API (default the browser's).
 * @return {Promise<{latitude: number, longitude: number}|null>}
 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.4
 */
export function locate(
	geo = typeof navigator !== 'undefined' ? navigator.geolocation : undefined,
) {
	if (!geo || typeof geo.getCurrentPosition !== 'function') {
		return Promise.resolve(null)
	}
	return new Promise((resolve) => {
		geo.getCurrentPosition(
			(position) =>
				resolve({
					latitude: position.coords.latitude,
					longitude: position.coords.longitude,
				}),
			() => resolve(null),
			{ enableHighAccuracy: false, timeout: 10000, maximumAge: 60000 },
		)
	})
}

/**
 * The note with the coordinates on a line of their own, five decimals (about a metre).
 *
 * @param {string} note What the user wrote.
 * @param {{latitude: number, longitude: number}|null} position The position, if any.
 * @param {string} label The translated word for the line, "Location".
 * @return {string}
 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.4
 */
export function noteWithLocation(note, position, label) {
	const text = (note || '').trim()
	if (!position) {
		return text
	}
	const line = `${label}: ${position.latitude.toFixed(5)}, ${position.longitude.toFixed(5)}`
	return text === '' ? line : `${text}\n${line}`
}
