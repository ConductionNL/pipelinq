// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
//
// Cell formatters for the Intake forms list (board PqIntakeForm): where
// a form's questions live, and what a submit becomes. The webForm schema is
// lib/Settings/register.d/26-web-form.json.
//
// @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-3.5

import { translate as t } from '@nextcloud/l10n'
import { webFormOverviewFor } from './webFormOverview.js'

/** What a submit of a ticket type becomes, as the board names it. */
const TICKET_TYPES = {
	request: () => t('pipelinq', 'Request'),
	complaint: () => t('pipelinq', 'Complaint'),
	melding: () => t('pipelinq', 'Report'),
	contactmoment: () => t('pipelinq', 'Contact moment'),
}

/** What a submit into a schema becomes when no ticket type says more. */
const SCHEMAS = {
	ticket: () => t('pipelinq', 'Request'),
	lead: () => t('pipelinq', 'Lead'),
	contact: () => t('pipelinq', 'Contact'),
	client: () => t('pipelinq', 'Client'),
}

/**
 * Where a form's questions live: in a Nextcloud Forms form, or on an external website that posts to
 * `POST /api/web-forms/{key}/submit` (pipelinq hosts no public form of its own: decision 179, and the
 * 29 Nov 2026 decision on 3.5, option b).
 *
 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-3.5
 * @param {unknown} value The form's `formsFormId`.
 * @return {string} The source.
 */
export function webFormSource(value) {
	return Number(value) > 0
		? t('pipelinq', 'Nextcloud Forms')
		: t('pipelinq', 'An external website')
}

/**
 * The name of one destination schema, a fixed ticket type first.
 *
 * @param {string} schema The schema slug.
 * @param {object} fixed The fixed values every submit sets.
 * @return {string} The name, or the slug for a schema without one.
 */
function destinationName(schema, fixed) {
	const type = String(fixed?.ticketType ?? '')
	if (schema === 'ticket' && Object.hasOwn(TICKET_TYPES, type)) {
		return TICKET_TYPES[type]()
	}
	return Object.hasOwn(SCHEMAS, schema) ? SCHEMAS[schema]() : schema
}

/**
 * What a submit becomes, as the board writes it: "Report, category Public space, channel website".
 * A form that writes several objects at once (`writes`, each with its own schema and mapping) names each.
 *
 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-3.5
 * @param {unknown} value The form's `destination` ({register, schema}).
 * @param {object} row The form.
 * @return {string} The destination, or '' when the form names none.
 */
export function webFormDestination(value, row) {
	const writes = formWrites(value, row)
	if (writes.length === 0) {
		return ''
	}
	const fixed =
		row?.mapping?.fixed
		?? writes.map((write) => write.mapping?.fixed).find(Boolean)
		?? {}
	const names = writes
		.map((write) =>
			destinationName(String(write.schema), write.mapping?.fixed ?? fixed),
		)
		.join(' + ')
	return names + fixedSuffix(fixed)
}

/**
 * The writes of a form that name a schema: its `writes`, else its one destination.
 *
 * @param {unknown} value The form's `destination` ({register, schema}).
 * @param {object} row The form.
 * @return {Array<{schema: string, mapping: object}>} The writes.
 */
function formWrites(value, row) {
	if (Array.isArray(row?.writes) && row.writes.length > 0) {
		return row.writes.filter((write) => write && write.schema)
	}
	return [{ schema: value?.schema, mapping: row?.mapping }].filter(
		(write) => write.schema,
	)
}

/**
 * The ", category X, channel Y" tail of a destination.
 *
 * @param {{category?: unknown, channel?: unknown}} fixed The fixed values.
 * @return {string} The tail, or ''.
 */
function fixedSuffix(fixed) {
	let text = ''
	if (fixed.category) {
		text += t('pipelinq', ', category {category}', {
			category: String(fixed.category),
		})
	}
	if (fixed.channel) {
		text += t('pipelinq', ', channel {channel}', {
			channel: String(fixed.channel),
		})
	}
	return text
}

/** A form's status, as the list names it. */
const STATUSES = {
	draft: () => t('pipelinq', 'Draft'),
	published: () => t('pipelinq', 'Published'),
	unpublished: () => t('pipelinq', 'Unpublished'),
}

/**
 * A form's status for its badge: "Published, needs a check" when publishing it now would be refused
 * (board PqIntakeForm, "Gekoppeld, controle nodig"). The badge keeps the colour of the stored status.
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 * @param {unknown} value The form's `status`.
 * @param {object} row The form.
 * @return {string} The status label.
 */
export function webFormStatus(value, row) {
	const status = String(value ?? '')
	if (!Object.hasOwn(STATUSES, status)) {
		return status
	}
	if (status === 'published' && webFormOverviewFor(row?.id)?.needsCheck === true) {
		return t('pipelinq', 'Published, needs a check')
	}
	return STATUSES[status]()
}

/**
 * A form's submits this month ("41 this month"); a form that is not published says so,
 * and a count still being read shows an ellipsis.
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 * @param {unknown} _value The column's value (unused; the row's id and status decide).
 * @param {object} row The form.
 * @return {string} The submits this month.
 */
export function webFormSubmissions(_value, row) {
	if (row?.status === 'draft') {
		return t('pipelinq', 'not yet published')
	}
	if (row?.status !== 'published') {
		return t('pipelinq', 'not published')
	}
	const overview = webFormOverviewFor(row?.id)
	if (overview === null) {
		return '…'
	}
	return t('pipelinq', '{count} this month', {
		count: Number(overview.submissionsThisMonth) || 0,
	})
}

/** The formatters for the Intake forms list. */
export const WEB_FORM_FORMATTERS = {
	webFormSource,
	webFormDestination,
	webFormStatus,
	webFormSubmissions,
}
