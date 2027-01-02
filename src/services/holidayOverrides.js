// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The own closing days in `sla_tenant_holiday_overrides`: a JSON object of
 * calendar name -> [{date, name}]. Days under ALL_CALENDARS are skipped by
 * every holiday calendar except `none` (HolidayCalendarService). Other keys
 * are kept as they are.
 *
 * Imports nothing, so it runs in the node test environment.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
 */

/** The app-config key. */
export const OVERRIDES_KEY = 'sla_tenant_holiday_overrides'

/** The app-config key of the instance's default calendar. */
export const DEFAULT_CALENDAR_KEY = 'sla_default_holiday_calendar'

/** The override key every calendar reads. */
export const ALL_CALENDARS = '*'

/**
 * Read the stored overrides; anything but a JSON object reads as none.
 *
 * @param {(string|null|undefined)} raw The stored value.
 * @return {object} Calendar name -> entries.
 */
export function parseOverrides(raw) {
	if (typeof raw !== 'string' || raw.trim() === '') return {}
	try {
		const parsed = JSON.parse(raw)
		return parsed && typeof parsed === 'object' && !Array.isArray(parsed)
			? parsed
			: {}
	} catch {
		return {}
	}
}

/**
 * The overrides with an own closing day added (a day already there is not repeated).
 *
 * @param {(string|null|undefined)} raw The stored value.
 * @param {{date: string, name: string}} day The day, date as YYYY-MM-DD.
 * @return {string} The value to store.
 */
export function addOwnDay(raw, day) {
	const overrides = parseOverrides(raw)
	const own = Array.isArray(overrides[ALL_CALENDARS])
		? overrides[ALL_CALENDARS]
		: []
	const entry = { date: day.date, name: day.name.trim() }
	if (!own.some((e) => e.date === entry.date && e.name === entry.name)) {
		own.push(entry)
	}
	own.sort((a, b) => String(a.date).localeCompare(String(b.date)))
	return JSON.stringify({ ...overrides, [ALL_CALENDARS]: own })
}

/**
 * The overrides without an own closing day.
 *
 * @param {(string|null|undefined)} raw The stored value.
 * @param {{date: string, name: string}} day The day as the list shows it.
 * @return {string} The value to store.
 */
export function removeOwnDay(raw, day) {
	const overrides = parseOverrides(raw)
	const own = (
		Array.isArray(overrides[ALL_CALENDARS]) ? overrides[ALL_CALENDARS] : []
	).filter(
		(e) => !(sameDay(e.date, day.date) && (e.name || '') === (day.name || '')),
	)
	return JSON.stringify({ ...overrides, [ALL_CALENDARS]: own })
}

/**
 * Whether a stored date (YYYY-MM-DD or a yearly MM-DD) is the listed day.
 *
 * @param {string} stored The stored date.
 * @param {string} listed The listed YYYY-MM-DD.
 * @return {boolean}
 */
function sameDay(stored, listed) {
	const value = String(stored || '')
	return value.length === 5 ? listed.endsWith('-' + value) : value === listed
}

/**
 * A Date picked in the browser as YYYY-MM-DD in local time.
 *
 * @param {Date} date The picked date.
 * @return {string}
 */
export function isoDay(date) {
	const pad = (n) => String(n).padStart(2, '0')
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}
