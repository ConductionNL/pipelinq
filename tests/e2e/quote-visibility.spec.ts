/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Quote visibility: a salesperson who is not a quote's assignee still sees
 * it. Two quotes assigned to other people (the admin and a colleague) are
 * listed on the salesperson's Quotes list, and one opens on its quote page:
 * there is no ownership filter on quotes.
 *
 *   @e2e product-catalog-quoting::quote-visibility
 *
 * The salesperson (group sales) and the quotes are made through the
 * provisioning and object APIs; the quotes are removed afterwards. The
 * admin-configurable rules (all, team, own) are a SHOULD the app does not
 * offer yet.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-permissions-and-audit-enterprise
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { login } from './helpers/auth.ts'
import {
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
	openIndexSearch,
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const SALES_USER = process.env.E2E_SALES_USER || 'e2e-sales'
const SALES_PASS = process.env.E2E_SALES_PASS || 'e2e-Sales-pass-2026'

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * Create one object and remember it for the clean-up.
 *
 * @param schema The pipelinq schema slug.
 * @param data The object.
 * @return The new object's id.
 */
async function create(
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return id
}

/**
 * A browser page signed in as the salesperson.
 *
 * @param browser The browser.
 * @return The page.
 */
async function salesPage(browser: Browser): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await login(page, SALES_USER, SALES_PASS)
	return page
}

test.describe('quote visibility', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		// The salesperson in the sales group. OCS answers 102 for an account or
		// group that already exists, which every run after the first wants.
		await api.post('/ocs/v2.php/cloud/users?format=json', {
			form: {
				userid: SALES_USER,
				password: SALES_PASS,
				displayName: SALES_USER,
			},
		})
		await api.post('/ocs/v2.php/cloud/groups?format=json', {
			form: { groupid: 'sales' },
		})
		const joined = await api.post(
			`/ocs/v2.php/cloud/users/${encodeURIComponent(SALES_USER)}/groups?format=json`,
			{ form: { groupid: 'sales' } },
		)
		expect(
			joined.ok(),
			`add ${SALES_USER} to sales: ${await joined.text()}`,
		).toBeTruthy()
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('a salesperson sees and opens quotes assigned to other people', async ({
		browser,
	}) => {
		test.setTimeout(180_000)
		const mine = `${RUN} Offerte van de beheerder`
		const colleague = `${RUN} Offerte van een collega`
		const adminQuote = await create('salesQuote', {
			title: mine,
			assignee: ADMIN.username,
			vatRate: 21,
		})
		await create('salesQuote', {
			title: colleague,
			assignee: 'e2e-colleague',
			vatRate: 21,
		})

		const page = await salesPage(browser)
		await gotoAppRoute(page, '/quotes')
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		const table = page.locator('#content-vue table').first()
		await expect(table).toBeVisible({ timeout: 60_000 })
		const field = await openIndexSearch(page)
		await field.fill(RUN)
		const rows = page.locator('#content-vue table tbody tr')
		await expect(rows).toHaveCount(2, { timeout: 30_000 })
		await expect(rows.filter({ hasText: mine })).toHaveCount(1)
		await expect(rows.filter({ hasText: colleague })).toHaveCount(1)

		// And the admin's quote opens for the salesperson.
		await gotoAppRoute(page, `/quotes/${adminQuote}`)
		await expect(
			page.locator('main').getByRole('heading', { name: 'Lines' }),
		).toBeVisible({ timeout: 60_000 })
		await expect(page.locator('main').getByText(mine).first()).toBeVisible()
		await page.context().close()
	})
})
