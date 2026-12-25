// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What pipelinq reads around a mail before its dialog opens: the contact whose
 * address is the sender, that contact's client, and the pipeline a lead goes in.
 * Every read is the signed-in user's own and a failed read only leaves a field
 * for the person to fill.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { defaultPipelineFor } from '../services/pipelineUtils.js'

/**
 * The OpenRegister collection URL of a pipelinq schema.
 *
 * @param {string} schema The schema slug.
 * @return {string}
 */
function collectionUrl(schema) {
	return generateUrl(`/apps/openregister/api/objects/pipelinq/${schema}`)
}

/**
 * The id of an OpenRegister object row.
 *
 * @param {object} row The row.
 * @return {string}
 */
export function rowId(row) {
	return String(row?.id ?? row?.['@self']?.id ?? row?.uuid ?? '')
}

/**
 * The sender's address of a message as Nextcloud Mail's API gives it.
 *
 * @param {object} message Mail's message (`from: [{ email, label }]`).
 * @return {string} The address, lower case, or ''.
 */
export function senderAddress(message) {
	const address = String(message?.from?.[0]?.email || '')
		.trim()
		.toLowerCase()
	return /^[^\s@]+@[^\s@]+$/.test(address) ? address : ''
}

/**
 * Nextcloud Mail's own record of a message, read as the signed-in user.
 *
 * @param {number|string} messageId Mail's id of the message.
 * @return {Promise<object>} The message (`subject`, `from`, `attachments`).
 */
export async function readMessage(messageId) {
	const { data } = await axios.get(
		generateUrl('/apps/mail/api/messages/{id}', { id: messageId }),
		{ timeout: 10000 },
	)
	return data || {}
}

/**
 * The contact whose address is the sender, and its client.
 *
 * @param {string} address The sender's address.
 * @return {Promise<{contact?: string, client?: string}>}
 */
export async function senderParty(address) {
	if (!address) {
		return {}
	}
	try {
		const { data } = await axios.get(collectionUrl('contact'), {
			params: { email: address, _limit: 5 },
		})
		const contact = (data?.results || []).find(
			(row) =>
				String(row?.email || '')
					.trim()
					.toLowerCase() === address,
		)
		if (!contact) {
			return {}
		}
		const party = { contact: rowId(contact) }
		if (typeof contact.client === 'string' && contact.client !== '') {
			party.client = contact.client
		}
		return party
	} catch {
		return {}
	}
}

/**
 * The default pipeline for leads, with its first stage.
 *
 * @return {Promise<{pipeline?: string, stage?: string}>}
 */
export async function defaultLeadPipeline() {
	try {
		const { data } = await axios.get(collectionUrl('pipeline'), {
			params: { _limit: 100 },
		})
		const pipeline = defaultPipelineFor(data?.results || [], 'lead')
		if (!pipeline) {
			return {}
		}
		const placed = { pipeline: rowId(pipeline) }
		const stages = [...(pipeline.stages || [])].sort(
			(a, b) => (a?.order ?? 0) - (b?.order ?? 0),
		)
		const stage = stages.find((candidate) => candidate?.isDefault) || stages[0]
		if (stage?.name) {
			placed.stage = stage.name
		}
		return placed
	} catch {
		return {}
	}
}

/**
 * A message body as plain text with its paragraphs kept: an HTML body loses
 * its markup but keeps a line per break and a blank line per block.
 *
 * @param {{body?: string, hasHtmlBody?: boolean}} envelope Mail's message body.
 * @return {string} The text, '' when there is none.
 */
export function plainBody(envelope) {
	let text = String(envelope?.body || '')
	if (envelope?.hasHtmlBody) {
		const marked = text
			.replace(/<br\s*\/?>/gi, '\n')
			.replace(/<\/(p|div|li|h[1-6]|tr|blockquote|pre)>/gi, '\n\n')
		text =
			new DOMParser().parseFromString(marked, 'text/html').body.textContent
			|| ''
	}
	return text
		.replace(/\r\n?/g, '\n')
		.split('\n')
		.map((line) => line.replace(/[ \t\u00a0]+/g, ' ').trim())
		.join('\n')
		.replace(/\n{3,}/g, '\n\n')
		.trim()
}

/**
 * The body of a message as Nextcloud Mail gives it, read as the signed-in user.
 *
 * @param {number|string} messageId Mail's id of the message.
 * @return {Promise<object>} The body (`body`, `hasHtmlBody`).
 */
export async function readBody(messageId) {
	const { data } = await axios.get(
		generateUrl('/apps/mail/api/messages/{id}/body', { id: messageId }),
		{ timeout: 10000 },
	)
	return data?.data || data || {}
}
