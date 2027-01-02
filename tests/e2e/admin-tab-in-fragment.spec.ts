/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page keeps the open tab in the address fragment (ADR-004
 * Settings, change admin-tab-in-fragment). A link to `#connections` opens
 * Koppelingen, clicking a tab writes its id into the fragment, and a link
 * written before (`?tab=<id>#<section>`) lands on `#<id>` with its tab open.
 *
 * @e2e admin-settings::an-old-tab-link-still-opens-its-tab-and-section
 */

import { expect, test } from '@playwright/test'

const ADMIN = '/index.php/settings/admin/pipelinq'

test.describe('admin tab in the fragment', () => {
	test('a fragment opens its tab and a click writes the fragment, a new fragment opens its tab', async ({
		page,
	}) => {
		await page.goto(`${ADMIN}#connections`)
		await expect(page.locator('[data-tab="connections"]')).toBeVisible({
			timeout: 30000,
		})
		await expect(page.locator('[data-tab="general"]')).toBeHidden()

		await page
			.getByTestId('cn-admin-settings-tabs')
			.getByRole('tab', { name: 'Marketing and data' })
			.click()
		await expect(page).toHaveURL(/#marketing$/)
		await expect(page.locator('[data-tab="marketing"]')).toBeVisible()

		// A link to another tab on the same page: the shell follows the fragment.
		await page.evaluate(() => {
			window.location.hash = 'portal'
		})
		await expect(page.locator('[data-tab="portal"]')).toBeVisible()
	})

	test('an old ?tab= link lands on the fragment with its tab and section', async ({
		page,
	}) => {
		await page.goto(`${ADMIN}?tab=connections#section-cti`)
		await expect(page).toHaveURL(/\/settings\/admin\/pipelinq#connections$/)
		await expect(page.locator('[data-tab="connections"]')).toBeVisible({
			timeout: 30000,
		})
		await expect(page.locator('#section-cti')).toBeInViewport({ timeout: 30000 })
	})
})
