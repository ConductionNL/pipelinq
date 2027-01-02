/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Searching the Contactmomenten list narrows it to the contact moments whose
 * subject (the ticket title) or summary (its description) holds the typed
 * word, and typing a word nobody wrote leaves nothing.
 *
 * Two contact moments are made for the run through the API, each with a
 * word of its own in the title and another in the description, and removed
 * afterwards, so every assertion names a row the run knows.
 *
 *   @e2e contactmomenten::search-contactmomenten
 *
 * @spec openspec/specs/contactmomenten/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
	clickQuickFilter,
	gotoAppRoute,
	openIndexSearch,
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

const TITLE_A = `Vergunning${RUN} aanvraag bel`
const TITLE_B = `Afval${RUN} ophaaldag bel`
const SUMMARY_A = `Kapvergunning${RUN} status gevraagd`
const SUMMARY_B = `Containerkaart${RUN} kwijt`

let api: APIRequestContext
const made: string[] = []

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN.username}:${ADMIN.password}`).toString('base64')}`,
			'OCS-APIREQUEST': 'true',
			Accept: 'application/json',
		},
	})
	for (const [title, description] of [
		[TITLE_A, SUMMARY_A],
		[TITLE_B, SUMMARY_B],
	]) {
		const response = await api.post(`${OBJECTS}/ticket`, {
			data: {
				title,
				description,
				ticketType: 'interaction',
				status: 'new',
				priority: 'normal',
				channel: 'telefoon',
				direction: 'inbound',
				occurredAt: new Date().toISOString(),
			},
		})
		expect(
			response.ok(),
			`creating a contact moment: ${response.status()} ${(await response.text()).slice(0, 300)}`,
		).toBeTruthy()
		const body = await response.json()
		made.push(String(body.id ?? body['@self']?.id ?? body.uuid))
	}
})

test.afterAll(async () => {
	for (const id of made) {
		await api.delete(`${OBJECTS}/ticket/${id}`)
	}
	await api.dispose()
})

test('searching the Contactmomenten list narrows it to the matching subject or summary', async ({
	page,
}) => {
	test.slow()
	await gotoAppRoute(page, '/tickets')
	await clickQuickFilter(page, 'Contactmomenten')
	const rows = page.locator('#content-vue table tbody tr')
	const search = await openIndexSearch(page)

	// A word in the subject finds that contact moment and no other.
	await search.fill(`Vergunning${RUN}`)
	await expect(rows.filter({ hasText: TITLE_A })).toHaveCount(1, {
		timeout: 20000,
	})
	await expect(
		rows.filter({ hasText: TITLE_B }),
		'a contact moment without the word must drop out of the list',
	).toHaveCount(0)

	// A word in the summary (the description) finds the other one.
	await search.fill(`Containerkaart${RUN}`)
	await expect(rows.filter({ hasText: TITLE_B })).toHaveCount(1, {
		timeout: 20000,
	})
	await expect(rows.filter({ hasText: TITLE_A })).toHaveCount(0)

	// A word nobody wrote leaves nothing of the two.
	await search.fill(`Nergens${RUN}`)
	await expect(rows.filter({ hasText: RUN })).toHaveCount(0, { timeout: 20000 })
})
