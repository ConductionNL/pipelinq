/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The recurring-revenue tile sums the field shillinq's SalesOrderLine
 * actually carries. It read `maandWaarde`, a name shillinq no longer has,
 * so the tile showed EUR 0 on every install.
 *
 * @spec openspec/changes/archive/2026-11-28-recurring-revenue-runrate-widget/specs/contract-renewal-tracking/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const dashboard = manifest.pages.find((p) => p.id === 'Dashboard')
const tile = dashboard.config.widgets.find((w) => w.id === 'mrr')

describe('recurring revenue tile', () => {
	it("sums monthValue over shillinq's recurring sales order lines", () => {
		expect(tile.type).toBe('stat')
		expect(tile.requiresApp).toBe('shillinq')
		expect(tile.content.source).toEqual({
			register: 'shillinq',
			schema: 'SalesOrderLine',
			metric: 'sum',
			field: 'monthValue',
			filter: { nature: 'RECURRING' },
		})
	})

	it('formats the run-rate as currency in the reporting currency (EUR by default)', () => {
		expect(tile.content.format).toEqual({
			style: 'currency',
			currency: '@config.currency',
			decimals: 0,
		})
	})
})
