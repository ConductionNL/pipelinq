/**
 * Shared locale-aware formatting utilities for Pipelinq.
 *
 * Detects the user's Nextcloud locale and provides consistent
 * currency, date, and number formatting across all components.
 */

import { reportingCurrency } from './reportingCurrency.js'

/**
 * Get the user's Nextcloud locale, falling back to 'nl-NL'.
 *
 * @return {string} BCP 47 locale tag (e.g., 'nl-NL', 'en-US')
 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-services/tasks.md#task-27
 */
export function getUserLocale() {
	const locale = ncLocale()
	if (locale && locale.length === 2) {
		return locale
	}
	if (locale) {
		return locale.replace('_', '-')
	}
	return 'nl-NL'
}

/**
 * What OC.getLocale() answers, or '' when OC is missing or throws.
 *
 * @return {string} The Nextcloud locale, e.g. 'nl' or 'en_GB'
 */
function ncLocale() {
	try {
		return (typeof OC !== 'undefined' && OC.getLocale && OC.getLocale()) || ''
	} catch {
		return ''
	}
}

/**
 * Format a numeric value as currency using the user's locale.
 *
 * Without a currency it uses the reporting currency chosen in setup.
 *
 * @param {number|string} value The numeric value to format
 * @param {string} [currency] The currency code (defaults to the reporting currency)
 * @return {string} Formatted currency string (e.g., "EUR 12.500,50" or "USD 12,500.50")
 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-services/tasks.md#task-23
 * @spec openspec/specs/commercial-dashboard/spec.md
 */
export function formatCurrency(value, currency = reportingCurrency()) {
	if (value === null || value === undefined || value === '') return currency + ' 0'
	const num = Number(value)
	if (isNaN(num)) return currency + ' 0'

	const locale = getUserLocale()
	const formatted = num.toLocaleString(locale, {
		minimumFractionDigits: 0,
		maximumFractionDigits: 2,
	})
	return currency + ' ' + formatted
}

/**
 * An amount with its currency sign in the user's language: "€ 6.500" in
 * Dutch, "€6,500" in English. A widget line reads as the boards draw money;
 * `formatCurrency` keeps the code ("EUR 6.500") for tables and exports.
 *
 * @param {number|string|null|undefined} value The amount.
 * @param {string} [currency] The currency code (defaults to the reporting currency).
 * @return {string} The amount, or '' when there is none.
 * @spec openspec/specs/dashboard-widgets/spec.md
 */
export function formatMoney(value, currency = reportingCurrency()) {
	if (value === null || value === undefined || value === '') return ''
	const num = Number(value)
	if (isNaN(num)) return ''
	try {
		return new Intl.NumberFormat(getUserLocale(), {
			style: 'currency',
			currency,
			maximumFractionDigits: 0,
		}).format(num)
	} catch {
		return formatCurrency(num, currency)
	}
}

/**
 * Format a number using the user's locale (no currency prefix).
 *
 * @param {number|string} value The numeric value to format
 * @return {string} Formatted number string
 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-services/tasks.md#task-26
 */
export function formatNumber(value) {
	if (value === null || value === undefined || value === '') return '0'
	const num = Number(value)
	if (isNaN(num)) return '0'
	return num.toLocaleString(getUserLocale())
}

/**
 * Format a date string using the user's locale.
 *
 * @param {string} dateStr ISO date string
 * @param {object} [options] Intl.DateTimeFormat options
 * @return {string} Formatted date string
 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-services/tasks.md#task-24
 */
export function formatDate(dateStr, options = { month: 'short', day: 'numeric' }) {
	if (!dateStr) return ''
	try {
		return new Date(dateStr).toLocaleDateString(getUserLocale(), options)
	} catch {
		return dateStr
	}
}

/**
 * Format a date string with year using the user's locale.
 *
 * @param {string} dateStr ISO date string
 * @return {string} Formatted date string with year
 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-services/tasks.md#task-25
 */
export function formatDateFull(dateStr) {
	return formatDate(dateStr, { month: 'short', day: 'numeric', year: 'numeric' })
}

/**
 * A stored moment as the browser's local date and time: a dash when there is
 * none, and the stored text itself when it is not a date.
 *
 * @param {string|null} value The stored moment.
 * @return {string} The date and time, the stored text, or '—'.
 * @spec openspec/changes/archive/2026-07-06-outbound-messaging-provider-wiring/tasks.md#task-4.1
 */
export function formatLocalTimestamp(value) {
	if (!value) {
		return '—'
	}
	const parsed = new Date(value)
	if (Number.isNaN(parsed.getTime())) {
		return value
	}
	return parsed.toLocaleString()
}

/**
 * Parse a stored date string (ISO or YYYY-MM-DD) into a local Date for
 * NcDateTimePickerNative's `value` prop. Builds the Date from local parts so
 * the day doesn't shift across timezones (unlike `new Date('YYYY-MM-DD')`,
 * which parses as UTC midnight).
 *
 * @param {string|null} dateStr Stored date string, or empty/null.
 * @return {Date|null} Local Date, or null when empty/invalid.
 */
export function toDateObject(dateStr) {
	if (!dateStr) return null
	const [y, m, d] = String(dateStr).slice(0, 10).split('-').map(Number)
	if (!y || !m || !d) return null
	return new Date(y, m - 1, d)
}

/**
 * Format a Date from NcDateTimePickerNative back to a YYYY-MM-DD string for
 * storage, using local date parts so the day matches what the user picked.
 *
 * @param {Date|null} date Date from the picker, or null.
 * @return {string|null} YYYY-MM-DD string, or null when empty/invalid.
 */
export function toDateInputString(date) {
	if (!(date instanceof Date) || isNaN(date.getTime())) return null
	const y = date.getFullYear()
	const m = String(date.getMonth() + 1).padStart(2, '0')
	const d = String(date.getDate()).padStart(2, '0')
	return `${y}-${m}-${d}`
}
