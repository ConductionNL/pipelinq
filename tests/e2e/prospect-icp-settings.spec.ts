/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The ideal customer profile (ICP) is configured in the admin settings and
 * persists across sessions (prospect-discovery).
 *
 * @e2e prospect-discovery::configure-icp-via-admin-settings
 */

import { expect, test } from '@playwright/test'

const MARKETING = '/index.php/settings/admin/pipelinq#marketing'

test.describe('prospect ICP admin settings', () => {
	test('an admin fills in the ICP, saves it and finds it again after a reload', async ({
		page,
	}) => {
		await page.goto(MARKETING)
		const sbi = page.locator('#prospect-sbi-codes')
		await expect(sbi).toBeVisible({ timeout: 30000 })
		await expect(page.locator('#prospect-employee-count-min')).toBeVisible()
		await expect(page.locator('#prospect-employee-count-max')).toBeVisible()
		await expect(page.locator('#prospect-keywords')).toBeVisible()
		await expect(page.getByRole('combobox', { name: 'Provinces' })).toBeVisible()
		await expect(
			page.getByRole('combobox', { name: 'Legal Forms' }),
		).toBeVisible()

		await sbi.fill('62, 72')
		await page.locator('#prospect-employee-count-min').fill('10')
		await page.locator('#prospect-employee-count-max').fill('500')
		await page.locator('#prospect-keywords').fill('software, cloud')

		const saved = page.waitForResponse(
			(r) =>
				r.url().includes('/api/prospect-settings')
				&& r.request().method() !== 'GET',
		)
		await page.getByRole('button', { name: 'Save ICP Settings' }).click()
		expect((await saved).status()).toBe(200)
		await expect(page.getByText('ICP settings saved successfully')).toBeVisible()

		await page.reload()
		await expect(page.locator('#prospect-sbi-codes')).toHaveValue('62, 72', {
			timeout: 30000,
		})
		await expect(page.locator('#prospect-employee-count-min')).toHaveValue('10')
		await expect(page.locator('#prospect-employee-count-max')).toHaveValue('500')
		await expect(page.locator('#prospect-keywords')).toHaveValue(
			'software, cloud',
		)
	})
})
