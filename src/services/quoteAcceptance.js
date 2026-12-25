// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Record on a lead that the client accepted its sent quote (board
 * zuidwaard/PqLead, "Akkoord vastleggen"): the name of who accepted and the
 * moment go on the quote, then the quote moves along its lifecycle's
 * `accept` transition. Everything goes through OpenRegister's object API as
 * the user, so the user's own rights decide. The planninq job and the
 * shillinq deposit after acceptance are not started here (a cross-app run
 * nobody owns yet).
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const QUOTES = '/apps/openregister/api/objects/pipelinq/salesQuote'

/**
 * The quote a lead waits on: its newest sent quote that has not been
 * accepted, or null.
 *
 * @param {Array<object>} quotes The lead's quotes.
 * @return {object|null} The quote.
 */
export function waitingQuote(quotes) {
	const open = (Array.isArray(quotes) ? quotes : []).filter(
		(q) => q && q.status === 'sent' && !q.acceptedAt,
	)
	open.sort((a, b) => String(b.sentAt || '').localeCompare(String(a.sentAt || '')))
	return open[0] || null
}

/**
 * The id of an OpenRegister object row.
 *
 * @param {object} row The row.
 * @return {string} The id.
 */
export function rowId(row) {
	return String(row?.id || row?.uuid || row?.['@self']?.id || '')
}

/**
 * Read the quote the lead waits on.
 *
 * @param {string} leadId The lead.
 * @return {Promise<object|null>} The quote, or null.
 */
export async function fetchWaitingQuote(leadId) {
	const { data } = await axios.get(generateUrl(QUOTES), {
		params: { lead: leadId, status: 'sent', _limit: 50 },
	})
	return waitingQuote(data?.results || [])
}

/**
 * Write the acceptance on the quote and run its accept transition.
 *
 * @param {object} quote The quote, as read.
 * @param {string} name Who accepted, as they said or signed it.
 * @param {Date} [now] The moment.
 * @return {Promise<{id: string, acceptedAt: string}>} What was stored.
 */
export async function recordAcceptance(quote, name, now = new Date()) {
	const id = rowId(quote)
	const acceptedName = String(name || '').trim()
	if (id === '' || acceptedName === '') {
		throw new Error('incomplete')
	}
	const acceptedAt = now.toISOString()
	await axios.patch(generateUrl(`${QUOTES}/${encodeURIComponent(id)}`), {
		acceptedAt,
		acceptedName,
	})
	await axios.post(
		generateUrl(
			`/apps/openregister/api/objects/${encodeURIComponent(id)}/transition`,
		),
		{ action: 'accept' },
	)
	return { id, acceptedAt }
}
