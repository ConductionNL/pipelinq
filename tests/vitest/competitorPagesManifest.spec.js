/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Competitors pages are manifest config: what the fragment declares for the
 * watches list and the events list. It checks the declaration, not the
 * rendering, which needs a running stack.
 *
 * @spec openspec/changes/declarative-pages-g1/specs/marketing-competitor-watches/spec.md
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const fragment = JSON.parse(
	readFileSync('src/manifest.d/79-marketing-search-intelligence.json', 'utf8'),
)
const page = (id) => fragment.pages.find((p) => p.id === id)
const column = (p, key) => p.config.columns.find((c) => c.key === key)

describe('the Competitors pages', () => {
	it('lists the watches from the watch-events endpoint, not as a custom page', () => {
		const watches = page('CompetitorWatches')

		expect(watches.type).toBe('index')
		expect(watches.component).toBeUndefined()
		expect(watches.config.entitySource).toBe('endpoint')
		expect(watches.config.sourceConfig).toEqual({
			url: '/apps/pipelinq/api/marketing/watch-events',
			rowsPath: 'watches',
		})
	})

	it("shows a watch's last outcome as its own column with every outcome named", () => {
		const outcome = column(page('CompetitorWatches'), 'lastOutcome')

		expect(outcome.enum).toEqual(['ok', 'not_configured', 'unavailable', 'refused', 'unparsable'])
		expect(outcome.enumLabels.unavailable).toBe('Could not reach it')
		expect(Object.keys(outcome.enumLabels)).toEqual(outcome.enum)
		expect(column(page('CompetitorWatches'), 'lastReason')).toBeDefined()
	})

	it('offers Run now on a row, posting to the per-watch run route', () => {
		const [run] = page('CompetitorWatches').config.actions

		expect(run).toMatchObject({
			id: 'run',
			label: 'Run now',
			type: 'api-call',
			method: 'POST',
			url: '/apps/pipelinq/api/marketing/competitor-watches/@objectId/run',
		})
	})

	it('lists the events from the same endpoint with the competitor name and the relevance', () => {
		const events = page('CompetitorWatchEvents')

		expect(events.type).toBe('index')
		expect(events.config.sourceConfig.rowsPath).toBe('events')
		expect(events.config.columns.map((c) => c.key)).toEqual([
			'seenAt',
			'competitorName',
			'title',
			'url',
			'kind',
			'relevanceScore',
			'diffSummary',
		])
	})

	it('reaches the events page from the menu', () => {
		const group = fragment.menu.find((m) => m.id === 'MarketingGroup')

		expect(group.children.map((c) => c.route)).toContain('CompetitorWatchEvents')
	})
})
