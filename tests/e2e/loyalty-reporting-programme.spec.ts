/*!
 * SPDX-FileCopyrightText: 2026 Pipelinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The loyalty reporting page over a programme of its own: the period filter
 * re-reads the ledger, the tier card counts accounts per tier, the liability
 * tiles value the outstanding points and the sign-up card refuses an account
 * without the customer's consent.
 *
 * Every record is made through the OpenRegister objects API under a run id
 * and removed afterwards, so the test depends on no demo data. The programme
 * is picked in the page's Programme filter by its unique name.
 *
 * @spec openspec/specs/loyalty-program/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2eloy${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const PROGRAMME = `Spaarpunten ${RUN}`

let api: APIRequestContext
let programmeId = ''
let clientName = ''
const made: Array<{ schema: string; id: string }> = []

/**
 * Create one object and remember it for clean-up.
 *
 * @param schema The pipelinq schema slug.
 * @param body The object.
 * @return The new object's id.
 */
async function make(schema: string, body: Record<string, unknown>): Promise<string> {
	const res = await api.post(`${OR}/${schema}`, { data: body })
	expect(
		res.ok(),
		`create ${schema}: ${res.status()} ${await res.text()}`,
	).toBeTruthy()
	const json = await res.json()
	const id = String(json?.['@self']?.id ?? json?.id ?? '')
	expect(id, `create ${schema} returned no id`).not.toBe('')
	made.push({ schema, id })
	return id
}

/**
 * An ISO timestamp a number of days ago.
 *
 * @param days Days back from now.
 * @return The timestamp.
 */
function daysAgo(days: number): string {
	return new Date(Date.now() - days * 86_400_000).toISOString()
}

/**
 * Open the reporting page and pick this run's programme in the Programme filter.
 *
 * @param page The page under test.
 */
async function openProgramme(page: Page): Promise<void> {
	await gotoAppRoute(page, '/loyalty/reporting')
	const content = page.locator('#content-vue')
	await expect(
		content
			.getByRole('heading', { name: 'Loyalty programme reporting' })
			.first(),
	).toBeVisible({ timeout: 45_000 })
	const filter = content.getByRole('combobox', { name: /Programme/i }).first()
	await filter.click()
	await page
		.locator('.vs__dropdown-menu')
		.getByText(PROGRAMME, { exact: true })
		.click()
	await expect(content.getByText(PROGRAMME).first()).toBeVisible()
}

/**
 * The value shown on a KPI tile, by its label.
 *
 * @param page The page under test.
 * @param label The tile's label.
 * @return The value locator.
 */
function tile(page: Page, label: string) {
	return page
		.getByRole('region', { name: label, exact: true })
		.locator('.cn-kpi-card__value')
}

test.describe('loyalty reporting over a seeded programme', () => {
	test.describe.configure({ timeout: 150_000, mode: 'serial' })

	test.beforeAll(async () => {
		test.setTimeout(180_000)
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		programmeId = await make('loyaltyProgramme', {
			name: PROGRAMME,
			brand: 'Zuiddrecht',
			status: 'draft',
			currency: 'EUR',
			pointValue: 0.02,
			termsUrl: 'https://example.org/voorwaarden',
		})
		const tiers: Record<string, string> = {}
		for (const [sequence, name, threshold] of [
			[1, 'Zilver', 0],
			[2, 'Goud', 500],
			[3, 'Platina', 2000],
		] as const) {
			tiers[name] = await make('tierRule', {
				programmeId,
				name,
				sequence,
				thresholdType: 'lifetimePoints',
				thresholdValue: threshold,
			})
		}
		// Three Zilver, two Goud, one Platina. Balances add up to 5,500 points.
		const accounts: Array<[string, number]> = [
			['Zilver', 100],
			['Zilver', 200],
			['Zilver', 300],
			['Goud', 900],
			['Goud', 1000],
			['Platina', 3000],
		]
		const ids: string[] = []
		for (const [i, [tier, balance]] of accounts.entries()) {
			ids.push(
				await make('customerLoyaltyAccount', {
					customerId: `${RUN}-klant-${i}`,
					programmeId,
					currentTierId: tiers[tier],
					currentBalance: balance,
					lifetimePoints: balance,
					status: 'active',
					optInAccepted: true,
				}),
			)
		}
		// Inside the last 90 days: 400 issued, 100 redeemed, 40 expired.
		// Between 90 and 365 days ago: another 600 issued and 200 redeemed.
		const ledger: Array<[string, number, number]> = [
			['credit', 400, 20],
			['debit', -100, 15],
			['expiry', -40, 10],
			['credit', 600, 200],
			['debit', -200, 180],
		]
		for (const [type, count, days] of ledger) {
			await make('pointsLedgerEntry', {
				accountId: ids[0],
				type,
				count,
				timestamp: daysAgo(days),
			})
		}
		clientName = `Klant ${RUN}`
		await make('client', {
			name: clientName,
			type: 'person',
			contactsUid: `${RUN}-klant`,
		})
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		const accounts = await api.get(`${OR}/customerLoyaltyAccount`, {
			params: { programmeId, _limit: '50' },
		})
		for (const a of (await accounts.json())?.results ?? []) {
			const id = String(a?.['@self']?.id ?? a?.id ?? '')
			if (id !== '' && !made.some((m) => m.id === id)) {
				made.push({ schema: 'customerLoyaltyAccount', id })
			}
		}
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	// @e2e loyalty-program::period-filtering-works-req-loy-008-02
	test('the period filter re-reads the ledger for the chosen window without a reload', async ({
		page,
	}) => {
		await openProgramme(page)
		const content = page.locator('#content-vue')
		await expect(
			content.getByRole('button', { name: 'Last 90 days' }),
		).toBeVisible()
		// Inside the default 90 days only the recent movements count.
		await expect(tile(page, 'Points issued')).toHaveText('400')
		await expect(tile(page, 'Points redeemed')).toHaveText('100')
		await expect(tile(page, 'Redemption rate')).toHaveText('25.0%')
		await page.evaluate(() => {
			;(window as unknown as { loyaltyMarker: string }).loyaltyMarker =
				'same page'
		})

		const kpis = page.waitForResponse(
			(r) =>
				r.url().includes(`/api/loyalty/reporting/${programmeId}/kpis`)
				&& r.url().includes('days=365'),
		)
		await content.getByRole('button', { name: 'Last 365 days' }).click()
		await kpis

		// The year adds the older 600 issued and 200 redeemed.
		await expect(tile(page, 'Points issued')).toHaveText('1,000')
		await expect(tile(page, 'Points redeemed')).toHaveText('300')
		await expect(tile(page, 'Points expired')).toHaveText('40')
		await expect(tile(page, 'Redemption rate')).toHaveText('30.0%')
		expect(
			await page.evaluate(
				() =>
					(window as unknown as { loyaltyMarker?: string }).loyaltyMarker,
			),
			'the page was not reloaded',
		).toBe('same page')
	})

	// @e2e loyalty-program::tier-distribution-shows-benefits-req-loy-008-04
	test('the tier card draws one bar per tier and lists the accounts per tier', async ({
		page,
	}) => {
		await openProgramme(page)
		const card = page.locator('#cn-widget-wrapper-content-loyalty-tiers')
		const bars = card.getByTestId('cn-chart-widget-bar-row')
		await expect(bars).toHaveCount(3)
		const expected: Array<[string, string, number]> = [
			['Zilver', '3', 100],
			['Goud', '2', 66.67],
			['Platina', '1', 33.33],
		]
		for (const [i, [name, count, width]] of expected.entries()) {
			const bar = bars.nth(i)
			await expect(bar.locator('.cn-chart-widget__bar-label')).toHaveText(name)
			await expect(bar.locator('.cn-chart-widget__bar-value')).toHaveText(
				count,
			)
			const fill = await bar
				.locator('.cn-chart-widget__bar-fill')
				.evaluate((el) => parseFloat((el as HTMLElement).style.width))
			expect(fill, `${name} bar length`).toBeCloseTo(width, 1)
		}
		const rows = card.locator('table tbody tr')
		await expect(rows).toHaveCount(3)
		for (const [name, count] of expected) {
			await expect(rows.filter({ hasText: name })).toContainText(count)
		}
	})

	// @e2e loyalty-program::liability-snapshot-calculated-req-loy-009-01
	test('the liability tiles value the outstanding points and the Download hands them to accounting', async ({
		page,
	}) => {
		await openProgramme(page)
		// 100 + 200 + 300 + 900 + 1000 + 3000 points at EUR 0.02 each.
		await expect(tile(page, 'Outstanding points')).toHaveText('5,500')
		await expect(tile(page, 'Estimated liability')).toHaveText('€110')

		const download = page.waitForEvent('download')
		await page
			.locator('#content-vue')
			.getByRole('button', { name: 'Download', exact: true })
			.click()
		const file = await download
		expect(file.suggestedFilename()).toBe('loyalty-kpis.csv')
		const csv = await (
			await import('fs')
		).promises.readFile(await file.path(), 'utf8')
		// A Dutch spreadsheet reads a semicolon-separated file with a BOM.
		const rows = csv
			.replace(/^\uFEFF/, '')
			.trim()
			.split(/\r?\n/)
			.map((line) => line.split(';').map((cell) => cell.replace(/^"|"$/g, '')))
		expect(rows[0]).toEqual(['metric', 'value'])
		const value = Object.fromEntries(rows.slice(1))
		expect(value.outstandingPoints).toBe('5500')
		expect(Number(value.estimatedLiability)).toBe(110)
		expect(value.pointValue).toBe('0.02')
	})

	// @e2e loyalty-program::account-creation-requires-opt-in-req-loy-010-01
	test('the sign-up card creates no account without the consent and records it when given', async ({
		page,
	}) => {
		await openProgramme(page)
		const form = page.locator('#cn-widget-wrapper-content-loyalty-enrollment')
		await expect(
			form.getByText(
				'I agree to store my loyalty data and contact me with offers',
			),
		).toBeVisible()

		const customer = form
			.getByTestId('cn-form-widget-field-customerId')
			.getByRole('combobox')
		await customer.click()
		await customer.fill(RUN)
		await page
			.locator('.vs__dropdown-menu')
			.getByText(clientName)
			.first()
			.click()
		await expect(
			form.getByTestId('cn-form-widget-field-customerId'),
		).toContainText(clientName)

		const submit = form.getByTestId('cn-create-form-submit')
		const checkbox = form.getByTestId('cn-create-form-checkbox-optInAccepted')
		await expect(checkbox).not.toBeChecked()
		await expect(submit, 'no account without the consent').toBeDisabled()

		await form
			.getByText('I agree to store my loyalty data and contact me with offers')
			.click()
		await expect(checkbox).toBeChecked()
		await expect(submit).toBeEnabled()
		const before = Date.now()
		const created = page.waitForResponse(
			(r) =>
				r.url().includes('/customerLoyaltyAccount')
				&& r.request().method() === 'POST',
		)
		await submit.click()
		expect((await created).ok()).toBeTruthy()

		const res = await api.get(`${OR}/customerLoyaltyAccount`, {
			params: { programmeId, _limit: '50' },
		})
		const mine = ((await res.json())?.results ?? []).filter(
			(a: Record<string, unknown>) =>
				!String(a.customerId ?? '').startsWith(`${RUN}-klant-`),
		)
		expect(mine, 'one account was created from the card').toHaveLength(1)
		expect(mine[0].optInAccepted).toBe(true)
		expect(mine[0].optInTermsVersion).toBe('2026-1')
		const at = Date.parse(String(mine[0].optInTimestamp))
		expect(at, 'the consent moment is recorded').toBeGreaterThan(
			before - 5 * 60_000,
		)
	})
})
