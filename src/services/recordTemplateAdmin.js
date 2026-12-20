// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Record templates kept on the admin page (board PqAdmin, Algemeen >
 * Taaksjablonen and Verzoeksjablonen). A template is an OpenRegister record
 * template of one pipelinq schema: OpenRegister keeps it, a create form
 * offers it. Each kind of template names its schema and the fields it fills
 * (`{key, max?, allowed?, tooLong?, notAllowed?, pattern?, invalid?, toForm?,
 * toValue?}`); these pure functions do the rest, so the sections and their
 * tests share one implementation. A field whose stored value is not what the
 * admin types (a term kept as `@today+2wd`, typed as 2) names `toForm` and
 * `toValue`.
 */

import { generateUrl } from '@nextcloud/router'

/** The longest name OpenRegister keeps for a record template. */
export const NAME_MAX = 255

/**
 * The record-template address, for the list, one template or its change.
 *
 * @param {string} [id] A template's uuid; empty for the list.
 * @return {string} The URL.
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function templatesUrl(id = '') {
	if (id) {
		return generateUrl('/apps/openregister/api/record-templates/{id}', { id })
	}
	return generateUrl('/apps/openregister/api/record-templates')
}

/**
 * A template's id, whichever of uuid or id OpenRegister answers with.
 *
 * @param {object} template A record template.
 * @return {string} Its id ('' when it has none).
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function templateId(template) {
	return String(template?.uuid ?? template?.id ?? '')
}

/**
 * The templates of one register and schema out of an OpenRegister list answer, by name.
 *
 * @param {object|Array} data The answer of `GET /api/record-templates`.
 * @param {{register: string, schema: string}} source The register and schema.
 * @return {Array<object>} The templates, sorted by name.
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function templatesOf(data, source) {
	const rows = Array.isArray(data)
		? data
		: Array.isArray(data?.results)
			? data.results
			: []
	return rows
		.filter((row) => row && typeof row === 'object' && templateId(row) !== '')
		.filter(
			(row) =>
				row.register === source.register && row.schema === source.schema,
		)
		.slice()
		.sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')))
}

/**
 * The form for a template, or an empty one.
 *
 * @param {object|null} template A stored template, or null for a new one.
 * @param {Array<{key: string, toForm?: Function}>} fields The fields the kind of template fills.
 * @return {object} The form: the name and one string per field.
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function formOf(template, fields) {
	const values =
		template && typeof template.values === 'object' && template.values !== null
			? template.values
			: {}
	const form = { name: String(template?.name ?? '') }
	for (const field of fields) {
		const value = typeof values[field.key] === 'string' ? values[field.key] : ''
		form[field.key] = field.toForm ? field.toForm(value) : value
	}
	return form
}

/**
 * The values a form fills in: only the fields it gives.
 *
 * @param {object} form The form.
 * @param {Array<{key: string, toValue?: Function}>} fields The fields the kind of template fills.
 * @return {object} The values, keyed by property.
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function valuesOf(form, fields) {
	const values = {}
	for (const field of fields) {
		const value = String(form?.[field.key] ?? '').trim()
		if (value !== '') {
			values[field.key] = field.toValue ? field.toValue(value) : value
		}
	}
	return values
}

/**
 * The first problem with the form, untranslated ('' when it can be saved):
 * the name, a field over its length or outside its list, or nothing to fill.
 *
 * @param {object} form The form.
 * @param {Array<object>} fields The fields the kind of template fills.
 * @return {string} The problem.
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function templateProblem(form, fields) {
	const name = String(form?.name ?? '').trim()
	if (name === '' || name.length > NAME_MAX) {
		return 'Give the template a name of at most 255 characters.'
	}
	for (const field of fields) {
		const problem = fieldProblem(String(form?.[field.key] ?? '').trim(), field)
		if (problem !== '') {
			return problem
		}
	}
	if (Object.keys(valuesOf(form, fields)).length === 0) {
		return 'A template fills in at least one field.'
	}
	return ''
}

/**
 * The problem with one field's value, untranslated ('' when it is fine): over
 * its length, outside its list, or not matching its pattern.
 *
 * @param {string} value The trimmed value.
 * @param {object} field The field.
 * @return {string} The problem.
 */
function fieldProblem(value, field) {
	if (field.max && value.length > field.max) {
		return field.tooLong
	}
	return value === '' ? '' : valueProblem(value, field)
}

/**
 * The problem with a filled-in value: not an allowed one, or not the right shape.
 *
 * @param {string} value The typed value; not empty.
 * @param {object} field The field.
 * @return {string} The problem, or ''.
 */
function valueProblem(value, field) {
	if (field.allowed && !field.allowed.includes(value)) {
		return field.notAllowed
	}
	if (field.pattern && !field.pattern.test(value)) {
		return field.invalid
	}
	return ''
}

/**
 * The body OpenRegister keeps for the form: a public template, so every user
 * who may create records of the schema is offered it.
 *
 * @param {object} form The form.
 * @param {{register: string, schema: string}} source The register and schema.
 * @param {Array<{key: string}>} fields The fields the kind of template fills.
 * @return {{name: string, register: string, schema: string, isPublic: boolean, values: object}} The body.
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function templateToSave(form, source, fields) {
	return {
		name: String(form?.name ?? '').trim(),
		register: source.register,
		schema: source.schema,
		isPublic: true,
		values: valuesOf(form, fields),
	}
}

/**
 * One kind of template (its register, schema and fields) with the functions
 * above bound to it, so a kind's module only names what is its own.
 *
 * @param {{register: string, schema: string}} source The register and schema.
 * @param {Array<object>} fields The fields the kind of template fills.
 * @return {{templatesOf: Function, formOf: Function, valuesOf: Function, templateProblem: Function, templateToSave: Function}} The bound functions.
 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
 */
export function templateKind(source, fields) {
	return {
		templatesOf: (data) => templatesOf(data, source),
		formOf: (template) => formOf(template, fields),
		valuesOf: (form) => valuesOf(form, fields),
		templateProblem: (form) => templateProblem(form, fields),
		templateToSave: (form) => templateToSave(form, source, fields),
	}
}
