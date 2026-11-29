// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
//
// The binding of a Nextcloud Forms form (board PqIntakeFormulier, "Koppeling:
// per vraag het veld van het verzoek"): one row per question of the form as
// Forms holds it now, with the destination field it fills, and a row for each
// linked question that is no longer on the form. Saving writes the form's
// `mapping.fields` ({ field: <question id>, property }) and keeps its fixed
// values; the server checks the binding again on save.
//
// @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination

import axios from '@nextcloud/axios'
import { showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

/** A question's type as the board names it. */
const TYPES = {
	text: () => t('pipelinq', 'text'),
	textarea: () => t('pipelinq', 'long text'),
	email: () => t('pipelinq', 'email'),
	tel: () => t('pipelinq', 'phone'),
	number: () => t('pipelinq', 'number'),
	date: () => t('pipelinq', 'date'),
	'date-time': () => t('pipelinq', 'date and time'),
	time: () => t('pipelinq', 'time'),
	select: () => t('pipelinq', 'choice'),
	multiselect: () => t('pipelinq', 'choices'),
	file: () => t('pipelinq', 'file'),
}

/**
 * A question's type and whether it is required, as the board writes it under the question: "long text, required".
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
 * @param {{type?: string, required?: boolean}} question The question.
 * @return {string} The line.
 */
export function questionLine(question) {
	const name = typeName(String(question?.type ?? ''))
	if (question?.required !== true) {
		return name
	}
	return name === '' ? t('pipelinq', 'required') : t('pipelinq', '{type}, required', { type: name })
}

/**
 * A question type's name, or the type itself for one the board does not name.
 *
 * @param {string} type The question's type.
 * @return {string} The name.
 */
function typeName(type) {
	return Object.hasOwn(TYPES, type) ? TYPES[type]() : type
}

/**
 * The rows of the binding: each question with the field it fills ('' when none), then each linked question that is gone.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
 * @param {Array<{id: string, text: string, type: string, required: boolean}>} questions The form's questions.
 * @param {object} mapping The form's mapping.
 * @return {Array<{questionId: string, text: string, line: string, property: string, unknown: boolean}>} The rows.
 */
export function bindingRows(questions, mapping) {
	const fields = (Array.isArray(mapping?.fields) ? mapping.fields : []).filter((field) => field && field.field !== undefined)
	const linked = new Map(fields.map((field) => [String(field.field), String(field.property ?? '')]))
	const known = new Set()
	const rows = (Array.isArray(questions) ? questions : []).map((question) => {
		const id = String(question.id)
		known.add(id)
		return { questionId: id, text: String(question.text ?? ''), line: questionLine(question), property: linked.get(id) ?? '', unknown: false }
	})
	for (const field of fields) {
		const id = String(field.field)
		if (!known.has(id)) {
			known.add(id)
			rows.push({ questionId: id, text: String(field.label || id), line: '', property: String(field.property ?? ''), unknown: true })
		}
	}
	return rows
}

/**
 * The form's mapping with the rows' links as its fields; the fixed values and each field's other settings stay.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
 * @param {Array<{questionId: string, property: string}>} rows The rows that stay.
 * @param {object} mapping The form's mapping as it was.
 * @return {object} The mapping to save.
 */
export function bindingMapping(rows, mapping) {
	const before = new Map((Array.isArray(mapping?.fields) ? mapping.fields : [])
		.filter((field) => field && field.field !== undefined)
		.map((field) => [String(field.field), field]))
	const fields = rows
		.filter((row) => row.property !== '')
		.map((row) => ({ ...(before.get(row.questionId) || {}), field: row.questionId, property: row.property }))
	return { ...(mapping || {}), fields }
}

/**
 * The destination fields a question can be linked to, "Not linked" first.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
 * @param {Array<{name: string, title: string, required: boolean}>|null} properties The destination's properties.
 * @return {Array<{id: string, label: string}>} The options.
 */
export function propertyOptions(properties) {
	return [
		{ id: '', label: t('pipelinq', 'Not linked') },
		...(Array.isArray(properties) ? properties : []).map((property) => ({
			id: String(property.name),
			label: property.required === true ? t('pipelinq', '{field} (required)', { field: String(property.title || property.name) }) : String(property.title || property.name),
		})),
	]
}

/**
 * Read what the binding screen offers for a form: its Forms questions and its destination's properties.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
 * @param {object} form The webForm.
 * @param {{get: (url: string, config: object) => Promise<object>}} [http] The HTTP client.
 * @param {(path: string) => string} [url] Builds an app URL.
 * @return {Promise<{formsAvailable: boolean, questions: Array<object>, properties: Array<object>|null}>} The options.
 */
export async function loadBindingOptions(form, http = axios, url = generateUrl) {
	const { data } = await http.get(url('/apps/pipelinq/api/web-forms/binding-options'), {
		params: { formsFormId: Number(form?.formsFormId) || 0, schema: String(form?.destination?.schema ?? '') },
	})
	return {
		formsAvailable: data?.formsAvailable === true,
		questions: Array.isArray(data?.questions) ? data.questions : [],
		properties: Array.isArray(data?.properties) ? data.properties : null,
	}
}

/**
 * Save the binding as the form's mapping and say so; the server checks it again.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
 * @param {string} formId The webForm's id.
 * @param {object} mapping The mapping to save.
 * @param {{patch: (url: string, body: object) => Promise<object>}} [http] The HTTP client.
 * @param {(path: string) => string} [url] Builds an app URL.
 * @return {Promise<object>} The saved form.
 */
export async function saveBinding(formId, mapping, http = axios, url = generateUrl) {
	const { data } = await http.patch(
		url(`/apps/openregister/api/objects/pipelinq/webForm/${encodeURIComponent(String(formId))}`),
		{ mapping },
	)
	showSuccess(t('pipelinq', 'The binding is saved.'))
	return data
}
