/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * What the Nextcloud Dashboard's "My requests" and "Open tasks" widgets
 * share: they read the same source as My work (GET /api/worklist/items, one
 * lens, by deadline), and say how each deadline stands in words, as board
 * PqDashboardWidgets draws it ("due today", "1 day left", "1 hour overdue",
 * "today 16:00").
 *
 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
 */

import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { formatDate, getUserLocale } from '../../services/localeUtils.js'

/** How many rows a widget shows; the line at the bottom opens the rest. */
export const WIDGET_ROWS = 5

const DAY_MS = 86400000
const HOUR_MS = 3600000

/**
 * The signed-in user's open work of one lens, by deadline (undated last),
 * from My work's own source.
 *
 * @param {string} lens `tickets` or `tasks`.
 * @return {Promise<Array<object>>} The work items (`kind`, `id`, `title`, `record`, `dueAt`, `clientName`).
 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
 */
export async function readWorklist(lens) {
	const response = await fetch(
		generateUrl('/apps/pipelinq/api/worklist/items')
			+ '?lens='
			+ encodeURIComponent(lens)
			+ '&sort=deadline',
		{
			headers: {
				'Content-Type': 'application/json',
				requesttoken: OC.requestToken,
				'OCS-APIREQUEST': 'true',
			},
		},
	)
	if (!response.ok) throw new Error('Failed to fetch worklist')
	const data = await response.json()
	return Array.isArray(data?.items) ? data.items : []
}

/**
 * @param {(string|null|undefined)} value A stored date or date-time.
 * @return {(Date|null)} The date, or null when there is none or it does not parse.
 */
function readDate(value) {
	if (typeof value !== 'string' || value.trim() === '') return null
	const date = new Date(value)
	return Number.isNaN(date.getTime()) ? null : date
}

/**
 * @param {Date} date A moment.
 * @return {number} Midnight of its day, local time.
 */
function dayOf(date) {
	return new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime()
}

/**
 * @param {string} value A stored deadline.
 * @return {boolean} True when it names a day without a time.
 */
function isDateOnly(value) {
	return /^\d{4}-\d{2}-\d{2}$/.test(value.trim())
}

/**
 * How a request's deadline stands, in days: overdue, today or still to go.
 *
 * @param {(string|null)} dueAt The request's deadline.
 * @param {Date} [now] Now.
 * @return {string} The words, or '' without a deadline.
 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
 */
export function requestDueText(dueAt, now = new Date()) {
	const due = readDate(dueAt)
	if (due === null) return ''
	const days = Math.round((dayOf(due) - dayOf(now)) / DAY_MS)
	if (days < 0) {
		return n('pipelinq', '%n day overdue', '%n days overdue', -days)
	}
	if (days === 0) {
		return t('pipelinq', 'due today')
	}
	return n('pipelinq', '%n day left', '%n days left', days)
}

/**
 * How a task's deadline stands: hours or days overdue, today at its time,
 * or its date.
 *
 * @param {(string|null)} dueAt The task's deadline.
 * @param {Date} [now] Now.
 * @return {string} The words, or '' without a deadline.
 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
 */
export function taskDueText(dueAt, now = new Date()) {
	const due = readDate(dueAt)
	if (due === null) return ''
	const days = Math.round((dayOf(due) - dayOf(now)) / DAY_MS)
	if (isDateOnly(dueAt)) {
		return dateOnlyDueText(dueAt, days)
	}
	const late = now.getTime() - due.getTime()
	if (late > 0) {
		return overdueText(late)
	}
	if (days === 0) {
		const time = due.toLocaleTimeString(getUserLocale(), {
			hour: '2-digit',
			minute: '2-digit',
		})
		return t('pipelinq', 'today {time}', { time })
	}
	return formatDate(dueAt)
}

/**
 * A deadline of a whole day is due until that day ends.
 *
 * @param {string} dueAt The stored day.
 * @param {number} days Days from today to the deadline; negative is overdue.
 * @return {string} The words.
 */
function dateOnlyDueText(dueAt, days) {
	if (days < 0) {
		return n('pipelinq', '%n day overdue', '%n days overdue', -days)
	}
	return days === 0 ? t('pipelinq', 'today') : formatDate(dueAt)
}

/**
 * How late a timed deadline is: hours up to a day, then days.
 *
 * @param {number} late Milliseconds past the deadline; above 0.
 * @return {string} The words.
 */
function overdueText(late) {
	if (late < DAY_MS) {
		return n(
			'pipelinq',
			'%n hour overdue',
			'%n hours overdue',
			Math.max(1, Math.floor(late / HOUR_MS)),
		)
	}
	return n(
		'pipelinq',
		'%n day overdue',
		'%n days overdue',
		Math.floor(late / DAY_MS),
	)
}
