/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a new client and a changed contact leave behind: an entry in the
 * Nextcloud activity stream of the user who did it, and, for a contact, the
 * History card on its page.
 *
 *   @e2e activity-timeline::client-creation-generates-activity
 *   @e2e activity-timeline::contact-update-generates-activity
 *
 * The client and the contact are made and changed through OpenRegister's
 * object API as the admin; the activity stream and the contact page are read
 * in the browser. The stream says that a contact was updated; which field
 * changed is not shown there, so that is not asserted.
 *
 * @spec openspec/specs/activity-timeline/spec.md#requirement-activity-events-must-cover-all-entity-types
 */

import type { APIRequestContext, Page } from '@playwright/test'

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
const made: Array<{ schema: string; id: string }> = []

/**
 * Create one object and remember it for the clean-up.
 *
 * @param schema The pipelinq schema slug.
 * @param data The object.
 * @return The new object's id.
 */
async function create(
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id)
	made.push({ schema, id })
	return id
}

/**
 * Open the Nextcloud activity stream.
 *
 * @param page The page.
 * @return Nothing.
 */
async function openActivityStream(page: Page): Promise<void> {
	await page.goto('/apps/activity/', { waitUntil: 'domcontentloaded' })
	await expect(page.locator('#app-content, #content').first()).toBeVisible({
		timeout: 60_000,
	})
}

test.describe('the activity left by a new client and a changed contact', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('a new client shows in the activity stream of the user who created it', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const name = `${RUN} Gemeente Tilburg`
		await create('client', {
			name,
			type: 'organization',
			contactsUid: `e2e-aes-${RUN}-0`,
		})

		await openActivityStream(page)

		await expect(page.getByText(`Client ${name} created`)).toBeVisible({
			timeout: 60_000,
		})
	})

	test('a changed contact shows in the activity stream and on the History card of its page', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const clientId = await create('client', {
			name: `${RUN} Stichting Groen`,
			type: 'organization',
			contactsUid: `e2e-aes-${RUN}-1`,
		})
		const data = {
			name: `${RUN} Lisa van Dijk`,
			client: clientId,
			contactsUid: `e2e-aes-${RUN}-2`,
			email: 'lisa@old.nl',
		}
		const contactId = await create('contact', data)
		const changed = await api.put(`${OR}/contact/${contactId}`, {
			data: { ...data, email: 'lisa@new.nl' },
		})
		expect(
			changed.ok(),
			`changing the contact: ${changed.status()}`,
		).toBeTruthy()

		await openActivityStream(page)
		await expect(page.getByText(`Contact ${data.name} updated`)).toBeVisible({
			timeout: 60_000,
		})

		await gotoAppRoute(page, `/contacts/${contactId}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 60_000,
		})
		const history = page
			.getByTestId('cn-timeline-widget')
			.filter({ hasText: 'History' })
		await history.scrollIntoViewIfNeeded()
		const rows = history.getByTestId('cn-timeline-widget-event')
		await expect(rows).toHaveCount(2, { timeout: 30_000 })
		// Newest first: the change, then the creation.
		await expect(rows.nth(0)).toContainText('Updated by admin')
		await expect(rows.nth(1)).toContainText('Created by admin')
		await expect(page.locator('#content-vue')).toContainText('lisa@new.nl')
	})
})
