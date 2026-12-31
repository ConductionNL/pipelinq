/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My Work holds what is mine, the queue holds what is nobody's, and assigning
 * a ticket moves it from the one to the other (retire-queue-concept).
 *
 * The run makes two tickets of its own, both new with a deadline long past
 * (so they sort first in My Work's "Answer today" list): one assigned to the
 * signed-in agent, one with no assignee. Nothing seeded is touched, so the
 * shared instance is left as found apart from these two tickets, which are
 * deleted afterwards.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute, openIndexSearch } from '../helpers/pipelinq.ts'

const RUN = Date.now().toString(36)
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq/ticket'
const MINE = `E2E mine ${RUN}`
const NOBODYS = `E2E nobodys ${RUN}`

/** One authenticated JSON call issued from inside the logged-in page. */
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
				/* non-JSON */
			}
			return { status: res.status, json, text: text.slice(0, 600) }
		},
		{ method, path, body },
	)
}

/** The signed-in user's uid, as the page knows it. */
async function currentUid(page: Page): Promise<string> {
	return await page.evaluate(
		() => (window as any).OC?.getCurrentUser?.()?.uid ?? '',
	)
}

/**
 * Store one ticket and return its id.
 *
 * @param page A logged-in page.
 * @param data The ticket fields.
 */
async function ticket(page: Page, data: Record<string, unknown>): Promise<string> {
	const res = await api(page, 'POST', OBJECTS, {
		status: 'new',
		ticketType: 'request',
		channel: 'telefoon',
		priority: 'urgent',
		slaDeadline: '2020-01-02T09:00:00+00:00',
		...data,
	})
	expect(res.status, `ticket stored: ${res.text}`).toBeLessThan(300)
	const id = String(res.json?.id ?? res.json?.['@self']?.id ?? '')
	expect(id, 'the register returned an id').toBeTruthy()
	return id
}

/**
 * Search the index page that is open for a title and return the table body.
 *
 * @param page The page.
 * @param title The title to look for.
 */
async function searchIndex(page: Page, title: string) {
	const field = await openIndexSearch(page)
	await field.fill(title)
	return page.locator('#content-vue table tbody')
}

/** The "Answer today" list on My Work. */
function myWorkList(page: Page) {
	return page.locator('#content-vue')
}

test.describe('My Work and the queue', () => {
	test.setTimeout(180000)
	const ids: string[] = []

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await page.goto('/apps/pipelinq/')
		for (const id of ids) {
			await api(page, 'DELETE', `${OBJECTS}/${id}`)
		}
		await page.close()
	})

	// @e2e my-work::my-work-shows-only-the-current-users-tickets
	// @e2e request-management::a-request-without-an-assignee-is-in-the-queue
	// @e2e retire-queue-concept::an-assigned-ticket-leaves-the-queue
	// @e2e my-work::picking-work-up-moves-it
	test('a ticket of nobody sits in the queue until it is assigned, then it is on My Work', async ({
		page,
	}) => {
		await page.goto('/apps/pipelinq/')
		const me = await currentUid(page)
		expect(me, 'a signed-in user').toBeTruthy()
		ids.push(await ticket(page, { title: MINE, assignee: me }))
		const nobodysId = await ticket(page, { title: NOBODYS })
		ids.push(nobodysId)

		// My Work: my ticket is there, the unassigned one is not.
		await gotoAppRoute(page, '/my-work')
		const work = myWorkList(page)
		await expect(work.getByText(MINE, { exact: true }).first()).toBeVisible({
			timeout: 30000,
		})
		await expect(work.getByText(NOBODYS, { exact: true })).toHaveCount(0)

		// The queue: the unassigned ticket is there, mine is not.
		await gotoAppRoute(page, '/queue')
		let rows = await searchIndex(page, RUN)
		await expect(rows.getByText(NOBODYS).first()).toBeVisible({ timeout: 30000 })
		await expect(rows.getByText(MINE)).toHaveCount(0)

		// All tickets shows it while it is nobody's.
		await gotoAppRoute(page, '/tickets')
		rows = await searchIndex(page, RUN)
		await expect(rows.getByText(NOBODYS).first()).toBeVisible({ timeout: 30000 })

		// The agent picks it up.
		const picked = await api(page, 'PATCH', `${OBJECTS}/${nobodysId}`, {
			assignee: me,
		})
		expect(picked.status, `assigned: ${picked.text}`).toBeLessThan(300)

		// It left the queue ...
		await gotoAppRoute(page, '/queue')
		rows = await searchIndex(page, RUN)
		await expect(rows.getByText(NOBODYS)).toHaveCount(0, { timeout: 30000 })

		// ... is on My Work ...
		await gotoAppRoute(page, '/my-work')
		await expect(
			myWorkList(page).getByText(NOBODYS, { exact: true }).first(),
		).toBeVisible({ timeout: 30000 })

		// ... and All tickets still shows it.
		await gotoAppRoute(page, '/tickets')
		rows = await searchIndex(page, RUN)
		await expect(rows.getByText(NOBODYS).first()).toBeVisible({ timeout: 30000 })
	})
})
