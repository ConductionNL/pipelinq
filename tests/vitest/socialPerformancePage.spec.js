/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Social performance page is manifest config (pipelinq#6879): a dashboard
 * whose one table widget reads GET /api/social-performance, with a network
 * select in the header. Every function the old hand-written view offered is
 * still on the page: the seven numbers per post, the rate the server computed,
 * sorting on every column (the publication date and the follower count
 * included), the network scope and the empty text.
 *
 * @spec openspec/changes/declarative-pages-g3-2-social-performance/specs/social-metrics/spec.md#requirement-posts-are-ranked-by-engagement-rate-per-network
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const page = read('src/manifest.d/78-social-publishing.json').pages.find(
	(p) => p.id === 'SocialPerformance',
)
const nl = read('l10n/source/nl.json').translations
const table = page.config.widgets[0]

describe('the Social performance page', () => {
	it('is a dashboard on its old route, no longer a custom page', () => {
		expect(page.route).toBe('/social-performance')
		expect(page.type).toBe('dashboard')
		expect(page.component).toBeUndefined()
		expect(fs.existsSync(path.join(ROOT, 'src/views/social/SocialPerformanceView.vue'))).toBe(false)
		const registry = fs.readFileSync(path.join(ROOT, 'src/registry.js'), 'utf8')
		expect(registry).not.toContain('SocialPerformanceView')
	})

	it('reads the ranking endpoint once, scoped by the network select', () => {
		expect(table.type).toBe('object-table')
		expect(table.content.endpointSource).toEqual({
			url: '/apps/pipelinq/api/social-performance',
			params: { network: '@workspace.network?' },
			responsePath: 'data',
		})
		const [filter] = page.config.pageFilters
		expect(filter.key).toBe('network')
		expect(filter.default).toBe('')
		expect(filter.options.map((o) => o.value)).toEqual([
			'', 'mastodon', 'bluesky', 'linkedin', 'x', 'facebook', 'instagram', 'threads',
		])
	})

	it('shows the numbers per post and the server-computed rate, every column sortable', () => {
		expect(table.content.sortable).toBe(true)
		expect(table.content.columns.map((c) => c.key)).toEqual([
			'networkLabel',
			'publishedAt',
			'metrics.views',
			'metrics.likes',
			'metrics.comments',
			'metrics.shares',
			'followerCount',
			'engagementPercent',
		])
		const rate = table.content.columns.find((c) => c.key === 'engagementPercent')
		expect(rate.format).toEqual({ style: 'percent', decimals: 2 })
	})

	it('lays the table over the full width and says when nothing was published', () => {
		expect(page.config.layout).toEqual([
			expect.objectContaining({ widgetId: table.id, gridWidth: 12 }),
		])
		expect(table.content.emptyText).toBe('Nothing has been published yet.')
	})

	it('has Dutch for every label it shows', () => {
		const labels = [
			page.title,
			table.title,
			table.content.emptyText,
			...table.content.columns.map((c) => c.label),
			...page.config.pageFilters.flatMap((f) => [f.label, ...f.options.map((o) => o.label)]),
		]
		expect(labels.filter((label) => !nl[label])).toEqual([])
	})
})
