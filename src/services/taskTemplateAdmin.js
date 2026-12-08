// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Task templates on the admin page (board PqAdmin, Algemeen > Taaksjablonen;
 * task-templates-admin). A task template is an OpenRegister record template
 * of register `pipelinq`, schema `crmTask`: OpenRegister keeps it, and the
 * Tasks page's create dialog offers it. Pure functions, so the section and
 * its tests share one implementation.
 */

import { generateUrl } from '@nextcloud/router'

/** The register and schema a task template belongs to. */
export const TASK_TEMPLATE_SOURCE = Object.freeze({ register: 'pipelinq', schema: 'crmTask' })

/** The task types a template can set, in the schema's order. */
export const TASK_TYPES = Object.freeze(['callbackRequest', 'followUpTask', 'informationRequest'])

/** The priorities a template can set, in the schema's order. */
export const TASK_PRIORITIES = Object.freeze(['low', 'normal', 'high'])

/** The task fields a template fills in, in the order the board names them. */
export const TEMPLATE_FIELDS = Object.freeze(['type', 'priority', 'assigneeGroupId', 'subject', 'description'])

/** The longest name OpenRegister keeps for a record template. */
export const NAME_MAX = 255

/** The longest task subject the crmTask schema accepts. */
export const SUBJECT_MAX = 255

/**
 * The record-template address, for the list, one template or its change.
 *
 * @param {string} [id] A template's uuid; empty for the list.
 * @return {string} The URL.
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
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
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function templateId(template) {
	return String(template?.uuid ?? template?.id ?? '')
}

/**
 * The task templates out of an OpenRegister list answer, by name.
 *
 * @param {object|Array} data The answer of `GET /api/record-templates`.
 * @return {Array<object>} The crmTask templates of pipelinq, sorted by name.
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function taskTemplatesOf(data) {
	const rows = Array.isArray(data) ? data : (Array.isArray(data?.results) ? data.results : [])
	return rows
		.filter((row) => row && typeof row === 'object' && templateId(row) !== '')
		.filter((row) => row.register === TASK_TEMPLATE_SOURCE.register && row.schema === TASK_TEMPLATE_SOURCE.schema)
		.slice()
		.sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')))
}

/**
 * The form for a template, or an empty one.
 *
 * @param {object|null} template A stored template, or null for a new one.
 * @return {{name: string, type: string, priority: string, assigneeGroupId: string, subject: string, description: string}} The form.
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function formOf(template) {
	const values = (template && typeof template.values === 'object' && template.values !== null) ? template.values : {}
	const form = { name: String(template?.name ?? '') }
	for (const field of TEMPLATE_FIELDS) {
		form[field] = typeof values[field] === 'string' ? values[field] : ''
	}
	return form
}

/**
 * The first problem with the form, untranslated ('' when it can be saved).
 *
 * @param {object} form The form.
 * @return {string} The problem.
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function templateProblem(form) {
	const name = String(form?.name ?? '').trim()
	if (name === '' || name.length > NAME_MAX) {
		return 'Give the template a name of at most 255 characters.'
	}
	if (String(form?.subject ?? '').trim().length > SUBJECT_MAX) {
		return 'The subject has at most 255 characters.'
	}
	if (form?.type && !TASK_TYPES.includes(form.type)) {
		return 'Choose a task type from the list.'
	}
	if (form?.priority && !TASK_PRIORITIES.includes(form.priority)) {
		return 'Choose a priority from the list.'
	}
	if (Object.keys(valuesOf(form)).length === 0) {
		return 'A template fills in at least one field.'
	}
	return ''
}

/**
 * The task values a form fills in: only the fields it gives.
 *
 * @param {object} form The form.
 * @return {object} The values, keyed by crmTask property.
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function valuesOf(form) {
	const values = {}
	for (const field of TEMPLATE_FIELDS) {
		const value = String(form?.[field] ?? '').trim()
		if (value !== '') {
			values[field] = value
		}
	}
	return values
}

/**
 * The body OpenRegister keeps for the form: a public template of
 * pipelinq's crmTask, so every user who may create tasks is offered it.
 *
 * @param {object} form The form.
 * @return {{name: string, register: string, schema: string, isPublic: boolean, values: object}} The body.
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function templateToSave(form) {
	return {
		name: String(form?.name ?? '').trim(),
		register: TASK_TEMPLATE_SOURCE.register,
		schema: TASK_TEMPLATE_SOURCE.schema,
		isPublic: true,
		values: valuesOf(form),
	}
}

/**
 * What a template fills in, as parts the section puts in words (board
 * column Vult in): type, priority and group first, then the subject.
 *
 * @param {object} template A stored template.
 * @return {Array<{field: string, value: string}>} The filled fields, in board order.
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export function fillsOf(template) {
	const values = valuesOf(formOf(template))
	return TEMPLATE_FIELDS
		.filter((field) => field !== 'description' && values[field] !== undefined)
		.map((field) => ({ field, value: values[field] }))
}
