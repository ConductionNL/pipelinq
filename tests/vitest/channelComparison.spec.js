// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { describe, expect, it } from 'vitest'
import {
	channelDeltas,
	comparisonRows,
	sortRows,
} from '../../src/components/rapportage/channelComparison.js'

const format = {
	label: (channel) => channel.toUpperCase(),
	color: () => '#000',
	shareText: (share, previous) =>
		previous === null ? share + '%' : share + '%, was ' + previous + '%',
}

describe('channel comparison rows (board PqChannelAnalysis)', () => {
	const perChannel = {
		balie: {
			total: 198,
			share: 8,
			fcrRate: 83,
			avgHandlingTime: '6:00',
			avgHandlingSeconds: 360,
			slaCompliance: 99,
			slaStatus: 'green',
			previous: {
				total: 254,
				share: 14,
				fcrRate: 81,
				avgHandlingSeconds: 390,
				slaCompliance: 99,
			},
		},
		telefoon: {
			total: 915,
			share: 38,
			fcrRate: 71,
			avgHandlingTime: '4:30',
			avgHandlingSeconds: 270,
			slaCompliance: 94,
			slaStatus: 'green',
			previous: {
				total: 953,
				share: 36,
				fcrRate: 73,
				avgHandlingSeconds: 250,
				slaCompliance: 93,
			},
		},
		chat: {
			total: 12,
			share: 1,
			fcrRate: 50,
			avgHandlingTime: '2:00',
			avgHandlingSeconds: 120,
			slaCompliance: 80,
			slaStatus: 'red',
			previous: null,
		},
	}

	it('puts the busiest channel first and carries the real figures', () => {
		const rows = comparisonRows(perChannel, format)
		expect(rows.map((row) => row.channel)).toEqual(['telefoon', 'balie', 'chat'])
		expect(rows[0]).toMatchObject({
			label: 'TELEFOON',
			total: 915,
			fcrRate: 71,
			slaCompliance: 94,
			avgHandlingTime: '4:30',
		})
	})

	it('shows zeros, 0:00 and green for a channel the endpoint sent no figures for', () => {
		const [row] = comparisonRows({ post: {} }, format)
		expect(row).toMatchObject({
			channel: 'post',
			total: 0,
			share: 0,
			shareText: '0%',
			shifted: false,
			fcrRate: 0,
			avgHandlingTime: '0:00',
			avgHandlingSeconds: 0,
			slaCompliance: 0,
			slaStatus: 'green',
		})
	})

	it('marks a share that moved more than 5 points and words it with the old share', () => {
		const rows = comparisonRows(perChannel, format)
		const balie = rows.find((row) => row.channel === 'balie')
		const telefoon = rows.find((row) => row.channel === 'telefoon')
		expect(balie.shifted).toBe(true)
		expect(balie.shareText).toBe('8%, was 14%')
		expect(telefoon.shifted).toBe(false)
		expect(telefoon.shareText).toBe('38%')
	})

	it('compares each figure with the period before', () => {
		const deltas = channelDeltas(
			perChannel.telefoon,
			perChannel.telefoon.previous,
		)
		expect(deltas.total).toEqual({ diff: -4, text: '▼ 4%', better: null })
		expect(deltas.handling).toEqual({ diff: 20, text: '▲ 0:20', better: false })
		expect(deltas.fcr).toEqual({ diff: -2, text: '▼ 2%', better: false })
		expect(deltas.sla).toEqual({ diff: 1, text: '▲ 1%', better: true })
	})

	it('has no changes for a channel without a period before', () => {
		expect(channelDeltas(perChannel.chat, null)).toEqual({})
	})

	it('sorts on any column, both ways', () => {
		const rows = comparisonRows(perChannel, format)
		expect(sortRows(rows, 'fcrRate', true).map((row) => row.channel)).toEqual([
			'balie',
			'telefoon',
			'chat',
		])
		expect(sortRows(rows, 'label', false).map((row) => row.channel)).toEqual([
			'balie',
			'chat',
			'telefoon',
		])
		expect(
			sortRows(rows, 'avgHandlingSeconds', false).map((row) => row.channel),
		).toEqual(['chat', 'telefoon', 'balie'])
	})
})
