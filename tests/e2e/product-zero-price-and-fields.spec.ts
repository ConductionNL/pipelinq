/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A free product (unit price 0) is accepted and the catalogue lists it at 0.00,
 * and a product created with its fields filled in keeps them: the detail page
 * shows the SKU, description and price that were typed in the New product dialog.
 *
 * @e2e product-catalog::zero-price-products
 * @e2e product-catalog::product-with-all-fields
 *
 * @spec openspec/specs/product-catalog/spec.md#requirement-product-entity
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
const FREE = `Free trial ${RUN}`
const FULL = `Full product ${RUN}`

let api: APIRequestContext

test.describe('products created in the dialog', () => {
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
			`${OR}/product?_search=${encodeURIComponent(RUN)}&_limit=50`,
		)
		for (const row of ((await found.json()).results ?? []) as Array<{
			id: string
		}>) {
			await api.delete(`${OR}/product/${row.id}`)
		}
		await api.dispose()
	})

	test('a product with unit price 0 is saved and listed at 0.00', async ({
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
		await dialog.getByRole('textbox', { name: /Product Name/ }).fill(FREE)
		await dialog.getByRole('spinbutton', { name: /Unit Price/ }).fill('0')
		await dialog
			.getByRole('button', { name: /^(Save|Create|Add)/ })
			.last()
			.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		const stored = await api.get(
			`${OR}/product?_search=${encodeURIComponent(FREE)}&_limit=20`,
		)
		const results = ((await stored.json()).results ?? []) as Array<{
			name: string
			unitPrice: number
		}>
		const made = results.find((r) => r.name === FREE)
		expect(made, 'the free product is stored').toBeTruthy()
		expect(Number(made?.unitPrice)).toBe(0)

		await gotoAppRoute(page, '/products')
		await page.locator('#content-vue').getByRole('searchbox').first().fill(FREE)
		const row = page
			.locator('#content-vue table tbody tr')
			.filter({ hasText: FREE })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText(/0[.,]00/)
	})

	test('the fields typed in the dialog are stored and shown on the product page', async ({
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
		await dialog.getByRole('textbox', { name: /Product Name/ }).fill(FULL)
		await dialog.getByRole('spinbutton', { name: /Unit Price/ }).fill('199.95')
		await dialog.locator('#cn-form-sku').fill(`SKU-${RUN}`)
		await dialog.locator('#cn-form-description').fill(`All fields ${RUN}`)
		await dialog
			.getByRole('button', { name: /^(Save|Create|Add)/ })
			.last()
			.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		const stored = await api.get(
			`${OR}/product?_search=${encodeURIComponent(FULL)}&_limit=20`,
		)
		const made = (
			((await stored.json()).results ?? []) as Array<Record<string, unknown>>
		).find((r) => r.name === FULL)
		expect(made, 'the product is stored').toBeTruthy()
		expect(made?.sku).toBe(`SKU-${RUN}`)
		expect(made?.description).toBe(`All fields ${RUN}`)
		expect(Number(made?.unitPrice)).toBe(199.95)

		await gotoAppRoute(page, `/products/${String(made?.id)}`)
		const content = page.locator('#content-vue')
		await expect(content).toContainText(FULL, { timeout: 30_000 })
		await expect(content).toContainText(`SKU-${RUN}`)
		await expect(content).toContainText(`All fields ${RUN}`)
		await expect(content).toContainText(/€\s?199[.,]95/)
	})
})
