/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the service and resource detail pages share: loading the schema before
 * the edit dialog opens, saving the dialog's data and reporting back to it, and
 * saving a new object.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const showError = vi.fn()
const showSuccess = vi.fn()
vi.mock('@nextcloud/dialogs', () => ({ showError, showSuccess }))

const { loadEditSchema, saveEditedObject, saveNewObject } =
	await import('../../src/utils/bookingObjectActions.js')

beforeEach(() => {
	showError.mockClear()
	showSuccess.mockClear()
})

describe('loadEditSchema', () => {
	it('fetches the schema and lets the dialog open when it is there', async () => {
		const objectStore = { fetchSchema: vi.fn().mockResolvedValue() }

		const ok = await loadEditSchema({
			objectStore,
			objectType: 'appointmentService',
			schema: () => ({ title: 'Service' }),
			failure: 'no form',
		})

		expect(objectStore.fetchSchema).toHaveBeenCalledWith('appointmentService')
		expect(ok).toBe(true)
		expect(showError).not.toHaveBeenCalled()
	})

	it('shows the failure and keeps the dialog shut when there is no schema', async () => {
		const objectStore = { fetchSchema: vi.fn().mockResolvedValue() }

		const ok = await loadEditSchema({
			objectStore,
			objectType: 'appointmentResource',
			schema: () => null,
			failure: 'no form',
		})

		expect(ok).toBe(false)
		expect(showError).toHaveBeenCalledWith('no form')
	})
})

describe('saveEditedObject', () => {
	it('saves with the id, reports success and refreshes the object', async () => {
		const objectStore = {
			saveObject: vi.fn().mockResolvedValue({ id: 'r1' }),
			fetchObject: vi.fn().mockResolvedValue(),
		}
		const dialog = { setResult: vi.fn() }

		await saveEditedObject({
			objectStore,
			objectType: 'appointmentResource',
			id: 'r1',
			data: { name: 'Room' },
			dialog,
			failure: 'failed',
		})

		expect(objectStore.saveObject).toHaveBeenCalledWith('appointmentResource', {
			name: 'Room',
			id: 'r1',
		})
		expect(dialog.setResult).toHaveBeenCalledWith({ success: true })
		expect(objectStore.fetchObject).toHaveBeenCalledWith(
			'appointmentResource',
			'r1',
		)
	})

	it('reports the store error to the dialog and does not refresh on a failed save', async () => {
		const objectStore = {
			saveObject: vi.fn().mockResolvedValue(null),
			getError: vi.fn().mockReturnValue({ message: 'Name taken' }),
			fetchObject: vi.fn(),
		}
		const dialog = { setResult: vi.fn() }

		await saveEditedObject({
			objectStore,
			objectType: 'appointmentService',
			id: 's1',
			data: {},
			dialog,
			failure: 'failed',
		})

		expect(dialog.setResult).toHaveBeenCalledWith({ error: 'Name taken' })
		expect(objectStore.fetchObject).not.toHaveBeenCalled()
	})

	it('falls back to the given message when the store names no error', async () => {
		const objectStore = { saveObject: vi.fn().mockResolvedValue(null) }
		const dialog = { setResult: vi.fn() }

		await saveEditedObject({
			objectStore,
			objectType: 'appointmentService',
			id: 's1',
			data: {},
			dialog,
			failure: 'failed',
		})

		expect(dialog.setResult).toHaveBeenCalledWith({ error: 'failed' })
	})
})

describe('saveNewObject', () => {
	it('returns the saved object and says so', async () => {
		const objectStore = { saveObject: vi.fn().mockResolvedValue({ id: 'n1' }) }

		const saved = await saveNewObject({
			objectStore,
			objectType: 'appointmentService',
			data: { name: 'Cut' },
			failure: 'failed',
			success: 'saved',
		})

		expect(saved).toEqual({ id: 'n1' })
		expect(showSuccess).toHaveBeenCalledWith('saved')
	})

	it('returns null and shows the error when the save failed', async () => {
		const objectStore = {
			saveObject: vi.fn().mockResolvedValue(null),
			getError: vi.fn().mockReturnValue({ message: 'Denied' }),
		}

		const saved = await saveNewObject({
			objectStore,
			objectType: 'appointmentService',
			data: {},
			failure: 'failed',
			success: 'saved',
		})

		expect(saved).toBeNull()
		expect(showError).toHaveBeenCalledWith('Denied')
		expect(showSuccess).not.toHaveBeenCalled()
	})
})
