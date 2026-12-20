// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Lead score helpers: the band a stored `qualificationScore` falls in, and
 * the criteria that explain it.
 *
 * The score itself is computed by OpenRegister on every save, from the
 * `x-openregister-calculations.qualificationScore` expression on the `lead`
 * schema, which pipelinq writes from the criteria an admin sets
 * (lib/Service/LeadScore/LeadScoreCriteria.php; the defaults ship in
 * lib/Settings/register.d). This module never replaces that number. It
 * mirrors the criteria so a person can see which ones added points;
 * tests/vitest/leadScore.spec.js evaluates the shipped expression and fails
 * when the two drift apart.
 *
 * Imports nothing, so it runs in the node test environment. Labels are
 * translated by the component that shows them.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-a-person-can-see-why-a-lead-has-its-score-req-lscore-003
 */

/** Lowest score in the high band. */
export const HIGH_FROM = 70

/** Lowest score in the medium band. */
export const MEDIUM_FROM = 40

/**
 * True when a value counts as set, the way the calculation's `ne null`
 * reads it: an absent property resolves to null.
 *
 * @param {(string|number|object|null|undefined)} value The property value.
 * @return {boolean}
 */
function isSet(value) {
	return value !== null && value !== undefined
}

/** Days ahead a close date may lie to count as soon. */
export const CLOSE_WITHIN_DAYS = 30

/** Characters a description must exceed to count. */
export const DESCRIPTION_LONGER_THAN = 100

/**
 * Whole days from now to a date, cut toward zero as OpenRegister's
 * `dateDiff` in days does; null when the date is not set or not a date.
 *
 * @param {(string|null|undefined)} date The date.
 * @param {number} now The current time in milliseconds.
 * @return {number|null}
 */
function daysUntil(date, now) {
	if (!isSet(date) || date === '') {
		return null
	}
	const time = new Date(date).getTime()
	return Number.isFinite(time) ? Math.trunc((time - now) / 86400000) : null
}

/**
 * Every criterion an admin can switch on, in the board's order (PqAdmin,
 * Leadbeheer > Scorecriteria), with its untranslated English label and the
 * test lib/Service/LeadScore/LeadScoreCriteria.php writes as JsonLogic.
 *
 * @type {Array<{id: string, label: string, test: function(object, object, number): boolean}>}
 */
export const CRITERION_DEFINITIONS = [
	{
		id: 'value',
		label: 'Value present',
		test: (l) => Number(l.value) > 0,
	},
	{
		id: 'largeValue',
		label: 'Value above the threshold',
		test: (l, set) =>
			isSet(l.value) && Number(l.value) > Number(set.valueThreshold),
	},
	{
		id: 'client',
		label: 'Client linked',
		test: (l) => isSet(l.client),
	},
	{
		id: 'source',
		label: 'Came in through a referral or partner',
		test: (l) => l.source === 'referral' || l.source === 'partner',
	},
	{
		id: 'closeDateSoon',
		label: 'Expected close date within 30 days',
		test: (l, set, now) => {
			const days = daysUntil(l.expectedCloseDate, now)
			return days !== null && days >= 0 && days <= CLOSE_WITHIN_DAYS
		},
	},
	{
		id: 'priority',
		label: 'Priority high or urgent',
		test: (l) => l.priority === 'high' || l.priority === 'urgent',
	},
	{
		id: 'longDescription',
		label: 'Description longer than 100 characters',
		test: (l) =>
			isSet(l.description)
			&& String(l.description).length > DESCRIPTION_LONGER_THAN,
	},
]

/**
 * The defaults, the board's: six of seven on, value threshold 25,000 euro,
 * qualified from 60. Mirrors LeadScoreCriteria::defaults().
 *
 * @return {{criteria: Array<{id: string, enabled: boolean, points: number}>, valueThreshold: number, qualifiedFrom: number}}
 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
export function defaultCriteriaSet() {
	const points = {
		value: 10,
		largeValue: 20,
		client: 15,
		source: 15,
		closeDateSoon: 10,
		priority: 10,
		longDescription: 5,
	}
	return {
		criteria: CRITERION_DEFINITIONS.map(({ id }) => ({
			id,
			enabled: id !== 'longDescription',
			points: points[id],
		})),
		valueThreshold: 25000,
		qualifiedFrom: 60,
	}
}

/**
 * The criteria set a stored value holds (the `lead_score_criteria` config,
 * as JSON text or an object), every known criterion once and in order; the
 * defaults when it is empty or not a set.
 *
 * @param {(string|object|null|undefined)} stored The stored set.
 * @return {{criteria: Array<{id: string, enabled: boolean, points: number}>, valueThreshold: number, qualifiedFrom: number}}
 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
export function criteriaSetFrom(stored) {
	const data = parseStoredSet(stored)
	const defaults = defaultCriteriaSet()
	if (!data || typeof data !== 'object' || !Array.isArray(data.criteria)) {
		return defaults
	}
	const given = Object.fromEntries(
		data.criteria
			.filter((c) => c && typeof c === 'object')
			.map((c) => [c.id, c]),
	)
	return {
		criteria: defaults.criteria.map((d) => ({
			id: d.id,
			enabled: booleanOr(given[d.id]?.enabled, d.enabled),
			points: Number.isInteger(given[d.id]?.points)
				? given[d.id].points
				: d.points,
		})),
		valueThreshold:
			Number.isFinite(Number(data.valueThreshold))
			&& data.valueThreshold !== null
				? Number(data.valueThreshold)
				: defaults.valueThreshold,
		qualifiedFrom: Number.isInteger(data.qualifiedFrom)
			? data.qualifiedFrom
			: defaults.qualifiedFrom,
	}
}

/**
 * Parse a stored criteria set that may still be JSON text.
 *
 * @param {(string|object|null|undefined)} stored The stored value.
 * @return {(object|null|undefined)} The parsed value, or null when the text is not JSON.
 */
function parseStoredSet(stored) {
	if (typeof stored !== 'string') {
		return stored
	}
	try {
		return JSON.parse(stored)
	} catch {
		return null
	}
}

/**
 * A boolean as given, otherwise the fallback.
 *
 * @param {(boolean|undefined|null|string|number)} value The stored value.
 * @param {boolean} fallback The default.
 * @return {boolean} The answer.
 */
function booleanOr(value, fallback) {
	return typeof value === 'boolean' ? value : fallback
}

/**
 * Whether a typed value is a whole number from 0 up to a maximum.
 *
 * @param {(string|number)} value The typed value.
 * @param {number} max The maximum.
 * @return {boolean}
 */
function isWholeUpTo(value, max) {
	const text = String(value ?? '').trim()
	return /^\d+$/.test(text) && Number(text) <= max
}

/**
 * The problems of a set as the admin page holds it (typed values as text):
 * the same refusals as LeadScoreCriteria::refusal(), so the page names a
 * problem before it saves. `first` is the one to show ('' when none).
 *
 * @param {{criteria: Array<{id: string, enabled: boolean, points: (string|number)}>, valueThreshold: (string|number), qualifiedFrom: (string|number)}} form The form.
 * @return {{valueThreshold: string, qualifiedFrom: string, first: string}}
 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
export function criteriaSetProblems(form) {
	const criteria = criteriaProblem(form.criteria)
	const valueThreshold = thresholdProblem(form.valueThreshold)
	const qualifiedFrom = isWholeUpTo(form.qualifiedFrom, 100)
		? ''
		: 'Qualified from is a whole number from 0 to 100.'
	return {
		valueThreshold,
		qualifiedFrom,
		first: criteria || valueThreshold || qualifiedFrom,
	}
}

/**
 * The first problem in the criteria rows, or an empty string.
 *
 * @param {Array<{enabled: boolean, points: (string|number)}>} criteria The rows.
 * @return {string} The message, or ''.
 */
function criteriaProblem(criteria) {
	if (criteria.some((c) => !isWholeUpTo(c.points, 100))) {
		return 'Points are a whole number from 0 to 100.'
	}
	const total = criteria
		.filter((c) => c.enabled)
		.reduce((sum, c) => sum + Number(c.points), 0)
	return total > 100
		? 'The criteria that are on add more than 100 points together.'
		: ''
}

/**
 * The problem with the typed value threshold, or an empty string.
 *
 * @param {(string|number|null|undefined)} value The typed text.
 * @return {string} The message, or ''.
 */
function thresholdProblem(value) {
	const threshold = String(value ?? '').trim()
	const valid =
		threshold !== ''
		&& Number.isFinite(Number(threshold))
		&& Number(threshold) >= 0
	return valid ? '' : 'The value threshold is an amount of 0 or more.'
}

/**
 * The body the save sends: numbers, not the typed text.
 *
 * @param {{criteria: Array<{id: string, enabled: boolean, points: (string|number)}>, valueThreshold: (string|number), qualifiedFrom: (string|number)}} form The form.
 * @return {{criteria: Array<{id: string, enabled: boolean, points: number}>, valueThreshold: number, qualifiedFrom: number}}
 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
export function criteriaSetToSave(form) {
	return {
		criteria: form.criteria.map((c) => ({
			id: c.id,
			enabled: c.enabled === true,
			points: Number(c.points),
		})),
		valueThreshold: Number(form.valueThreshold),
		qualifiedFrom: Number(form.qualifiedFrom),
	}
}

/**
 * The criteria that count under a set: the ones switched on, with their
 * points, in the board's order.
 *
 * @param {object} [set] A criteria set; the defaults when left out.
 * @return {Array<{id: string, label: string, points: number, test: function(object, object, number): boolean}>}
 * @spec openspec/specs/lead-management/spec.md#requirement-a-person-can-see-why-a-lead-has-its-score-req-lscore-003
 */
export function scoreCriteria(set = defaultCriteriaSet()) {
	const byId = Object.fromEntries(set.criteria.map((c) => [c.id, c]))
	return CRITERION_DEFINITIONS.filter((d) => byId[d.id]?.enabled).map((d) => ({
		...d,
		points: byId[d.id].points,
	}))
}

/**
 * The criteria of the default set, for callers that read no settings.
 *
 * @type {Array<{id: string, label: string, points: number, test: function(object, object, number): boolean}>}
 */
export const SCORE_CRITERIA = scoreCriteria()

/**
 * Read a stored score as a whole number, or null when the lead has none.
 *
 * @param {(number|string|null|undefined)} value The raw `qualificationScore`.
 * @return {number|null}
 * @spec openspec/specs/lead-management/spec.md#requirement-the-lead-list-shows-and-sorts-by-score-req-lscore-001
 */
export function normaliseScore(value) {
	if (value === null || value === undefined || value === '') {
		return null
	}
	const n = Number(value)
	return Number.isFinite(n) ? Math.round(n) : null
}

/**
 * The band a score falls in: `high` from 70, `medium` from 40, else `low`.
 * Null for a lead without a score.
 *
 * @param {(number|string|null|undefined)} value The raw `qualificationScore`.
 * @return {('high'|'medium'|'low'|null)}
 * @spec openspec/specs/lead-management/spec.md#requirement-the-lead-list-shows-and-sorts-by-score-req-lscore-001
 */
export function scoreBand(value) {
	const score = normaliseScore(value)
	if (score === null) {
		return null
	}
	if (score >= HIGH_FROM) {
		return 'high'
	}
	return score >= MEDIUM_FROM ? 'medium' : 'low'
}

/**
 * The criteria a lead meets under a set, with the points each adds, and
 * their total.
 *
 * @param {object} lead The lead as the list or board holds it.
 * @param {object} [set] The criteria set in force; the defaults when left out.
 * @param {number} [now] The current time in milliseconds.
 * @return {{matched: Array<{id: string, label: string, points: number}>, total: number}}
 * @spec openspec/specs/lead-management/spec.md#requirement-a-person-can-see-why-a-lead-has-its-score-req-lscore-003
 */
export function explainScore(lead, set = defaultCriteriaSet(), now = Date.now()) {
	const matched = scoreCriteria(set)
		.filter((c) => c.test(lead || {}, set, now))
		.map(({ id, label, points }) => ({ id, label, points }))
	return { matched, total: matched.reduce((sum, c) => sum + c.points, 0) }
}

/**
 * When a lead was last updated, in milliseconds; 0 when unknown.
 *
 * @param {object} lead The lead.
 * @return {number}
 */
function updatedAt(lead) {
	const raw = lead?.['@self']?.updated || lead?.updated || null
	const time = raw ? new Date(raw).getTime() : 0
	return Number.isFinite(time) ? time : 0
}

/**
 * Array.sort comparator for "call first": highest score first, leads
 * without a score last, ties broken by the lead updated longest ago.
 *
 * @param {object} a A lead.
 * @param {object} b Another lead.
 * @return {number}
 * @spec openspec/specs/lead-management/spec.md#requirement-the-board-card-shows-the-score-req-lscore-002
 */
export function compareCallFirst(a, b) {
	const sa = normaliseScore(a?.qualificationScore)
	const sb = normaliseScore(b?.qualificationScore)
	if (sa !== sb) {
		if (sa === null) return 1
		if (sb === null) return -1
		return sb - sa
	}
	return updatedAt(a) - updatedAt(b)
}

/**
 * The sort "Call first" applies: highest score first, ties broken by the
 * lead that was updated longest ago. In OpenRegister's `_order` shape.
 *
 * @type {Array<{key: string, order: string}>}
 */
export const CALL_FIRST_SORT = [
	{ key: 'qualificationScore', order: 'desc' },
	{ key: '@self.updated', order: 'asc' },
]

/**
 * Whether a list's sort keys are exactly the "Call first" sort.
 *
 * @param {Array<{key: string, order: string}>} [keys] The active sort keys.
 * @return {boolean}
 * @spec openspec/specs/lead-management/spec.md#requirement-the-lead-list-shows-and-sorts-by-score-req-lscore-001
 */
export function isCallFirstSort(keys) {
	return (
		Array.isArray(keys)
		&& keys.length === CALL_FIRST_SORT.length
		&& CALL_FIRST_SORT.every(
			(want, i) => keys[i]?.key === want.key && keys[i]?.order === want.order,
		)
	)
}
