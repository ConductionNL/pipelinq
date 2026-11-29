// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
//
// Link a form from Nextcloud Forms (board PqIntakeFormulier, "Formulier uit
// Nextcloud Forms koppelen"): pick one of the reader's Forms forms and what a
// submit becomes, and pipelinq saves a draft website form bound to it. The
// questions are linked and the form is published on its own page afterwards
// (WebFormBindingModal, WebFormPublishModal); a draft takes no submits.
// There is no form builder (decision 179): the questions stay in Forms.
//
// @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form

import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'

/** What a submit of a linked Forms form can become: a ticket of one of these types. */
export const DESTINATIONS = [
	{ id: 'request', label: () => t('pipelinq', 'Request') },
	{ id: 'melding', label: () => t('pipelinq', 'Report') },
	{ id: 'complaint', label: () => t('pipelinq', 'Complaint') },
]

/**
 * A key a website form can carry, from its title: lowercase letters, digits and dashes, at most 100.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form
 * @param {string} title The form's title.
 * @return {string} The key, '' when the title has no letter or digit.
 */
export function keyFromTitle(title) {
	return String(title ?? '')
		.normalize('NFKD')
		.replace(/[̀-ͯ]/g, '')
		.toLowerCase()
		.replace(/[^a-z0-9]+/g, '-')
		.replace(/^-+/, '')
		.slice(0, 100)
		.replace(/-+$/, '')
}

/**
 * The draft website form a linked Forms form becomes: bound to it, into a ticket of the chosen type, channel website.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form
 * @param {{formsForm: {id: number, title: string}, ticketType: string, title?: string, key?: string}} choice What the admin chose.
 * @return {object} The webForm body.
 */
export function draftWebForm(choice) {
	const title = String(choice.title || choice.formsForm?.title || '').trim()
	return {
		title,
		key: keyFromTitle(choice.key || title),
		status: 'draft',
		formsFormId: Number(choice.formsForm?.id) || 0,
		destination: { register: 'pipelinq', schema: 'ticket' },
		mapping: { fields: [], fixed: { ticketType: choice.ticketType, channel: 'website' } },
	}
}

/**
 * The reader's Nextcloud Forms forms (owned and shared), each once, by title.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form
 * @param {{get: (url: string, config: object) => Promise<object>}} [http] The HTTP client.
 * @param {(path: string) => string} [ocsUrl] Builds an OCS URL.
 * @return {Promise<Array<{id: number, title: string}>>} The forms; empty when Forms does not answer.
 */
export async function readFormsForms(http = axios, ocsUrl = generateOcsUrl) {
	const lists = await Promise.all(['owned', 'shared'].map(async (type) => {
		try {
			const { data } = await http.get(ocsUrl('apps/forms/api/v3/forms'), { params: { type }, headers: { 'OCS-APIRequest': 'true' } })
			return Array.isArray(data?.ocs?.data) ? data.ocs.data : []
		} catch {
			return []
		}
	}))
	const seen = new Set()
	return lists.flat()
		.filter((form) => form && Number(form.id) > 0 && !seen.has(Number(form.id)) && seen.add(Number(form.id)))
		.map((form) => ({ id: Number(form.id), title: String(form.title || t('pipelinq', 'Form {id}', { id: form.id })) }))
		.sort((a, b) => a.title.localeCompare(b.title))
}

/**
 * Save the draft website form, and answer the address of its page.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form
 * @param {object} body The webForm body.
 * @param {{post: (url: string, body: object) => Promise<object>}} [http] The HTTP client.
 * @param {(path: string) => string} [url] Builds an app URL.
 * @return {Promise<string>} The page of the saved form.
 */
export async function createWebForm(body, http = axios, url = generateUrl) {
	const { data } = await http.post(url('/apps/openregister/api/objects/pipelinq/webForm'), body)
	const id = String(data?.id ?? data?.['@self']?.id ?? '')
	return url(`/apps/pipelinq/intake-forms/${encodeURIComponent(id)}`)
}
