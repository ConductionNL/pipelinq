/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The services and resources page (appointment-booking): the services list
 * reads in words (Status label, Online Yes or No), the views carry counts, the
 * Resources menu entry opens the Resources tab, and a service no resource can
 * do says so. Each test seeds its own services through the OpenRegister
 * object API and reads the outcome off the page.
 *
 * @e2e openspec/specs/appointment-booking/spec.md#an-active-service-that-customers-can-book-online
 * @e2e openspec/specs/appointment-booking/spec.md#a-service-that-is-not-bookable-online
 * @e2e openspec/specs/appointment-booking/spec.md#views-with-counts
 * @e2e openspec/specs/appointment-booking/spec.md#opening-resources-from-the-menu
 * @e2e openspec/specs/appointment-booking/spec.md#nothing-matches
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute, navClick, openApp } from './helpers/pipelinq.ts'

const STAMP = `e2e-svc-${Date.now()}`
const SERVICES =
	'/index.php/apps/openregister/api/objects/pipelinq/appointmentService'

type Json = Record<string, unknown>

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
	body?: Json,
): Promise<{ status: number; body: Json }> {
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
			let parsed: Json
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
 * Create one service and return its id.
 *
 * @param page   The page to run in.
 * @param values The service fields.
 *
 * @return The created id.
 */
async function seedService(page: Page, values: Json): Promise<string> {
	const res = await api(page, 'POST', SERVICES, {
		durationMinutes: 20,
		status: 'active',
		...values,
	})
	expect(
		res.status,
		`could not seed a service: ${JSON.stringify(res.body).slice(0, 300)}`,
	).toBeLessThan(400)
	return String(res.body.id ?? (res.body['@self'] as Json | undefined)?.id ?? '')
}

/**
 * How many services have the given values, read through the API.
 *
 * @param page   The page to run in.
 * @param filter Field values to match on, none for all services.
 *
 * @return The count.
 */
async function countServices(page: Page, filter: Json = {}): Promise<number> {
	const res = await api(page, 'GET', `${SERVICES}?_limit=1000`)
	const rows = (res.body.results ?? []) as Json[]
	return rows.filter((row) =>
		Object.entries(filter).every(([key, value]) => row[key] === value),
	).length
}

test.describe('the services and resources page', () => {
	test.setTimeout(120_000)

	const ids: Record<string, string> = {}

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		await openApp(page)
		ids.online = await seedService(page, {
			name: `${STAMP} online`,
			bookableOnline: true,
		})
		ids.counter = await seedService(page, {
			name: `${STAMP} counter`,
			bookableOnline: false,
		})
		ids.draft = await seedService(page, {
			name: `${STAMP} nobody`,
			status: 'draft',
			bookableOnline: false,
			requiredSkills: [`${STAMP}-skill`],
		})
		ids.archived = await seedService(page, {
			name: `${STAMP} archived`,
			status: 'archived',
			bookableOnline: false,
		})
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await openApp(page)
		for (const id of Object.values(ids)) {
			await api(page, 'DELETE', `${SERVICES}/${id}`)
		}
		await page.close()
	})

	/**
	 * The services list row of one service, found through the name filter.
	 *
	 * @param page The page to run in.
	 * @param name The service name.
	 *
	 * @return The row locator.
	 */
	async function rowOf(page: Page, name: string) {
		await gotoAppRoute(page, '/services')
		await page.getByPlaceholder('Filter by service name').fill(name)
		const row = page.getByRole('row').filter({ hasText: name })
		await expect(row).toHaveCount(1, { timeout: 15000 })
		return row
	}

	test('an active service that customers can book online reads Active and Yes', async ({
		page,
	}) => {
		const row = await rowOf(page, `${STAMP} online`)
		await expect(row.getByText('Active', { exact: true })).toBeVisible()
		await expect(
			row.getByRole('cell', { name: 'Yes', exact: true }),
		).toBeVisible()
		// The schema label, not the stored value.
		await expect(row.getByText('active', { exact: true })).toHaveCount(0)
	})

	test('a service that is not bookable online reads No in the Online column', async ({
		page,
	}) => {
		const row = await rowOf(page, `${STAMP} counter`)
		await expect(
			row.getByRole('cell', { name: 'No', exact: true }),
		).toBeVisible()
		await expect(
			row.getByRole('cell', { name: 'Yes', exact: true }),
		).toHaveCount(0)
	})

	test('the views carry the counts of the services in them', async ({ page }) => {
		await openApp(page)
		const expected = {
			All: await countServices(page),
			'Online to book': await countServices(page, { bookableOnline: true }),
			Draft: await countServices(page, { status: 'draft' }),
			Archived: await countServices(page, { status: 'archived' }),
		}
		// The seeded draft and archived service are in the figures.
		expect(expected.Draft).toBeGreaterThanOrEqual(1)
		expect(expected.Archived).toBeGreaterThanOrEqual(1)

		await gotoAppRoute(page, '/services')
		for (const [view, count] of Object.entries(expected)) {
			await expect(
				page.getByRole('button', {
					name: new RegExp(`^${view}\\s*${count}$`),
				}),
				`the ${view} view reads ${count}`,
			).toBeVisible({ timeout: 15000 })
		}
	})

	test('Resources in the menu opens the Resources tab at /resources', async ({
		page,
	}) => {
		await openApp(page)
		await navClick(page, 'Resources', /\/resources/)
		await expect(page).toHaveURL(/\/resources/)
		// The Resources tab is the open one: its heading and its own columns.
		await expect(page.getByTestId('cn-page-title')).toHaveText('Resources', {
			timeout: 15000,
		})
		await expect(
			page.getByRole('columnheader', { name: 'Bookable' }),
		).toBeVisible()
		await expect(
			page.getByRole('columnheader', { name: 'Duration' }),
		).toHaveCount(0)
	})

	test('a service that no resource matches says so', async ({ page }) => {
		await gotoAppRoute(page, `/services/${ids.draft}`)
		await expect(
			page.locator('#content-vue').getByText('No resource matches').first(),
		).toBeVisible({ timeout: 15000 })
	})
})
