// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The per-rate VAT table of the POS transaction totals: rate, base and VAT
 * per row, the Description column of the invoice split, the hidden caption
 * and the empty row.
 *
 * @spec openspec/specs/pos-nl-btw-engine/spec.md#req-btw-005-tax-breakdown-display-on-detail-view
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import PosVatTable from '../../src/components/pos/PosVatTable.vue'
import { formatEur, rateLabel } from '../../src/services/posTotals.js'

const ROWS = [
	{ rate: 21, base: 100, tax: 21 },
	{ rate: 9, base: 50, tax: 4.5 },
]

/**
 * @param {object} props The table's props.
 * @return {object} The mounted table.
 */
function mountIt(props = {}) {
	return mount(PosVatTable, {
		props,
		global: { mocks: { t: (_app, text) => text } },
	})
}

function cells(w) {
	return w.findAll('tbody tr').map((tr) => tr.findAll('td').map((td) => td.text()))
}

describe('PosVatTable', () => {
	it('shows rate, base and VAT per row, the amounts right-aligned', () => {
		const w = mountIt({ rows: ROWS })
		expect(w.findAll('th').map((th) => th.text())).toEqual([
			'Rate',
			'Base',
			'VAT',
		])
		expect(cells(w)).toEqual([
			['21%', formatEur(100), formatEur(21)],
			['9%', formatEur(50), formatEur(4.5)],
		])
		expect(w.findAll('td.num')).toHaveLength(4)
		expect(w.find('caption').exists()).toBe(false)
	})

	it('adds the rate description for the invoice split', () => {
		const w = mountIt({ rows: ROWS, withDescription: true })
		expect(w.findAll('th').at(-1).text()).toBe('Description')
		expect(cells(w).map((row) => row[3])).toEqual([rateLabel(21), rateLabel(9)])
	})

	it('names the table in a visually hidden caption', () => {
		const caption = mountIt({ rows: ROWS, caption: 'Tax return' }).find(
			'caption',
		)
		expect(caption.text()).toBe('Tax return')
		expect(caption.classes()).toContain('hidden-visually')
	})

	it('shows the empty text across all columns when there are no rows', () => {
		const plain = mountIt({ emptyText: 'No items' })
		expect(cells(plain)).toEqual([['No items']])
		expect(plain.find('td').attributes('colspan')).toBe('3')
		const split = mountIt({ emptyText: 'No items', withDescription: true })
		expect(split.find('td').attributes('colspan')).toBe('4')
		expect(cells(mountIt())).toEqual([])
		expect(cells(mountIt({ rows: ROWS, emptyText: 'No items' }))).toHaveLength(2)
	})
})
