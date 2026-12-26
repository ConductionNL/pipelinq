/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Prospects page: scored KVK companies best first, the empty and
 * no-profile states, and Refresh prospects bypassing the cache.
 * The prospects API answer is served by the test, so the outcome on screen
 * is what is asserted (the KVK register is an outside service).
 *
 * @e2e prospect-discovery::widget-with-prospects
 * @e2e prospect-discovery::widget-with-no-results
 * @e2e prospect-discovery::widget-with-no-icp-configured
 * @e2e prospect-discovery::widget-refresh
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const PROSPECTS = /\/apps\/pipelinq\/api\/prospects(\?|$)/

function prospect(
	kvk: string,
	name: string,
	score: number,
	employees: number,
	city: string,
) {
	return {
		kvkNumber: kvk,
		tradeName: name,
		fitScore: score,
		sbiCode: '62010',
		sbiDescription: 'Computerprogrammeren',
		employeeCount: employees,
		address: { city, province: 'Utrecht' },
		source: 'kvk',
	}
}

/**
 * Answer the prospects API with a fixed body and record the requested URLs.
 *
 * @param page The page.
 * @param status The HTTP status.
 * @param body The JSON body.
 * @return The URLs requested, in order.
 */
async function serveProspects(
	page: Page,
	status: number,
	body: object,
): Promise<string[]> {
	const urls: string[] = []
	await page.route(PROSPECTS, async (route) => {
		urls.push(route.request().url())
		await route.fulfill({
			status,
			contentType: 'application/json',
			body: JSON.stringify(body),
		})
	})
	return urls
}

test.describe('prospects page', () => {
	test('lists the prospects best first with company, score, industry, employees, place and KVK number', async ({
		page,
	}) => {
		await serveProspects(page, 200, {
			total: 3,
			displayed: 3,
			icp: { sbiCodes: ['62'] },
			prospects: [
				prospect('11111111', 'Lage Score BV', 31, 5, 'Zeist'),
				prospect('33333333', 'Hoge Score BV', 92, 250, 'Utrecht'),
				prospect('22222222', 'Midden Score BV', 55, 40, 'Amersfoort'),
			],
		})
		await gotoAppRoute(page, '/prospects')

		const rows = page.locator('tbody tr')
		await expect(rows).toHaveCount(3, { timeout: 45000 })
		await expect(rows.nth(0)).toContainText('Hoge Score BV')
		await expect(rows.nth(1)).toContainText('Midden Score BV')
		await expect(rows.nth(2)).toContainText('Lage Score BV')
		await expect(rows.nth(0)).toContainText('92')
		await expect(rows.nth(0)).toContainText('Computerprogrammeren')
		await expect(rows.nth(0)).toContainText('250')
		await expect(rows.nth(0)).toContainText('Utrecht')
		await expect(rows.nth(0)).toContainText('33333333')
		await expect(page.getByTestId('prospect-add-33333333')).toBeVisible()
	})

	test('says no companies match the profile when the search returns none', async ({
		page,
	}) => {
		await serveProspects(page, 200, {
			total: 0,
			displayed: 0,
			prospects: [],
			icp: { sbiCodes: ['62'] },
		})
		await gotoAppRoute(page, '/prospects')

		await expect(
			page.getByText(
				'No companies currently match your Ideal Customer Profile.',
			),
		).toBeVisible({ timeout: 45000 })
		await expect(page.locator('tbody tr')).toHaveCount(0)
	})

	test('asks for a profile first when no ideal customer profile is set', async ({
		page,
	}) => {
		await serveProspects(page, 400, {
			error: 'No Ideal Customer Profile configured',
			icp: null,
		})
		await gotoAppRoute(page, '/prospects')

		await expect(
			page.getByText('Set an ideal customer profile first.'),
		).toBeVisible({ timeout: 45000 })
		await expect(page.getByTestId('prospects-edit-profile')).toBeVisible()
		await expect(page.locator('tbody tr')).toHaveCount(0)
	})

	test('Refresh prospects asks the API again, bypassing the cache, and shows the new answer', async ({
		page,
	}) => {
		const urls = await serveProspects(page, 200, {
			total: 1,
			displayed: 1,
			icp: { sbiCodes: ['62'] },
			prospects: [prospect('44444444', 'Eerste BV', 70, 10, 'Zeist')],
		})
		await gotoAppRoute(page, '/prospects')
		await expect(page.locator('tbody tr')).toHaveCount(1, { timeout: 45000 })
		const before = urls.length
		expect(urls.some((u) => u.includes('refresh'))).toBe(false)

		await page.unroute(PROSPECTS)
		const second = await serveProspects(page, 200, {
			total: 1,
			displayed: 1,
			icp: { sbiCodes: ['62'] },
			prospects: [prospect('55555555', 'Tweede BV', 80, 12, 'Delft')],
		})
		await page.getByRole('button', { name: 'Refresh prospects' }).first().click()

		await expect(page.locator('tbody tr').first()).toContainText('Tweede BV', {
			timeout: 30000,
		})
		expect(second.length).toBeGreaterThan(0)
		expect(second[0]).toContain('refresh')
		expect(before).toBeGreaterThan(0)
	})
})
