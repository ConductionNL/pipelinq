/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Adding a prospect as a client from the Prospects page: the client that is
 * created carries the prospect's data, the row leaves the list, and a
 * prospect without a trade name or address still adds without breaking the
 * page. The prospects API answer is served by the test (the KVK register is
 * an outside service); the client is created for real through Pipelinq.
 *
 * @e2e prospect-discovery::results-reflect-live-state-for-prospect-ui
 * @e2e prospect-discovery::missing-input-does-not-crash-the-flow-for-prospect-ui
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const PROSPECTS = /\/apps\/pipelinq\/api\/prospects(\?|$)/

/**
 * Answer the prospects API with the given prospects.
 *
 * @param page The page.
 * @param prospects The prospects to serve.
 */
async function serveProspects(page: Page, prospects: object[]): Promise<void> {
	await page.route(PROSPECTS, async (route) => {
		await route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({
				total: prospects.length,
				displayed: prospects.length,
				icp: { sbiCodes: ['62'] },
				prospects,
			}),
		})
	})
}

/**
 * Collect the clients the page asks Pipelinq to create (the object part of
 * each contacts-sync create call).
 *
 * @param page The page.
 * @return The client objects, in order.
 */
function recordCreations(page: Page): Array<Record<string, unknown>> {
	const bodies: Array<Record<string, unknown>> = []
	page.on('request', (request) => {
		if (
			request.method() === 'POST'
			&& request.url().includes('/apps/pipelinq/api/contacts-sync/create')
		) {
			try {
				const body = request.postDataJSON()
				if (body?.objectType === 'client') {
					bodies.push(body.object)
				}
			} catch {
				// Not a JSON body; not a client creation.
			}
		}
	})
	return bodies
}

test.describe('prospects page: add as client', () => {
	test('adding a prospect creates a client from its data and takes it off the list', async ({
		page,
	}) => {
		const kvk = String(Date.now()).slice(-8)
		const name = `Prospect Live ${kvk} BV`
		await serveProspects(page, [
			{
				kvkNumber: kvk,
				tradeName: name,
				fitScore: 88,
				sbiCode: '62010',
				sbiDescription: 'Computerprogrammeren',
				employeeCount: 40,
				address: { street: 'Stationsplein 1', city: 'Utrecht' },
				source: 'kvk',
			},
			{
				kvkNumber: '99999998',
				tradeName: 'Blijft Staan BV',
				fitScore: 50,
				sbiCode: '62010',
				sbiDescription: 'Computerprogrammeren',
				employeeCount: 12,
				address: { city: 'Delft' },
				source: 'kvk',
			},
		])
		const created = recordCreations(page)
		await gotoAppRoute(page, '/prospects')
		await expect(page.locator('tbody tr')).toHaveCount(2, { timeout: 45000 })

		await page.getByTestId(`prospect-add-${kvk}`).click()

		await expect(
			page.getByText(`Added ${name} as a client`, { exact: true }),
		).toBeVisible({
			timeout: 30000,
		})
		await expect(page.locator('tbody tr')).toHaveCount(1)
		await expect(page.locator('tbody tr').first()).toContainText(
			'Blijft Staan BV',
		)
		const client = created.find((body) => body.name === name)
		expect(client).toBeTruthy()
		expect(client?.type).toBe('organization')
		expect(client?.address).toBe('Stationsplein 1, Utrecht')
		expect(String(client?.notes)).toContain(`KVK: ${kvk}`)
		expect(String(client?.notes)).toContain('Computerprogrammeren')
	})

	test('a prospect without trade name or address still adds, as an unknown company', async ({
		page,
	}) => {
		const kvk = String(Date.now() + 1).slice(-8)
		await serveProspects(page, [
			{
				kvkNumber: kvk,
				fitScore: 45,
				sbiCode: '62010',
				source: 'kvk',
			},
		])
		const created = recordCreations(page)
		const pageErrors: string[] = []
		page.on('pageerror', (error) => pageErrors.push(error.message))
		await gotoAppRoute(page, '/prospects')
		await expect(page.locator('tbody tr')).toHaveCount(1, { timeout: 45000 })
		await expect(page.locator('tbody tr').first()).toContainText(kvk)

		await page.getByTestId(`prospect-add-${kvk}`).click()

		await expect(page.locator('tbody tr')).toHaveCount(0, { timeout: 30000 })
		const client = created.find((body) => body.name === 'Unknown company')
		expect(client).toBeTruthy()
		expect(client?.address).toBe('')
		expect(String(client?.notes)).toBe(`KVK: ${kvk}`)
		expect(pageErrors).toEqual([])
	})
})
