// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The answer term New request names before a ticket is saved (board
 * PqNewRequest: "De termijn volgt uit de soort: een verzoek wordt binnen 2
 * werkdagen beantwoord, dus uiterlijk 9 oktober."; request-term-note). The
 * server resolves the SLA policy a new ticket of the kind would get
 * (`GET /api/sla/term`); these functions put its term in words.
 */

import { generateUrl } from '@nextcloud/router'

const DURATION = /^P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?)?$/

/**
 * Read the term a new ticket of a kind gets. None when the kind is not
 * tracked, no policy matches, or the read fails.
 *
 * @param {string} ticketType The kind of ticket.
 * @return {Promise<object|null>} `{policy, kind, duration, calendar, dueAt}` or null.
 * @spec openspec/changes/request-term-note/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */
export async function fetchTerm(ticketType) {
	if (!ticketType) {
		return null
	}
	try {
		// Loaded when New request asks, so the form's module needs no request token.
		const { default: axios } = await import('@nextcloud/axios')
		const { data } = await axios.get(generateUrl('/apps/pipelinq/api/sla/term'), { params: { type: ticketType } })
		return data && data.term && data.term.duration ? data.term : null
	} catch {
		return null
	}
}

/**
 * An ISO 8601 duration as its parts ("P2D" gives `{days: 2}`), or null when it
 * is not one this form names (years and months are not SLA terms).
 *
 * @param {string} duration The duration.
 * @return {{weeks: number, days: number, hours: number, minutes: number}|null}
 * @spec openspec/changes/request-term-note/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */
export function durationParts(duration) {
	const match = DURATION.exec(String(duration || ''))
	if (!match || match.slice(1).every((part) => part === undefined)) {
		return null
	}
	const [weeks, days, hours, minutes] = match.slice(1).map((part) => Number(part || 0))
	return { weeks, days, hours, minutes }
}

/**
 * A term in words: "2 working days" on a business calendar, "2 days" on any
 * other, and weeks, hours and minutes as they are; '' when it cannot be named.
 *
 * @param {string} duration The ISO 8601 duration.
 * @param {string} calendar The target's calendar (`business` or another).
 * @return {string}
 * @spec openspec/changes/request-term-note/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */
export function termWords(duration, calendar) {
	const parts = durationParts(duration)
	if (!parts) {
		return ''
	}
	const words = []
	if (parts.weeks) {
		words.push(n('pipelinq', '%n week', '%n weeks', parts.weeks))
	}
	if (parts.days) {
		words.push(calendar === 'business'
			? n('pipelinq', '%n working day', '%n working days', parts.days)
			: n('pipelinq', '%n day', '%n days', parts.days))
	}
	if (parts.hours) {
		words.push(calendar === 'business'
			? n('pipelinq', '%n working hour', '%n working hours', parts.hours)
			: n('pipelinq', '%n hour', '%n hours', parts.hours))
	}
	if (parts.minutes) {
		words.push(n('pipelinq', '%n minute', '%n minutes', parts.minutes))
	}
	return words.join(' ')
}

/**
 * The due day in words in the reader's language ("9 October"); '' when the
 * instant is not a date.
 *
 * @param {string} dueAt An ISO 8601 instant.
 * @param {string} [language] A BCP 47 language tag.
 * @return {string}
 * @spec openspec/changes/request-term-note/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */
export function dueDayWords(dueAt, language = 'en') {
	const date = new Date(dueAt)
	if (!dueAt || Number.isNaN(date.getTime())) {
		return ''
	}
	return new Intl.DateTimeFormat(language || 'en', { day: 'numeric', month: 'long' }).format(date)
}
