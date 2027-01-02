/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Logging a contact from a client page (contactmomenten, Quick-log).
 *
 * The Log contact button on a client page opens a dialog that cannot be
 * submitted without a title, and a saved contact is stored on that client and
 * confirmed with a message.
 *
 * @e2e contactmomenten::quick-log-saves-and-refreshes-context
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

let api: APIRequestContext
let clientId = ''
const made: string[] = []

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: ADMIN,
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	const response = await api.post(`${OR}/client`, {
		data: {
			name: `${RUN} Jan de Vries`,
			type: 'person',
			contactsUid: `e2e-ql-${RUN}`,
		},
	})
	expect(response.ok(), `creating the client: ${response.status()}`).toBeTruthy()
	const body = await response.json()
	clientId = String(body.id ?? body['@self']?.id)
})

test.afterAll(async () => {
	for (const id of made) {
		await api.delete(`${OR}/ticket/${id}`)
	}
	await api.delete(`${OR}/client/${clientId}`)
	await api.dispose()
})

test('a contact logged from a client page is stored on that client', async ({
	page,
}) => {
	test.setTimeout(150_000)
	const title = `${RUN} Status update bouwvergunning`
	await gotoAppRoute(page, `/clients/${clientId}`)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 60_000 })
	await page
		.locator('#content-vue')
		.getByRole('button', { name: 'Log contact', exact: true })
		.first()
		.click()

	const dialog = page.getByRole('dialog', { name: 'Log contact' })
	await expect(dialog).toBeVisible({ timeout: 20_000 })
	// Without a title the dialog says what is missing and Create is off.
	await expect(
		dialog.getByRole('button', { name: 'Fill in: Title' }),
	).toBeVisible()
	await expect(
		dialog.getByRole('button', { name: 'Create', exact: true }),
	).toBeDisabled()

	await dialog.getByRole('textbox', { name: /^Title/ }).fill(title)
	await expect(
		dialog.getByRole('button', { name: 'Create', exact: true }),
	).toBeEnabled()
	await dialog.getByRole('button', { name: 'Create', exact: true }).click()
	await expect(dialog).toHaveCount(0, { timeout: 30_000 })
	await expect(page.getByText('Contact moment logged.').first()).toBeVisible({
		timeout: 15_000,
	})

	// The contact is stored, linked to this client.
	await expect
		.poll(
			async () => {
				const response = await api.get(`${OR}/ticket`, {
					params: { _search: title, _limit: '10' },
				})
				const found = ((await response.json()).results ?? []) as Array<
					Record<string, any>
				>
				for (const row of found) {
					const id = String(row.id ?? row['@self']?.id)
					if (!made.includes(id)) made.push(id)
				}
				const mine = found.find((row) => row.title === title)
				return String(mine?.client ?? '')
			},
			{ timeout: 30_000 },
		)
		.toBe(clientId)
})
