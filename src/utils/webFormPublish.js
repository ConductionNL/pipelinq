// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
//
// Publishing a website form from its page (board PqIntakeFormulier, panel
// "Publiceren"): what the panel shows of the form, and the two calls it makes.
// The check (POST /api/web-forms/check) answers the findings publishing would
// give, without saving; Publish is a plain save of status `published`, which
// runs the same check on the server again (WebFormBindingListener), so a form
// that changed in between is still refused.
//
// @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check

import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { webFormDestination, webFormSource } from '../services/webFormFormatters.js'

/**
 * The fields a form takes, as the panel lists them: "Name, E-mail, Your question (required)".
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
 * @param {object} form The webForm.
 * @return {string} The fields, or '' when it maps none.
 */
export function publishFields(form) {
	const seen = new Set()
	const names = []
	for (const field of mappedFields(form)) {
		const name = String(field?.label || field?.field || '').trim()
		if (name !== '' && !seen.has(name)) {
			seen.add(name)
			names.push(field.required === true ? t('pipelinq', '{field} (required)', { field: name }) : name)
		}
	}
	return names.join(', ')
}

/**
 * Every mapped field of a form, over all the objects it writes.
 *
 * @param {object} form The webForm.
 * @return {Array<object>} The field mappings.
 */
function mappedFields(form) {
	const mappings = Array.isArray(form?.writes) && form.writes.length > 0
		? form.writes.map((write) => write?.mapping)
		: [form?.mapping]
	return mappings.flatMap((mapping) => (Array.isArray(mapping?.fields) ? mapping.fields : []))
}

/**
 * What the panel shows of the form, in the board's order: source, destination, fields, key.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
 * @param {object} form The webForm.
 * @return {Array<{label: string, value: string}>} The facts that have a value.
 */
export function publishFacts(form) {
	return [
		{ label: t('pipelinq', 'Source'), value: webFormSource(form?.formsFormId) },
		{ label: t('pipelinq', 'Destination'), value: webFormDestination(form?.destination, form) },
		{ label: t('pipelinq', 'Fields'), value: publishFields(form) },
		{ label: t('pipelinq', 'Key'), value: String(form?.key ?? '') },
	].filter((fact) => fact.value !== '')
}

/**
 * The findings as the panel lists them, one line each, the property first when there is one.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
 * @param {Array<object>} findings The check's findings: `{ property, code, message }`.
 * @return {Array<{key: string, text: string}>} The lines.
 */
export function findingLines(findings) {
	return (Array.isArray(findings) ? findings : []).map((finding, index) => ({
		key: `${index}-${finding?.code ?? ''}-${finding?.property ?? ''}`,
		text: String(finding?.message || finding?.code || t('pipelinq', 'This form cannot be published yet.')),
	}))
}

/**
 * Ask the server what publishing the form would be refused for; nothing is saved.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
 * @param {object} form The webForm, with its `id`.
 * @param {{post: (url: string, body: object) => Promise<object>}} [http] The HTTP client.
 * @param {(path: string) => string} [url] Builds an app URL.
 * @return {Promise<{publishable: boolean, findings: Array<object>}>} The answer.
 */
export async function checkForm(form, http = axios, url = generateUrl) {
	const { data } = await http.post(url('/apps/pipelinq/api/web-forms/check'), { form: withoutMeta(form) })
	return {
		publishable: data?.publishable === true,
		findings: Array.isArray(data?.findings) ? data.findings : [],
	}
}

/**
 * Save the form as published; the server checks it again and refuses it on any finding.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
 * @param {string} formId The webForm's id.
 * @param {{patch: (url: string, body: object) => Promise<object>}} [http] The HTTP client.
 * @param {(path: string) => string} [url] Builds an app URL.
 * @return {Promise<object>} The saved form.
 */
export async function publishForm(formId, http = axios, url = generateUrl) {
	const { data } = await http.patch(
		url(`/apps/openregister/api/objects/pipelinq/webForm/${encodeURIComponent(String(formId))}`),
		{ status: 'published' },
	)
	return data
}

/**
 * Read one website form; null when it cannot be read.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
 * @param {string} formId The webForm's id.
 * @param {{get: (url: string) => Promise<object>}} [http] The HTTP client.
 * @param {(path: string) => string} [url] Builds an app URL.
 * @return {Promise<object|null>} The form.
 */
export async function readWebForm(formId, http = axios, url = generateUrl) {
	try {
		const { data } = await http.get(url(`/apps/openregister/api/objects/pipelinq/webForm/${encodeURIComponent(String(formId))}`))
		return data || null
	} catch {
		return null
	}
}

/**
 * Why a publish was refused, as the server said it, or a general line.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
 * @param {unknown} error The failed request.
 * @return {string} The reason.
 */
export function refusalText(error) {
	const data = error?.response?.data
	return String(data?.message || data?.error || t('pipelinq', 'The form was not published. Check it again and try once more.'))
}

/**
 * The form body as it would be saved: without OpenRegister's `@self` metadata, with its `id`.
 *
 * @param {object} form The webForm as read.
 * @return {object} The body.
 */
function withoutMeta(form) {
	const { '@self': self, ...body } = form || {}
	const id = body.id ?? self?.id
	return id === undefined ? body : { ...body, id: String(id) }
}
