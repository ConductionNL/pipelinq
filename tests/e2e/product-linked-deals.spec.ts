/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A product's "Used on deals" panel lists the leads that carry it, with
 * quantity and line total; a product on no deal says so; the product list
 * counts the deals per product.
 *
 * @e2e product-catalog::product-detail-with-linked-leads
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute, openApp } from './helpers/pipelinq.ts'

const STAMP = Date.now()
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'

/**
 * Call the register API from inside the page, with the session and its token.
 *
 * @param page   The page (must hold a request token).
 * @param method The HTTP verb.
 * @param url    The url.
 * @param body   The body, for a write.
 *
 * @return The status and parsed body.
 */
async function api(
	page: Page,
	method: string,
	url: string,
	body?: Record<string, unknown>,
): Promise<{ status: number; json: Record<string, unknown> }> {
	return await page.evaluate(
		async ({ method, url, body }) => {
			const r = await fetch(url, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken:
						document
							.querySelector('head[data-requesttoken]')
							?.getAttribute('data-requesttoken') ?? '',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const text = await r.text()
			let json: Record<string, unknown>
			try {
				json = JSON.parse(text)
			} catch {
				json = { raw: text.slice(0, 300) }
			}
			return { status: r.status, json }
		},
		{ method, url, body },
	)
}

/**
 * Create one object and return its id.
 *
 * @param page   The page.
 * @param schema The schema slug.
 * @param data   The object.
 *
 * @return The id.
 */
async function seed(
	page: Page,
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const res = await api(page, 'POST', `${OBJECTS}/${schema}`, data)
	expect(
		res.status,
		`seeding ${schema}: ${JSON.stringify(res.json).slice(0, 300)}`,
	).toBeLessThan(400)
	const made = res.json as Record<string, never>
	return (made?.id ?? made?.['@self']?.id) as string
}

test.describe('product on deals', () => {
	test.setTimeout(120000)

	test('the panel lists the deals that carry the product and says when there are none', async ({
		page,
	}) => {
		await openApp(page)
		const pipelines = await api(page, 'GET', `${OBJECTS}/pipeline?_limit=1`)
		const pipeline = (
			(pipelines.json.results ?? []) as Array<Record<string, never>>
		)[0]
		expect(pipeline, 'the instance has a pipeline').toBeTruthy()
		const pipelineId = (pipeline.id ?? pipeline['@self']?.id) as string

		const carried = await seed(page, 'product', {
			name: `Carried ${STAMP}`,
			sku: `CAR-${STAMP}`,
			unitPrice: 20,
			type: 'product',
			status: 'active',
		})
		const free = await seed(page, 'product', {
			name: `Free ${STAMP}`,
			sku: `FRE-${STAMP}`,
			unitPrice: 8,
			type: 'product',
			status: 'active',
		})
		const dealTitle = `Deal ${STAMP}`
		const lead = await seed(page, 'lead', {
			title: dealTitle,
			status: 'open',
			pipeline: pipelineId,
		})
		await seed(page, 'leadProduct', {
			lead,
			product: carried,
			quantity: 3,
			unitPrice: 20,
		})

		await gotoAppRoute(page, `/products/${carried}`)
		const panel = page.locator('#content-vue')
		await expect(panel).toContainText('Used on deals', { timeout: 30000 })
		const row = page.getByRole('row').filter({ hasText: dealTitle })
		await expect(row).toHaveCount(1, { timeout: 30000 })
		await expect(row).toContainText('3')
		await expect(row).toContainText(/60[.,]00/)
		await expect(panel).not.toContainText(
			'This product is not on any deal lines yet.',
		)

		await gotoAppRoute(page, `/products/${free}`)
		await expect(page.locator('#content-vue')).toContainText(
			'This product is not on any deal lines yet.',
			{ timeout: 30000 },
		)

		// The list counts the deals per product.
		await gotoAppRoute(page, '/products')
		await page
			.getByPlaceholder(/Filter by name, barcode or category/i)
			.fill(`Carried ${STAMP}`)
		const listRow = page.getByRole('row').filter({ hasText: `Carried ${STAMP}` })
		await expect(listRow).toHaveCount(1, { timeout: 30000 })
		await expect(listRow.locator('td:nth-last-child(2)')).toHaveText('1', {
			timeout: 30000,
		})
	})
})
