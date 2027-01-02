/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Each admin tab is its own component and starts its own reads (change
 * admin-tab-components): Algemeen does not ask for the xWiki status, opening
 * Koppelingen asks for it once and shows whether xWiki is reachable.
 *
 * @e2e admin-settings::algemeen-does-not-check-xwiki
 */

import { expect, test } from '@playwright/test'

const ADMIN = '/index.php/settings/admin/pipelinq'

test.describe('admin tab components', () => {
	test('Algemeen does not check xWiki, Koppelingen checks it once', async ({
		page,
	}) => {
		const probes: string[] = []
		page.on('request', (request) => {
			if (request.url().includes('/apps/pipelinq/api/xwiki/status')) {
				probes.push(request.url())
			}
		})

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
		await page.waitForLoadState('domcontentloaded')
		expect(probes).toHaveLength(0)

		const status = page.waitForResponse((response) =>
			response.url().includes('/apps/pipelinq/api/xwiki/status'),
		)
		await tabs.getByRole('tab', { name: 'Connections' }).click()
		await expect(page).toHaveURL(/#connections$/)
		await status
		await expect(
			page.getByText(/xWiki (reachable at|not reachable)/).first(),
		).toBeVisible({ timeout: 30000 })
		expect(probes).toHaveLength(1)
	})
})
