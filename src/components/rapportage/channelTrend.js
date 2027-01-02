// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The chart of contacts per channel over time (board PqChannelAnalysis,
 * "Contacten per kanaal"), worked out from `trend` of
 * GET /api/rapportage/channels. Pure functions, so the section only fetches.
 *
 * @spec openspec/specs/contactmomenten-rapportage/spec.md#requirement-channel-analytics
 */

/**
 * The periods on the x axis: every period any channel has, oldest first.
 *
 * @param {object} trend The endpoint's trend map, channel => {period: count}.
 * @return {Array<string>} The periods.
 */
export function trendCategories(trend) {
	const periods = new Set()
	for (const perPeriod of Object.values(trend || {})) {
		Object.keys(perPeriod || {}).forEach((period) => periods.add(period))
	}
	return [...periods].sort()
}

/**
 * One series per channel, busiest first, with a zero for a period the channel
 * has no contacts in, so every series lines up with the categories.
 *
 * @param {object} trend The endpoint's trend map.
 * @param {Array<string>} categories The periods, from trendCategories.
 * @param {(channel: string) => string} label How to name a channel.
 * @return {Array<{name: string, channel: string, data: Array<number>}>} The series.
 */
export function trendSeries(trend, categories, label) {
	return Object.entries(trend || {})
		.map(([channel, perPeriod]) => ({
			channel,
			name: label(channel),
			data: categories.map((period) => (perPeriod || {})[period] ?? 0),
		}))
		.sort(
			(a, b) =>
				b.data.reduce((sum, n) => sum + n, 0)
				- a.data.reduce((sum, n) => sum + n, 0),
		)
}
