// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
//
// Cell formatters for the Intake forms list (board PqIntakeFormulier): where
// a form's questions live, and what a submit becomes. The webForm schema is
// lib/Settings/register.d/26-web-form.json.
//
// @spec openspec/changes/website-forms-submit-into-tickets/tasks.md#task-3.5

import { translate as t } from '@nextcloud/l10n'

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
 * Where a form's questions live: in a Nextcloud Forms form, or in pipelinq's own public form.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/tasks.md#task-3.5
 * @param {unknown} value The form's `formsFormId`.
 * @return {string} The source.
 */
export function webFormSource(value) {
	return Number(value) > 0
		? t('pipelinq', 'Nextcloud Forms')
		: t('pipelinq', 'pipelinq\'s public form')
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
 * @spec openspec/changes/website-forms-submit-into-tickets/tasks.md#task-3.5
 * @param {unknown} value The form's `destination` ({register, schema}).
 * @param {object} row The form.
 * @return {string} The destination, or '' when the form names none.
 */
export function webFormDestination(value, row) {
	const writes = Array.isArray(row?.writes) && row.writes.length > 0
		? row.writes.filter((write) => write && write.schema)
		: [{ schema: value?.schema, mapping: row?.mapping }].filter((write) => write.schema)
	if (writes.length === 0) {
		return ''
	}

	const fixed = row?.mapping?.fixed ?? writes.map((write) => write.mapping?.fixed).find(Boolean) ?? {}
	let text = writes.map((write) => destinationName(String(write.schema), write.mapping?.fixed ?? fixed)).join(' + ')
	if (fixed.category) {
		text += t('pipelinq', ', category {category}', { category: String(fixed.category) })
	}
	if (fixed.channel) {
		text += t('pipelinq', ', channel {channel}', { channel: String(fixed.channel) })
	}
	return text
}

/** The formatters for the Intake forms list. */
export const WEB_FORM_FORMATTERS = {
	webFormSource,
	webFormDestination,
}
