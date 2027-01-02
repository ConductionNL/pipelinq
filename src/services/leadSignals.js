// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The lines of a lead's Signalen card (board zuidwaard/PqLead): what the
 * adviser should know before the next contact. Two are derived (a sent quote
 * the client opened but did not accept, an open question from the client in
 * the portal); the rest are the lead's own `signals`, filled by the setup or
 * the adviser.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-the-lead-page-shows-signals-before-the-next-contact-req-lead-signals-001
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const OBJECTS = '/apps/openregister/api/objects/pipelinq'
const CLOSED = ['resolved', 'completed', 'rejected', 'converted', 'closed']
const TONES = ['info', 'success', 'warning']

/**
 * @param {string|Date} value A date or date-time.
 * @return {Date|null} The moment, or null when it is not one.
 */
function moment(value) {
	if (!value) {
		return null
	}
	const date = value instanceof Date ? value : new Date(value)
	return Number.isNaN(date.getTime()) ? null : date
}

/**
 * @param {Date} date The day.
 * @param {string} locale The reader's locale.
 * @return {string} The day as "27 november".
 */
function dayOf(date, locale) {
	return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long' }).format(
		date,
	)
}

/**
 * The newest sent quote the client opened and did not accept, or null.
 *
 * @param {Array<object>} quotes The lead's quotes.
 * @return {object|null} The quote.
 */
export function openedQuote(quotes) {
	const opened = (Array.isArray(quotes) ? quotes : []).filter(
		(q) => q && q.status === 'sent' && q.openedAt && !q.acceptedAt,
	)
	opened.sort((a, b) => String(b.openedAt).localeCompare(String(a.openedAt)))
	return opened[0] || null
}

/**
 * The oldest inbound portal message on the lead that is still open, or null.
 *
 * @param {Array<object>} tickets The lead's contact moments from the portal.
 * @return {object|null} The ticket.
 */
export function openQuestion(tickets) {
	const open = (Array.isArray(tickets) ? tickets : []).filter(
		(m) => m && m.direction === 'inbound' && !CLOSED.includes(m.status),
	)
	open.sort((a, b) =>
		String(a.occurredAt || '').localeCompare(String(b.occurredAt || '')),
	)
	return open[0] || null
}

/**
 * The card's lines.
 *
 * @param {object} input What the lines are made of.
 * @param {object|null} input.quote The opened, not accepted quote.
 * @param {object|null} input.question The open question from the client.
 * @param {Array<string|object>} input.signals The lead's own lines.
 * @param {string} input.portalName The portal's name, or ''.
 * @param {function(string, object=): string} input.t The translate function.
 * @param {Date} [input.now] Now.
 * @param {string} [input.locale] The reader's locale.
 * @return {Array<{text: string, tone: string}>} The lines.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-the-lead-page-shows-signals-before-the-next-contact-req-lead-signals-001
 */
export function signalLines({
	quote,
	question,
	signals,
	portalName,
	t,
	now = new Date(),
	locale = 'nl',
}) {
	return [
		...quoteLines(quote, portalName, t, locale),
		...questionLines(question, t, now, locale),
		...ownLines(signals),
	]
}

/**
 * The line for a sent quote the client opened, or none.
 *
 * @param {object|null} quote The newest sent quote.
 * @param {string} portalName The portal's name, or ''.
 * @param {function(string, object=): string} t The translate function.
 * @param {string} locale The reader's locale.
 * @return {Array<{text: string, tone: string}>} Zero or one line.
 */
function quoteLines(quote, portalName, t, locale) {
	const opened = moment(quote?.openedAt)
	if (!opened) {
		return []
	}
	const vars = {
		number: quote.number || quote.title || '',
		date: dayOf(opened, locale),
		portal: portalName,
	}
	const text = portalName
		? t('Quote opened in {portal} on {date}, not accepted yet', vars)
		: t('Quote opened by the client on {date}, not accepted yet', vars)
	return [{ text, tone: 'info' }]
}

/**
 * The line for the client's open question, or none.
 *
 * @param {object|null} question The open portal question.
 * @param {function(string, object=): string} t The translate function.
 * @param {Date} now Now.
 * @param {string} locale The reader's locale.
 * @return {Array<{text: string, tone: string}>} Zero or one line.
 */
function questionLines(question, t, now, locale) {
	if (!question) {
		return []
	}
	const asked = moment(question.occurredAt)
	return [{ text: questionText(asked, t, now, locale), tone: 'warning' }]
}

/**
 * How long the client's question has been open, as a sentence.
 *
 * @param {Date|null} asked When it was asked, or null when unknown.
 * @param {function(string, object=): string} t The translate function.
 * @param {Date} now Now.
 * @param {string} locale The reader's locale.
 * @return {string} The sentence.
 */
function questionText(asked, t, now, locale) {
	if (!asked) {
		return t('A question from the client is open')
	}
	if (asked.toDateString() !== now.toDateString()) {
		return t('A question from the client has been open since {date}', {
			date: dayOf(asked, locale),
		})
	}
	return asked.getHours() < 12
		? t('A new question from the client has been open since this morning')
		: t('A new question from the client has been open since this afternoon')
}

/**
 * The lead's own lines, trimmed, blank ones left out, an unknown tone as info.
 *
 * @param {Array<string|object>} signals The lead's own lines.
 * @return {Array<{text: string, tone: string}>} The lines.
 */
function ownLines(signals) {
	const lines = []
	for (const signal of Array.isArray(signals) ? signals : []) {
		const text = typeof signal === 'string' ? signal : String(signal?.text || '')
		if (text.trim() === '') {
			continue
		}
		const tone =
			typeof signal === 'object' && TONES.includes(signal?.tone)
				? signal.tone
				: 'info'
		lines.push({ text: text.trim(), tone })
	}
	return lines
}

/**
 * Read what the derived lines need: the lead's sent quotes and its open portal messages.
 *
 * @param {string} leadId The lead.
 * @return {Promise<{quote: object|null, question: object|null}>}
 */
export async function fetchSignalSources(leadId) {
	const [quotes, tickets] = await Promise.all([
		axios.get(generateUrl(`${OBJECTS}/salesQuote`), {
			params: { lead: leadId, status: 'sent', _limit: 50 },
		}),
		axios.get(generateUrl(`${OBJECTS}/ticket`), {
			params: { lead: leadId, channel: 'portal', _limit: 50 },
		}),
	])
	return {
		quote: openedQuote(quotes?.data?.results || []),
		question: openQuestion(tickets?.data?.results || []),
	}
}
