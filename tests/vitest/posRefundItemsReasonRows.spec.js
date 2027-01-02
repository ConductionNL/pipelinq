// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The refund detail lists each returned line with its own reason label.
 *
 * @spec openspec/specs/pos-refund-return/spec.md#scenario-11-reason-displayed-in-refund-detail
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const fetchRefundLines = vi.hoisted(() => vi.fn())
const fetchOriginalLines = vi.hoisted(() => vi.fn())
const store = vi.hoisted(() => ({
	fetchCollection: vi.fn(),
	getCollection: vi.fn(),
}))

vi.mock('@conduction/nextcloud-vue', () => ({
	CnIcon: {},
	CnWidgetWrapper: { template: '<div><slot /></div>' },
}))
vi.mock('@nextcloud/vue', () => ({ NcLoadingIcon: {} }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))
vi.mock('@nextcloud/event-bus', () => ({
	subscribe: vi.fn(),
	unsubscribe: vi.fn(),
}))
vi.mock('../../src/services/posRefundLines.js', () => ({
	fetchRefundLines,
	fetchOriginalLines,
}))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => store }))

globalThis.t = (_app, text) => text

const { default: PosRefundItemsWidget } =
	await import('../../src/components/pos/PosRefundItemsWidget.vue')

beforeEach(() => {
	vi.clearAllMocks()
	fetchRefundLines.mockResolvedValue([
		{
			id: 'r1',
			originalLine: 'o1',
			returnedQuantity: 1,
			returnReason: 'damaged',
		},
		{
			id: 'r2',
			originalLine: 'o2',
			returnedQuantity: 1,
			returnReason: 'unwanted',
		},
	])
	fetchOriginalLines.mockResolvedValue([
		{ id: 'o1', description: 'Laptop', quantity: 1 },
		{ id: 'o2', description: 'USB-C hub', quantity: 1 },
	])
	store.getCollection.mockReturnValue({
		results: [
			{ id: 'damaged', label: 'Damaged' },
			{ id: 'unwanted', label: 'Unwanted' },
		],
	})
})

describe('PosRefundItemsWidget reasons', () => {
	it('shows each returned line with its own reason label', async () => {
		const wrapper = mount(PosRefundItemsWidget, {
			props: {
				objectId: 'ref-1',
				objectData: { originalTransaction: 'tx-9' },
			},
			global: { mocks: { t: (_app, text) => text } },
		})
		await flushPromises()

		const rows = wrapper
			.findAll('tbody tr')
			.map((tr) => tr.findAll('td').map((td) => td.text()))
		expect(rows).toHaveLength(2)
		expect(rows[0][0]).toBe('Laptop')
		expect(rows[0][3]).toBe('Damaged')
		expect(rows[1][0]).toBe('USB-C hub')
		expect(rows[1][3]).toBe('Unwanted')
	})
})
