// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The rows of the channel comparison (board PqChannelAnalysis), worked out
 * from `perChannel` of GET /api/rapportage/channels. Pure functions, so the
 * section only fetches and the arithmetic is tested on its own.
 *
 * @spec openspec/specs/contactmomenten-rapportage/spec.md#requirement-channel-analytics
 */

/** A share that moved more than this many percentage points is a shift. */
export const SHIFT_POINTS = 5

/**
 * @param {number} seconds Seconds, may be negative.
 * @return {string} `M:SS` without a sign.
 */
function clock(seconds) {
	const abs = Math.abs(Math.round(seconds))
	return Math.floor(abs / 60) + ':' + String(abs % 60).padStart(2, '0')
}

/**
 * @param {number} diff The change.
 * @param {string} text The change without its arrow.
 * @param {boolean|null} better Whether the change is an improvement; null for neutral.
 * @return {{diff: number, text: string, better: boolean|null}} The delta.
 */
function delta(diff, text, better) {
	return {
		diff,
		text: (diff < 0 ? '▼ ' : '▲ ') + text,
		better: diff === 0 ? null : better,
	}
}

/**
 * The changes of one channel against the period before; empty without one.
 *
 * @param {object} row The channel's figures.
 * @param {object|null} previous The same figures for the period before.
 * @return {object} Deltas keyed total, handling, fcr, sla.
 */
export function channelDeltas(row, previous) {
	if (!previous) {
		return {}
	}
	const deltas = {}
	if (previous.total > 0) {
		deltas.total = totalDelta(row, previous)
	}
	deltas.handling = handlingDelta(row, previous)
	deltas.fcr = pointDelta(row, previous, 'fcrRate')
	deltas.sla = pointDelta(row, previous, 'slaCompliance')
	return deltas
}

/**
 * @param {object} row The channel's figures.
 * @param {object} previous The same figures for the period before, with a total above 0.
 * @return {object} The change in the number of contacts, in percent.
 */
function totalDelta(row, previous) {
	const pct = Math.round(((row.total - previous.total) / previous.total) * 100)
	return delta(pct, Math.abs(pct) + '%', null)
}

/**
 * @param {object} row The channel's figures.
 * @param {object} previous The same figures for the period before.
 * @return {object} The change in the average handling time; down is good.
 */
function handlingDelta(row, previous) {
	const seconds =
		(row.avgHandlingSeconds ?? 0) - (previous.avgHandlingSeconds ?? 0)
	return delta(seconds, clock(seconds), seconds < 0)
}

/**
 * @param {object} row The channel's figures.
 * @param {object} previous The same figures for the period before.
 * @param {string} key The percentage to compare.
 * @return {object} The change in percentage points; up is good.
 */
function pointDelta(row, previous, key) {
	const points = Math.round((row[key] ?? 0) - (previous[key] ?? 0))
	return delta(points, Math.abs(points) + '%', points > 0)
}

/**
 * The table rows, busiest channel first.
 *
 * @param {object} perChannel The endpoint's perChannel map.
 * @param {{label: (channel: string) => string, color: (channel: string) => string, shareText: (share: number, previous: number|null) => string}} format How to name, colour and word a row.
 * @return {Array<object>} The rows.
 */
export function comparisonRows(perChannel, format) {
	return Object.entries(perChannel || {})
		.map(([channel, row]) => comparisonRow(channel, row, format))
		.sort((a, b) => b.total - a.total)
}

/**
 * One channel's table row.
 *
 * @param {string} channel The channel.
 * @param {object} row The endpoint's figures for the channel.
 * @param {object} format How to name, colour and word a row (see comparisonRows).
 * @return {object} The row.
 */
function comparisonRow(channel, row, format) {
	const previous = row.previous ?? null
	const share = Math.round(row.share ?? 0)
	const previousShare = previous ? Math.round(previous.share ?? 0) : null
	const shifted =
		previousShare !== null && Math.abs(share - previousShare) > SHIFT_POINTS
	return {
		channel,
		label: format.label(channel),
		color: format.color(channel),
		share,
		shareText: format.shareText(share, shifted ? previousShare : null),
		shifted,
		...figuresOf(row),
		deltas: channelDeltas(row, previous),
	}
}

/**
 * A channel's own figures, with the value the table shows when one is missing.
 *
 * @param {object} row The endpoint's figures for the channel.
 * @return {{total: number, fcrRate: number, avgHandlingTime: string, avgHandlingSeconds: number, slaCompliance: number, slaStatus: string}} The figures.
 */
function figuresOf(row) {
	return {
		total: row.total ?? 0,
		fcrRate: row.fcrRate ?? 0,
		avgHandlingTime: row.avgHandlingTime ?? '0:00',
		avgHandlingSeconds: row.avgHandlingSeconds ?? 0,
		slaCompliance: row.slaCompliance ?? 0,
		slaStatus: row.slaStatus ?? 'green',
	}
}

/**
 * The rows sorted on one column.
 *
 * @param {Array<object>} rows The rows.
 * @param {string} key The column.
 * @param {boolean} descending Highest first.
 * @return {Array<object>} A sorted copy.
 */
export function sortRows(rows, key, descending) {
	const sign = descending ? -1 : 1
	return [...rows].sort((a, b) => {
		const x = a[key]
		const y = b[key]
		const order = typeof x === 'string' ? x.localeCompare(y) : x - y
		return sign * order
	})
}
