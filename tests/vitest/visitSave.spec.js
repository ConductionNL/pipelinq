/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * saveLoggedVisit and visitPayloadsFor, shared by LogVisitAction and
 * LogVisitModal.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/dialogs', () => dialogs)
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

const { runVisitSave, saveLoggedVisit, visitPayloadsFor } = await import(
	'../../src/services/visitSave.js'
)

describe('visitPayloadsFor', () => {
	beforeEach(() => {
		globalThis.window = { OC: { getCurrentUser: () => ({ uid: 'u1' }) } }
	})
	afterEach(() => {
		delete globalThis.window
	})

	it('links the contact moment to the client, the lead and the user', () => {
		const { ticket, task } = visitPayloadsFor({ note: ' Fine ' }, 'c1', 'l1')
		expect(ticket).toMatchObject({
			title: 'Visit',
			description: 'Fine',
			client: 'c1',
			lead: 'l1',
			assignee: 'u1',
			channel: 'visit',
		})
		expect(task).toBeNull()
	})

	it('leaves out an empty client or lead and names the follow-up task', () => {
		const { ticket, task } = visitPayloadsFor(
			{ note: 'n', followUpDate: '2026-03-08' },
			'',
			'',
		)
		expect(ticket.client).toBeUndefined()
		expect(ticket.lead).toBeUndefined()
		expect(task.subject).toBe('Follow up on the visit')
	})
})

describe('saveLoggedVisit', () => {
	beforeEach(() => {
		Object.values(dialogs).forEach((fn) => fn.mockReset())
	})

	it('stores the contact moment, runs onStored and says the visit is logged', async () => {
		const store = { saveObject: vi.fn().mockResolvedValue({ id: 't1' }) }
		const onStored = vi.fn()
		const saved = await saveLoggedVisit(store, { ticket: { a: 1 }, task: null }, onStored)
		expect(saved).toEqual({ id: 't1' })
		expect(store.saveObject).toHaveBeenCalledTimes(1)
		expect(store.saveObject).toHaveBeenCalledWith('ticket', { a: 1 })
		expect(onStored).toHaveBeenCalledWith({ id: 't1' })
		expect(dialogs.showSuccess).toHaveBeenCalledWith('Visit logged')
		expect(dialogs.showError).not.toHaveBeenCalled()
	})

	it('throws when the store refuses the contact moment, before onStored', async () => {
		const store = { saveObject: vi.fn().mockResolvedValue(null) }
		const onStored = vi.fn()
		await expect(
			saveLoggedVisit(store, { ticket: {}, task: { subject: 's' } }, onStored),
		).rejects.toThrow('The visit could not be saved.')
		expect(onStored).not.toHaveBeenCalled()
		expect(store.saveObject).toHaveBeenCalledTimes(1)
	})

	it('saves the follow-up task linked to the stored contact moment', async () => {
		const store = {
			saveObject: vi
				.fn()
				.mockResolvedValueOnce({ id: 't1' })
				.mockResolvedValueOnce({ id: 'task1' }),
		}
		await saveLoggedVisit(store, { ticket: {}, task: { subject: 's' } }, () => {})
		expect(store.saveObject.mock.calls[1][0]).toBe('crmTask')
		expect(store.saveObject.mock.calls[1][1]).toMatchObject({ subject: 's' })
		expect(dialogs.showSuccess).toHaveBeenCalledWith('Visit logged')
	})

	it.each([
		['answers nothing', (fn) => fn.mockResolvedValueOnce(null)],
		['throws', (fn) => fn.mockRejectedValueOnce(new Error('down'))],
	])('keeps the visit and says so when the task store %s', async (label, fail) => {
		const saveObject = vi.fn().mockResolvedValueOnce({ id: 't1' })
		fail(saveObject)
		const onStored = vi.fn()
		const saved = await saveLoggedVisit(
			{ saveObject },
			{ ticket: {}, task: { subject: 's' } },
			onStored,
		)
		expect(saved).toEqual({ id: 't1' })
		expect(onStored).toHaveBeenCalledTimes(1)
		expect(dialogs.showError).toHaveBeenCalledWith(
			'The visit is saved, the follow-up task is not. Add it from the task list.',
		)
		expect(dialogs.showSuccess).not.toHaveBeenCalled()
	})
})

describe('runVisitSave', () => {
	it('holds saving while the work runs and clears it afterwards', async () => {
		const host = { saving: false, error: 'old' }
		let during
		await runVisitSave(host, async () => {
			during = { saving: host.saving, error: host.error }
		})
		expect(during).toEqual({ saving: true, error: '' })
		expect(host).toEqual({ saving: false, error: '' })
	})

	it('puts the failure message on the host and clears saving', async () => {
		const host = { saving: false, error: '' }
		await runVisitSave(host, async () => {
			throw new Error('Store refused')
		})
		expect(host).toEqual({ saving: false, error: 'Store refused' })
	})

	it('falls back to the generic message when the failure has none', async () => {
		const host = { saving: false, error: '' }
		await runVisitSave(host, async () => {
			throw undefined
		})
		expect(host.error).toBe('The visit could not be saved.')
	})
})
