/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Pipelinq admin settings page carries no Objects API Access, MCP Server
 * Administration or REST API Authentication section (those live in
 * OpenRegister), and a regular user is refused the page and does not see a
 * Pipelinq entry in their settings navigation.
 *
 * @e2e admin-settings::no-objects-api-access-section-on-the-settings-page
 * @e2e admin-settings::no-mcp-server-administration-section-on-the-settings-page
 * @e2e admin-settings::no-rest-api-authentication-section-on-the-settings-page
 * @e2e admin-settings::non-admin-user-cannot-access-settings
 *
 * The non-admin user comes from E2E_PLAIN_USER / E2E_PLAIN_PASSWORD (created
 * with `occ user:add`); without them that test is skipped with a reason.
 */

import { expect, test } from '@playwright/test'
import { login } from './helpers/auth.ts'

const ADMIN = '/index.php/settings/admin/pipelinq'

test.describe('admin settings: removed sections and access', () => {
	test('the settings page has no Objects API, MCP or REST API sections', async ({
		page,
	}) => {
		await page.goto(`${ADMIN}#general`)
		const tabs = page.getByTestId('cn-admin-settings-tabs')
		await expect(tabs.getByRole('tab', { name: 'General' })).toHaveAttribute(
			'aria-selected',
			'true',
			{ timeout: 30000 },
		)
		await expect(page.getByText('Register Configuration').first()).toBeVisible({
			timeout: 30000,
		})

		for (const tab of await tabs.getByRole('tab').all()) {
			await tab.click()
			await page.waitForLoadState('domcontentloaded')
			await expect(page.getByText('Objects API Access')).toHaveCount(0)
			await expect(page.getByText('MCP Server Administration')).toHaveCount(0)
			await expect(page.getByText('REST API Authentication')).toHaveCount(0)
		}
	})

	test('a regular user is refused the Pipelinq settings', async ({ browser }) => {
		const user = process.env.E2E_PLAIN_USER
		const password = process.env.E2E_PLAIN_PASSWORD
		test.skip(
			!user || !password,
			'E2E_PLAIN_USER / E2E_PLAIN_PASSWORD not set: no non-admin account to test with',
		)

		const context = await browser.newContext({
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		try {
			await login(page, user, password)
			const response = await page.goto(ADMIN)
			expect(
				response?.status() === 403
					|| !page.url().includes('/settings/admin/pipelinq'),
			).toBe(true)
			await expect(page.getByTestId('cn-admin-settings-tabs')).toHaveCount(0)

			await page.goto('/index.php/settings/user')
			await expect(page.locator('#app-navigation, nav').first()).toBeVisible({
				timeout: 30000,
			})
			await expect(
				page.locator('a[href*="/settings/admin/pipelinq"]'),
			).toHaveCount(0)
		} finally {
			await context.close()
		}
	})
})
