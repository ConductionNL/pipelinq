/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * From a request to its client and back (request-management): the request's
 * Related panel names the linked client; choosing it opens the client's page,
 * and the browser's back returns to the request.
 *
 * The client is the seeded "[Demo] Bakkerij De Gouden Korst" (ci-seed); the
 * request is made here and removed afterwards.
 *
 * @e2e request-management::navigate-from-detail-to-related-entities
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute, openApp } from '../helpers/pipelinq.ts'

const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const stamp = `rn${Date.now().toString(36)}`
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

test("the request's client opens the client page, and back returns to the request", async ({
	page,
}) => {
	await openApp(page)
	const found = await api(
		page,
		'GET',
		`${OR}/client?_search=${encodeURIComponent('Bakkerij De Gouden Korst')}`,
	)
	expect(found.status, found.text).toBe(200)
	const client = (found.json?.results ?? [])[0]
	expect(client, 'the seeded client must exist').toBeTruthy()
	const clientId = String(client.id ?? client['@self']?.id)

	const title = `Terrasvergunning ${stamp}`
	const made1 = await api(page, 'POST', `${OR}/ticket`, {
		ticketType: 'request',
		title,
		client: clientId,
	})
	expect(made1.status, made1.text).toBeLessThan(300)
	const id = String(made1.json?.id ?? made1.json?.['@self']?.id)
	made.push(id)

	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(page.getByRole('heading', { name: title }).first()).toBeVisible({
		timeout: 20000,
	})
	// The details name the client.
	await expect(
		page.locator('#content-vue').getByRole('button', { name: /Edit Client$/ }),
	).toHaveText(client.name)

	// The Related panel lists it; choosing it opens the client's page.
	const related = page.getByRole('region', { name: 'Related' })
	await related.getByRole('button', { name: `${client.name}, Client` }).click()
	await expect(page).toHaveURL(new RegExp(`/clients/${clientId}`), {
		timeout: 20000,
	})
	await expect(
		page.getByRole('heading', { name: client.name }).first(),
	).toBeVisible({ timeout: 20000 })

	// And back to the request.
	await page.goBack()
	await expect(page).toHaveURL(new RegExp(`/tickets/${id}`), { timeout: 20000 })
	await expect(page.getByRole('heading', { name: title }).first()).toBeVisible({
		timeout: 20000,
	})
})
