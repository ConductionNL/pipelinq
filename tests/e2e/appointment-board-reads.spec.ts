/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The appointment boards read in words: a staff resource page shows its type
 * and status as pills, and the appointments list shows when an appointment is
 * and what it is about. Each test seeds its own records through the
 * OpenRegister object API.
 *
 * @e2e openspec/specs/appointment-booking/spec.md#a-staff-resource
 * @e2e openspec/specs/appointment-booking/spec.md#the-list-shows-what-an-appointment-is-about
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute, openApp } from './helpers/pipelinq.ts'

const STAMP = `e2e-board-${Date.now()}`
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'

type Json = Record<string, unknown>

/**
 * Call a route from inside the page, carrying the session and its token.
 *
 * @param page   The page to run in.
 * @param method The HTTP verb.
 * @param url    The url.
 * @param body   The request body, for a write.
 *
 * @return The status and the parsed body.
 */
async function api(
	page: Page,
	method: string,
	url: string,
	body?: Json,
): Promise<{ status: number; body: Json }> {
	return await page.evaluate(
		async ({ method, url, body }) => {
			const res = await fetch(url, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken:
						document
							.querySelector('head[data-requesttoken]')
							?.getAttribute('data-requesttoken') ?? '',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const text = await res.text()
			let parsed: Json
			try {
				parsed = JSON.parse(text)
			} catch {
				parsed = { raw: text.slice(0, 300) }
			}
			return { status: res.status, body: parsed }
		},
		{ method, url, body },
	)
}

/**
 * Create one object and return its id.
 *
 * @param page   The page to run in.
 * @param schema The schema slug.
 * @param values The object fields.
 *
 * @return The created id.
 */
async function seed(page: Page, schema: string, values: Json): Promise<string> {
	const res = await api(page, 'POST', `${OBJECTS}/${schema}`, values)
	expect(
		res.status,
		`could not seed a ${schema}: ${JSON.stringify(res.body).slice(0, 300)}`,
	).toBeLessThan(400)
	return String(res.body.id ?? (res.body['@self'] as Json | undefined)?.id ?? '')
}

test.describe('the appointment boards', () => {
	test.setTimeout(120_000)

	const created: Array<[string, string]> = []

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await openApp(page)
		for (const [schema, id] of created) {
			await api(page, 'DELETE', `${OBJECTS}/${schema}/${id}`)
		}
		await page.close()
	})

	test('an active staff resource shows the pills Staff and Active', async ({
		page,
	}) => {
		await openApp(page)
		const id = await seed(page, 'appointmentResource', {
			name: `${STAMP} clerk`,
			type: 'staff',
			status: 'active',
		})
		created.push(['appointmentResource', id])

		await gotoAppRoute(page, `/resources/${id}`)
		const content = page.locator('#content-vue')
		await expect(
			content.getByText('Staff', { exact: true }).first(),
		).toBeVisible({
			timeout: 15000,
		})
		await expect(
			content.getByText('Active', { exact: true }).first(),
		).toBeVisible()
	})

	test('the list reads the time of an appointment and what it is about', async ({
		page,
	}) => {
		await openApp(page)
		const serviceId = await seed(page, 'appointmentService', {
			name: `${STAMP} service`,
			durationMinutes: 60,
			status: 'active',
		})
		created.push(['appointmentService', serviceId])
		const start = new Date()
		start.setDate(start.getDate() + 1)
		start.setHours(14, 0, 0, 0)
		const bookingId = await seed(page, 'appointmentBooking', {
			customerId: '11111111-1111-4111-8111-111111111111',
			serviceId,
			startAt: start.toISOString(),
			endAt: new Date(start.getTime() + 3600_000).toISOString(),
			status: 'confirmed',
			subject: `${STAMP} subject`,
			source: 'phone',
		})
		created.push(['appointmentBooking', bookingId])

		await gotoAppRoute(page, '/bookings')
		await page.getByRole('searchbox').first().fill(`${STAMP} subject`)
		const row = page.getByRole('row').filter({ hasText: `${STAMP} subject` })
		await expect(row).toHaveCount(1, { timeout: 15000 })
		await expect(row.getByRole('cell').nth(1)).toContainText('14:00 to 15:00')
		await expect(row).toContainText('Booked by phone')
	})
})
