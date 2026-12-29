/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A client name longer than 255 characters is refused: the form names the
 * limit, the dialog stays open and the stored name does not change.
 *
 *   @e2e client-management::validate-name-maximum-length
 *
 * The name box carries a maxlength, so a typed or pasted name is cut at 255;
 * the form's own check (the edit dialog says "Maximum 255 characters") is reached by setting the value directly (fill).
 *
 * @spec openspec/specs/client-management/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let api: APIRequestContext
let clientId = ''
const NAME = `${RUN} Acme name length`

/**
 * Open a client's page and its Edit dialog.
 *
 * @param page The page.
 * @param id The client.
 * @return The dialog.
 */
async function openEdit(page: Page, id: string): Promise<Locator> {
	await gotoAppRoute(page, `/clients/${id}`)
	await page
		.locator('#content-vue')
		.getByRole('button', { name: 'Edit', exact: true })
		.first()
		.click()
	const dialog = page.getByRole('dialog', { name: 'Edit' })
	await expect(
		dialog.getByRole('textbox', { name: 'Name', exact: true }),
	).toBeVisible({ timeout: 30_000 })
	return dialog
}

test.describe('the client name length', () => {
	test.describe.configure({ timeout: 120_000 })

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		const response = await api.post(`${OR}/client`, {
			data: {
				name: NAME,
				type: 'organization',
				contactsUid: `e2e-nl-${RUN}`,
			},
		})
		expect(
			response.ok(),
			`creating the client: ${response.status()}`,
		).toBeTruthy()
		const body = await response.json()
		clientId = String(body.id ?? body['@self']?.id)
	})

	test.afterAll(async () => {
		await api.delete(`${OR}/client/${clientId}`).catch(() => undefined)
		await api.dispose()
	})

	// @e2e client-management::validate-name-maximum-length
	test('a name of 256 characters is refused with the limit named and is not stored, 255 is accepted', async ({
		page,
	}) => {
		const dialog = await openEdit(page, clientId)
		const name = dialog.getByRole('textbox', { name: 'Name', exact: true })
		await name.fill('x'.repeat(256))
		await dialog.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(dialog.getByText(/Maximum 255 characters/)).toBeVisible({
			timeout: 15_000,
		})
		await expect(dialog).toBeVisible()
		expect((await (await api.get(`${OR}/client/${clientId}`)).json()).name).toBe(
			NAME,
		)

		// Exactly 255 is within the limit.
		await name.fill('y'.repeat(255))
		await dialog.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })
		await expect
			.poll(
				async () =>
					(await (await api.get(`${OR}/client/${clientId}`)).json()).name,
				{ timeout: 15_000 },
			)
			.toBe('y'.repeat(255))
	})
})
