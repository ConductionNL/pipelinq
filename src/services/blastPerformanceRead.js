/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * One read for the Blast performance page, shared by its three tabs.
 *
 * @spec openspec/changes/declarative-pages-g3-1-blast-performance/specs/marketing-analytics/spec.md
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** How long an answer is shared, in ms: long enough for the tabs of one visit, short enough that a return shows fresh numbers. */
const SHARE_MS = 30 * 1000

/** The read in flight or answered, by period, so the tabs of one page share it. */
const reads = new Map()

/**
 * Forget the answers, so the next read asks again.
 *
 * @return {void}
 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
 */
export function forgetBlastPerformance() {
	reads.clear()
}

/**
 * Whether a held read is still fresh enough to share.
 *
 * @param {({read: Promise<object>, at: number}|undefined)} held The held read.
 * @return {boolean} True when it exists and is younger than the share window.
 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
 */
function isFresh(held) {
	return held !== undefined && Date.now() - held.at <= SHARE_MS
}

/**
 * Ask the endpoint for the page of a period, with the missing parts filled in.
 *
 * @param {number} days How many days back; 0 for every blast.
 * @return {Promise<object>} The page.
 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
 */
function fetchPage(days) {
	const url = generateUrl('/apps/pipelinq/api/blasts/performance')
	return axios.get(url, { params: { days } }).then(({ data }) => ({
		overview: data?.overview || [],
		abTests: data?.abTests || [],
		attribution: data?.attribution || { blasts: [], dealCount: 0, attributedValue: 0, currency: 'EUR' },
	}))
}

/**
 * Read the overview, the A/B tests and the attribution of the blasts of a period.
 *
 * @param {number} days How many days back; 0 for every blast.
 * @return {Promise<{overview: Array<object>, abTests: Array<object>, attribution: object}>} The page.
 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
 */
export function readBlastPerformance(days) {
	const period = Number(days) || 0
	const key = String(period)
	if (!isFresh(reads.get(key))) {
		const read = fetchPage(period)
		read.catch(() => reads.delete(key))
		reads.set(key, { read, at: Date.now() })
	}
	return reads.get(key).read
}
