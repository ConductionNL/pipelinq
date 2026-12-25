/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The request list's search and filters in the browser (request-management,
 * Request List View and Enhanced Search with Faceted Filtering).
 *
 * The run makes five requests whose titles share one marker, so every
 * assertion narrows the list to the run's own rows first and the demo tickets
 * do not count. The requests are removed afterwards.
 *
 * @e2e request-management::filter-by-status
 * @e2e request-management::filter-by-priority
 * @e2e request-management::filter-by-assignee
 * @e2e request-management::filter-by-channel
 * @e2e request-management::combine-multiple-filters
 * @e2e request-management::search-requests-by-keyword
 * @e2e request-management::faceted-filter-counts
 * @e2e request-management::facet-selection-narrows-results-and-updates-counts
 * @e2e request-management::full-text-search-combined-with-facets
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { clickQuickFilter, navClick, openApp } from '../helpers/pipelinq.ts'

const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const stamp = `rq${Date.now().toString(36)}`
const made: string[] = []

/** One JSON call issued from inside the logged-in page. */
async function api(
	page: Page,
	method: string,
	path: string,
	body?: unknown,
): Promise<{ status: number; json: any; text: string }> {
	return await page.evaluate(
		async ({ method, path, body }) => {
			const res = await fetch(path, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken: (window as any).OC?.requestToken || '',
					'OCS-APIREQUEST': 'true',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const text = await res.text()
			let json: any = null
			try {
				json = text ? JSON.parse(text) : null
			} catch {
				/* not JSON */
			}
			return { status: res.status, json, text: text.slice(0, 600) }
		},
		{ method, path, body },
	)
}

/** The run's requests: title suffix -> fields. */
const REQUESTS: Record<string, Record<string, unknown>> = {
	A: { status: 'new', priority: 'urgent', channel: 'email', assignee: 'admin' },
	B: { status: 'in_progress', priority: 'high', channel: 'phone' },
	C: {
		status: 'in_progress',
		priority: 'normal',
		channel: 'email',
		description: `Jaarlijks ONDERHOUD${stamp} van de speeltoestellen`,
	},
	D: { status: 'new', priority: 'high', channel: 'phone', assignee: 'admin' },
	E: { status: 'in_progress', priority: 'high', channel: 'email' },
}

/** The visible title of one of the run's requests. */
function titleOf(key: string): string {
	return key === 'D'
		? `Onderhoud${stamp} straatverlichting D`
		: `Verzoek ${stamp} ${key}`
}

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	await openApp(page)
	for (const [key, fields] of Object.entries(REQUESTS)) {
		// A ticket starts in "new" (the lifecycle refuses another first
		// status), so a request in progress is created and then moved.
		const { status, ...rest } = fields
		const res = await api(page, 'POST', `${OR}/ticket`, {
			title: titleOf(key),
			ticketType: 'request',
			...rest,
		})
		expect(res.status, res.text).toBeLessThan(300)
		const id = String(res.json?.id || res.json?.['@self']?.id || res.json?.uuid)
		made.push(id)
		if (status !== 'new') {
			const moved = await api(page, 'PATCH', `${OR}/ticket/${id}`, { status })
			expect(moved.status, moved.text).toBeLessThan(300)
		}
	}
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await openApp(page)
	for (const id of made) {
		await api(page, 'DELETE', `${OR}/ticket/${id}`)
	}
	await page.close()
})

/** Open the ticket list on the Requests lens with the filter panel open. */
async function openRequestFilters(page: Page): Promise<Locator> {
	await openApp(page)
	await navClick(page, 'All tickets', /\/tickets/)
	await clickQuickFilter(page, 'Requests')
	await page.getByRole('button', { name: 'Filter', exact: true }).click()
	const panel = page.locator('.app-sidebar').first()
	await expect(panel.getByText('Filters', { exact: true })).toBeVisible({
		timeout: 15000,
	})
	return panel
}

/** The list's rows that belong to this run. */
function ownRows(page: Page): Locator {
	return page
		.locator('#content-vue')
		.locator('tbody tr, .cn-data-table__row, .cn-card-grid__card')
		.filter({ hasText: stamp })
}

/** Expect exactly these of the run's requests in the list. */
async function expectShown(page: Page, keys: string[]): Promise<void> {
	await expect(ownRows(page)).toHaveCount(keys.length, { timeout: 20000 })
	for (const key of keys) {
		await expect(ownRows(page).filter({ hasText: titleOf(key) })).toHaveCount(1)
	}
}

/** Type in the list's search field. */
async function search(page: Page, text: string): Promise<void> {
	const field = page
		.locator('#content-vue input.cn-actions-bar__search-input')
		.first()
	await field.fill(text)
}

/** One facet's option rows in the filter panel. */
function facetRows(page: Page, field: string): Locator {
	return page
		.getByTestId(`cn-index-sidebar-checklist-${field}`)
		.getByTestId('cn-index-sidebar-checklist-row')
}

/** One facet option's row, found by its label. */
function option(page: Page, field: string, label: RegExp): Locator {
	return facetRows(page, field).filter({
		has: page.locator('.cn-index-sidebar__checklist-label', { hasText: label }),
	})
}

/** Expect a facet to count exactly these options (label -> count). */
async function expectCounts(
	page: Page,
	field: string,
	counts: Array<[RegExp, number]>,
): Promise<void> {
	await expect(facetRows(page, field)).toHaveCount(counts.length, {
		timeout: 20000,
	})
	for (const [label, count] of counts) {
		await expect(
			option(page, field, label).locator('.cn-index-sidebar__checklist-count'),
		).toHaveText(String(count), { timeout: 20000 })
	}
}

/** Tick or untick one facet option. */
async function toggle(page: Page, field: string, label: RegExp): Promise<void> {
	await option(page, field, label).locator('input[type="checkbox"]').click()
}

const NEW = /^(new|New|Nieuw)$/
const IN_PROGRESS = /^(in_progress|In progress|In behandeling)$/
const HIGH = /^(high|High|Hoog)$/
const NORMAL = /^(normal|Normal|Normaal)$/
const URGENT = /^(urgent|Urgent|Spoed)$/
const EMAIL = /^(email|Email|E-mail)$/
const PHONE = /^(phone|Phone|Telefoon)$/
const ADMIN = /^admin$/

test("the filter panel counts the run's requests per value and narrows the list by each facet", async ({
	page,
}) => {
	await openRequestFilters(page)
	await search(page, stamp)
	await expectShown(page, ['A', 'B', 'C', 'D', 'E'])

	// faceted-filter-counts: every facet counts the matching requests.
	await expectCounts(page, 'status', [
		[NEW, 2],
		[IN_PROGRESS, 3],
	])
	await expectCounts(page, 'priority', [
		[HIGH, 3],
		[NORMAL, 1],
		[URGENT, 1],
	])
	await expectCounts(page, 'channel', [
		[EMAIL, 3],
		[PHONE, 2],
	])
	await expectCounts(page, 'assignee', [[ADMIN, 2]])

	// filter-by-status, and facet-selection-narrows-results-and-updates-counts:
	// the other facets now count only the new requests.
	await toggle(page, 'status', NEW)
	await expectShown(page, ['A', 'D'])
	await expectCounts(page, 'priority', [
		[HIGH, 1],
		[URGENT, 1],
	])
	await expectCounts(page, 'channel', [
		[EMAIL, 1],
		[PHONE, 1],
	])
	await toggle(page, 'status', NEW)
	await expectShown(page, ['A', 'B', 'C', 'D', 'E'])

	// filter-by-priority
	await toggle(page, 'priority', URGENT)
	await expectShown(page, ['A'])
	await toggle(page, 'priority', URGENT)

	// filter-by-channel
	await toggle(page, 'channel', EMAIL)
	await expectShown(page, ['A', 'C', 'E'])
	await toggle(page, 'channel', EMAIL)

	// filter-by-assignee
	await toggle(page, 'assignee', ADMIN)
	await expectShown(page, ['A', 'D'])
	await toggle(page, 'assignee', ADMIN)

	// combine-multiple-filters: in progress AND high.
	await toggle(page, 'status', IN_PROGRESS)
	await expectShown(page, ['B', 'C', 'E'])
	await toggle(page, 'priority', HIGH)
	await expectShown(page, ['B', 'E'])
	// The final slice, asserted in the test itself: only B and E remain.
	await expect(ownRows(page)).toHaveCount(2, { timeout: 20000 })
	await expect(ownRows(page).filter({ hasText: titleOf('B') })).toHaveCount(1)
	await expect(ownRows(page).filter({ hasText: titleOf('E') })).toHaveCount(1)
})

test('the search matches title and description regardless of case, and combines with a facet', async ({
	page,
}) => {
	await openRequestFilters(page)

	// search-requests-by-keyword: one request carries the word in its title
	// ("Onderhoud…"), another in its description in capitals ("ONDERHOUD…");
	// a lower-case search finds both and nothing else.
	await search(page, `onderhoud${stamp}`)
	await expectShown(page, ['C', 'D'])

	// full-text-search-combined-with-facets: the facets count the search's
	// results, and a facet narrows them further.
	await expectCounts(page, 'priority', [
		[HIGH, 1],
		[NORMAL, 1],
	])
	await toggle(page, 'priority', HIGH)
	await expectShown(page, ['D'])
	await expectCounts(page, 'channel', [[PHONE, 1]])
	// The final slice, asserted in the test itself: only D remains.
	await expect(ownRows(page)).toHaveCount(1, { timeout: 20000 })
	await expect(ownRows(page).filter({ hasText: titleOf('D') })).toHaveCount(1)
})
