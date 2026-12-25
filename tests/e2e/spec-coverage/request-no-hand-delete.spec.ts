/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A request is a ticket, and the ticket schema is archival
 * (x-openregister-archival): OpenRegister refuses every hand delete, so the
 * tickets list and the queue offer no Delete, neither on a row nor for a
 * selection (request-management, A request is not deleted by hand).
 *
 * The run makes one open, unassigned request so it shows in both lists. It
 * cannot be removed afterwards (that is the point); its title carries the
 * run's marker.
 *
 * @e2e request-management::a-request-is-not-deleted-by-hand
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { navClick, openApp } from '../helpers/pipelinq.ts'

const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const title = `Verzoek nd${Date.now().toString(36)}`
let id = ''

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

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	await openApp(page)
	const res = await api(page, 'POST', `${OR}/ticket`, {
		title,
		ticketType: 'request',
		priority: 'normal',
		channel: 'email',
	})
	expect(res.status, res.text).toBeLessThan(300)
	id = String(res.json?.id || res.json?.['@self']?.id || res.json?.uuid)
	await page.close()
})

/** Narrow the list to the run's request with the search field. */
async function findOwnRow(page: Page): Promise<void> {
	const field = page
		.locator('#content-vue input.cn-actions-bar__search-input')
		.first()
	await expect(field).toBeVisible({ timeout: 30_000 })
	await field.fill(title)
	const rows = page.locator('#content-vue tbody tr').filter({ hasText: title })
	await expect(rows).toHaveCount(1, { timeout: 30_000 })
}

/** The row's own menu lists actions, and Delete is not one of them. */
async function expectNoRowDelete(page: Page): Promise<void> {
	await page.getByRole('button', { name: `Actions for ${title}` }).click()
	const items = page.getByRole('menuitem')
	await expect(items.first()).toBeVisible({ timeout: 15_000 })
	expect(await items.count()).toBeGreaterThan(0)
	await expect(page.getByRole('menuitem', { name: /^Delete/ })).toHaveCount(0)
	await page.keyboard.press('Escape')
}

/** With the row selected, the list's actions offer no mass Delete. */
async function expectNoMassDelete(page: Page): Promise<void> {
	const row = page.locator('#content-vue tbody tr').filter({ hasText: title })
	await row.locator('input[type="checkbox"]').first().check({ force: true })
	await expect(page.locator('#content-vue')).toContainText(/1 selected/i, {
		timeout: 15_000,
	})
	await expect(page.getByText('Delete selected', { exact: true })).toHaveCount(0)
	const toggle = page
		.locator('#content-vue [data-testid="cn-actions"] button')
		.first()
	if (await toggle.isVisible()) {
		await toggle.click()
		await expect(page.getByRole('menuitem').first()).toBeVisible({
			timeout: 15_000,
		})
		await expect(page.getByRole('menuitem', { name: /Delete/ })).toHaveCount(0)
		await page.keyboard.press('Escape')
	}
}

test('the tickets list offers no Delete on a request, single or mass', async ({
	page,
}) => {
	test.setTimeout(120_000)
	await openApp(page)
	await navClick(page, 'All tickets', /\/tickets/)
	await findOwnRow(page)
	await expectNoRowDelete(page)
	await expectNoMassDelete(page)
	// The request is still listed: nothing removed it.
	await expect(
		page.locator('#content-vue tbody tr').filter({ hasText: title }),
	).toHaveCount(1)
})

test('the queue offers no Delete on a request, single or mass', async ({ page }) => {
	test.setTimeout(120_000)
	await openApp(page)
	await navClick(page, 'Queue', /\/queue/)
	await findOwnRow(page)
	await expectNoRowDelete(page)
	await expectNoMassDelete(page)
	// The request is still there: nothing removed it.
	const kept = await api(page, 'GET', `${OR}/ticket/${id}`)
	expect(kept.status).toBe(200)
})
