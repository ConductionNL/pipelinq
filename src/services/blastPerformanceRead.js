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
 * Read the overview, the A/B tests and the attribution of the blasts of a period.
 *
 * @param {number} days How many days back; 0 for every blast.
 * @return {Promise<{overview: Array<object>, abTests: Array<object>, attribution: object}>} The page.
 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
 */
export function readBlastPerformance(days) {
	const key = String(Number(days) || 0)
	if (!reads.has(key)) {
		const url = generateUrl('/apps/pipelinq/api/blasts/performance')
		const read = axios
			.get(url, { params: { days: Number(days) || 0 } })
			.then(({ data }) => ({
				overview: data?.overview || [],
				abTests: data?.abTests || [],
				attribution: data?.attribution || { blasts: [], dealCount: 0, attributedValue: 0, currency: 'EUR' },
			}))
		read.catch(() => reads.delete(key))
		reads.set(key, read)
	}
	return reads.get(key)
}
