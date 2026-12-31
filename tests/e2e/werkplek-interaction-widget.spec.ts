/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The interaction widget on the Customer Support werkplek: an agent logs a
 * contact moment for a client and the widget keeps the client for the next one.
 *
 * Covers, from openspec/specs/kcc-werkplek:
 *   @e2e kcc-werkplek::register-a-contactmoment-from-the-interaction-widget
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const STAMP = Date.now().toString(36)
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'

/**
 * Call an API from the signed-in page, with its request token.
 *
 * @param page   The page.
 * @param method The HTTP method.
 * @param url    The URL.
 * @param body   The JSON body, if any.
 *
 * @return The status and the parsed body.
 */
async function api(
	page: Page,
	method: string,
	url: string,
	body?: Record<string, unknown>,
): Promise<{ status: number; body: Record<string, unknown> }> {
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
			let parsed: Record<string, unknown>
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
 * The id of an OpenRegister answer.
 *
 * @param body The answer.
 *
 * @return The id.
 */
function idOf(body: Record<string, unknown>): string {
	const self = body['@self'] as Record<string, unknown> | undefined
	return String(body.id ?? self?.id ?? body.uuid)
}

test.describe('werkplek interaction widget', () => {
	test.setTimeout(120000)

	// @e2e kcc-werkplek::register-a-contactmoment-from-the-interaction-widget
	test('registers a contact moment for the chosen client and keeps the client for the next one', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/werkplek')
		const clientName = `Widget client ${STAMP}`
		const subject = `Parkeervergunning ${STAMP}`
		const summary = `Vraagt naar de status ${STAMP}`
		let made = await api(page, 'POST', `${OBJECTS}/client`, {
			name: clientName,
			type: 'person',
			contactsUid: `e2e-widget-${STAMP}`,
		})
		// A busy database (503) is transient: try again a few times.
		for (let attempt = 0; made.status === 503 && attempt < 4; attempt++) {
			await page.waitForTimeout(1500)
			made = await api(page, 'POST', `${OBJECTS}/client`, {
				name: clientName,
				type: 'person',
				contactsUid: `e2e-widget-${STAMP}`,
			})
		}
		expect(made.status, JSON.stringify(made.body).slice(0, 300)).toBeLessThan(
			300,
		)
		const clientId = idOf(made.body)
		let momentId: string | null = null

		try {
			await gotoAppRoute(page, '/werkplek')
			const client = page.getByTestId('cn-form-widget-field-client')
			await expect(client).toBeVisible({ timeout: 30000 })
			await client.getByRole('combobox').fill(clientName)
			await page.getByRole('option', { name: clientName }).first().click()
			await page
				.getByTestId('cn-form-widget-field-subject')
				.getByRole('textbox')
				.fill(subject)
			await page
				.getByTestId('cn-form-widget-field-summary')
				.getByRole('textbox')
				.fill(summary)
			const save = page.getByRole('button', { name: 'Save contact moment' })
			await save.scrollIntoViewIfNeeded()
			const saved = page.waitForResponse(
				(res) =>
					res.request().method() === 'POST'
					&& res.url().includes('/objects/pipelinq/ticket'),
				{ timeout: 20000 },
			)
			await save.click()
			expect((await saved).status()).toBeLessThan(300)

			// The contact moment is persisted with the client, subject and summary.
			await expect
				.poll(
					async () => {
						const list = await api(
							page,
							'GET',
							`${OBJECTS}/ticket?_search=${encodeURIComponent(subject)}&_limit=5&_cb=${Date.now()}`,
						)
						const rows =
							(list.body.results as Array<Record<string, unknown>>)
							?? []
						const row = rows.find((r) => r.title === subject)
						if (row) {
							momentId = idOf(row)
						}
						return row
							? {
									title: row.title,
									description: row.description,
									client: row.client,
									ticketType: row.ticketType,
								}
							: null
					},
					{ timeout: 20000 },
				)
				.toEqual({
					title: subject,
					description: summary,
					client: clientId,
					ticketType: 'interaction',
				})

			// The per-interaction fields are empty again, the client stays.
			await expect(
				page
					.getByTestId('cn-form-widget-field-subject')
					.getByRole('textbox'),
			).toHaveValue('')
			await expect(
				page
					.getByTestId('cn-form-widget-field-summary')
					.getByRole('textbox'),
			).toHaveValue('')
			await expect(client).toContainText(clientName.slice(0, 12))
		} finally {
			if (momentId) {
				await api(page, 'DELETE', `${OBJECTS}/ticket/${momentId}`)
			}
			await api(page, 'DELETE', `${OBJECTS}/client/${clientId}`)
		}
	})
})
