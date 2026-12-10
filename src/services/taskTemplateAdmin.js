// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Task templates on the admin page (board PqAdmin, Algemeen > Taaksjablonen;
 * task-templates-admin). A task template is an OpenRegister record template
 * of register `pipelinq`, schema `crmTask`; the Tasks page's create dialog
 * offers it. The shared record-template logic is in recordTemplateAdmin.js.
 */

import { generateUrl } from '@nextcloud/router'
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

/** The longest term, in working days, a template can set. */
export const TERM_MAX = 365

/** A term as the template keeps it: working days from the day the template is picked. */
const TERM_TOKEN = /^@today\+(\d+)wd$/

/**
 * The working days a stored term stands for, as the admin types them.
 *
 * @param {string} value A stored deadline value, e.g. `@today+2wd`.
 * @return {string} The days ('' when the value is no term).
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-a-task-template-sets-a-term-in-working-days-req-tta-003
 */
export function termDays(value) {
	const match = TERM_TOKEN.exec(String(value ?? ''))
	return match ? String(Number(match[1])) : ''
}

/**
 * The deadline value a term keeps: the create dialog turns it into the date
 * that many working days after the day the template is picked.
 *
 * @param {string} days The working days as typed.
 * @return {string} The value, e.g. `@today+2wd`.
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-a-task-template-sets-a-term-in-working-days-req-tta-003
 */
export function termValue(days) {
	return `@today+${Number(days)}wd`
}

/** The task fields a template fills in, in the order the board names them, with their checks. */
export const TASK_TEMPLATE_FIELDS = Object.freeze([
	{ key: 'type', allowed: TASK_TYPES, notAllowed: 'Choose a task type from the list.' },
	{ key: 'priority', allowed: TASK_PRIORITIES, notAllowed: 'Choose a priority from the list.' },
	{ key: 'assigneeGroupId' },
	{ key: 'deadline', pattern: /^(?:[1-9]\d?|[1-2]\d\d|3[0-5]\d|36[0-5])$/, invalid: 'The term is a whole number of working days from 1 to 365.', toForm: termDays, toValue: termValue },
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

/** The days a template's use is counted over (board column Gebruikt, 30 dagen). */
export const USE_DAYS = 30

/**
 * The request that counts the tasks started from a template in the last
 * USE_DAYS days: OpenRegister's crmTask list, one row, filtered on the
 * `recordTemplate` the create dialog writes; the count is the answer's total.
 *
 * @param {string} id The template's id.
 * @param {Date} [now] Today.
 * @return {{url: string, params: object}} The request.
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-the-task-templates-say-how-often-they-were-used-req-tta-004
 */
export function usesRequest(id, now = new Date()) {
	const since = new Date(now.getFullYear(), now.getMonth(), now.getDate() - USE_DAYS)
	const pad = (value) => String(value).padStart(2, '0')
	return {
		url: generateUrl('/apps/openregister/api/objects/{register}/{schema}', TASK_TEMPLATE_SOURCE),
		params: {
			recordTemplate: id,
			'@self[created][gte]': `${since.getFullYear()}-${pad(since.getMonth() + 1)}-${pad(since.getDate())}`,
			_limit: 1,
		},
	}
}

/**
 * The key a task records for the template it started from: nextcloud-vue's
 * create dialog writes the template's `id` (OpenRegister's numeric id), not its
 * uuid, so the count filters on that; the uuid only when there is no id.
 *
 * @param {object} template A stored template.
 * @return {string} The key.
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-the-task-templates-say-how-often-they-were-used-req-tta-004
 */
export function usesKey(template) {
	return String(template?.id ?? template?.uuid ?? '')
}

/**
 * The number of uses in an OpenRegister list answer, or null when it has no total.
 *
 * @param {object} data The answer.
 * @return {number|null} The count.
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-the-task-templates-say-how-often-they-were-used-req-tta-004
 */
export function usesOf(data) {
	const total = Number(data?.total)
	return data && data.total !== undefined && data.total !== null && Number.isFinite(total) ? total : null
}
