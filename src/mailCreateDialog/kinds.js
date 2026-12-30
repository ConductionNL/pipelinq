// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The pipelinq schemas a mail can become, and the open-form action each opens
 * from OpenRegister's Mail panel. Kept apart from the dialog so the small entry
 * on Mail's page imports nothing else.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */

import { translate as t } from '@nextcloud/l10n'

export const MAIL_CREATE_KINDS = ['ticket', 'lead']

/**
 * The kind's name in the reader's language. OpenRegister's Mail panel titles
 * the schema's section with it instead of the schema's stored English title.
 *
 * @param {string} kind `ticket` or `lead`.
 * @return {string|null} The name, or null for another schema.
 */
export function mailCreateTitle(kind) {
	if (kind === 'ticket') {
		return t('pipelinq', 'Ticket')
	}
	if (kind === 'lead') {
		return t('pipelinq', 'Lead')
	}
	return null
}

/**
 * The form shows the fields in the order given, the mail's text in a
 * multi-line field. Create on the client picker opens the New client dialog,
 * which saves contact-first: the form's own nested create would post the client
 * without the `contactsUid` the schema requires.
 *
 * @param {Array<string>} keys The fields, in the order the form shows them.
 * @param {string} textKey The field that holds the mail's text.
 * @return {object} Per-field overrides.
 * @spec openspec/specs/client-forms/spec.md#requirement-one-client-dialog-that-returns-to-the-form-that-opened-it
 */
function fieldOrder(keys, textKey) {
	const overrides = {}
	keys.forEach((key, index) => {
		overrides[key] = { order: index + 1 }
	})
	overrides[textKey] = { ...overrides[textKey], widget: 'textarea' }
	if (overrides.client) {
		overrides.client.createModal = 'ClientCreateDialog'
	}
	return overrides
}

/**
 * The open-form action for a kind: the fields the person checks before saving
 * and the values every record from a mail carries.
 *
 * @param {string} kind `ticket` or `lead`.
 * @return {object|null} The action, or null for another schema.
 */
export function mailCreateAction(kind) {
	if (kind === 'ticket') {
		return {
			id: 'new-ticket-from-mail',
			type: 'open-form',
			register: 'pipelinq',
			schema: 'ticket',
			formTitle: 'New ticket from this mail',
			includeFields: [
				'title',
				'client',
				'contact',
				'priority',
				'category',
				'description',
			],
			fieldOverrides: fieldOrder(
				[
					'title',
					'client',
					'contact',
					'priority',
					'category',
					'description',
				],
				'description',
			),
			props: { ticketType: 'request', channel: 'email', status: 'new' },
			successMessage: 'Ticket created from the mail.',
		}
	}
	if (kind === 'lead') {
		return {
			id: 'new-lead-from-mail',
			type: 'open-form',
			register: 'pipelinq',
			schema: 'lead',
			formTitle: 'New lead from this mail',
			includeFields: [
				'title',
				'client',
				'contact',
				'pipeline',
				'priority',
				'notes',
			],
			fieldOverrides: fieldOrder(
				['title', 'client', 'contact', 'pipeline', 'priority', 'notes'],
				'notes',
			),
			props: { source: 'email', status: 'open' },
			successMessage: 'Lead created from the mail.',
		}
	}
	return null
}

/**
 * The action for a dialog opened from a mail: what the mail tells (the panel's
 * filled template, the sender's contact and client, the pipeline) seeds the
 * form over the action's own fixed values, which win where they overlap, so a
 * template can never turn a ticket into another ticket type.
 *
 * @param {object} action The kind's action.
 * @param {object} fromMail The values filled from the mail.
 * @return {object}
 */
export function actionFromMail(action, fromMail) {
	const values = {}
	for (const [key, value] of Object.entries(fromMail || {})) {
		if (value !== undefined && value !== null && value !== '') {
			values[key] = value
		}
	}
	return {
		...action,
		props: { ...values, ...(action.props || {}) },
	}
}
