/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The product list: creating a product from the "New product" dialog,
 * filtering the list by name, and the Draft / Discontinued quick filters.
 *
 * @e2e product-catalog::create-a-product
 * @e2e product-catalog::product-list-search
 * @e2e product-catalog::empty-search-results
 * @e2e product-catalog::product-status-filter
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute, openApp } from './helpers/pipelinq.ts'

const STAMP = Date.now()
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'

/**
 * Create one product through the register API from inside the page.
 *
 * @param page The page to run in (must already hold a request token).
 * @param data The product.
 *
 * @return The created id.
 */
async function seedProduct(
	page: Page,
	data: Record<string, unknown>,
): Promise<string> {
	const res = await page.evaluate(
		async ({ url, body }) => {
			const r = await fetch(url, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					requesttoken:
						document
							.querySelector('head[data-requesttoken]')
							?.getAttribute('data-requesttoken') ?? '',
				},
				body: JSON.stringify(body),
			})
			const text = await r.text()
			let json: Record<string, unknown>
			try {
				json = JSON.parse(text)
			} catch {
				json = {}
			}
			return { status: r.status, text: text.slice(0, 300), json }
		},
		{ url: `${OBJECTS}/product`, body: data },
	)
	expect(res.status, `seed failed: ${res.text}`).toBeLessThan(400)
	const created = res.json as Record<string, never>
	return (created?.id ?? created?.['@self']?.id) as string
}

/**
 * Type into the list's filter box.
 *
 * @param page The page.
 * @param text The text to filter by.
 */
async function filterBy(page: Page, text: string): Promise<void> {
	const box = page.getByPlaceholder(/Filter by name, barcode or category/i)
	await box.fill(text)
}

test.describe('product list', () => {
	test.setTimeout(120000)

	test('a new product made in the dialog appears in the list', async ({
		page,
	}) => {
		const name = `Dialog product ${STAMP}`
		await gotoAppRoute(page, '/products')
		await page
			.getByRole('button', { name: /New product/i })
			.first()
			.click()

		const dialog = page.locator('.cn-form-dialog__form')
		await expect(dialog).toBeVisible({ timeout: 30000 })
		// Required fields missing: the dialog refuses to create.
		await expect(
			page.getByTestId('cn-form-dialog-missing-required'),
		).toBeVisible()

		await page.locator('#cn-form-name').fill(name)
		await dialog.locator('[data-cn-field="type"] .vs__dropdown-toggle').click()
		await page
			.getByRole('option', { name: /^Service$|^Dienst$/i })
			.first()
			.click()
		await page.locator('#cn-form-unitPrice').fill('49.5')
		await expect(
			page.getByTestId('cn-form-dialog-missing-required'),
		).toHaveCount(0)
		await page.getByRole('button', { name: /^Create$/ }).click()

		await expect(dialog).toBeHidden({ timeout: 30000 })
		await filterBy(page, name)
		const row = page.getByRole('row').filter({ hasText: name })
		await expect(row).toHaveCount(1, { timeout: 30000 })
		await expect(row).toContainText(/49[.,]50/)
	})

	test('the filter box narrows the list to matching names and says when nothing matches', async ({
		page,
	}) => {
		await openApp(page)
		const keep = `Zebra-keep ${STAMP}`
		const other = `Aardvark-other ${STAMP}`
		await seedProduct(page, {
			name: keep,
			sku: `K-${STAMP}`,
			unitPrice: 10,
			type: 'product',
			status: 'active',
		})
		await seedProduct(page, {
			name: other,
			sku: `O-${STAMP}`,
			unitPrice: 20,
			type: 'product',
			status: 'active',
		})

		await gotoAppRoute(page, '/products')
		await filterBy(page, `Zebra-keep ${STAMP}`)
		await expect(page.getByRole('row').filter({ hasText: keep })).toHaveCount(
			1,
			{ timeout: 30000 },
		)
		await expect(page.getByRole('row').filter({ hasText: other })).toHaveCount(0)

		await filterBy(page, `no-such-product-${STAMP}`)
		await expect(page.getByRole('row').filter({ hasText: keep })).toHaveCount(
			0,
			{ timeout: 30000 },
		)
		await expect(page.getByText('No items found')).toBeVisible()
		await expect(page.getByText(/^0 of 0 products and services/)).toBeVisible()
	})

	test('the Draft and Discontinued quick filters separate products by status', async ({
		page,
	}) => {
		await openApp(page)
		const active = `Status-active ${STAMP}`
		const draft = `Status-draft ${STAMP}`
		const gone = `Status-gone ${STAMP}`
		await seedProduct(page, {
			name: active,
			sku: `SA-${STAMP}`,
			unitPrice: 1,
			type: 'product',
			status: 'active',
		})
		await seedProduct(page, {
			name: draft,
			sku: `SD-${STAMP}`,
			unitPrice: 2,
			type: 'product',
			status: 'draft',
		})
		await seedProduct(page, {
			name: gone,
			sku: `SG-${STAMP}`,
			unitPrice: 3,
			type: 'product',
			status: 'discontinued',
		})

		await gotoAppRoute(page, '/products')
		await filterBy(page, `Status-`)
		await expect(page.getByRole('row').filter({ hasText: active })).toHaveCount(
			1,
			{ timeout: 30000 },
		)

		await page
			.getByRole('button', { name: /^Draft/ })
			.first()
			.click()
		await expect(page.getByRole('row').filter({ hasText: draft })).toHaveCount(
			1,
			{ timeout: 30000 },
		)
		await expect(page.getByRole('row').filter({ hasText: active })).toHaveCount(
			0,
		)
		await expect(page.getByRole('row').filter({ hasText: gone })).toHaveCount(0)

		await page
			.getByRole('button', { name: /^Discontinued/ })
			.first()
			.click()
		await expect(page.getByRole('row').filter({ hasText: gone })).toHaveCount(
			1,
			{ timeout: 30000 },
		)
		await expect(page.getByRole('row').filter({ hasText: draft })).toHaveCount(0)
		await expect(page.getByRole('row').filter({ hasText: active })).toHaveCount(
			0,
		)
	})
})
