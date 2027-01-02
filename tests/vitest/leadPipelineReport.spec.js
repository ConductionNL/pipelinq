// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.

import { describe, expect, it } from 'vitest'
import {
	ALL_TIME,
	leadPipelineRequest,
	toLeadAnalytics,
} from '../../src/components/rapportage/leadPipelineReport.js'

describe('the lead pipeline request to the report engine', () => {
	it('asks for the shipped template as json over all time without dates', () => {
		expect(leadPipelineRequest()).toEqual({
			templateId: 'lead-pipeline',
			format: 'json',
			from: ALL_TIME.from,
			to: ALL_TIME.to,
		})
	})

	it('passes the period and the pipeline parameter', () => {
		expect(leadPipelineRequest({ from: '2026-01-01', to: '2026-12-31', pipeline: 'p1' })).toEqual({
			templateId: 'lead-pipeline',
			format: 'json',
			from: '2026-01-01',
			to: '2026-12-31',
			parameters: { pipeline: 'p1' },
		})
	})
})

describe('the engine document in the widgets\' shapes', () => {
	const document = {
		version: 1,
		sections: [
			{
				key: 'stageValues',
				type: 'grouped',
				table: { columns: ['stage', 'Leads', 'Value', 'Weighted'], rows: [['new', 3, 900, 270.5], ['won', 1, 500, 500]] },
			},
			{
				key: 'sourcePerformance',
				type: 'grouped',
				table: { columns: ['source', 'Leads', 'Won', 'Conversion', 'Average'], rows: [['web', 4, 1, 25, 500]] },
			},
			{ key: 'agingBuckets', type: 'histogram', groups: [{ key: '< 8', value: 2 }, { key: '8-14', value: 1 }, { key: '15-30', value: 0 }, { key: '31+', value: 4 }] },
			{ key: 'wonCount', type: 'metric', groups: [{ key: 'Won', value: 1 }], metric: { value: 1 } },
			{ key: 'lostCount', type: 'metric', groups: [{ key: 'Lost', value: 3 }] },
			{ key: 'winRate', type: 'metric', metric: { value: 25, decimals: 1 } },
			{ key: 'winRate', type: 'metric', comparison: 'previous-year', metric: { value: 99 } },
			{ key: 'avgWonValue', type: 'metric', metric: { value: 500 } },
			{ key: 'avgLostValue', type: 'metric', metric: { value: 133.33 } },
			{ key: 'daysToClose', type: 'metric', metric: { value: 12.5 } },
		],
	}

	it('reads the stage values and the source performance from the tables', () => {
		const out = toLeadAnalytics(document)
		expect(out.stageValues).toEqual([
			{ stage: 'new', count: 3, totalValue: 900, weightedValue: 270.5 },
			{ stage: 'won', count: 1, totalValue: 500, weightedValue: 500 },
		])
		expect(out.sourcePerformance).toEqual([
			{ source: 'web', total: 4, won: 1, conversionRate: 25, avgWonValue: 500 },
		])
	})

	it('counts the aging buckets in the old labels, without a value', () => {
		expect(toLeadAnalytics(document).agingBuckets).toEqual([
			{ bucket: '0-7d', count: 2, totalValue: 0 },
			{ bucket: '8-14d', count: 1, totalValue: 0 },
			{ bucket: '15-30d', count: 0, totalValue: 0 },
			{ bucket: '30d+', count: 4, totalValue: 0 },
		])
	})

	it('reads each win/loss figure from the requested period, not a comparison block', () => {
		expect(toLeadAnalytics(document).winLoss).toEqual({
			wonCount: 1,
			lostCount: 3,
			winRate: 25,
			avgWonValue: 500,
			avgLostValue: 133.33,
			avgDaysToClose: 12.5,
		})
	})

	it('answers empty figures for an empty document', () => {
		const out = toLeadAnalytics({})
		expect(out.stageValues).toEqual([])
		expect(out.sourcePerformance).toEqual([])
		expect(out.agingBuckets.map((b) => b.count)).toEqual([0, 0, 0, 0])
		expect(out.winLoss.wonCount).toBe(0)
	})
})
