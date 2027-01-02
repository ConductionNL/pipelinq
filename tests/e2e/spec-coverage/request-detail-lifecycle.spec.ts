/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A request's page in the browser (request-management): what it shows, and
 * changing its status, priority and handler in place on the ticket details.
 *
 * Each choice in the status field is written at once; the lifecycle on the
 * ticket schema refuses a move it does not allow, the page names the refusal
 * and the stored status stays as it was. The requests are removed afterwards.
 *
 * @e2e request-management::view-request-core-information
 * @e2e request-management::valid-transition-from-new-to-inprogress
 * @e2e request-management::valid-transition-from-inprogress-to-completed
 * @e2e request-management::valid-transition-from-inprogress-to-rejected
 * @e2e request-management::invalid-transition-from-terminal-status
 * @e2e request-management::change-priority
 * @e2e request-management::unassign-a-request
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute, openApp } from '../helpers/pipelinq.ts'

const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const stamp = `rd${Date.now().toString(36)}`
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

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await openApp(page)
	for (const id of made) {
		await api(page, 'DELETE', `${OR}/ticket/${id}`)
	}
	await page.close()
})

/** Make a request ticket (it starts in "new") and remember it for the clean-up. */
async function makeRequest(
	page: Page,
	fields: Record<string, unknown>,
): Promise<string> {
	const res = await api(page, 'POST', `${OR}/ticket`, {
		ticketType: 'request',
		...fields,
	})
	expect(res.status, res.text).toBeLessThan(300)
	const id = String(res.json?.id || res.json?.['@self']?.id || res.json?.uuid)
	made.push(id)
	return id
}

/** The stored ticket, read back from the register. */
async function stored(page: Page, id: string): Promise<any> {
	const res = await api(page, 'GET', `${OR}/ticket/${id}`)
	expect(res.status, res.text).toBe(200)
	return res.json
}

/** The ticket details card on a ticket's page. */
function details(page: Page): Locator {
	return page.locator('#content-vue')
}

/** The shown value of one field: its "<value> Edit <Label>" button. */
function fieldButton(page: Page, label: string): Locator {
	return details(page).getByRole('button', { name: new RegExp(`Edit ${label}$`) })
}

/**
 * Choose a value in one field's select, in place. The option labels break
 * over spans for their middle ellipsis, so they are matched loosely.
 */
async function choose(page: Page, label: string, option: RegExp): Promise<void> {
	await fieldButton(page, label).click()
	await details(page).getByRole('combobox').first().click()
	await page.getByRole('option').filter({ hasText: option }).first().click()
}

const IN_PROGRESS = /^\s*In\s*pro\s*gress\s*$/
const COMPLETED = /^\s*Com\s*pleted\s*$/
const REJECTED = /^\s*Re\s*jected\s*$/

test("the page shows the request's core information", async ({ page }) => {
	await openApp(page)
	const id = await makeRequest(page, {
		title: `Kapvergunning ${stamp}`,
		description: `Twee eiken in de achtertuin ${stamp}`,
		priority: 'high',
		channel: 'email',
		category: 'vergunningen',
		assignee: 'admin',
		occurredAt: '2026-11-30T09:15:00+00:00',
	})
	await gotoAppRoute(page, `/tickets/${id}`)

	await expect(
		page.getByRole('heading', { name: `Kapvergunning ${stamp}` }).first(),
	).toBeVisible({ timeout: 20000 })
	await expect(fieldButton(page, 'Title')).toHaveText(`Kapvergunning ${stamp}`)
	await expect(fieldButton(page, 'Description')).toHaveText(
		`Twee eiken in de achtertuin ${stamp}`,
	)
	await expect(fieldButton(page, 'Status')).toHaveText('New')
	await expect(fieldButton(page, 'Priority')).toHaveText('High')
	await expect(fieldButton(page, 'Channel')).toHaveText(/email|E-mail/i)
	await expect(fieldButton(page, 'Category')).toHaveText('vergunningen')
	await expect(fieldButton(page, 'Assignee')).toContainText('admin')
	// requestedAt is the ticket's occurredAt since unify-ticket-supertype.
	await expect(fieldButton(page, 'Occurred At')).toContainText(/2026|Nov/)
})

test('the status moves new, in progress, completed, and a completed request stays completed', async ({
	page,
}) => {
	await openApp(page)
	const id = await makeRequest(page, {
		title: `Straatfeest ${stamp}`,
		assignee: 'admin',
	})
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(fieldButton(page, 'Status')).toHaveText('New', { timeout: 20000 })

	// valid-transition-from-new-to-inprogress
	await choose(page, 'Status', IN_PROGRESS)
	await expect
		.poll(async () => (await stored(page, id)).status, { timeout: 15000 })
		.toBe('in_progress')

	// valid-transition-from-inprogress-to-completed
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(fieldButton(page, 'Status')).toHaveText('In progress', {
		timeout: 20000,
	})
	await choose(page, 'Status', COMPLETED)
	await expect
		.poll(async () => (await stored(page, id)).status, { timeout: 15000 })
		.toBe('completed')

	// invalid-transition-from-terminal-status: the page names the refusal
	// and the request stays completed.
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(fieldButton(page, 'Status')).toHaveText('Completed', {
		timeout: 20000,
	})
	await choose(page, 'Status', IN_PROGRESS)
	await expect(
		details(page).getByText(/from "completed" to "in_progress"/),
	).toBeVisible({ timeout: 15000 })
	expect((await stored(page, id)).status).toBe('completed')
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(fieldButton(page, 'Status')).toHaveText('Completed', {
		timeout: 20000,
	})
})

test('a request in progress can be rejected', async ({ page }) => {
	await openApp(page)
	const id = await makeRequest(page, {
		title: `Dakkapel ${stamp}`,
		assignee: 'admin',
	})
	const started = await api(page, 'PATCH', `${OR}/ticket/${id}`, {
		status: 'in_progress',
	})
	expect(started.status, started.text).toBeLessThan(300)
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(fieldButton(page, 'Status')).toHaveText('In progress', {
		timeout: 20000,
	})

	// valid-transition-from-inprogress-to-rejected
	await choose(page, 'Status', REJECTED)
	await expect
		.poll(async () => (await stored(page, id)).status, { timeout: 15000 })
		.toBe('rejected')
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(fieldButton(page, 'Status')).toHaveText('Rejected', {
		timeout: 20000,
	})
})

test('the priority and the handler change in place', async ({ page }) => {
	await openApp(page)
	const id = await makeRequest(page, {
		title: `Parkeerplaats ${stamp}`,
		priority: 'normal',
		assignee: 'admin',
	})
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(fieldButton(page, 'Priority')).toHaveText('Normal', {
		timeout: 20000,
	})

	// change-priority: normal -> high.
	await choose(page, 'Priority', /^\s*High\s*$/)
	await expect
		.poll(async () => (await stored(page, id)).priority, { timeout: 15000 })
		.toBe('high')
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(fieldButton(page, 'Priority')).toHaveText('High', {
		timeout: 20000,
	})

	// unassign-a-request: clearing the handler stores no assignee.
	await gotoAppRoute(page, `/tickets/${id}`)
	await fieldButton(page, 'Assignee').click()
	await details(page)
		.getByRole('button', { name: 'Clear selected' })
		.first()
		.click()
	await details(page).locator('button:has(.check-icon)').first().click()
	await expect
		.poll(async () => (await stored(page, id)).assignee ?? null, {
			timeout: 15000,
		})
		.toBeNull()
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(
		page.getByRole('heading', { name: `Parkeerplaats ${stamp}` }).first(),
	).toBeVisible({ timeout: 20000 })
	await expect(fieldButton(page, 'Assignee')).toHaveCount(0)
})
