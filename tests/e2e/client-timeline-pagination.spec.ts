/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A client's activity timeline opens on the newest twenty entries and a
 * "Load more" button brings in the rest.
 *
 *   @e2e client-management::timeline-pagination
 *
 * The client and its 25 contact moments are made through OpenRegister's object
 * API and removed afterwards.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-timeline-all-interactions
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
const EVENTS = 25

let api: APIRequestContext
let clientId = ''
const tickets: string[] = []

test.describe('the timeline of a client with many entries', () => {
	test.beforeAll(async () => {
		test.setTimeout(180_000)
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		const client = await api.post(`${OR}/client`, {
			data: {
				name: `${RUN} Timeline`,
				type: 'person',
				contactsUid: `e2e-tp-${RUN}`,
			},
		})
		expect(client.ok(), `creating a client: ${client.status()}`).toBeTruthy()
		const body = await client.json()
		clientId = String(body.id ?? body['@self']?.id)
		for (let i = 0; i < EVENTS; i++) {
			const response = await api.post(`${OR}/ticket`, {
				data: {
					title: `${RUN} call ${String(i).padStart(2, '0')}`,
					ticketType: 'interaction',
					status: 'new',
					client: clientId,
					channel: 'phone',
					direction: 'inbound',
					occurredAt: `2026-11-${String(1 + i).padStart(2, '0')}T10:00:00Z`,
				},
			})
			expect(
				response.ok(),
				`creating a contact moment: ${response.status()}`,
			).toBeTruthy()
			const ticket = await response.json()
			tickets.push(String(ticket.id ?? ticket['@self']?.id))
		}
	})

	test.afterAll(async () => {
		for (const id of tickets) {
			await api.delete(`${OR}/ticket/${id}`)
		}
		await api.delete(`${OR}/client/${clientId}`)
		await api.dispose()
	})

	test('twenty newest entries first, then Load more brings in the remaining five', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		await gotoAppRoute(page, `/clients/${clientId}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 60_000,
		})
		const timeline = page.getByTestId('cn-timeline-widget')
		await timeline.scrollIntoViewIfNeeded()
		const events = timeline.getByTestId('cn-timeline-widget-event')
		await expect(events).toHaveCount(20, { timeout: 60_000 })

		// Newest first: the 25th moment heads the list, the oldest five are not drawn yet.
		await expect(events.first()).toContainText(`${RUN} call 24`)
		await expect(events.last()).toContainText(`${RUN} call 05`)
		await expect(timeline.getByText(`${RUN} call 04`)).toHaveCount(0)

		const more = timeline.getByRole('button', { name: 'Load more' })
		await expect(more).toBeVisible()
		await more.click()
		await expect(events).toHaveCount(EVENTS, { timeout: 30_000 })
		await expect(events.last()).toContainText(`${RUN} call 00`)
		await expect(more).toHaveCount(0)
	})
})
