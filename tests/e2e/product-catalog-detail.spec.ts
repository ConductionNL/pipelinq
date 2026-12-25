/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The product detail page: what it shows, editing a product in the Edit
 * dialog, and taking a product out of and back into use through its status.
 *
 * @e2e product-catalog::product-detail-display
 * @e2e product-catalog::edit-a-product
 * @e2e product-catalog::deactivate-a-product
 * @e2e product-catalog::reactivate-a-product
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
 * Open the Edit dialog on the product page.
 *
 * @param page The page, on a product detail route.
 */
async function openEdit(page: Page): Promise<void> {
	await page.getByTestId('cn-detail-page-edit').click()
	await expect(page.locator('#cn-form-name')).toBeVisible({ timeout: 30000 })
}

/**
 * Pick a value in one of the edit dialog's selects.
 *
 * @param page   The page.
 * @param field  The field name (data-cn-field).
 * @param option The option label.
 */
async function pick(page: Page, field: string, option: RegExp): Promise<void> {
	await page.locator(`[data-cn-field="${field}"] .vs__dropdown-toggle`).click()
	await page.getByRole('option', { name: option }).first().click()
}

test.describe('product detail', () => {
	test.setTimeout(120000)

	test('the page shows the stored fields and an edit changes them', async ({
		page,
	}) => {
		await openApp(page)
		const name = `Detail ${STAMP}`
		const id = await seedProduct(page, {
			name,
			sku: `DET-${STAMP}`,
			unitPrice: 12.5,
			type: 'product',
			status: 'active',
			description: `Describes ${STAMP}`,
		})

		await gotoAppRoute(page, `/products/${id}`)
		const content = page.locator('#content-vue')
		await expect(content).toContainText(name, { timeout: 30000 })
		await expect(content).toContainText(`Describes ${STAMP}`)
		await expect(content).toContainText(`DET-${STAMP}`)
		await expect(content).toContainText(/€\s?12[.,]50/)
		await expect(content).toContainText('Active')

		const renamed = `Renamed ${STAMP}`
		await openEdit(page)
		await page.locator('#cn-form-name').fill(renamed)
		await page.locator('#cn-form-unitPrice').fill('17.25')
		await page.getByRole('button', { name: /^Save$/ }).click()

		await expect(content).toContainText(renamed, { timeout: 30000 })
		await expect(content).toContainText(/€\s?17[.,]25/)
		await expect(content).not.toContainText(/€\s?12[.,]50/)

		// The list reflects the change too.
		await gotoAppRoute(page, '/products')
		await page
			.getByPlaceholder(/Filter by name, barcode or category/i)
			.fill(renamed)
		const row = page.getByRole('row').filter({ hasText: renamed })
		await expect(row).toHaveCount(1, { timeout: 30000 })
		await expect(row).toContainText(/17[.,]25/)
	})

	test('a product is deactivated by its status and can be activated again', async ({
		page,
	}) => {
		await openApp(page)
		const name = `Lifecycle ${STAMP}`
		const id = await seedProduct(page, {
			name,
			sku: `LIF-${STAMP}`,
			unitPrice: 5,
			type: 'product',
			status: 'active',
		})

		await gotoAppRoute(page, `/products/${id}`)
		const content = page.locator('#content-vue')
		await expect(content).toContainText('Active', { timeout: 30000 })

		await openEdit(page)
		await pick(page, 'status', /^Discontinued$/)
		await page.getByRole('button', { name: /^Save$/ }).click()
		await expect(content).toContainText('Discontinued', { timeout: 30000 })

		await gotoAppRoute(page, '/products')
		await page
			.getByPlaceholder(/Filter by name, barcode or category/i)
			.fill(name)
		await page
			.getByRole('button', { name: /^Discontinued/ })
			.first()
			.click()
		await expect(page.getByRole('row').filter({ hasText: name })).toHaveCount(
			1,
			{ timeout: 30000 },
		)

		await gotoAppRoute(page, `/products/${id}`)
		await openEdit(page)
		await pick(page, 'status', /^Active$/)
		await page.getByRole('button', { name: /^Save$/ }).click()
		await expect(content).toContainText('Active', { timeout: 30000 })
		await expect(content).not.toContainText('Discontinued')

		await gotoAppRoute(page, '/products')
		await page
			.getByPlaceholder(/Filter by name, barcode or category/i)
			.fill(name)
		await page
			.getByRole('button', { name: /^Discontinued/ })
			.first()
			.click()
		await expect(page.getByRole('row').filter({ hasText: name })).toHaveCount(
			0,
			{ timeout: 30000 },
		)
	})
})
