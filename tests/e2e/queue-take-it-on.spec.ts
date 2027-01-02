/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An agent picks up a request from the Queue with the row's own action.
 *
 * The Queue is every open ticket nobody has picked up. Its row action (the
 * scenario calls it "Assign to me"; the row labels it "Take it on", the same
 * `assignTicketToMe` handler the ticket page offers as "Assign to me") sets
 * the assignee to the agent, opens the ticket and so takes it off the Queue.
 *
 * The run makes one unassigned request of its own and deletes it afterwards;
 * nothing seeded is read or changed.
 *
 * @spec openspec/specs/my-work/spec.md#requirement-my-work-holds-what-is-mine-the-queue-holds-what-is-nobodys
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute, openIndexSearch } from './helpers/pipelinq.ts'

const RUN = Date.now().toString(36)
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq/ticket'
const TITLE = `Vraag over de bewonerskaart ${RUN}`

/**
 * One authenticated JSON call issued from inside the logged-in page.
 *
 * @param page A logged-in page.
 * @param method The HTTP method.
 * @param path The path.
 * @param body The JSON body.
 */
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

test.describe('Taking a request on from the Queue', () => {
	test.setTimeout(180000)
	let id = ''

	test.afterAll(async ({ browser }) => {
		if (!id) {
			return
		}
		const page = await browser.newPage()
		await page.goto('/apps/pipelinq/')
		await api(page, 'DELETE', `${OBJECTS}/${id}`)
		await page.close()
	})

	// @e2e my-work::an-agent-picks-up-a-request-from-the-queue
	test('the row action makes the agent the assignee, opens the request and takes it off the Queue', async ({
		page,
	}) => {
		await page.goto('/apps/pipelinq/')
		const me = await page.evaluate(
			() => (window as any).OC?.getCurrentUser?.()?.uid ?? '',
		)
		expect(me, 'a signed-in user').toBeTruthy()

		const made = await api(page, 'POST', OBJECTS, {
			status: 'new',
			ticketType: 'request',
			channel: 'telefoon',
			priority: 'normal',
			title: TITLE,
		})
		expect(made.status, `request stored: ${made.text}`).toBeLessThan(300)
		id = String(made.json?.id ?? made.json?.['@self']?.id ?? '')
		expect(id, 'the register returned an id').toBeTruthy()

		// GIVEN an unassigned open request on the Queue.
		await gotoAppRoute(page, '/queue')
		await (await openIndexSearch(page)).fill(RUN)
		const row = page
			.locator('#content-vue table tbody tr')
			.filter({ hasText: TITLE })
		await expect(row).toHaveCount(1, { timeout: 30000 })

		// WHEN the agent takes it on from its row.
		const take = row.getByRole('button', { name: 'Take it on' })
		if (!(await take.isVisible().catch(() => false))) {
			// Row actions beyond the inline ones sit behind the row's menu.
			await row
				.getByRole('button', { name: /actions/i })
				.first()
				.click()
			await page.getByRole('menuitem', { name: 'Take it on' }).click()
		} else {
			await take.click()
		}

		// THEN the request opens ...
		await expect(page).toHaveURL(new RegExp(`/tickets/${id}`), {
			timeout: 30000,
		})
		await expect(
			page.getByText(TITLE).locator('visible=true').first(),
		).toBeVisible({ timeout: 30000 })

		// ... its assignee is the agent ...
		const stored = await api(page, 'GET', `${OBJECTS}/${id}`)
		expect(stored.status).toBe(200)
		expect(stored.json?.assignee, 'the assignee is the agent').toBe(me)

		// ... and it is no longer on the Queue.
		await gotoAppRoute(page, '/queue')
		await (await openIndexSearch(page)).fill(RUN)
		await expect(
			page.locator('#content-vue table tbody').getByText(TITLE),
		).toHaveCount(0, { timeout: 30000 })
	})
})
