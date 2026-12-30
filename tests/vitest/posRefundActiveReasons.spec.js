/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The refund form's reason picker offers only the active refund reasons: a
 * reason switched off stays out of the dropdown, one with no flag stays in.
 *
 * @spec openspec/specs/pos-refund-return/spec.md#scenario-2-refund-form-shows-only-active-reasons
 */

import { beforeAll, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDataTable: {},
	CnDetailCard: {},
	CnDetailGrid: {},
	CnDetailPage: {},
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {},
	NcCheckboxRadioSwitch: {},
	NcInputField: {},
	NcSelect: {},
	NcTextArea: {},
}))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => ({}) }))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => ({ getConfig: {}, fetchSettings: async () => {} }),
}))

let form

beforeAll(async () => {
	globalThis.t = (app, text) => text
	form = (await import('../../src/views/pos/PosRefundForm.vue')).default
}, 60000)

const REASONS = [
	{ id: 'r1', code: 'DAMAGED', name: 'Artikel beschadigd', isActive: true },
	{ id: 'r2', code: 'UNWANTED', name: 'Klant wil terug', isActive: true },
	{ id: 'r3', code: 'WRONG', name: 'Verkeerd artikel', isActive: true },
	{ id: 'r4', code: 'EXPIRED', name: 'Verlopen product', isActive: true },
	{ id: 'r5', code: 'ERROR', name: 'Kassa-fout', isActive: true },
	{ id: 'r6', code: 'OTHER', name: 'Overig', isActive: false },
]

describe('the refund reason picker', () => {
	it('leaves a reason with isActive false out of the dropdown', () => {
		const active = form.computed.activeReasons.call({ reasons: REASONS })

		expect(active.map((reason) => reason.code)).toEqual([
			'DAMAGED',
			'UNWANTED',
			'WRONG',
			'EXPIRED',
			'ERROR',
		])
		expect(active).toHaveLength(5)
	})

	it('keeps a reason that carries no isActive flag', () => {
		const active = form.computed.activeReasons.call({
			reasons: [{ id: 'r7', code: 'OTHER', name: 'Overig' }],
		})

		expect(active.map((reason) => reason.code)).toEqual(['OTHER'])
	})

	it('hands the picker the active reasons only', () => {
		const options = form.computed.reasonOptions.call({
			activeReasons: form.computed.activeReasons.call({ reasons: REASONS }),
		})

		expect(options).toHaveLength(5)
		expect(options.map((option) => option.id)).not.toContain('r6')
	})
})
