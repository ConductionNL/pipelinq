/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The forecast page (/forecast) and the forecast settings, driven in the
 * browser:
 *
 * - the tiles show the quota, the won amount and the committed amount of the
 *   newest snapshot, and "Still to get" is the quota less the projected
 *   attainment (won + commit + half of best case), with the percent below quota;
 * - the progress bar is labelled with won + commit against the quota;
 * - a manager overrides a seller's commit from the quarter table: the dialog
 *   offers the amount (the current commit) and a required reason, and Save
 *   stores an override with the original and the new amount; the row then
 *   shows the manager's figure, "was" the seller's, and the manager's note
 *   (these run last: the override changes the newest week's commit);
 * - the at-risk warning shows below 90% of quota with under 30 days left, and
 *   not with 30 days or more left or above quota (browser clock fixed);
 * - the trend draws one bar per weekly snapshot, and the movements table lists
 *   the seller whose commit rose since last week;
 * - the accuracy table shows each seller's week-one commit of the closed
 *   quarter, what was actually won and the score, coloured by band;
 * - the admin changes the commit threshold in the forecast configuration and
 *   it is still there after a reload.
 *
 * The weekly snapshots are seeded through OpenRegister's object API with a run
 * tag in every owner id (the generation job runs on Mondays), and removed
 * afterwards together with the override the test creates.
 *
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2efc${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const SETTINGS = '/index.php/settings/admin/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

const SELLER = `${RUN}-jdoe`
const ACCURATE = `${RUN}-anna`
const MISSED = `${RUN}-bram`

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []
const overrides: string[] = []

/**
 * The period id of the quarter a date falls in ("Q4-2026").
 *
 * @param date The date.
 * @return The period id.
 */
function periodOf(date: Date): string {
	return `Q${Math.floor(date.getMonth() / 3) + 1}-${date.getFullYear()}`
}

/**
 * The Monday of the week a date falls in, shifted by whole weeks, as YYYY-MM-DD.
 *
 * @param date The date.
 * @param weeks Weeks to shift (negative is earlier).
 * @return The ISO date.
 */
function mondayOf(date: Date, weeks = 0): string {
	const day = new Date(
		Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()),
	)
	day.setUTCDate(day.getUTCDate() - ((day.getUTCDay() + 6) % 7) + weeks * 7)
	return day.toISOString().slice(0, 10)
}

/**
 * The ISO week number of a YYYY-MM-DD date, as the trend labels it.
 *
 * @param iso The date.
 * @return The week number.
 */
function isoWeek(iso: string): number {
	const day = new Date(`${iso}T12:00:00Z`)
	const thursday = new Date(day)
	thursday.setUTCDate(day.getUTCDate() + 3 - ((day.getUTCDay() + 6) % 7))
	const firstThursday = new Date(Date.UTC(thursday.getUTCFullYear(), 0, 4))
	firstThursday.setUTCDate(
		firstThursday.getUTCDate() + 3 - ((firstThursday.getUTCDay() + 6) % 7),
	)
	return (
		1
		+ Math.round(
			(thursday.getTime() - firstThursday.getTime()) / (7 * 24 * 3600 * 1000),
		)
	)
}

/**
 * Create one object and remember it for removal.
 *
 * @param schema The schema slug.
 * @param data The object.
 * @return The new id.
 */
async function seed(schema: string, data: Record<string, unknown>): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`seeding a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id)
	made.push({ schema, id })
	return id
}

/**
 * Seed one rep-level weekly snapshot.
 *
 * @param owner The seller.
 * @param period The period id.
 * @param asOf The snapshot date.
 * @param figures The amounts.
 * @return The new id.
 */
async function snapshot(
	owner: string,
	period: string,
	asOf: string,
	figures: Record<string, number>,
): Promise<string> {
	return seed('forecastSnapshot', {
		period_id: period,
		as_of_date: asOf,
		owner_id: owner,
		level: 'rep',
		currency: 'EUR',
		partial: false,
		...figures,
	})
}

/**
 * The euro amount as the page writes it (Dutch or English grouping).
 *
 * @param amount Whole euros.
 * @return A pattern for the amount.
 */
function euros(amount: number): RegExp {
	const grouped = String(amount).replace(
		/\B(?=(\d{3})+(?!\d))/g,
		'[.,\\s\\u00a0\\u202f]',
	)
	return new RegExp(`€\\s?${grouped}`)
}

/**
 * Open the forecast page and wait for the quarter table.
 *
 * @param page The page.
 */
async function openForecast(page: Page): Promise<void> {
	await gotoAppRoute(page, '/forecast')
	await expect(page.locator('.forecast-dashboard')).toBeVisible({
		timeout: 60_000,
	})
	await expect(
		page.locator('[data-testid="forecast-owner"]', { hasText: SELLER }),
	).toBeVisible({ timeout: 60_000 })
}

test.describe('the forecast page', () => {
	test.describe.configure({ timeout: 120_000, mode: 'serial' })

	const now = new Date()
	const period = periodOf(now)
	const lastWeek = mondayOf(now, -1)
	const thisWeek = mondayOf(now, 0)
	const closedQuarterEnd = new Date(
		now.getFullYear(),
		Math.floor(now.getMonth() / 3) * 3,
		0,
	)
	const closedPeriod = periodOf(closedQuarterEnd)
	const closedWeekOne = mondayOf(
		new Date(closedQuarterEnd.getFullYear(), closedQuarterEnd.getMonth() - 2, 7),
	)
	const closedLastWeek = mondayOf(closedQuarterEnd)

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		// The seller's two weekly snapshots of this quarter: the newest one is
		// the quarter-table row, the older one the first bar of the trend.
		await snapshot(SELLER, period, lastWeek, {
			commit_amount: 50000,
			best_case_amount: 25000,
			pipeline_amount: 100000,
			closed_won_amount: 40000,
			quota_amount: 150000,
		})
		await snapshot(SELLER, period, thisWeek, {
			commit_amount: 75000,
			best_case_amount: 25000,
			pipeline_amount: 120000,
			closed_won_amount: 50000,
			quota_amount: 150000,
		})
		// The closed quarter: week one's commit against what was won at its end.
		await snapshot(ACCURATE, closedPeriod, closedWeekOne, {
			commit_amount: 100000,
			closed_won_amount: 0,
		})
		await snapshot(ACCURATE, closedPeriod, closedLastWeek, {
			commit_amount: 0,
			closed_won_amount: 95000,
		})
		await snapshot(MISSED, closedPeriod, closedWeekOne, {
			commit_amount: 100000,
			closed_won_amount: 0,
		})
		await snapshot(MISSED, closedPeriod, closedLastWeek, {
			commit_amount: 0,
			closed_won_amount: 40000,
		})
	})

	test.afterAll(async () => {
		// Removing a handful of objects outlasts the default 30 s hook budget on PostgreSQL.
		test.setTimeout(180_000)
		for (const id of overrides) {
			await api.delete(`/index.php/apps/pipelinq/api/forecast/overrides/${id}`)
		}
		for (const { schema, id } of made) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	// @e2e forecast-roll-up-and-categories::quota-closedwon-commit-visible-req-frc-008-01
	// @e2e forecast-roll-up-and-categories::projected-attainment-calculation-req-frc-008-03
	test('the tiles show quota, won and committed, and what is still to get after the projected attainment', async ({
		page,
	}) => {
		await openForecast(page)
		const tile = (label: string) =>
			page.locator('.forecast-tile').filter({
				has: page.locator('.forecast-tile__label', {
					hasText: new RegExp(`^\\s*${label}\\s*$`),
				}),
			})

		await expect(tile('Quota').locator('.forecast-tile__value')).toHaveText(
			euros(150000),
		)
		await expect(tile('Won').locator('.forecast-tile__value')).toHaveText(
			euros(50000),
		)
		await expect(tile('Committed').locator('.forecast-tile__value')).toHaveText(
			euros(75000),
		)
		// Projected = 50K won + 75K commit + half of 25K best case = 137.5K, 91.7% of the quota:
		// 12.5K still to get, 8% below quota, and above the 90% line so no at-risk warning.
		await expect(
			tile('Still to get').locator('.forecast-tile__value'),
		).toHaveText(euros(12500))
		await expect(
			tile('Still to get').locator('.forecast-tile__caption'),
		).toHaveText(/8% below quota/)
		await expect(
			page.locator(
				'.forecast-quarter .notecard, .forecast-quarter [role="alert"]',
			),
		).toHaveCount(0)
	})

	// @e2e forecast-roll-up-and-categories::progress-bar-stacked-visualization-req-frc-008-02
	test('the progress bar stacks won and committed against the quota', async ({
		page,
	}) => {
		await openForecast(page)
		const progress = page.locator('.forecast-progress')
		// 50K won + 75K committed = 125K of the 150K quota, 83%.
		await expect(progress.locator('.forecast-progress__label')).toHaveText(
			new RegExp(
				`${euros(125000).source} of ${euros(150000).source} on track \\(83%\\)`,
			),
		)
		const closed = await progress
			.locator('.forecast-progress__seg--closed')
			.evaluate((el) => (el as HTMLElement).style.width)
		const commit = await progress
			.locator('.forecast-progress__seg--commit')
			.evaluate((el) => (el as HTMLElement).style.width)
		expect(parseFloat(closed)).toBe(33)
		expect(parseFloat(commit)).toBe(50)
	})

	// @e2e forecast-roll-up-and-categories::trend-chart-rendered-req-frc-009-01
	// @e2e forecast-roll-up-and-categories::delta-panel-shows-deal-movements-req-frc-009-02
	test('the trend draws a bar per weekly snapshot and lists the commit that moved', async ({
		page,
	}) => {
		await openForecast(page)
		const bars = page.locator(
			'[data-testid="forecast-trend-bars"] .forecast-trend__bar',
		)
		await expect(bars).toHaveCount(2, { timeout: 30_000 })
		// Each bar is won + commit of that week: 90K last week, 125K this week, labelled by ISO week.
		await expect(bars.nth(0).locator('.forecast-trend__bar-week')).toHaveText(
			`w${isoWeek(lastWeek)}`,
		)
		await expect(bars.nth(0).locator('.forecast-trend__bar-value')).toHaveText(
			'90k',
		)
		await expect(bars.nth(1).locator('.forecast-trend__bar-week')).toHaveText(
			`w${isoWeek(thisWeek)}`,
		)
		await expect(bars.nth(1).locator('.forecast-trend__bar-value')).toHaveText(
			'125k',
		)
		await expect(
			bars.nth(1).locator('.forecast-trend__bar-fill'),
		).toHaveAttribute('title', euros(125000))

		// The seller's commit went from 50K to 75K: 25K moved into commit this week.
		const moves = page.locator('[data-testid="forecast-movements"]')
		const move = moves.locator('tr').filter({ hasText: SELLER })
		await expect(move).toBeVisible()
		await expect(move).toContainText('Moved into commit')
		await expect(move).toContainText(euros(25000))
	})

	// @e2e forecast-roll-up-and-categories::accuracy-view-displays-scores-req-frc-007-03
	// @e2e forecast-roll-up-and-categories::accuracy-computed-for-closed-period-req-frc-007-01
	test('the accuracy table scores the closed quarter per seller, coloured by band', async ({
		page,
	}) => {
		await openForecast(page)
		const table = page.locator('.accuracy-table')
		await expect(table).toBeVisible({ timeout: 30_000 })
		await expect(page.locator('.forecast-trend__accuracy')).toContainText(
			`Quarter ${closedPeriod.slice(1, 2)}, closed`,
		)
		for (const head of ['Seller', 'Commit week 1', 'Actually won', 'Accuracy']) {
			await expect(
				table.getByRole('columnheader', { name: head }),
			).toBeVisible()
		}

		// 100K committed in week one, 95K won: 95%, green.
		const accurate = table.locator('tr').filter({ hasText: ACCURATE })
		await expect(accurate).toContainText(euros(100000))
		await expect(accurate).toContainText(euros(95000))
		await expect(accurate.locator('.accuracy--green')).toHaveText('95%')

		// 100K committed, 40K won: far below the amber line, red.
		const missed = table.locator('tr').filter({ hasText: MISSED })
		await expect(missed.locator('.accuracy--red')).toBeVisible()
	})

	// @e2e forecast-roll-up-and-categories::manager-creates-override-for-rep-req-frc-006-01
	test("a manager overrides a seller's commit with an amount and a reason", async ({
		page,
	}) => {
		await openForecast(page)
		const row = page.locator('tr').filter({
			has: page.locator('[data-testid="forecast-owner"]', {
				hasText: SELLER,
			}),
		})
		await row.getByRole('button', { name: 'Override' }).click()

		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Override forecast' })
		await expect(dialog).toBeVisible()
		await expect(dialog).toContainText(`Overriding Commit for ${SELLER}`)
		const amount = dialog.getByLabel('Override amount')
		await expect(amount).toHaveValue('75000')
		const save = dialog.getByRole('button', { name: 'Save' })
		await expect(dialog.getByRole('button', { name: 'Cancel' })).toBeVisible()
		// The reason is required: Save stays disabled until one is given.
		await expect(save).toBeDisabled()

		await amount.fill('60000')
		await dialog
			.getByLabel('Reason for override')
			.fill('Bakker deal execution risk, reducing commit')
		await expect(save).toBeEnabled()
		const created = page.waitForResponse(
			(r) =>
				r.url().includes('/api/forecast/overrides')
				&& r.request().method() === 'POST',
		)
		await save.click()
		const response = await created
		expect(response.status()).toBe(201)
		const body = await response.json()
		const id = String(body.id ?? body.uuid ?? body['@self']?.id ?? '')
		if (id) {
			overrides.push(id)
		}
		expect(body).toMatchObject({
			override_owner_id: SELLER,
			level: 'rep',
			category: 'commit',
			reason: 'Bakker deal execution risk, reducing commit',
			created_by: ADMIN.username,
		})
		expect(Number(body.override_amount)).toBe(60000)
		expect(Number(body.original_amount)).toBe(75000)
		await expect(dialog).toBeHidden()
	})

	// @e2e forecast-roll-up-and-categories::original-amount-visible-alongside-override-req-frc-006-02
	test("the overridden commit shows what the seller submitted and the manager's note", async ({
		page,
	}) => {
		await openForecast(page)
		const row = page.locator('tr').filter({
			has: page.locator('[data-testid="forecast-owner"]', {
				hasText: SELLER,
			}),
		})
		// The manager's figure is the commit; the seller's own figure stays beside it.
		await expect(row).toContainText(euros(60000))
		await expect(row.locator('[data-testid="forecast-was"]')).toHaveText(
			new RegExp(`was ${euros(75000).source}`),
		)
		const badge = row.locator('[data-testid="forecast-overridden"]')
		await expect(badge).toHaveText('Overridden')
		await expect(badge).toHaveAttribute(
			'title',
			new RegExp(
				`Rep submitted: ${euros(75000).source}, Bakker deal execution risk, reducing commit`,
			),
		)
		await expect(row.getByRole('button', { name: 'Override' })).toHaveCount(0)
		await expect(
			page
				.locator('[data-testid="forecast-override-note"]')
				.filter({ hasText: SELLER }),
		).toHaveText(
			new RegExp(
				`the seller gave ${euros(75000).source}, Bakker deal execution risk, reducing commit`,
			),
		)
	})
})

/*
 * The at-risk warning depends on the days left in the quarter, so these tests
 * fix the browser's clock inside two quarters of 2025 that no seed fills:
 * the page sums every seller of the period, and a past quarter keeps the
 * figures to the run's own. (A clock years ahead trips Nextcloud's
 * unsupported-browser page.)
 */
test.describe('the at-risk warning', () => {
	test.describe.configure({ timeout: 120_000, mode: 'serial' })

	const BEHIND = `${RUN}-ruud`
	const AHEAD = `${RUN}-sara`
	const warning = (page: Page) =>
		page
			.locator(
				'.forecast-dashboard .notecard, .forecast-dashboard [role="alert"]',
			)
			.filter({ hasText: /below quota/ })

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		// Q2 2025: 50K won + 60K commit + half of 40K best case = 130K projected, 86.7% of 150K.
		await snapshot(BEHIND, 'Q2-2025', '2025-04-07', {
			commit_amount: 60000,
			best_case_amount: 40000,
			pipeline_amount: 80000,
			closed_won_amount: 50000,
			quota_amount: 150000,
		})
		// Q1 2025: 100K won + 50K commit + half of 20K best case = 160K projected, above the 150K quota.
		await snapshot(AHEAD, 'Q1-2025', '2025-01-06', {
			commit_amount: 50000,
			best_case_amount: 20000,
			pipeline_amount: 30000,
			closed_won_amount: 100000,
			quota_amount: 150000,
		})
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		for (const { schema, id } of made.splice(0)) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	/**
	 * Open the forecast page on a fixed day and wait for the seller's row.
	 *
	 * @param page The page.
	 * @param day The day the browser believes it is (local noon).
	 * @param owner The seller seeded in that quarter.
	 */
	async function openOn(page: Page, day: string, owner: string): Promise<void> {
		await page.clock.setFixedTime(new Date(`${day}T12:00:00`))
		await gotoAppRoute(page, '/forecast')
		await expect(page.locator('.forecast-dashboard')).toBeVisible({
			timeout: 60_000,
		})
		await expect(
			page.locator('[data-testid="forecast-owner"]', { hasText: owner }),
		).toBeVisible({ timeout: 60_000 })
	}

	// @e2e forecast-roll-up-and-categories::at-risk-warning-appears-req-frc-008-04
	test('a team below 90% of its quota with 19 days left gets the warning', async ({
		page,
	}) => {
		await openOn(page, '2025-06-11', BEHIND)
		await expect(warning(page)).toHaveText(
			/This team is 13% below quota with 19 days to close\. Action recommended\./,
		)
	})

	// @e2e forecast-roll-up-and-categories::no-warning-if-days-remaining-30-req-frc-008-06
	test('the same team 35 days before the quarter ends gets no warning', async ({
		page,
	}) => {
		await openOn(page, '2025-05-26', BEHIND)
		await expect(page.locator('.forecast-tile__value').first()).toBeVisible()
		await expect(warning(page)).toHaveCount(0)
	})

	// @e2e forecast-roll-up-and-categories::no-warning-if-quota-exceeded-req-frc-008-05
	test('a team projected above its quota gets no warning, even 10 days before the end', async ({
		page,
	}) => {
		await openOn(page, '2025-03-21', AHEAD)
		await expect(page.locator('.forecast-progress__label')).toHaveText(
			/\(100%\)/,
		)
		await expect(warning(page)).toHaveCount(0)
	})
})

test.describe('the forecast configuration', () => {
	test.describe.configure({ timeout: 120_000 })

	// @e2e forecast-roll-up-and-categories::admin-can-configure-threshold-req-frc-003-05
	test('the admin changes the commit threshold and it is kept', async ({
		page,
	}) => {
		await page.goto(`${SETTINGS}#general`)
		const field = page.locator('#forecast-commit-threshold')
		await expect(field).toBeVisible({ timeout: 60_000 })
		await expect(
			page.getByText('Commit threshold (in reporting currency)'),
		).toBeVisible()
		const before = await field.inputValue()
		const next = before === '75000' ? '80000' : '75000'

		await field.fill(next)
		const saved = page.waitForResponse(
			(r) =>
				r.url().includes('/api/settings/forecast')
				&& r.request().method() === 'PUT',
		)
		await page
			.locator('.forecast-settings, form')
			.filter({ has: field })
			.getByRole('button', { name: /^Save/ })
			.first()
			.click()
		expect((await saved).ok()).toBeTruthy()

		await page.reload()
		await expect(page.locator('#forecast-commit-threshold')).toHaveValue(next, {
			timeout: 60_000,
		})

		// Put the threshold back for the next run and the other specs.
		await page.locator('#forecast-commit-threshold').fill(before || '50000')
		const restored = page.waitForResponse(
			(r) =>
				r.url().includes('/api/settings/forecast')
				&& r.request().method() === 'PUT',
		)
		await page
			.locator('.forecast-settings, form')
			.filter({ has: page.locator('#forecast-commit-threshold') })
			.getByRole('button', { name: /^Save/ })
			.first()
			.click()
		expect((await restored).ok()).toBeTruthy()
	})
})
