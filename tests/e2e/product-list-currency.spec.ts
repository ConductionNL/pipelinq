/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A product priced 1234.56 shows in the product list with a Dutch-formatted
 * amount: a dot for thousands and a comma for the decimals.
 *
 * @e2e product-catalog::currency-formatting-in-product-list
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const RUN = Date.now().toString(36)
const NAME = `Oak table ${RUN}`

let api: APIRequestContext
let id = ''
let locale = ''
const USER_URL = `/ocs/v2.php/cloud/users/${ADMIN.username}`

test.describe('the price column of the product list', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				'Content-Type': 'application/json',
				Accept: 'application/json',
			},
		})
		// The amount follows the user's locale, so the test pins it to Dutch and puts it back (an unset locale goes back to en_US).
		locale = String(
			(await (await api.get(`${USER_URL}?format=json`)).json()).ocs?.data
				?.locale ?? '',
		)
		const set = await api.put(USER_URL, {
			data: { key: 'locale', value: 'nl_NL' },
		})
		expect(set.ok(), `setting the locale: ${set.status()}`).toBeTruthy()
		const created = await api.post(`${OR}/product`, {
			data: {
				name: NAME,
				type: 'product',
				status: 'active',
				unitPrice: 1234.56,
			},
		})
		expect(created.ok(), `seeding: ${created.status()}`).toBeTruthy()
		id = String((await created.json()).id)
	})

	test.afterAll(async () => {
		if (id) await api.delete(`${OR}/product/${id}`)
		await api.put(USER_URL, {
			data: { key: 'locale', value: locale || 'en_US' },
		})
		await api.dispose()
	})

	test('1234.56 reads as 1.234,56', async ({ page }) => {
		test.setTimeout(120_000)
		await gotoAppRoute(page, '/products')
		await page.locator('#content-vue').getByRole('searchbox').first().fill(NAME)
		const row = page
			.locator('#content-vue table tbody tr')
			.filter({ hasText: NAME })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText(/1\.234,56/)
		await expect(row).not.toContainText(/1,234\.56|1234\.56/)
	})
})
