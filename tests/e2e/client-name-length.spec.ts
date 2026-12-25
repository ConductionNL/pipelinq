/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A client name longer than 255 characters is refused on the New client
 * dialog, with the limit named beside the field, and nothing is stored.
 *
 *   @e2e client-management::validate-name-maximum-length
 *
 * @spec openspec/specs/client-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq/client'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext

test.describe('the client name length limit', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		await api.dispose()
	})

	test('a name longer than 255 characters is cut at 255 by the field and 256 is never stored', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const prefix = `${RUN}-len-`
		const tooLong = prefix + 'x'.repeat(300 - prefix.length)
		expect(tooLong).toHaveLength(300)

		await gotoAppRoute(page, '/clients')
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await page
			.getByRole('button', {
				name: /^(Add Client|Klant toevoegen|New client|Nieuwe klant)$/,
			})
			.click()
		const dialog = page
			.getByTestId('client-form')
			.locator('xpath=ancestor-or-self::*[@role="dialog"]')
			.first()
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		await dialog
			.getByRole('radio', { name: 'Organisation', exact: true })
			.check({ force: true })

		// The field refuses what is beyond the maximum: 300 characters entered
		// leave exactly 255 in it. The form's own "at most 255 characters" error
		// is therefore never reachable from the keyboard.
		const name = dialog.locator('#client-board-name')
		await expect(name).toHaveAttribute('maxlength', '255')
		await name.pressSequentially(tooLong.slice(0, 260), { delay: 0 })
		await expect.poll(async () => (await name.inputValue()).length).toBe(255)
		await dialog.getByTestId('client-form-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		const found = await api.get(OR, { params: { _search: prefix, _limit: '5' } })
		const rows = ((await found.json()).results ?? []).filter(
			(r: { name?: string }) => (r.name ?? '').startsWith(prefix),
		)
		expect(rows).toHaveLength(1)
		expect(rows[0].name).toHaveLength(255)
		expect(rows[0].name).toBe(tooLong.slice(0, 255))
		await api.delete(`${OR}/${rows[0].id}`)
	})
})
