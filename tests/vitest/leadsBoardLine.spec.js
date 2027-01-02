/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The leads list as board PqLeads draws it: it opens on the default pipeline
 * as a removable filter, the count line names the pipeline's value and the
 * weighted forecast, each lead reads its client above the source, and the
 * Verouderd lens counts.
 *
 * @spec openspec/specs/leads-list-board-line/spec.md#requirement-the-leads-list-is-the-board
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const config = manifest.pages.find((page) => page.id === 'Leads').config

describe('the leads list as the board', () => {
	it('opens on the default pipeline as a removable filter', () => {
		// The server provides `defaultPipeline` in the config initial state
		// (LeadListConfig); without one the optional token drops the filter.
		expect(config.defaultFilters).toEqual({
			pipeline: '@config.defaultPipeline?',
		})
	})

	it('names the pipeline value and the weighted forecast on the count line', () => {
		expect(config.countValues.pipeline).toEqual({
			metric: 'sum',
			field: 'value',
			filter: { status: 'open' },
		})
		expect(config.countValues.weighted).toEqual({
			endpoint: '/apps/pipelinq/api/analytics/commercial',
			path: 'weightedForecast',
			followFilters: true,
		})
		expect(config.countText).toContain(
			'{pipeline|currency:EUR} in the pipeline, {weighted|currency:EUR} weighted',
		)
	})

	it("reads each lead's client above its source", () => {
		const title = config.columns.find((column) => column.key === 'title')
		expect(title.secondary).toBe('{client.name} · {source}')
		expect(config.extend).toEqual(['client', 'calculations'])
	})

	it('counts the Verouderd lens', () => {
		const lens = config.quickFilters.find(
			(filter) => filter.label === 'Out of date',
		)
		expect(lens.showCount).toBe(true)
		expect(lens.filter['@self[updated][lt]']).toBe(
			'@today-{@config.lead_stale_threshold_days}d',
		)
	})
})
