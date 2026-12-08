// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Task templates on the admin page (board PqAdmin, Algemeen > Taaksjablonen;
 * task-templates-admin). A task template is an OpenRegister record template
 * of register `pipelinq`, schema `crmTask`; the Tasks page's create dialog
 * offers it. The shared record-template logic is in recordTemplateAdmin.js.
 */

import * as records from './recordTemplateAdmin.js'

export { templateId, templatesUrl } from './recordTemplateAdmin.js'

/** The register and schema a task template belongs to. */
export const TASK_TEMPLATE_SOURCE = Object.freeze({ register: 'pipelinq', schema: 'crmTask' })

/** The task types a template can set, in the schema's order. */
export const TASK_TYPES = Object.freeze(['callbackRequest', 'followUpTask', 'informationRequest'])

/** The priorities a template can set, in the schema's order. */
export const TASK_PRIORITIES = Object.freeze(['low', 'normal', 'high'])

/** The longest task subject the crmTask schema accepts. */
export const SUBJECT_MAX = 255

/** The task fields a template fills in, in the order the board names them, with their checks. */
export const TASK_TEMPLATE_FIELDS = Object.freeze([
	{ key: 'type', allowed: TASK_TYPES, notAllowed: 'Choose a task type from the list.' },
	{ key: 'priority', allowed: TASK_PRIORITIES, notAllowed: 'Choose a priority from the list.' },
	{ key: 'assigneeGroupId' },
	{ key: 'subject', max: SUBJECT_MAX, tooLong: 'The subject has at most 255 characters.' },
	{ key: 'description' },
])

/** The keys of the task fields a template fills in. */
export const TEMPLATE_FIELDS = Object.freeze(TASK_TEMPLATE_FIELDS.map((field) => field.key))

const kind = records.templateKind(TASK_TEMPLATE_SOURCE, TASK_TEMPLATE_FIELDS)

/** The crmTask templates of pipelinq out of an OpenRegister list answer, by name. */
export const taskTemplatesOf = kind.templatesOf

/** The form for a task template, or an empty one. */
export const formOf = kind.formOf

/** The first problem with a task template form, untranslated ('' when none). */
export const templateProblem = kind.templateProblem

/** The task values a form fills in. */
export const valuesOf = kind.valuesOf

/** The public crmTask template OpenRegister keeps for a form. */
export const templateToSave = kind.templateToSave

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
