/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The line items of the leads on the pipeline board: the lead ids among the
 * board items, the items grouped per lead with the products they name, those
 * products' names, and the per-product totals, highest first.
 *
 * @spec openspec/changes/archive/2026-06-14-lead-product-link/tasks.md#task-4.1
 */

import { describe, expect, it } from 'vitest'
import {
	boardLeadIds,
	groupLeadProducts,
	productNames,
	productTotals,
} from '../../src/views/pipeline/leadProductBreakdown.js'

describe('boardLeadIds', () => {
	it('keeps the ids of the leads only, and skips items without an id', () => {
		const ids = boardLeadIds([
			{ _schemaSlug: 'lead', id: 'l1' },
			{ _schemaSlug: 'ticket', id: 't1' },
			{ _schemaSlug: 'lead' },
			{ _schemaSlug: 'lead', id: 'l2' },
		])

		expect([...ids]).toEqual(['l1', 'l2'])
	})
})

describe('groupLeadProducts', () => {
	const items = [
		{ lead: 'l1', product: 'p1', total: 10 },
		{ lead: 'l1', product: 'p2', total: 5 },
		{ lead: 'l2', product: 'p1', total: 7 },
		{ lead: 'other', product: 'p9', total: 99 },
		{ product: 'p8', total: 1 },
		{ lead: 'l2', total: 3 },
	]

	it('groups the items per board lead, in order, and names only their products', () => {
		const { byLead, productIds } = groupLeadProducts(
			items,
			new Set(['l1', 'l2']),
		)

		expect(byLead.l1.map((lp) => lp.product)).toEqual(['p1', 'p2'])
		expect(byLead.l2).toHaveLength(2)
		expect(byLead.other).toBeUndefined()
		expect([...productIds].sort()).toEqual(['p1', 'p2'])
	})

	it('answers nothing for no collection or no leads', () => {
		expect(groupLeadProducts(null, new Set(['l1']))).toEqual({
			byLead: {},
			productIds: new Set(),
		})
		expect(groupLeadProducts(items, new Set())).toEqual({
			byLead: {},
			productIds: new Set(),
		})
	})
})

describe('productNames', () => {
	it('names the wanted products, a nameless one by its id, and leaves the others out', () => {
		const names = productNames(
			[
				{ id: 'p1', name: 'Widget' },
				{ id: 'p2' },
				{ id: 'p3', name: 'Unwanted' },
			],
			new Set(['p1', 'p2']),
		)

		expect(names).toEqual({ p1: 'Widget', p2: 'p2' })
		expect(productNames(null, new Set(['p1']))).toEqual({})
	})
})

describe('productTotals', () => {
	it('sums count and total per product, highest total first, with the product name or its id', () => {
		const totals = productTotals(
			[
				{ product: 'p1', total: 10 },
				{ product: 'p2', total: '25.5' },
				{ product: 'p1', total: 5 },
				{ product: 'p3', total: 'abc' },
				{ total: 100 },
			],
			{ p1: 'Widget', p2: 'Gadget' },
		)

		expect(totals).toEqual([
			{ product: 'p2', name: 'Gadget', count: 1, total: 25.5 },
			{ product: 'p1', name: 'Widget', count: 2, total: 15 },
			{ product: 'p3', name: 'p3', count: 1, total: 0 },
		])
	})

	it('answers nothing for no line items', () => {
		expect(productTotals([], {})).toEqual([])
	})
})
