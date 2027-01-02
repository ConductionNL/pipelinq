/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The product list is narrowed by type with the Products and Services lenses,
 * and a lens combines with the search: both must hold for a row to stay.
 *
 * A product and two services with names unique to this run are seeded through
 * OpenRegister's object API and removed afterwards.
 *
 * @e2e product-catalog::product-list-filtering
 *
 * @spec openspec/specs/product-catalog/spec.md#requirement-product-list-view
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
const GOOD = `Lens crate ${RUN}`
const SERVICE_A = `Lens repair ${RUN}`
const SERVICE_B = `Lens advice ${RUN}`

let api: APIRequestContext
const made: string[] = []

test.describe('filtering the product list', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		for (const [name, type] of [
			[GOOD, 'product'],
			[SERVICE_A, 'service'],
			[SERVICE_B, 'service'],
		]) {
			const response = await api.post(`${OR}/product`, {
				data: { name, type, status: 'active', unitPrice: 10 },
			})
			expect(
				response.ok(),
				`seeding ${name}: ${response.status()}`,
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

	test('a type lens and the search narrow the list together', async ({ page }) => {
		test.setTimeout(150_000)
		await gotoAppRoute(page, '/products')
		const content = page.locator('#content-vue')
		const search = content.getByRole('searchbox').first()
		await expect(search).toBeVisible({ timeout: 60_000 })
		const rows = content.locator('table tbody tr')

		await search.fill(RUN)
		await expect(rows.filter({ hasText: RUN })).toHaveCount(3, {
			timeout: 30_000,
		})

		await content.getByRole('button', { name: /^Services\b/ }).click()
		await expect(rows.filter({ hasText: RUN })).toHaveCount(2, {
			timeout: 30_000,
		})
		await expect(rows.filter({ hasText: GOOD })).toHaveCount(0)

		await search.fill(`repair ${RUN}`)
		await expect(rows.filter({ hasText: SERVICE_A })).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(rows.filter({ hasText: SERVICE_B })).toHaveCount(0)

		await content.getByRole('button', { name: /^Products\b/ }).click()
		await expect(rows.filter({ hasText: RUN })).toHaveCount(0, {
			timeout: 30_000,
		})

		await search.fill(RUN)
		await expect(rows.filter({ hasText: GOOD })).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(rows.filter({ hasText: RUN })).toHaveCount(1)

		await content.getByRole('button', { name: /^All\b/ }).click()
		await expect(rows.filter({ hasText: RUN })).toHaveCount(3, {
			timeout: 30_000,
		})
	})
})
