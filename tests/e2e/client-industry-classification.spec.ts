/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client form offers the industry as a pick list of sectors; picked
 * sectors are stored on the client and shown on its list row.
 *
 *   @e2e client-management::industry-classification
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-segmentation-and-tagging
 */

import type { APIRequestContext } from '@playwright/test'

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
let id = ''

test.describe('the industry of a client', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		const response = await api.post(`${OR}/client`, {
			data: {
				name: `${RUN} Industry B.V.`,
				type: 'organization',
				contactsUid: `e2e-ind-${RUN}`,
			},
		})
		expect(response.ok(), `creating a client: ${response.status()}`).toBeTruthy()
		const body = await response.json()
		id = String(body.id ?? body['@self']?.id)
	})

	test.afterAll(async () => {
		await api.delete(`${OR}/client/${id}`)
		await api.dispose()
	})

	test('the Edit dialog offers sectors to pick and the picked ones are stored', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		await gotoAppRoute(page, `/clients/${id}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 60_000,
		})
		await page
			.locator('#content-vue')
			.getByRole('button', { name: 'Edit', exact: true })
			.first()
			.click()
		const dialog = page.getByRole('dialog', { name: 'Edit' })
		await expect(
			dialog.getByRole('textbox', { name: 'Name', exact: true }),
		).toBeVisible({ timeout: 30_000 })

		const industry = dialog.getByRole('combobox', { name: /Industry/ })
		await industry.click()
		const listbox = page.getByRole('listbox')
		await expect(listbox).toBeVisible()
		// The curated sector list, not free text.
		for (const sector of ['ICT', 'Healthcare', 'Education', 'Retail']) {
			await expect(
				listbox.getByRole('option', { name: sector, exact: true }),
			).toBeVisible()
		}
		await listbox.getByRole('option', { name: 'ICT', exact: true }).click()
		await industry.click()
		await page
			.getByRole('listbox')
			.getByRole('option', { name: 'Healthcare', exact: true })
			.click()

		await dialog.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		await expect
			.poll(
				async () => {
					const stored = await (await api.get(`${OR}/client/${id}`)).json()
					return [...((stored.industry ?? []) as string[])].sort()
				},
				{ timeout: 30_000 },
			)
			.toEqual(['Healthcare', 'ICT'])
	})
})
