/*!
 * SPDX-FileCopyrightText: 2026 Pipelinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 behavioral e2e coverage for the Queue page (/queue).
 * Maps to openspec/changes/retire-queue-concept/specs/retire-queue-concept/spec.md.
 *
 * The queue is a FILTER, not a collection, so the assertions here are about the
 * filter holding: every row unassigned, and the row count strictly below the
 * unfiltered index. A page that silently dropped its base filter would render a
 * healthy-looking table of every ticket in the app, which is exactly the failure
 * `assignee_isnull=true` produced before the sentinel spelling replaced it.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	assertNoHardError,
	gotoAppRoute,
	navClick,
	openApp,
	openIndexSearch,
	trackPipelinqErrors,
} from '../helpers/pipelinq.ts'

/** OpenRegister's objects endpoint for tickets. */
const TICKETS = '/index.php/apps/openregister/api/objects/pipelinq/ticket'

/** The statuses the queue's base filter leaves out (manifest page Queue). */
const CLOSED = ['resolved', 'completed', 'rejected', 'converted', 'closed']

/** A marker in every title this spec writes, so a search finds only its own tickets. */
const MARK = `e2e-queue-${Date.now().toString(36)}`

/** Tickets this run made, removed in afterAll. */
const made: string[] = []

/**
 * Create a ticket through OpenRegister and remember it for cleanup.
 *
 * @param page An admin page.
 * @param data The ticket.
 * @return The new ticket's id.
 */
async function ticket(page: Page, data: Record<string, unknown>): Promise<string> {
	const token = (await (await page.request.get('/index.php/csrftoken')).json())
		.token
	const res = await page.request.post(TICKETS, {
		headers: { requesttoken: token, 'Content-Type': 'application/json' },
		data,
	})
	expect(res.status(), `create ticket: ${await res.text()}`).toBeLessThan(300)
	const body = await res.json()
	const id = String(body.id ?? body['@self']?.id ?? '')
	expect(id, 'the new ticket has an id').not.toBe('')
	made.push(id)
	return id
}

/**
 * The tickets of the queue's next list read, while `act` runs.
 *
 * @param page The page.
 * @param act What makes the page read its list.
 * @return The results of that read.
 */
async function listedWhile(
	page: Page,
	act: () => Promise<unknown>,
): Promise<Record<string, any>[]> {
	// The list read, not the one-row `_facets` read the page sends beside it.
	const listed = page.waitForResponse(
		(res) =>
			/\/objects\/pipelinq\/ticket\?/.test(res.url())
			&& res.url().includes('_page=')
			&& !res.url().includes('_facets=')
			&& res.request().method() === 'GET',
		{ timeout: 30000 },
	)
	await act()
	return (await (await listed).json()).results ?? []
}

/**
 * The value of a ticket field that may come back as a string or a reference.
 *
 * @param value The stored value.
 * @return The value as a string, '' when empty.
 */
function plain(value: unknown): string {
	if (value && typeof value === 'object') {
		return String((value as Record<string, unknown>).id ?? '')
	}
	return value === null || value === undefined ? '' : String(value)
}

/**
 * The row of one ticket on the index.
 *
 * @param page The page.
 * @param id The ticket id.
 */
function row(page: Page, id: string) {
	return page.locator(`[data-testid="cn-object-row"][data-testid-row-id="${id}"]`)
}

/**
 * Open the queue and search it for this run's marker.
 *
 * @param page The page.
 * @param term The search term.
 */
async function searchQueue(page: Page, term: string): Promise<void> {
	await gotoAppRoute(page, '/queue')
	const field = await openIndexSearch(page)
	await field.fill(term)
	await field.press('Enter')
}

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	const token = (await (await page.request.get('/index.php/csrftoken')).json())
		.token
	for (const id of made) {
		await page.request.delete(`${TICKETS}/${id}`, {
			headers: { requesttoken: token },
		})
	}
	await page.close()
})

test('Queue: navigates from the sidebar and renders its index surface', async ({
	page,
}) => {
	const errs = trackPipelinqErrors(page)
	await openApp(page)
	await navClick(page, 'Queue', /\/queue/)

	await expect(
		page.locator('#content-vue').getByRole('heading', { name: 'Queue' }).first(),
	).toBeVisible()
	await expect(page.locator('[data-testid="cn-index-page"]').first()).toBeVisible()
	await assertNoHardError(page)
	expect(errs(), `pipelinq console errors: ${errs().join(' || ')}`).toEqual([])
})

// @e2e retire-queue-concept::the-queue-holds-unassigned-open-tickets
test('Queue: shows the unassigned open tickets and no assigned one', async ({
	page,
}) => {
	await openApp(page)
	const open = await ticket(page, {
		title: `${MARK}-open`,
		ticketType: 'request',
		status: 'new',
	})
	// A new ticket always starts in `new` (the ticket lifecycle refuses any
	// other first status), so the one that must stay out is the assigned one.
	const assigned = await ticket(page, {
		title: `${MARK}-assigned`,
		ticketType: 'request',
		status: 'new',
		assignee: 'admin',
	})

	// Every ticket the queue reads when it opens is unassigned and open.
	const first = await listedWhile(page, () => gotoAppRoute(page, '/queue'))
	expect(
		first.length,
		'the queue holds at least the open ticket made here',
	).toBeGreaterThan(0)
	for (const item of first) {
		expect(plain(item.assignee), `ticket ${item.id} has no assignee`).toBe('')
		expect(CLOSED, `ticket ${item.id} is open`).not.toContain(plain(item.status))
	}

	// On screen: of the two tickets made here, only the unassigned one is listed.
	await searchQueue(page, MARK)
	await expect(row(page, open)).toBeVisible({ timeout: 30000 })
	await expect(row(page, assigned)).toHaveCount(0)
})

// @e2e retire-queue-concept::the-queue-narrows-by-ticket-type
test('Queue: the Complaints tab narrows the queue to complaints', async ({
	page,
}) => {
	await openApp(page)
	const complaint = await ticket(page, {
		title: `${MARK}-complaint`,
		ticketType: 'complaint',
		status: 'new',
	})
	const request = await ticket(page, {
		title: `${MARK}-request`,
		ticketType: 'request',
		status: 'new',
	})

	await searchQueue(page, MARK)
	await expect(row(page, complaint)).toBeVisible({ timeout: 30000 })
	await expect(row(page, request)).toBeVisible()

	// CnIndexPage renders the quickFilters strip as toggle buttons
	// (aria-pressed). The name carries the count (showCount), so it is
	// matched from its start.
	const tab = page
		.locator('#content-vue')
		.getByRole('button', { name: /^Complaints/ })
		.first()
	const narrowed = await listedWhile(page, () => tab.click())
	await expect(tab).toHaveAttribute('aria-pressed', 'true')
	for (const item of narrowed) {
		expect(plain(item.ticketType), `ticket ${item.id} is a complaint`).toBe(
			'complaint',
		)
		expect(plain(item.assignee), `ticket ${item.id} has no assignee`).toBe('')
	}
	await expect(row(page, complaint)).toBeVisible({ timeout: 30000 })
	await expect(row(page, request)).toHaveCount(0)
})

// @e2e retire-queue-concept::an-empty-queue-says-so
test('Queue: an empty result renders the empty state, not a bare table', async ({
	page,
}) => {
	// Drive the filter to a slice that cannot match: the page must answer with its
	// empty state rather than an empty table body or a blank region.
	await page.goto('/apps/pipelinq/queue?ticketType=__none__')
	await expect(page.locator('[data-testid="cn-app-root"]')).toBeVisible({
		timeout: 15000,
	})

	const content = page.locator('#content-vue')
	// The empty state itself, not "a row or the empty state": a page that
	// dropped the filter would draw rows here and must fail.
	await expect(content.locator('.cn-index-page__empty').first()).toBeVisible({
		timeout: 15000,
	})
	await expect(content.locator('table tbody tr')).toHaveCount(0)
})

// @e2e openspec/specs/kcc-werkplek/spec.md#the-werkplek-shows-the-agents-own-work-only
test('Werkplek: the queue filter widget is gone and the work widgets remain', async ({
	page,
}) => {
	const errs = trackPipelinqErrors(page)
	await page.goto('/apps/pipelinq/werkplek')
	await expect(page.locator('[data-testid="cn-app-root"]')).toBeVisible({
		timeout: 15000,
	})

	const content = page.locator('#content-vue')
	await expect(
		content.getByRole('heading', { name: 'Requests' }).first(),
	).toBeVisible({ timeout: 15000 })

	// The retired widget rendered a "Queues" panel heading and an "All queues"
	// reset control. Neither may survive the removal, and a leftover slot that
	// resolves to nothing renders silently rather than erroring.
	await expect(content.getByRole('heading', { name: 'Queues' })).toHaveCount(0)
	await expect(content.getByRole('button', { name: /All queues/i })).toHaveCount(0)

	await assertNoHardError(page)
	expect(errs(), `pipelinq console errors: ${errs().join(' || ')}`).toEqual([])
})
