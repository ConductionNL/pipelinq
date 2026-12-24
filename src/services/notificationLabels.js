// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The words a person reads for each notification rule in their settings.
 *
 * pipelinq declares its notification rules in the register
 * (`x-openregister-notifications`), under keys like `newLead` and
 * `clientUpdated`. OpenRegister's preference list hands those keys to the
 * user settings without a label, and the settings printed the key. CnAppRoot
 * takes a `notificationLabels` map (nextcloud-vue change
 * notification-rule-labels-and-runtime-version), keyed `<schema>.<rule>`,
 * and the notification pane shows that label instead.
 *
 * A label says when the person hears something, from their side. A rule
 * that goes to the assignee or the owner says so ("assigned to me", "I
 * own"). tests/vitest/notificationLabels.spec.js fails when a rule in the
 * register has no label here, or a label has no en or nl entry.
 *
 * The translator is passed in, so the module stays free of a Nextcloud
 * runtime and the l10n check still sees every string as a literal.
 *
 * @spec openspec/specs/notifications/spec.md
 */

/**
 * The label of every notification rule pipelinq declares.
 *
 * @param {function(string, string): string} t The translator.
 * @return {Object<string, string>} Translated labels, keyed `<schema>.<rule>`.
 * @spec openspec/specs/notifications/spec.md
 */
export function notificationLabels(t) {
	return {
		'client.clientUpdated': t('pipelinq', 'A client I own changes'),
		'contact.newContact': t('pipelinq', 'A new contact is added'),
		'lead.newLead': t('pipelinq', 'A new lead comes in'),
		'lead.leadWon': t('pipelinq', 'A lead is won'),
		'lead.leadLost': t('pipelinq', 'A lead is lost'),
		'lead.leadUpdated': t('pipelinq', 'A lead assigned to me changes'),
		'ticket.newTicket': t('pipelinq', 'A new ticket comes in'),
		'ticket.ticketUpdated': t('pipelinq', 'A ticket assigned to me changes'),
		'ticket.chatWaiting': t('pipelinq', 'A website chat waits for a colleague'),
		'ticket.incomingCall': t(
			'pipelinq',
			'A call comes in for me or my sales team',
		),
		'ticket.incomingEmail': t(
			'pipelinq',
			'An email comes in for me or my sales team',
		),
		...taskLabels(t),
		...citizenCallbackLabels(t),
		'surveyResponse.detractorResponse': t(
			'pipelinq',
			'An unhappy customer needs a follow-up',
		),
		'salesContract.contractExpiring': t(
			'pipelinq',
			'A contract I own is up for renewal',
		),
	}
}

/**
 * The labels of the rules that tell a task's assignee about it.
 *
 * @param {function(string, string): string} t The translator.
 * @return {Object<string, string>} Translated labels, keyed `crmTask.<rule>`.
 */
function taskLabels(t) {
	return {
		'crmTask.taskCompleted': t('pipelinq', 'A task assigned to me is completed'),
		'crmTask.taskExpired': t('pipelinq', 'A task assigned to me expires'),
		'crmTask.taskUpdated': t('pipelinq', 'A task assigned to me changes'),
	}
}

/**
 * The labels of the rules that mail the citizen about a callback request.
 *
 * @param {function(string, string): string} t The translator.
 * @return {Object<string, string>} Translated labels, keyed `crmTask.<rule>`.
 * @spec openspec/changes/callback-citizen-notifications/specs/callback-management/spec.md#requirement-citizen-status-notification
 */
function citizenCallbackLabels(t) {
	const scheduled = t('pipelinq', 'The citizen hears their callback is scheduled')
	const attempted = t('pipelinq', 'The citizen hears we could not reach them')
	const completed = t('pipelinq', 'The citizen hears their callback is done')
	return {
		'crmTask.callbackScheduledCitizen': scheduled,
		'crmTask.callbackAttemptedCitizen': attempted,
		'crmTask.callbackCompletedCitizen': completed,
	}
}
