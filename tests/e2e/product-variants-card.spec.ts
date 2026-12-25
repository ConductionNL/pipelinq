/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The product page lists a product's variants with their characteristics, code
 * and price: a work shirt in two sizes shows both rows, each with its own code.
 *
 * The product (with its two variants) is seeded through OpenRegister's object
 * API and removed afterwards.
 *
 * @e2e product-catalog::a-shirt-in-two-sizes
 *
 * @spec openspec/specs/product-catalog/spec.md#requirement-a-product-keeps-attributes-and-variants-with-their-own-code-and-price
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

let api: APIRequestContext
let id = ''

test.describe('the variants of a product', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const response = await api.post(`${OR}/product`, {
			data: {
				name: `Werkshirt ${RUN}`,
				type: 'product',
				status: 'active',
				unitPrice: 25,
				variantAttributes: [{ name: 'Maat', values: ['S', 'M'] }],
				variants: [
					{
						sku: `WS-S-${RUN}`,
						name: 'Maat S',
						attributes: { Maat: 'S' },
						unitPrice: 25,
						status: 'active',
					},
					{
						sku: `WS-M-${RUN}`,
						name: 'Maat M',
						attributes: { Maat: 'M' },
						unitPrice: 27.5,
						status: 'active',
					},
				],
			},
		})
		expect(response.ok(), `seeding: ${response.status()}`).toBeTruthy()
		id = String((await response.json()).id)
	})

	test.afterAll(async () => {
		if (id) await api.delete(`${OR}/product/${id}`)
		await api.dispose()
	})

	test('the page lists both sizes with their codes and prices', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await gotoAppRoute(page, `/products/${id}`)
		await expect(page.locator('#content-vue')).toContainText(
			`Werkshirt ${RUN}`,
			{ timeout: 30_000 },
		)
		const small = page.getByRole('row').filter({ hasText: `WS-S-${RUN}` })
		const medium = page.getByRole('row').filter({ hasText: `WS-M-${RUN}` })
		await expect(small).toHaveCount(1, { timeout: 30_000 })
		await expect(medium).toHaveCount(1)
		await expect(small).toContainText('Maat S')
		await expect(small).toContainText(/25[.,]00/)
		await expect(medium).toContainText('Maat M')
		await expect(medium).toContainText(/27[.,]50/)
		await expect(medium).not.toContainText(/25[.,]00/)
	})
})
