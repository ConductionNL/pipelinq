/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A product is changed from the Edit action on its row: the new name and price
 * are stored and the list shows them.
 *
 * @e2e product-catalog::edit-a-product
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
const BEFORE = `Maple desk ${RUN}`
const AFTER = `Maple desk renamed ${RUN}`

let api: APIRequestContext
let id = ''

test.describe('editing a product', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const created = await api.post(`${OR}/product`, {
			data: {
				name: BEFORE,
				type: 'product',
				status: 'active',
				unitPrice: 100,
			},
		})
		expect(created.ok(), `seeding: ${created.status()}`).toBeTruthy()
		id = String((await created.json()).id)
	})

	test.afterAll(async () => {
		if (id) await api.delete(`${OR}/product/${id}`)
		await api.dispose()
	})

	test('Edit changes the name and price, and both are stored', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		await gotoAppRoute(page, '/products')
		await page
			.locator('#content-vue')
			.getByRole('searchbox')
			.first()
			.fill(BEFORE)
		const row = page
			.locator('#content-vue table tbody tr')
			.filter({ hasText: BEFORE })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await row
			.getByRole('button', { name: /Actions|actions/ })
			.first()
			.click()
		await page.getByRole('menuitem', { name: /^Edit$/ }).click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await dialog.getByRole('textbox', { name: /Product Name/ }).fill(AFTER)
		await dialog.getByRole('spinbutton', { name: /Unit Price/ }).fill('120')
		await dialog
			.getByRole('button', { name: /^(Save|Update)/ })
			.last()
			.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		const stored = await (await api.get(`${OR}/product/${id}`)).json()
		expect(stored.name).toBe(AFTER)
		expect(Number(stored.unitPrice)).toBe(120)

		await gotoAppRoute(page, '/products')
		await page.locator('#content-vue').getByRole('searchbox').first().fill(RUN)
		await expect(
			page.locator('#content-vue table tbody tr').filter({ hasText: AFTER }),
		).toHaveCount(1, { timeout: 30_000 })
		await expect(
			page.locator('#content-vue table tbody tr').filter({ hasText: BEFORE }),
		).toHaveCount(0)
	})
})
