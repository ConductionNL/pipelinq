// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The invoice split of a confirmed sale on the transaction detail view: one row per VAT rate with the rate,
 * the base, the VAT and the rate's description, for the bookkeeping posting.
 *
 * @spec openspec/specs/pos-nl-btw-engine/spec.md#scenario-render-invoice-breakdown-for-gl-reference
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', async (importOriginal) => {
	const actual = await importOriginal()
	return {
		...actual,
		default: Object.assign(Object.create(actual.default), {
			get: vi.fn().mockResolvedValue({ data: { total: 0, results: [] } }),
		}),
	}
})
vi.mock('@nextcloud/router', async (importOriginal) => ({
	...(await importOriginal()),
	generateUrl: (path) => '/index.php' + path,
}))

const { default: PosTransactionTotalsWidget } =
	await import('../../src/components/pos/PosTransactionTotalsWidget.vue')

function t(app, text, vars) {
	return String(text).replace(/\{(\w+)\}/g, (whole, key) =>
		vars && key in vars ? String(vars[key]) : whole,
	)
}
globalThis.t = t

const CONFIRMED = {
	id: 'tx-9',
	status: 'confirmed',
	subtotal: 150,
	totalTax: 25.5,
	total: 175.5,
	taxBreakdown: [
		{ rate: 21, base: 100, tax: 21 },
		{ rate: 9, base: 50, tax: 4.5 },
	],
	invoiceBreakdown: [
		{ rate: 21, base: 100, tax: 21, description: 'BTW 21%' },
		{ rate: 9, base: 50, tax: 4.5, description: 'BTW 9%' },
	],
}

describe('PosTransactionTotalsWidget invoice split', () => {
	it('shows one row per rate with the rate, base, VAT and description, lowest rate first', async () => {
		const wrapper = mount(PosTransactionTotalsWidget, {
			global: { mocks: { t } },
			props: { objectData: CONFIRMED },
		})
		await flushPromises()

		const section = wrapper.find('.pos-tx-totals__split')
		expect(section.exists()).toBe(true)
		expect(section.find('h4').text()).toBe('Invoice split')

		const headers = section.findAll('thead th').map((th) => th.text())
		expect(headers).toEqual(['Rate', 'Base', 'VAT', 'Description'])

		const body = section
			.findAll('tbody tr')
			.map((tr) =>
				tr.findAll('td').map((td) => td.text().replace(/\s+/g, ' ')),
			)
		expect(body).toHaveLength(2)
		expect(body[0][0]).toBe('9%')
		expect(body[0][1]).toContain('50,00')
		expect(body[0][2]).toContain('4,50')
		expect(body[0][3]).toBe('Reduced rate (9%)')
		expect(body[1][0]).toBe('21%')
		expect(body[1][1]).toContain('100,00')
		expect(body[1][2]).toContain('21,00')
		expect(body[1][3]).toBe('Standard rate (21%)')
	})

	it('shows no invoice split section when the sale has no per-rate rows at all', async () => {
		const wrapper = mount(PosTransactionTotalsWidget, {
			global: { mocks: { t } },
			props: { objectData: { id: 'tx-10', status: 'draft' } },
		})
		await flushPromises()
		expect(wrapper.find('.pos-tx-totals__split').exists()).toBe(false)
	})
})
