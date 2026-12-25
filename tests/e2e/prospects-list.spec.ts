/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Prospects page as a list: reached from the Sales group, best first,
 * sorted over all pages, narrowed by the Good fit lens and the search, the
 * profile card's facts, the no-profile state, and Add as client.
 * The prospects API answer is served by the test (the KVK register is an
 * outside service), so what is asserted is the outcome on screen.
 *
 * @e2e prospect-discovery::a-user-opens-the-prospects-page
 * @e2e prospect-discovery::sorting-orders-the-whole-list
 * @e2e prospect-discovery::no-profile-configured
 * @e2e prospect-discovery::good-fit
 * @e2e prospect-discovery::search-a-place
 * @e2e prospect-discovery::keywords
 * @e2e prospect-discovery::adding-a-prospect-as-a-client
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	gotoAppRoute,
	openApp,
	openIndexSearch,
	revealNavEntryByTestId,
} from './helpers/pipelinq.ts'

const PROSPECTS = /\/apps\/pipelinq\/api\/prospects(\?|$)/
const CREATE_CLIENT = /\/apps\/pipelinq\/api\/contacts-sync\/create$/

type Prospect = {
	kvkNumber: string
	tradeName: string
	fitScore: number
	sbiCode: string
	sbiDescription: string
	employeeCount: number
	address: { city: string; street?: string; province: string }
	source: string
}

function prospect(
	kvk: string,
	name: string,
	score: number,
	city = 'Utrecht',
	employees = 10,
): Prospect {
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
 * Answer the prospects API with these companies and profile.
 *
 * @param page The page.
 * @param prospects The companies.
 * @param icp The ideal customer profile.
 */
async function serveProspects(
	page: Page,
	prospects: Prospect[],
	icp: object = { sbiCodes: ['62'] },
): Promise<void> {
	await page.route(PROSPECTS, (route) =>
		route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({
				total: prospects.length,
				displayed: prospects.length,
				icp,
				prospects,
			}),
		}),
	)
}

/**
 * The company names in the table, top to bottom.
 *
 * @param page The page.
 * @return The names.
 */
async function rowNames(page: Page): Promise<string[]> {
	return page
		.locator('tbody [data-testid^="prospect-row-"] strong')
		.allInnerTexts()
}

test.describe('prospects list', () => {
	test('Prospects in the Sales group opens /prospects, best first, every row offering Add as client', async ({
		page,
	}) => {
		await serveProspects(page, [
			prospect('10000001', 'Laag BV', 20),
			prospect('10000002', 'Hoog BV', 95),
			prospect('10000003', 'Midden BV', 60),
		])
		await openApp(page)

		const entry = await revealNavEntryByTestId(page, 'Prospects')
		// The entry sits in the Sales group.
		const group = page
			.locator('#app-navigation-vue [data-testid="cn-nav-entry-Dashboard"]')
			.first()
		await expect(group).toContainText('Sales')
		await expect(
			group.locator('[data-testid="cn-nav-entry-Prospects"]'),
		).toHaveCount(1)
		await entry.click()

		await expect(page).toHaveURL(/\/apps\/pipelinq\/prospects$/, {
			timeout: 15000,
		})
		await expect(page.locator('tbody tr')).toHaveCount(3, { timeout: 45000 })
		expect(await rowNames(page)).toEqual(['Hoog BV', 'Midden BV', 'Laag BV'])
		for (const kvk of ['10000001', '10000002', '10000003']) {
			await expect(page.getByTestId(`prospect-add-${kvk}`)).toHaveText(
				'Add as client',
			)
		}
	})

	test('sorting by Company orders all companies, not only the page shown', async ({
		page,
	}) => {
		// 25 companies, more than the 20 on a page. By score "Aaa Laatste BV"
		// is last, on page 2; sorted by company it must lead page 1.
		const list = Array.from({ length: 24 }, (_, i) =>
			prospect(
				`2000${String(i).padStart(4, '0')}`,
				`Bedrijf ${String(i).padStart(2, '0')} BV`,
				90 - i,
			),
		)
		list.push(prospect('29999999', 'Aaa Laatste BV', 1))
		await serveProspects(page, list)
		await gotoAppRoute(page, '/prospects')
		await expect(page.locator('tbody tr')).toHaveCount(20, { timeout: 45000 })
		expect(await rowNames(page)).not.toContain('Aaa Laatste BV')

		await page.locator('thead th').filter({ hasText: 'Company' }).first().click()
		await expect
			.poll(() => rowNames(page).then((n) => n[0]), { timeout: 10000 })
			.toMatch(/^(Aaa Laatste BV|Bedrijf 23 BV)$/)
		// Whichever way the first click sorts, the whole list is sorted: the
		// company on the other end must be on page 1, at the top.
		const first = (await rowNames(page))[0]
		if (first !== 'Aaa Laatste BV') {
			await page
				.locator('thead th')
				.filter({ hasText: 'Company' })
				.first()
				.click()
		}
		await expect
			.poll(() => rowNames(page).then((n) => n[0]), { timeout: 10000 })
			.toBe('Aaa Laatste BV')
		const names = await rowNames(page)
		expect(names).toHaveLength(20)
		expect(names).toEqual([...names].sort((a, b) => a.localeCompare(b)))
	})

	test('without a profile the page says so instead of an empty table', async ({
		page,
	}) => {
		await page.route(PROSPECTS, (route) =>
			route.fulfill({
				status: 400,
				contentType: 'application/json',
				body: JSON.stringify({
					error: 'No Ideal Customer Profile configured',
					icp: null,
				}),
			}),
		)
		await gotoAppRoute(page, '/prospects')

		await expect(
			page.getByText('Set an ideal customer profile first.'),
		).toBeVisible({ timeout: 45000 })
		await expect(page.getByTestId('prospects-icp')).toContainText(
			'No profile is set yet.',
		)
		await expect(
			page.locator('tbody [data-testid^="prospect-row-"]'),
		).toHaveCount(0)
	})

	test('Good fit shows only the companies scoring above 70', async ({ page }) => {
		await serveProspects(page, [
			prospect('30000040', 'Veertig BV', 40),
			prospect('30000075', 'Vijfenzeventig BV', 75),
			prospect('30000090', 'Negentig BV', 90),
		])
		await gotoAppRoute(page, '/prospects')
		await expect(page.locator('tbody tr')).toHaveCount(3, { timeout: 45000 })

		const lenses = page.getByTestId('prospects-lenses')
		await lenses
			.getByRole('button', { name: /Good fit/ })
			.or(lenses.getByRole('tab', { name: /Good fit/ }))
			.first()
			.click()

		await expect(page.locator('tbody tr')).toHaveCount(2)
		expect(await rowNames(page)).toEqual(['Negentig BV', 'Vijfenzeventig BV'])
	})

	test('searching a place shows the company there', async ({ page }) => {
		await serveProspects(page, [
			prospect('40000001', 'Domstad BV', 80, 'Utrecht'),
			prospect('40000002', 'Veense BV', 60, 'Veenendaal'),
		])
		await gotoAppRoute(page, '/prospects')
		await expect(page.locator('tbody tr')).toHaveCount(2, { timeout: 45000 })

		const search = await openIndexSearch(page)
		await search.fill('veenendaal')

		await expect(page.locator('tbody tr')).toHaveCount(1, { timeout: 10000 })
		expect(await rowNames(page)).toEqual(['Veense BV'])
	})

	test('the profile card lists the keywords after the other criteria', async ({
		page,
	}) => {
		await serveProspects(page, [prospect('50000001', 'Horeca BV', 70)], {
			sbiCodes: ['56'],
			employeeCountMin: 5,
			provinces: ['Utrecht'],
			keywords: ['horeca', 'retail'],
		})
		await gotoAppRoute(page, '/prospects')

		const facts = page.locator(
			'[data-testid="prospects-icp"] .prospects-view__fact',
		)
		await expect(facts.last()).toBeVisible({ timeout: 45000 })
		const labels = await facts
			.locator('.prospects-view__fact-label')
			.allInnerTexts()
		expect(labels).toEqual([
			'SBI codes',
			'Min. employees',
			'Provinces',
			'Keywords',
		])
		await expect(facts.last().locator('.prospects-view__fact-value')).toHaveText(
			'horeca, retail',
		)
	})

	test('Add as client creates an organisation client, says so and drops the row; a refusal is told', async ({
		page,
	}) => {
		const kept = prospect('60000002', 'Blijft BV', 50, 'Zeist')
		const added = {
			...prospect('60000001', 'Nieuwe Klant BV', 88, 'Utrecht'),
			address: { street: 'Domplein 1', city: 'Utrecht', province: 'Utrecht' },
		}
		await serveProspects(page, [added, kept])

		const bodies: Array<{ objectType: string; object: Record<string, string> }> =
			[]
		let refuse = false
		await page.route(CREATE_CLIENT, async (route) => {
			bodies.push(route.request().postDataJSON())
			if (refuse) {
				await route.fulfill({
					status: 422,
					contentType: 'application/json',
					body: JSON.stringify({
						error: 'Contacts address book is read-only',
					}),
				})
				return
			}
			await route.fulfill({
				status: 201,
				contentType: 'application/json',
				body: JSON.stringify({
					object: { id: 'c-1', name: 'Nieuwe Klant BV' },
				}),
			})
		})
		await gotoAppRoute(page, '/prospects')
		await expect(page.locator('tbody tr')).toHaveCount(2, { timeout: 45000 })

		await page.getByTestId('prospect-add-60000001').click()

		await expect(
			page.getByText('Added Nieuwe Klant BV as a client', { exact: true }),
		).toBeVisible({ timeout: 15000 })
		expect(bodies).toHaveLength(1)
		expect(bodies[0].objectType).toBe('client')
		expect(bodies[0].object.type).toBe('organization')
		expect(bodies[0].object.name).toBe('Nieuwe Klant BV')
		expect(bodies[0].object.address).toBe('Domplein 1, Utrecht')
		expect(bodies[0].object.notes).toContain('KVK: 60000001')
		expect(bodies[0].object).not.toHaveProperty('contract')
		await expect(page.locator('tbody tr')).toHaveCount(1)
		expect(await rowNames(page)).toEqual(['Blijft BV'])

		refuse = true
		await page.getByTestId('prospect-add-60000002').click()
		await expect(
			page.getByText('Contacts address book is read-only', { exact: true }),
		).toBeVisible({ timeout: 15000 })
		expect(await rowNames(page)).toEqual(['Blijft BV'])
	})
})
