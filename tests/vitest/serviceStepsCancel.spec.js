// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Editing a service's steps works on a copy: cancelling leaves the service with the
 * steps it had, and nothing is saved.
 *
 * @spec openspec/specs/appointment-booking/spec.md#scenario-cancel-leaves-the-composition-as-it-was
 */

import { beforeAll, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('../../src/components/bookings/ServiceStepsEditor.vue', () => ({
	default: { name: 'A', render: () => null },
}))
vi.mock('../../src/dialogs/DeleteServiceDialog.vue', () => ({
	default: { name: 'B', render: () => null },
}))
vi.mock('../../src/views/bookings/ServiceForm.vue', () => ({
	default: { name: 'C', render: () => null },
}))
vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => ({ store: { objectTypeRegistry: {} } }),
}))

let ServiceDetail

beforeAll(async () => {
	globalThis.t = (app, text) => text
	ServiceDetail = (await import('../../src/views/bookings/ServiceDetail.vue'))
		.default
}, 60000)

describe('ServiceDetail cancelling the steps editor', () => {
	it('leaves the service with its two steps and saves nothing', () => {
		const objectStore = { saveObject: vi.fn() }
		const page = {
			steps: [
				{ name: 'Intake', durationMinutes: 15 },
				{ name: 'Handover', durationMinutes: 30 },
			],
			draftSteps: [],
			editingSteps: false,
			objectStore,
		}

		ServiceDetail.methods.startEditSteps.call(page)
		expect(page.editingSteps).toBe(true)
		expect(page.draftSteps).toEqual(page.steps)

		page.draftSteps.push({ name: 'Extra', durationMinutes: 5 })
		page.draftSteps[0].name = 'Renamed'
		ServiceDetail.methods.cancelEditSteps.call(page)

		expect(page.editingSteps).toBe(false)
		expect(page.draftSteps).toEqual([])
		expect(page.steps).toEqual([
			{ name: 'Intake', durationMinutes: 15 },
			{ name: 'Handover', durationMinutes: 30 },
		])
		expect(objectStore.saveObject).not.toHaveBeenCalled()
	})
})
