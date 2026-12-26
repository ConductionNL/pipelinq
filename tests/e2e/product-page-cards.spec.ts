/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the product page shows of a product's tariffs, publication and weight.
 *
 * Products are seeded through OpenRegister's object API (dates are worked out
 * from today, so the spec does not age) and removed afterwards.
 *
 * @e2e product-catalog::next-year-s-tariffs-are-scheduled
 * @e2e product-catalog::a-product-for-residents-and-businesses
 * @e2e product-catalog::a-card-weighing-5-grams
 *
 * @spec openspec/specs/product-catalog/spec.md#requirement-the-product-page-shows-the-tariffs-in-force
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
const YEAR = new Date().getFullYear()

let api: APIRequestContext
const made: string[] = []

/**
 * Seed one product and remember it for the clean-up.
 *
 * @param data The product fields.
 * @return The new object id.
 */
async function seed(data: Record<string, unknown>): Promise<string> {
	const response = await api.post(`${OR}/product`, {
		data: { type: 'product', status: 'active', unitPrice: 10, ...data },
	})
	expect(
		response.ok(),
		`seeding ${String(data.name)}: ${response.status()}`,
	).toBeTruthy()
	const id = String((await response.json()).id)
	made.push(id)
	return id
}

test.describe('the product page cards', () => {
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
		for (const id of made) {
			await api.delete(`${OR}/product/${id}`)
		}
		await api.dispose()
	})

	test('the tariff in force is shown and the next set is announced as scheduled', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const id = await seed({
			name: `Waste pass ${RUN}`,
			tariffSource: `Fee regulation ${RUN}`,
			tariffs: [
				{
					label: `Replacement ${RUN}`,
					price: 12,
					validFrom: `${YEAR}-01-01`,
				},
				{
					label: `Replacement ${RUN}`,
					price: 15,
					validFrom: `${YEAR}-01-02`,
				},
				{
					label: `Replacement ${RUN}`,
					price: 16,
					validFrom: `${YEAR + 1}-01-01`,
				},
				{ label: `Duplicate ${RUN}`, price: 0, validFrom: `${YEAR}-01-01` },
			],
		})
		await gotoAppRoute(page, `/products/${id}`)
		const tariffs = page.getByTestId('product-tariffs')
		await expect(tariffs).toBeVisible({ timeout: 30_000 })
		const replacement = tariffs
			.getByRole('row')
			.filter({ hasText: `Replacement ${RUN}` })
		await expect(replacement).toHaveCount(1)
		await expect(replacement).toContainText(/15[.,]00/)
		await expect(replacement).not.toContainText(/16[.,]00/)
		await expect(
			tariffs.getByRole('row').filter({ hasText: `Duplicate ${RUN}` }),
		).toContainText('Free')
		await expect(tariffs).toContainText(`Fee regulation ${RUN}`)
		const scheduled = page.getByTestId('product-tariffs-scheduled')
		await expect(scheduled).toContainText(`tariffs of ${YEAR + 1} go live on`)
		await expect(scheduled).toContainText(String(YEAR + 1))
		await expect(scheduled).toContainText(`tariffs of ${YEAR}`)
	})

	test('the publication card spells the date out and names languages and audience', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const id = await seed({
			name: `Residents ${RUN}`,
			publishedAt: '2026-01-01',
			languages: ['nl', 'en'],
			audience: ['resident', 'business'],
		})
		await gotoAppRoute(page, `/products/${id}`)
		const content = page.locator('#content-vue')
		await expect(content).toContainText(`Residents ${RUN}`, { timeout: 30_000 })
		await expect(content).toContainText(/Publication date\s*January 1, 2026/, {
			timeout: 30_000,
		})
		await expect(content).toContainText(/January 1, 2026/)
		await expect(content).toContainText('NL, EN')
		await expect(content).toContainText(/Resident, business/)
	})

	test('a light item weighs in grams', async ({ page }) => {
		test.setTimeout(120_000)
		const id = await seed({ name: `Card ${RUN}`, weightGrams: 5 })
		await gotoAppRoute(page, `/products/${id}`)
		const content = page.locator('#content-vue')
		await expect(content).toContainText(`Card ${RUN}`, { timeout: 30_000 })
		await expect(content).toContainText(/Weight\s*5 g/)
	})
})
