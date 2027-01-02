// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { describe, expect, it } from 'vitest'
import {
	trendCategories,
	trendSeries,
} from '../../src/components/rapportage/channelTrend.js'

describe('contacts per channel over time (board PqChannelAnalysis)', () => {
	const trend = {
		email: { '2026-W37': 4, '2026-W36': 2 },
		telefoon: { '2026-W36': 20, '2026-W37': 18, '2026-W38': 15 },
	}

	it('puts every period any channel has on the axis, oldest first', () => {
		expect(trendCategories(trend)).toEqual(['2026-W36', '2026-W37', '2026-W38'])
		expect(trendCategories(undefined)).toEqual([])
	})

	it('gives the busiest channel first and a zero for a period it has no contacts in', () => {
		const series = trendSeries(trend, trendCategories(trend), (channel) =>
			channel.toUpperCase(),
		)
		expect(series).toEqual([
			{ channel: 'telefoon', name: 'TELEFOON', data: [20, 18, 15] },
			{ channel: 'email', name: 'EMAIL', data: [2, 4, 0] },
		])
	})
})
