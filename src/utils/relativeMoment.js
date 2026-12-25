/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import { getLanguage, translate as t } from '@nextcloud/l10n'

/**
 * A recent moment as the boards write it: "today 06:10", "yesterday 06:10",
 * else "6 dec 2026, 06:10" (board PqAdminMarketing "Laatste import: gisteren
 * 06:10"). An empty value reads '', a value that is not a date as stored.
 *
 * @param {unknown} value The moment, ISO.
 * @param {Date} [now] The reference moment (tests).
 * @return {string}
 *
 * @spec exclude date wording shared by the marketing boards, no behaviour of its own
 */
export function relativeMoment(value, now = new Date()) {
	if (value === null || value === undefined || value === '') {
		return ''
	}
	const date = new Date(String(value))
	if (Number.isNaN(date.getTime())) {
		return String(value)
	}
	const language = getLanguage() || undefined
	const time = date.toLocaleTimeString(language, {
		hour: '2-digit',
		minute: '2-digit',
	})
	const days = daysBetween(now, date)
	if (days === 0) {
		return t('pipelinq', 'today {time}', { time })
	}
	if (days === 1) {
		return t('pipelinq', 'yesterday {time}', { time })
	}
	return dateWithTime(date, language, time)
}

/**
 * Whole calendar days from `date` to `now`.
 *
 * @param {Date} now The reference moment.
 * @param {Date} date The moment to measure.
 * @return {number} The day count; 1 means yesterday.
 */
function daysBetween(now, date) {
	const startOf = (d) =>
		new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime()
	return Math.round((startOf(now) - startOf(date)) / 86400000)
}

/**
 * The long form: the date, then the time.
 *
 * @param {Date} date The moment.
 * @param {(string|undefined)} language The user's language.
 * @param {string} time The already formatted time.
 * @return {string} For example "5 Mar 2026, 10:15".
 */
function dateWithTime(date, language, time) {
	const day = date
		.toLocaleDateString(language, {
			day: 'numeric',
			month: 'short',
			year: 'numeric',
		})
		.replace('.', '')
	return day + ', ' + time
}
