// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Board PqWeekOverview: the page is a declared dashboard whose header action
 * composes the review again, the body section's agent line says when the agent
 * wrote the summary, and the Dutch strings are in the catalogue.
 *
 * @spec openspec/changes/marketing-integrated-campaigns/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
 */

import { flushPromises, mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

const review = {
	weekStarting: '2026-09-28',
	summary: 'De Afvalvrije week leverde 212 aanvragen op.',
	highlights: ['Klikken 38% hoger'],
	suggestions: [],
	topicIdeas: [],
	degraded: [],
	agentAuthored: true,
	agentAuthoredBy: 'Navi',
	generatedAt: new Date(2026, 9, 5, 7, 0).toISOString(),
}
vi.mock('../../src/services/journeysApi.js', () => ({
	fetchWeeklyReview: vi.fn(async () => review),
}))
vi.mock('@nextcloud/l10n', () => ({ getCanonicalLocale: () => 'en-GB' }))
vi.mock('@nextcloud/vue', () => ({
	NcEmptyContent: { template: '<div />' },
	NcLoadingIcon: { template: '<i />' },
	NcNoteCard: { template: '<div><slot /></div>' },
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnStatusBadge: { props: ['label'], template: '<span>{{ label }}</span>' },
}))

globalThis.t = (_app, text, vars) =>
	vars ? text.replace(/\{(\w+)\}/g, (m, k) => vars[k]) : text
const { default: WeeklyReview } =
	await import('../../src/views/marketing/WeeklyReview.vue')
const nl = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
).translations

/**
 * @return {object} The WeeklyReviewPage entry of the manifest fragment.
 */
function weeklyReviewPage() {
	const fragment = JSON.parse(
		fs.readFileSync(
			path.resolve(
				__dirname,
				'../../src/manifest.d/79-marketing-journeys.json',
			),
			'utf8',
		),
	)
	return fragment.pages.find((page) => page.id === 'WeeklyReviewPage')
}

/**
 * @return {Promise<object>} The mounted section.
 */
async function mountPage() {
	const wrapper = mount(WeeklyReview, { global: { mocks: { t: globalThis.t } } })
	await flushPromises()
	return wrapper
}

describe('the weekly review as board PqWeekOverview', () => {
	it('is a dashboard page whose header action composes the review again', () => {
		const page = weeklyReviewPage()
		expect(page.type).toBe('dashboard')
		expect(page.route).toBe('/reports/weekly-review')
		expect(page.config.documentationUrl).toBeTruthy()
		expect(page.config.headerActions).toEqual([
			expect.objectContaining({
				id: 'compose-again',
				label: 'Compose again',
				type: 'api-call',
				method: 'POST',
				url: '/apps/pipelinq/api/weekly-review/generate',
				refresh: true,
			}),
		])
	})

	it('mounts the review as its one body section, registered as a section', () => {
		const page = weeklyReviewPage()
		expect(page.config.bodyWidgets).toEqual([
			expect.objectContaining({ component: 'WeeklyReviewView' }),
		])
		expect(page.config.layout).toEqual([])
		const registry = fs.readFileSync(
			path.resolve(__dirname, '../../src/registry.js'),
			'utf8',
		)
		expect(registry).toMatch(/WeeklyReviewView: \{\s+kind: 'section'/)
	})

	it('has the page strings in Dutch', () => {
		expect(nl['Compose again']).toBe('Opnieuw samenstellen')
		expect(nl['The weekly review is composed again.']).toBeTruthy()
		expect(nl['Newsletters, posts and search traffic of last week']).toBeTruthy()
	})

	it('says when the agent wrote the summary', async () => {
		const text = (await mountPage())
			.find('[data-testid="weekly-review-agent-mark"]')
			.text()
		expect(text).toMatch(
			/^An agent wrote this summary: Navi, on Monday 5 October/,
		)
		expect(text).toMatch(/07:00/)
	})

	it('has the agent line and the missing-sources note in Dutch', () => {
		expect(nl['An agent wrote this summary: {agent}, on {when}']).toBe(
			'Een agent schreef deze samenvatting: {agent}, op {when}',
		)
		expect(
			nl[
				'These sources hold nothing yet, so their absence here is missing data and not a zero: {sources}'
			],
		).toBe(
			'Deze bronnen bevatten nog niets, dus wat hier ontbreekt is ontbrekende data en geen nul: {sources}',
		)
	})
})
