// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * Ask for the signed-in agent's open calls, with the focused one in full.
 *
 * @param {string|null} callId The call to focus; null focuses the newest.
 * @return {Promise<{enabled: boolean, calls: Array<object>, call: object|null}>} The panel's answer.
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
export async function agentPanel(callId = null) {
	const params = callId ? { callId } : {}
	const { data } = await axios.get(
		generateUrl('/apps/pipelinq/api/kcc/agent-panel'),
		{ params },
	)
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
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
export function panelItems(call) {
	if (!call || typeof call !== 'object') {
		return []
	}
	return [...ticketItems(call), ...caseItems(call), ...elsewhereItems(call)]
}

/**
 * A list field of the panel's answer, or [] when it is missing or not a list.
 *
 * @param {Array|null|undefined} value The field.
 * @return {Array} The list.
 */
function listOf(value) {
	return Array.isArray(value) ? value : []
}

/**
 * The open tickets of the caller's pipelinq records, as panel items.
 *
 * @param {object} call The focused call.
 * @return {Array<object>} The items.
 */
function ticketItems(call) {
	return listOf(call.inPipelinq)
		.flatMap((match) => listOf(match.openTickets))
		.filter((ticket) => ticket && ticket.id)
		.map((ticket) => ({
			key: `ticket:${ticket.id}`,
			kind: 'ticket',
			title: ticket.title || ticket.id,
			source: 'pipelinq',
			to: { name: 'TicketDetail', params: { id: ticket.id } },
			href: '',
		}))
}

/**
 * The case references the telephony source carried, as panel items.
 *
 * @param {object} call The focused call.
 * @return {Array<object>} The items.
 */
function caseItems(call) {
	return listOf(call.openCases)
		.filter((openCase) => openCase && openCase.reference)
		.map((openCase) => ({
			key: `case:${openCase.source || ''}:${openCase.reference}`,
			kind: 'case',
			title: openCase.reference,
			source: openCase.source || '',
			to: null,
			href: '',
		}))
}

/**
 * The caller's records in other apps, as panel items.
 *
 * @param {object} call The focused call.
 * @return {Array<object>} The items.
 */
function elsewhereItems(call) {
	return listOf(call.elsewhere)
		.filter((match) => match && match.app && match.id)
		.map((match) => ({
			key: `elsewhere:${match.app}:${match.id}`,
			kind: 'elsewhere',
			title: match.name || match.id,
			source: match.app,
			to: null,
			href: elsewhereUrl(match),
		}))
}

/**
 * The page of a caller's record in another app: the owning app's own page
 * when OpenRegister answered one (`url`, from that app's deep link, such as
 * dossiq's contact page), else the row's OpenRegister object page. Either
 * opens with that app's access checks; no shared component and no iframe.
 *
 * @param {{register: string, schema: string, id: string, url?: string}} match A match elsewhere.
 * @return {string} The URL, or '' when the match does not say where the row lives.
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
export function elsewhereUrl(match) {
	if (isLocalPath(match)) {
		return generateUrl(match.url)
	}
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
 * Whether a match carries a safe same-site path of its own.
 *
 * @param {object|null|undefined} match The match.
 * @return {boolean} True for a "/path" without whitespace, braces or a second leading slash.
 */
function isLocalPath(match) {
	return Boolean(
		match
		&& typeof match.url === 'string'
		&& /^\/[^/\\]/.test(match.url)
		&& !/[\s{}]/.test(match.url),
	)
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
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
export function callerOf(call) {
	if (!call || typeof call !== 'object') {
		return null
	}
	const matches = listOf(call.inPipelinq)
	const only = matches.length === 1 ? matches[0] : null
	if (call.callerName) {
		return knownCaller(call.callerName, only)
	}
	if (only && only.name) {
		return knownCaller(only.name, only)
	}
	if (matches.length > 1) {
		return { name: '', type: '', to: null, several: true }
	}
	return null
}

/**
 * A caller with a name, linked to the one record that matches the number.
 *
 * @param {string} name The caller's name.
 * @param {object|null} only The single matching record, or null.
 * @return {{name: string, type: string, to: (object|null), several: boolean}} The caller.
 */
function knownCaller(name, only) {
	return {
		name,
		type: only ? only.type : '',
		to: recordRoute(only),
		several: false,
	}
}

/**
 * The page of the one pipelinq record a number matches.
 *
 * @param {object|null} match The only match, or null.
 * @return {object|null} The route, or null without a single match.
 */
function recordRoute(match) {
	if (!match) {
		return null
	}
	const name = match.type === 'contact' ? 'ContactDetail' : 'ClientDetail'
	return { name, params: { id: match.id } }
}
