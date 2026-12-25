/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Product categories in admin settings: adding one, renaming it and removing
 * it, and a new category being offered when a product is created.
 *
 * @e2e product-catalog::create-a-product-category
 * @e2e product-catalog::product-categories-management
 */

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const STAMP = Date.now()
const ADMIN = '/index.php/settings/admin/pipelinq'

test.describe('product categories', () => {
	test.setTimeout(120000)

	test('an admin adds, renames and removes a category, and a product can pick it', async ({
		page,
	}) => {
		const name = `Cat-${STAMP}`
		const renamed = `Cat-renamed-${STAMP}`

		await page.goto(`${ADMIN}#general`)
		await expect(
			page.locator('h2', { hasText: 'Product Categories' }),
		).toBeVisible({ timeout: 30000 })

		// Add.
		await page.getByRole('button', { name: 'Add category' }).click()
		await page.getByLabel('New category name').fill(name)
		await page
			.getByLabel('New category description')
			.fill('Made by the category spec')
		await page
			.locator('.category-item--adding')
			.getByRole('button', { name: 'Add', exact: true })
			.click()
		const item = page.locator('.category-item').filter({ hasText: name })
		await expect(item).toHaveCount(1, { timeout: 30000 })
		await expect(item).toContainText('Made by the category spec')

		// It is offered when a product is created.
		await gotoAppRoute(page, '/products')
		await page
			.getByRole('button', { name: /New product/i })
			.first()
			.click()
		await expect(page.locator('#cn-form-name')).toBeVisible({ timeout: 30000 })
		await page.locator('[data-cn-field="category"] .vs__dropdown-toggle').click()
		await expect(page.getByRole('option', { name })).toHaveCount(1, {
			timeout: 30000,
		})
		await page.keyboard.press('Escape')
		await page.getByRole('button', { name: 'Cancel' }).click()

		// Rename.
		await page.goto(`${ADMIN}#general`)
		await expect(item).toHaveCount(1, { timeout: 30000 })
		await item.getByRole('button', { name: 'Edit' }).click()
		await page
			.locator('.category-item--editing')
			.getByLabel('Category name', { exact: true })
			.fill(renamed)
		await page
			.locator('.category-item--editing')
			.getByRole('button', { name: 'Save', exact: true })
			.click()
		await expect(
			page.locator('.category-item').filter({ hasText: renamed }),
		).toHaveCount(1, { timeout: 30000 })
		await expect(
			page.locator('.category-item').filter({ hasText: name + ' ' }),
		).toHaveCount(0)

		// Remove, after the confirmation names the category.
		let asked = ''
		page.once('dialog', (dialog) => {
			asked = dialog.message()
			void dialog.accept()
		})
		await page
			.locator('.category-item')
			.filter({ hasText: renamed })
			.getByRole('button', { name: 'Remove' })
			.click()
		await expect(
			page.locator('.category-item').filter({ hasText: renamed }),
		).toHaveCount(0, { timeout: 30000 })
		expect(asked).toContain(renamed)
	})
})
