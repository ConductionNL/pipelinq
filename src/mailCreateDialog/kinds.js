// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The pipelinq schemas a mail can become, and the open-form action each opens
 * from OpenRegister's Mail panel. Kept apart from the dialog so the small entry
 * on Mail's page imports nothing else.
 *
 * @spec openspec/changes/mail-new-ticket-or-lead/specs/mail-to-ticket-or-lead/spec.md
 */

export const MAIL_CREATE_KINDS = ['ticket', 'lead']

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
			includeFields: ['title', 'client', 'contact', 'priority', 'category', 'description'],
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
			includeFields: ['title', 'client', 'contact', 'pipeline', 'priority', 'notes'],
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
