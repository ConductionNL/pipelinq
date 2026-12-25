/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Keyboard operation of the Find Client dashboard widget on Nextcloud's own
 * dashboard: a keyboard-only user tabs to a client result row and opens that
 * client with Enter or with Space, as a mouse click would.
 *
 *   @e2e accessible-interactive-controls::find-client-widget-result-row-is-keyboard-operable
 *
 * The client is made through OpenRegister's object API and removed afterwards;
 * the widget is put on the admin's dashboard through the dashboard layout
 * endpoint, and the previous layout is put back.
 *
 * @spec openspec/specs/accessible-interactive-controls/spec.md#requirement-div-based-interactive-controls-must-expose-a-keyboard-path
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const WIDGET = 'pipelinq_find_client_widget'
/** Nextcloud's own default dashboard layout, put back after the run. */
const DEFAULT_LAYOUT = 'recommendations,spreed,mail,calendar'

let api: APIRequestContext
let clientId = ''

/**
 * Put the given widgets on the dashboard of the signed-in user.
 *
 * @param page A page on the Nextcloud origin.
 * @param layout The comma separated widget ids.
 * @return Nothing.
 */
async function setLayout(page: Page, layout: string): Promise<void> {
	const failure = await page.evaluate(async (wanted) => {
		const post = await fetch('/ocs/v2.php/apps/dashboard/api/v3/layout', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'OCS-APIRequest': 'true',
				requesttoken: (window as any).OC.requestToken,
			},
			body: JSON.stringify({ layout: wanted.split(',') }),
		})
		return post.ok ? '' : `layout refused: ${post.status}`
	}, layout)
	expect(failure).toBe('')
}

test.describe('Find Client dashboard widget (FindClientWidget): keyboard', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		const response = await api.post(`${OR}/client`, {
			data: {
				name: `${RUN} Keyboard B.V.`,
				type: 'organization',
				contactsUid: `e2e-kbd-${RUN}`,
			},
		})
		expect(
			response.ok(),
			`creating the client: ${response.status()}`,
		).toBeTruthy()
		const body = await response.json()
		clientId = String(body.id ?? body['@self']?.id)
	})

	test.afterEach(async ({ page }) => {
		if (page.url().includes('/apps/dashboard')) {
			await setLayout(page, DEFAULT_LAYOUT)
		}
	})

	test.afterAll(async () => {
		if (clientId) {
			await api.delete(`${OR}/client/${clientId}`)
		}
		await api.dispose()
	})

	for (const key of ['Enter', 'Space'] as const) {
		test(`${key} on a result row opens that client`, async ({ page }) => {
			test.setTimeout(120_000)
			await page.goto('/index.php/apps/dashboard/')
			await setLayout(page, WIDGET)
			await page.goto('/index.php/apps/dashboard/')

			const row = page.getByRole('button', {
				name: `Open client ${RUN} Keyboard B.V.`,
			})
			await expect(row).toBeVisible({ timeout: 45_000 })
			await expect(row).toHaveAttribute('tabindex', '0')

			await row.focus()
			await expect(row).toBeFocused()
			await page.keyboard.press(key)

			await expect(page).toHaveURL(
				new RegExp(`/apps/pipelinq/clients/${clientId}`),
				{ timeout: 45_000 },
			)
		})
	}

	test('Tab reaches a result row', async ({ page }) => {
		test.setTimeout(120_000)
		await page.goto('/index.php/apps/dashboard/')
		await setLayout(page, WIDGET)
		await page.goto('/index.php/apps/dashboard/')

		const row = page.getByRole('button', {
			name: `Open client ${RUN} Keyboard B.V.`,
		})
		await expect(row).toBeVisible({ timeout: 45_000 })

		let reached = false
		for (let i = 0; i < 250 && !reached; i++) {
			await page.keyboard.press('Tab')
			reached = await row.evaluate((el) => el === document.activeElement)
		}
		expect(reached, 'Tab reaches the client row').toBeTruthy()
	})
})
