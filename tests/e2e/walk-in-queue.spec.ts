/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The walk-in queue page (walk-in-queue-page, task 1 "an e2e walk through the
 * queue"). Seeds three walk-in tickets that arrived at the very start of
 * today, so they are the oldest waiting tickets of the day, then works the
 * queue on /walk-in: Call next calls the oldest one and it leaves the
 * waiting list; Help serves the called ticket; Left marks a waiting one as
 * abandoned. Each change is read back through the OpenRegister object API.
 *
 * @e2e walk-in-queue-page/appointment-booking::the-operator-calls-the-next-walk-in
 * @e2e openspec/specs/appointment-booking/spec.md#call-next
 * @e2e openspec/specs/appointment-booking/spec.md#help-a-called-customer
 * @e2e openspec/specs/appointment-booking/spec.md#the-operator-calls-the-next-walk-in
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute, openApp } from './helpers/pipelinq.ts'

const STAMP = `e2e-walkin-${Date.now()}`
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq/walkInTicket'

/**
 * Call a route from inside the page, carrying the session and its token.
 *
 * @param page   The page to run in.
 * @param method The HTTP verb.
 * @param url    The url.
 * @param body   The request body, for a write.
 *
 * @return The status and the parsed body.
 */
async function api(
	page: Page,
	method: string,
	url: string,
	body?: Record<string, unknown>,
): Promise<{ status: number; body: Record<string, unknown> }> {
	return await page.evaluate(
		async ({ method, url, body }) => {
			const res = await fetch(url, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken:
						document
							.querySelector('head[data-requesttoken]')
							?.getAttribute('data-requesttoken') ?? '',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const text = await res.text()
			let parsed: Record<string, unknown>
			try {
				parsed = JSON.parse(text)
			} catch {
				parsed = { raw: text.slice(0, 300) }
			}
			return { status: res.status, body: parsed }
		},
		{ method, url, body },
	)
}

/**
 * The start of today in the browser's time zone, plus some seconds, as ISO.
 *
 * @param seconds Seconds after midnight.
 *
 * @return The timestamp.
 */
function todayAt(seconds: number): string {
	const start = new Date()
	start.setHours(0, 0, 0, 0)
	return new Date(start.getTime() + seconds * 1000).toISOString()
}

/**
 * Seed one waiting walk-in ticket and return its id.
 *
 * @param page    The page to run in.
 * @param name    The customer's display name.
 * @param seconds When it arrived, in seconds after midnight.
 *
 * @return The created id.
 */
async function seedTicket(
	page: Page,
	name: string,
	seconds: number,
): Promise<string> {
	const res = await api(page, 'POST', OBJECTS, {
		displayName: name,
		arrivedAt: todayAt(seconds),
		status: 'waiting',
	})
	expect(
		res.status,
		`could not seed a walk-in ticket: ${JSON.stringify(res.body).slice(0, 300)}`,
	).toBeLessThan(400)
	const created = res.body as { id?: string; '@self'?: { id?: string } }
	return String(created.id ?? created['@self']?.id ?? '')
}

/**
 * The stored status of one ticket.
 *
 * @param page The page to run in.
 * @param id   The ticket id.
 *
 * @return Its status.
 */
async function statusOf(page: Page, id: string): Promise<string> {
	const res = await api(page, 'GET', `${OBJECTS}/${id}`)
	expect(res.status).toBe(200)
	return String(res.body.status ?? '')
}

/**
 * Click an action and wait for the ticket write it makes. A click on a row
 * the table is about to re-render is lost, so the click is retried until the
 * write goes out.
 *
 * @param page   The page to run in.
 * @param button The action button to click.
 */
async function clickAndSave(page: Page, button: Locator): Promise<void> {
	await expect(async () => {
		const saved = page.waitForResponse(
			(res) =>
				res.request().method() === 'PUT'
				&& res.url().includes('/walkInTicket/'),
			{ timeout: 5000 },
		)
		await button.click({ timeout: 5000 })
		expect((await saved).status()).toBe(200)
	}).toPass({ timeout: 30000 })
}

test.describe('the walk-in queue', () => {
	// Three page loads and three waits of up to 15 s for a status: more than
	// the default 30 s when the instance is busy (two workers, a job backlog).
	test.setTimeout(120_000)

	const ids: Record<string, string> = {}

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		await openApp(page)
		ids.first = await seedTicket(page, `${STAMP} first`, 1)
		ids.second = await seedTicket(page, `${STAMP} second`, 2)
		ids.third = await seedTicket(page, `${STAMP} third`, 3)
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await openApp(page)
		for (const id of Object.values(ids)) {
			await api(page, 'DELETE', `${OBJECTS}/${id}`)
		}
		await page.close()
	})

	test('the operator calls the next walk-in, helps them, and marks one as left', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/walk-in')
		const content = page.locator('#content-vue')
		await expect(content.getByText('In the queue').first()).toBeVisible({
			timeout: 15000,
		})
		for (const which of ['first', 'second', 'third']) {
			await expect(
				page.getByRole('row').filter({ hasText: `${STAMP} ${which}` }),
			).toHaveCount(1)
		}

		// Call next calls whoever has waited longest: the first of the three.
		await clickAndSave(
			page,
			content.getByRole('button', { name: 'Call next' }).first(),
		)
		await expect
			.poll(() => statusOf(page, ids.first), { timeout: 15000 })
			.toBe('called')
		expect(await statusOf(page, ids.second)).toBe('waiting')
		expect(await statusOf(page, ids.third)).toBe('waiting')

		// The called ticket offers Help, which serves it.
		await gotoAppRoute(page, '/walk-in')
		const firstRow = page.getByRole('row').filter({ hasText: `${STAMP} first` })
		await clickAndSave(
			page,
			firstRow.getByRole('button', { name: 'Help' }).first(),
		)
		await expect
			.poll(() => statusOf(page, ids.first), { timeout: 15000 })
			.toBe('served')

		// A waiting customer who walked out is marked Left.
		await gotoAppRoute(page, '/walk-in')
		const thirdRow = page.getByRole('row').filter({ hasText: `${STAMP} third` })
		const left = thirdRow.getByRole('button', { name: 'Left' }).first()
		// Wait for the row to render first: right after the page load the
		// table is still empty, and a click on a row that is about to be
		// re-rendered is lost.
		await expect(left).toBeVisible({ timeout: 15000 })
		await clickAndSave(page, left)
		await expect
			.poll(() => statusOf(page, ids.third), { timeout: 15000 })
			.toBe('abandoned')
		expect(await statusOf(page, ids.second)).toBe('waiting')
	})
})
