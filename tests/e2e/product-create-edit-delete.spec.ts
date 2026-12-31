/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A product is made from the New product dialog, shows in the list, and is
 * removed again.
 *
 * @e2e product-catalog::create-a-product
 * @e2e product-catalog::delete-a-product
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
const NAME = `Cedar shelf ${RUN}`

let api: APIRequestContext

test.describe('creating and deleting a product', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		const found = await api.get(
			`${OR}/product?_search=${encodeURIComponent(NAME)}&_limit=20`,
		)
		for (const row of ((await found.json()).results ?? []) as Array<{
			id: string
		}>) {
			await api.delete(`${OR}/product/${row.id}`)
		}
		await api.dispose()
	})

	test('New product creates a product that then shows in the list and is stored', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		await gotoAppRoute(page, '/products')
		await page
			.getByRole('button', { name: /^New product$/ })
			.first()
			.click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await dialog.getByRole('textbox', { name: /Product Name/ }).fill(NAME)
		await dialog.getByRole('spinbutton', { name: /Unit Price/ }).fill('42.5')
		await dialog
			.getByRole('button', { name: /^(Save|Create|Add)/ })
			.last()
			.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		const stored = await api.get(
			`${OR}/product?_search=${encodeURIComponent(NAME)}&_limit=20`,
		)
		const results = ((await stored.json()).results ?? []) as Array<{
			name: string
			unitPrice: number
		}>
		expect(results.map((r) => r.name)).toContain(NAME)
		expect(Number(results.find((r) => r.name === NAME)?.unitPrice)).toBe(42.5)

		await gotoAppRoute(page, '/products')
		const search = page.locator('#content-vue').getByRole('searchbox').first()
		await search.fill(RUN)
		await expect(
			page.locator('#content-vue table tbody tr').filter({ hasText: NAME }),
		).toHaveCount(1, { timeout: 30_000 })
	})

	test('deleting the product removes it from the list and from storage', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const created = await api.post(`${OR}/product`, {
			data: {
				name: `${NAME} gone`,
				type: 'product',
				status: 'active',
				unitPrice: 5,
			},
		})
		expect(created.ok()).toBeTruthy()
		const id = String((await created.json()).id)
		await gotoAppRoute(page, '/products')
		const search = page.locator('#content-vue').getByRole('searchbox').first()
		await search.fill(`${NAME} gone`)
		const row = page
			.locator('#content-vue table tbody tr')
			.filter({ hasText: `${NAME} gone` })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await row
			.getByRole('button', { name: /Actions|More|actions/i })
			.first()
			.click()
		await page
			.getByRole('menuitem', { name: /Delete/i })
			.first()
			.click()
		const confirm = page
			.getByRole('dialog')
			.getByRole('button', { name: /Delete/i })
			.last()
		await confirm.click()
		await expect(row).toHaveCount(0, { timeout: 30_000 })
		const after = await api.get(`${OR}/product/${id}`)
		expect(after.status()).toBe(404)
	})
})
