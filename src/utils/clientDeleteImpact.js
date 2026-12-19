// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What deleting a client touches: its contact persons, its open leads and its
 * open requests, named so the warning can say exactly what is affected.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-deletion
 */

/** Ticket statuses that count as finished: a request in one is not active. */
export const CLOSED_TICKET_STATUSES = [
	'resolved',
	'completed',
	'rejected',
	'converted',
	'closed',
]

/**
 * Pick the records out of an OpenRegister list response.
 *
 * @param {object|Array} data The response body.
 * @return {Array} The records.
 */
export function listResults(data) {
	if (Array.isArray(data)) {
		return data
	}
	return data?.results || data?.data || []
}

/**
 * Reduce the three lookups to the names the warning shows.
 *
 * @param {object} found The raw records: `contacts`, `leads`, `requests`.
 * @param found.contacts
 * @param found.leads
 * @param found.requests
 * @return {{contacts: string[], leads: string[], requests: string[], isEmpty: boolean}}
 */
export function summariseImpact({ contacts = [], leads = [], requests = [] }) {
	const names = (rows, key) =>
		rows
			.map((row) => row?.[key] || row?.title || row?.name || row?.id)
			.filter(Boolean)
	const openLeads = leads.filter((lead) => !lead?.status || lead.status === 'open')
	const openRequests = requests.filter(
		(ticket) => !CLOSED_TICKET_STATUSES.includes(ticket?.status),
	)
	const result = {
		contacts: names(contacts, 'name'),
		leads: names(openLeads, 'title'),
		requests: names(openRequests, 'title'),
	}
	return {
		...result,
		isEmpty:
			!result.contacts.length
			&& !result.leads.length
			&& !result.requests.length,
	}
}
