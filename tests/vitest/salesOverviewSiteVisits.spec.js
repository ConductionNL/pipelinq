/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The site-visits tile of the sales overview: Matomo's visits for the page's
 * own period, beside the pipeline figures, compared with the period before.
 *
 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-website-traffic-shows-next-to-the-pipeline-for-the-same-period
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

function read(path) {
	return JSON.parse(readFileSync(resolve(__dirname, '../..', path), 'utf8'))
}
const manifest = read('src/manifest.json')
const dashboard = manifest.pages.find((p) => p.id === 'Dashboard')
const tile = dashboard.config.widgets.find((w) => w.id === 'site-visits')
const routes = readFileSync(resolve(__dirname, '../../appinfo/routes.php'), 'utf8')

describe('sales overview site visits', () => {
	it('stands in the KPI row with the pipeline figures', () => {
		expect(dashboard.config.kpiRow).toContain('site-visits')
		expect(dashboard.config.kpiRow).toContain('weighted-forecast')
		expect(tile.type).toBe('stat')
	})

	it('reads the same period as the commercial tiles', () => {
		const forecast = dashboard.config.widgets.find(
			(w) => w.id === 'weighted-forecast',
		)
		expect(tile.content.endpointSource.params).toEqual(
			forecast.content.endpointSource.params,
		)
		expect(tile.content.endpointSource.url).toBe(
			'/apps/pipelinq/api/marketing/matomo/visits',
		)
		expect(routes).toMatch(
			/'marketingConnector#siteVisits',\s+'url' => '\/api\/marketing\/matomo\/visits',\s+'verb' => 'GET'/,
		)
	})

	it('compares with the period before and says when Matomo is not connected', () => {
		expect(tile.content.valueField).toBe('visits')
		expect(tile.content.previousField).toBe('previousPeriod.visits')
		expect(tile.content.emptyText).toBe('Matomo not connected')
	})

	it('opens the campaign report, a page that exists', () => {
		const ids = new Set(manifest.pages.map((p) => p.id))
		const fragments = import.meta.glob('../../src/manifest.d/*.json', {
			eager: true,
			import: 'default',
		})
		for (const fragment of Object.values(fragments)) {
			for (const page of fragment.pages || []) {
				ids.add(page.id)
			}
		}
		expect(ids.has(tile.content.route.name)).toBe(true)
	})

	it('has its words in Dutch', () => {
		const nl = read('l10n/source/nl.json').translations
		for (const key of [
			tile.title,
			tile.content.emptyText,
			tile.content.caption,
		]) {
			expect(nl[key], key).toBeTruthy()
			expect(nl[key]).not.toBe(key)
		}
	})
})
