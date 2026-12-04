// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * Ask for the signed-in agent's open calls, with the focused one in full.
 *
 * @param {string|null} callId The call to focus; null focuses the newest.
 * @return {Promise<{enabled: boolean, calls: Array<object>, call: object|null}>} The panel's answer.
 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
export async function agentPanel(callId = null) {
	const params = callId ? { callId } : {}
	const { data } = await axios.get(generateUrl('/apps/pipelinq/api/kcc/agent-panel'), { params })
	return data
}

/**
 * The open items the panel lists for a call, in the board's order: the open
 * tickets of the caller's pipelinq records, the case references the telephony
 * source carried, then the caller's records in other apps.
 *
 * Every item is `{key, kind, title, source, to, href}`: `to` is a route of
 * pipelinq's own router, `href` a plain URL into another app, and an item
 * with neither is shown as text (a case reference carries no id to open).
 *
 * @param {object|null} call The focused call of the panel's answer.
 * @return {Array<{key: string, kind: string, title: string, source: string, to: object|null, href: string}>} The items.
 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
export function panelItems(call) {
	if (!call || typeof call !== 'object') {
		return []
	}
	const items = []
	for (const match of Array.isArray(call.inPipelinq) ? call.inPipelinq : []) {
		for (const ticket of Array.isArray(match.openTickets) ? match.openTickets : []) {
			if (!ticket || !ticket.id) {
				continue
			}
			items.push({
				key: `ticket:${ticket.id}`,
				kind: 'ticket',
				title: ticket.title || ticket.id,
				source: 'pipelinq',
				to: { name: 'TicketDetail', params: { id: ticket.id } },
				href: '',
			})
		}
	}
	for (const openCase of Array.isArray(call.openCases) ? call.openCases : []) {
		if (!openCase || !openCase.reference) {
			continue
		}
		items.push({
			key: `case:${openCase.source || ''}:${openCase.reference}`,
			kind: 'case',
			title: openCase.reference,
			source: openCase.source || '',
			to: null,
			href: '',
		})
	}
	for (const match of Array.isArray(call.elsewhere) ? call.elsewhere : []) {
		if (!match || !match.app || !match.id) {
			continue
		}
		items.push({
			key: `elsewhere:${match.app}:${match.id}`,
			kind: 'elsewhere',
			title: match.name || match.id,
			source: match.app,
			to: null,
			href: elsewhereUrl(match),
		})
	}
	return items
}

/**
 * The page of a caller's record in another app. Every fleet app keeps its
 * records in OpenRegister, so the row's own object page opens it, with that
 * app's access checks; no shared component and no iframe is needed.
 *
 * @param {{register: string, schema: string, id: string}} match A match elsewhere.
 * @return {string} The URL, or '' when the match does not say where the row lives.
 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
export function elsewhereUrl(match) {
	if (!match || !match.register || !match.schema || !match.id) {
		return ''
	}
	return generateUrl('/apps/openregister/objects/{register}/{schema}/{id}', {
		register: match.register,
		schema: match.schema,
		id: match.id,
	})
}

/**
 * Who is on the line: the name the telephony source resolved, else the one
 * pipelinq record the number matches. With several matches and no name the
 * caller is `{name: '', several: true}`: the panel says so rather than pick
 * one or call a known number unknown. Null when nothing matches (the panel
 * says "Unknown caller").
 *
 * @param {object|null} call The focused call of the panel's answer.
 * @return {{name: string, type: string, to: object|null, several: boolean}|null} The caller, or null.
 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
export function callerOf(call) {
	if (!call || typeof call !== 'object') {
		return null
	}
	const matches = Array.isArray(call.inPipelinq) ? call.inPipelinq : []
	const only = matches.length === 1 ? matches[0] : null
	const to = only ? { name: only.type === 'contact' ? 'ContactDetail' : 'ClientDetail', params: { id: only.id } } : null
	if (call.callerName) {
		return { name: call.callerName, type: only ? only.type : '', to, several: false }
	}
	if (only && only.name) {
		return { name: only.name, type: only.type, to, several: false }
	}
	if (matches.length > 1) {
		return { name: '', type: '', to: null, several: true }
	}
	return null
}
