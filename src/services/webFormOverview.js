// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
//
// What the Intake forms list shows next to each published form (board
// PqIntakeFormulier): its submits this month ("41 this month") and whether it
// needs a check ("Published, needs a check"). One read of
// GET /api/web-forms/overview serves every row; the cells read it from a
// reactive state, so they fill in when it arrives. The read is repeated when
// the list is drawn again after a minute.
//
// @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check

import { reactive } from 'vue'

/** How long one read serves the list, in milliseconds. */
export const MAX_AGE_MS = 60_000

/** The overview: per published form id, `{ submissionsThisMonth, needsCheck, findings }`. */
export const webFormOverviewState = reactive({
	forms: {},
	loaded: false,
	failed: false,
})

let readAt = 0
let pending = null

/**
 * Read the overview from the server.
 *
 * @return {Promise<object>} The forms by id.
 */
async function fetchOverview() {
	// Loaded on first use, so node-environment specs that import the cell
	// formatters do not load the browser-only clients.
	const [{ default: axios }, { generateUrl }] = await Promise.all([
		import('@nextcloud/axios'),
		import('@nextcloud/router'),
	])
	const { data } = await axios.get(generateUrl('/apps/pipelinq/api/web-forms/overview'))
	return data?.forms ?? {}
}

/**
 * Read the overview into the state; a failed read leaves the state as it was and marks it failed.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 * @param {() => Promise<object>} [fetcher] Reads the forms by id (the server by default).
 * @param {number} [now] The time of the read, in milliseconds.
 * @return {Promise<void>}
 */
export function loadWebFormOverview(fetcher = fetchOverview, now = Date.now()) {
	if (pending !== null) {
		return pending
	}
	readAt = now
	pending = Promise.resolve()
		.then(() => fetcher())
		.then((forms) => {
			webFormOverviewState.forms = (forms && typeof forms === 'object' && !Array.isArray(forms)) ? forms : {}
			webFormOverviewState.loaded = true
			webFormOverviewState.failed = false
		})
		.catch(() => {
			webFormOverviewState.failed = true
		})
		.finally(() => {
			pending = null
		})
	return pending
}

/**
 * One form's overview, or null while it is not known; asks for a read when there is none yet or it is old.
 *
 * The read starts outside the cell's render, so drawing a cell never changes
 * the state it is drawn from.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 * @param {string} id The webForm's id.
 * @param {number} [now] The current time, in milliseconds.
 * @return {{submissionsThisMonth: number, needsCheck: boolean}|null}
 */
export function webFormOverviewFor(id, now = Date.now()) {
	if (pending === null && (readAt === 0 || now - readAt > MAX_AGE_MS)) {
		readAt = now
		queueMicrotask(() => loadWebFormOverview(fetchOverview, now))
	}
	const forms = webFormOverviewState.forms
	return Object.hasOwn(forms, String(id)) ? forms[String(id)] : null
}

/**
 * Forget the read, so the next cell asks again (tests, and a list that must be fresh).
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 * @return {void}
 */
export function resetWebFormOverview() {
	readAt = 0
	pending = null
	webFormOverviewState.forms = {}
	webFormOverviewState.loaded = false
	webFormOverviewState.failed = false
}
