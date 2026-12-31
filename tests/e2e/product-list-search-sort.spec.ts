/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The product list: typing in the search field narrows the rows, a search that
 * matches nothing says so, and a click on the Name column head sorts the list.
 *
 * Three products with names unique to this run are seeded through
 * OpenRegister's object API and removed afterwards.
 *
 * @e2e product-catalog::product-list-search
 * @e2e product-catalog::product-search-in-list-view
 * @e2e product-catalog::empty-search-results
 * @e2e product-catalog::product-list-sorting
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
const NAMES = [`Zebra plank ${RUN}`, `Zebra beam ${RUN}`, `Zinc bucket ${RUN}`]

let api: APIRequestContext
const made: string[] = []

test.describe('the product list', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		for (const name of NAMES) {
			const response = await api.post(`${OR}/product`, {
				data: { name, type: 'product', status: 'active', unitPrice: 10 },
			})
			expect(
				response.ok(),
				`creating ${name}: ${response.status()}`,
			).toBeTruthy()
			made.push(String((await response.json()).id))
		}
	})

	test.afterAll(async () => {
		for (const id of made) {
			await api.delete(`${OR}/product/${id}`)
		}
		await api.dispose()
	})

	test('searching narrows the list to the products that match, and a miss says so', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await gotoAppRoute(page, '/products')
		const rows = page.locator('#content-vue table tbody tr')
		const search = page.locator('#content-vue').getByRole('searchbox').first()
		await expect(search).toBeVisible({ timeout: 60_000 })

		await search.fill(`${RUN}`)
		await expect(rows.filter({ hasText: NAMES[0] })).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(rows.filter({ hasText: NAMES[1] })).toHaveCount(1)
		await expect(rows.filter({ hasText: NAMES[2] })).toHaveCount(1)

		await search.fill(`plank ${RUN}`)
		await expect(rows.filter({ hasText: NAMES[0] })).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(rows.filter({ hasText: NAMES[1] })).toHaveCount(0)
		await expect(rows.filter({ hasText: NAMES[2] })).toHaveCount(0)

		await search.fill(`no-such-product-${RUN}`)
		await expect(rows.filter({ hasText: RUN })).toHaveCount(0, {
			timeout: 30_000,
		})
		await expect(
			page
				.locator('#content-vue table tbody tr')
				.filter({ hasText: NAMES[0] }),
		).toHaveCount(0)
	})

	test('a click on the Name head sorts the list, a second click reverses it', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await gotoAppRoute(page, '/products')
		const search = page.locator('#content-vue').getByRole('searchbox').first()
		await expect(search).toBeVisible({ timeout: 60_000 })
		await search.fill(RUN)
		const rows = page.locator('#content-vue table tbody tr')
		await expect(rows.filter({ hasText: RUN })).toHaveCount(3, {
			timeout: 30_000,
		})

		const head = page
			.locator('#content-vue')
			.getByRole('columnheader', { name: /^Name/ })
			.first()
		const order = async () =>
			(await rows.filter({ hasText: RUN }).allInnerTexts()).map((t) =>
				NAMES.findIndex((n) => t.includes(n)),
			)
		await head.click()
		await expect(head).toHaveAttribute('aria-sort', /ascending|descending/)
		const ascending = (await head.getAttribute('aria-sort')) === 'ascending'
		const byName = (up: boolean) =>
			NAMES.map((n, i) => ({ n, i }))
				.sort((a, b) =>
					up ? a.n.localeCompare(b.n) : b.n.localeCompare(a.n),
				)
				.map((x) => x.i)
		await expect.poll(order, { timeout: 30_000 }).toEqual(byName(ascending))

		await head.click()
		await expect(head).toHaveAttribute(
			'aria-sort',
			ascending ? 'descending' : 'ascending',
		)
		await expect.poll(order, { timeout: 30_000 }).toEqual(byName(!ascending))
	})
})
