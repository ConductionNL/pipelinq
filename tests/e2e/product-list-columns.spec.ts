/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The product list shows a table with the Name, Type, Category, Status
 * and Price columns, a row for a seeded product, and the
 * "New product" action.
 *
 * @e2e product-catalog::product-list-display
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
const NAME = `Column check ${Date.now().toString(36)}`

let api: APIRequestContext
let id = ''

test.describe('the product list table', () => {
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
		const created = await api.post(`${OR}/product`, {
			data: {
				name: NAME,
				sku: 'COL-001',
				type: 'product',
				status: 'active',
				unitPrice: 10,
			},
		})
		expect(created.ok(), `seeding: ${created.status()}`).toBeTruthy()
		id = String((await created.json()).id)
	})

	test.afterAll(async () => {
		if (id) await api.delete(`${OR}/product/${id}`)
		await api.dispose()
	})

	test('shows the columns, the seeded row and the new product action', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await gotoAppRoute(page, '/products')
		const content = page.locator('#content-vue')
		await content.getByRole('searchbox').first().fill(NAME)
		const row = content.locator('table tbody tr').filter({ hasText: NAME })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		const headers = await content.locator('table thead th').allInnerTexts()
		const text = headers.join('|').toLowerCase()
		for (const col of ['name', 'type', 'category', 'status']) {
			expect(text, `column ${col} in "${text}"`).toContain(col)
		}
		expect(text).toMatch(/price/)
		await expect(row).toContainText('10')
		await expect(
			content
				.getByRole('button', { name: /new product|nieuw product/i })
				.first(),
		).toBeVisible()
	})
})
