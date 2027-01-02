// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { buildVisitPayloads, linkTaskToContactMoment } from './visitLog.js'

/**
 * Saving a logged visit, shared by the "Log a visit" button
 * (LogVisitAction) and the lead page's More menu (LogVisitModal): the
 * payloads for what the dialog holds, then the contact moment, then the
 * follow-up task, with the notices that follow.
 *
 * @spec openspec/specs/mobile-experience/spec.md#requirement-a-visit-is-logged-in-one-small-sheet-req-mob-003
 */

/**
 * The contact moment and follow-up task for what the dialog holds, for the
 * given client and lead and the signed-in user.
 *
 * @param {{note: string, followUpDate: string}} input From the dialog.
 * @param {string} clientId The client visited, or ''.
 * @param {string} leadId The lead the visit was about, or ''.
 * @return {{ticket: object, task: object|null}} The payloads.
 * @spec openspec/specs/mobile-experience/spec.md#requirement-a-visit-is-logged-in-one-small-sheet-req-mob-003
 */
export function visitPayloadsFor(input, clientId, leadId) {
	return buildVisitPayloads({
		...input,
		clientId: clientId || undefined,
		leadId: leadId || undefined,
		userId: window.OC?.getCurrentUser?.()?.uid,
		title: t('pipelinq', 'Visit'),
		taskSubject: t('pipelinq', 'Follow up on the visit'),
	})
}

/**
 * Store the contact moment, then the follow-up task when there is one.
 * A contact moment the store refuses throws, so the dialog can stay open
 * with the error. Once it is stored `onStored` runs, and a failed task is
 * only reported: a second save would log the visit twice.
 *
 * @param {object} store The object store.
 * @param {{ticket: object, task: object|null}} payloads From visitPayloadsFor.
 * @param {(saved: object) => void} onStored Runs once the contact moment is stored.
 * @return {Promise<object>} The stored contact moment.
 * @spec openspec/specs/mobile-experience/spec.md#requirement-a-visit-is-logged-in-one-small-sheet-req-mob-003
 */
export async function saveLoggedVisit(store, { ticket, task }, onStored) {
	const saved = await store.saveObject('ticket', ticket)
	if (!saved) {
		throw new Error(t('pipelinq', 'The visit could not be saved.'))
	}
	onStored(saved)
	if (task && !(await saveFollowUpTask(store, linkTaskToContactMoment(task, saved)))) {
		showError(
			t(
				'pipelinq',
				'The visit is saved, the follow-up task is not. Add it from the task list.',
			),
		)
		return saved
	}
	showSuccess(t('pipelinq', 'Visit logged'))
	return saved
}

/**
 * Run a visit save for a dialog host: `saving` is set while `work` runs,
 * a failure lands in the host's `error` (its own message, else a generic
 * one), and the host's `saving` is cleared at the end.
 *
 * @param {{saving: boolean, error: string}} host The component holding the state.
 * @param {() => Promise<void>} work The save, which throws on failure.
 * @return {Promise<void>}
 * @spec openspec/specs/mobile-experience/spec.md#requirement-a-visit-is-logged-in-one-small-sheet-req-mob-003
 */
export async function runVisitSave(host, work) {
	host.saving = true
	host.error = ''
	try {
		await work()
	} catch (e) {
		host.error = e?.message || t('pipelinq', 'The visit could not be saved.')
	} finally {
		host.saving = false
	}
}

/**
 * Save the follow-up task; false when it did not land.
 *
 * @param {object} store The object store.
 * @param {object} task The crmTask payload, linked to the contact moment.
 * @return {Promise<boolean>}
 * @spec openspec/specs/mobile-experience/spec.md#requirement-a-visit-is-logged-in-one-small-sheet-req-mob-003
 */
async function saveFollowUpTask(store, task) {
	try {
		return Boolean(await store.saveObject('crmTask', task))
	} catch {
		return false
	}
}
