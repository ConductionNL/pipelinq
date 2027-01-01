/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Forecast trend page is declared as a dashboard over one endpoint, and
 * each widget that the hand-written view drew is still on it.
 *
 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const TREND_URL = '/apps/pipelinq/api/forecast/trend'

function trendPage() {
	const fragment = JSON.parse(
		readFileSync(
			resolve(__dirname, '../../src/manifest.d/50-forecast.json'),
			'utf8',
		),
	)
	return fragment.pages.find((page) => page.id === 'ForecastTrend')
}

describe('the Forecast trend page', () => {
	it('is a declared dashboard, not a routed custom view', () => {
		const page = trendPage()

		expect(page.type).toBe('dashboard')
		expect(page.route).toBe('/forecast/trend')
		expect(page.component).toBeUndefined()
	})

	it('reads every widget from the one trend endpoint', () => {
		const widgets = trendPage().config.widgets

		expect(widgets.map((widget) => widget.id)).toEqual([
			'forecast-trend-chart',
			'forecast-trend-movements',
			'forecast-trend-slips',
			'forecast-trend-accuracy',
		])
		for (const widget of widgets) {
			expect(widget.content.endpointSource.url).toBe(TREND_URL)
		}
	})

	it('draws the three series and keeps the columns of the three tables', () => {
		const byId = Object.fromEntries(
			trendPage().config.widgets.map((widget) => [widget.id, widget]),
		)

		expect(byId['forecast-trend-chart'].content.endpointSource.series).toEqual([
			{ name: 'Commit', path: 'commit' },
			{ name: 'Best case', path: 'best_case' },
			{ name: 'Pipeline', path: 'pipeline' },
		])
		const keys = (id) => byId[id].content.columns.map((column) => column.key)
		expect(keys('forecast-trend-movements')).toEqual([
			'name',
			'direction',
			'amount',
		])
		expect(keys('forecast-trend-slips')).toEqual([
			'title',
			'slippedFrom',
			'closeDate',
			'reason',
		])
		expect(keys('forecast-trend-accuracy')).toEqual([
			'name',
			'weekOneCommit',
			'actual',
			'score',
		])
	})
})
