/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Lead management in the browser: the New lead form, its validation, the
 * leads list (search, sort, row delete, CSV download) and the lead page
 * (deal facts, stage bars, client card, edit, close as won or lost).
 *
 * Leads the tests read are seeded through OpenRegister's object API on the
 * instance's own pipelines, with a run tag in every title so a search finds
 * only them; leads the tests create go through the form. Everything is
 * removed afterwards.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2e${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

type Stage = {
	name?: string
	title?: string
	isClosed?: boolean
	isWon?: boolean
	probability?: number | null
	offPath?: boolean
}
type Pipeline = { id: string; title: string; stages: Stage[] }

let api: APIRequestContext
let pipeline: Pipeline
const made = new Set<string>()

/**
 * The name a stage carries.
 *
 * @param stage The stage.
 * @return Its name.
 */
function stageName(stage: Stage): string {
	return String(stage.name ?? stage.title ?? '')
}

/**
 * Seed one lead on the test pipeline.
 *
 * @param data The lead's own fields; title gets the run tag.
 * @return The new lead's id.
 */
async function seedLead(data: Record<string, unknown>): Promise<string> {
	const first = pipeline.stages[0]
	const response = await api.post(`${OR}/lead`, {
		data: {
			pipeline: pipeline.id,
			stage: stageName(first),
			stageOrder: 1,
			status: 'open',
			priority: 'normal',
			...data,
			title: `${RUN} ${data.title}`,
		},
	})
	expect(
		response.ok(),
		`seeding a lead: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.add(id)
	return id
}

/**
 * Read a lead back through the API.
 *
 * @param id The lead.
 * @return The stored object, or null when it is gone.
 */
async function readLead(id: string): Promise<Record<string, unknown> | null> {
	const response = await api.get(`${OR}/lead/${id}`)
	if (response.status() === 404) {
		return null
	}
	expect(response.ok(), `reading lead ${id}: ${response.status()}`).toBeTruthy()
	return response.json()
}

/**
 * Find a lead by its exact title.
 *
 * @param title The full title.
 * @return The stored object, or undefined.
 */
async function findLead(
	title: string,
): Promise<Record<string, unknown> | undefined> {
	const response = await api.get(`${OR}/lead`, {
		params: { _search: title, _limit: '20' },
	})
	expect(response.ok()).toBeTruthy()
	const lead = ((await response.json()).results ?? []).find(
		(r: Record<string, unknown>) => r.title === title,
	)
	if (lead) {
		made.add(String(lead.id ?? lead['@self']?.id))
	}
	return lead
}

/**
 * Open the leads list with no filter chips and a search for this run.
 *
 * @param page The page.
 * @param term What to search for (defaults to the run tag).
 */
async function openLeadList(page: Page, term = RUN): Promise<void> {
	await gotoAppRoute(page, '/leads')
	await expect(page.getByTestId('cn-object-list')).toBeVisible({ timeout: 30_000 })
	// The default pipeline chip arrives after the list; wait for it, then clear it.
	const clear = page.getByTestId('cn-actions-bar-clear-all')
	await clear.waitFor({ state: 'visible', timeout: 5_000 }).catch(() => {})
	if (await clear.isVisible().catch(() => false)) {
		await clear.click()
	}
	await expect(page.getByTestId('cn-actions-bar-filter-chip')).toHaveCount(0)
	const all = page.getByRole('button', { name: /^All\b/ })
	if (
		await all
			.first()
			.isVisible()
			.catch(() => false)
	) {
		await all.first().click()
	}
	await page.getByPlaceholder('Filter by title or client').fill(term)
}

/**
 * The row of one lead on the list.
 *
 * @param page The page.
 * @param title The full title.
 * @return The row.
 */
function row(page: Page, title: string) {
	return page.getByTestId('cn-object-row').filter({ hasText: title })
}

/**
 * Open the New lead dialog from the leads list.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openNewLead(page: Page) {
	await gotoAppRoute(page, '/leads')
	await page.getByTestId('cn-index-header-button-add').click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.getByTestId('lead-create-save') })
	await expect(dialog).toBeVisible({ timeout: 20_000 })
	return dialog
}

/**
 * Pick an option in one of the form's selects.
 *
 * @param page The page.
 * @param name The select's accessible name.
 * @param option The option text.
 */
async function pick(
	page: Page,
	name: string,
	option: string | RegExp,
): Promise<void> {
	await page.getByRole('dialog').last().getByRole('combobox', { name }).click()
	await page.getByRole('option', { name: option }).first().click()
}

/**
 * Open the pipeline board on the test pipeline and find one lead's card.
 *
 * @param page The page.
 * @param title The full title.
 * @param navigate Whether to load the board first.
 * @return The card.
 */
async function openBoardCard(
	page: Page,
	title: string,
	navigate = true,
): Promise<Locator> {
	if (navigate) {
		await gotoAppRoute(page, '/pipeline')
		await expect(page.getByTestId('pipeline-select')).toBeVisible({
			timeout: 30_000,
		})
		const select = page.getByTestId('pipeline-select').locator('select')
		if (await select.count()) {
			// By id: an option reads '<title> (<types>)' when the pipeline names its entity types.
			await select.selectOption(String(pipeline.id))
		}
		await page.getByPlaceholder('Search the pipeline').fill(RUN)
	}
	const card = page.locator('.pipeline-card').filter({ hasText: title })
	await expect(card).toHaveCount(1, { timeout: 20_000 })
	return card
}

/**
 * Click a sortable column header until the rows come in the wanted order
 * (a header cycles through its directions), and fail when no click gives it.
 *
 * @param header The header's sort button.
 * @param order Reads the current row order.
 * @param wanted The order the scenario asks for.
 */
async function sortUntil(
	header: Locator,
	order: () => Promise<unknown[]>,
	wanted: string[],
): Promise<void> {
	for (let click = 0; click < 3; click++) {
		await header.click()
		try {
			await expect.poll(order, { timeout: 5_000 }).toEqual(wanted)
			return
		} catch {
			// the next direction
		}
	}
	await expect.poll(order, { timeout: 1_000 }).toEqual(wanted)
}

/**
 * A closed lead is out of the Open view and in its own closed view.
 *
 * @param page The page.
 * @param title The full title.
 * @param view Won or Lost.
 */
async function closedView(
	page: Page,
	title: string,
	view: 'Won' | 'Lost',
): Promise<void> {
	await gotoAppRoute(page, '/leads')
	await expect(page.getByTestId('cn-object-list')).toBeVisible({ timeout: 30_000 })
	const clear = page.getByTestId('cn-actions-bar-clear-all')
	if (await clear.isVisible().catch(() => false)) {
		await clear.click()
	}
	await page.getByPlaceholder('Filter by title or client').fill(title)
	await expect(row(page, title)).toHaveCount(0, { timeout: 20_000 })
	await page
		.getByRole('button', { name: new RegExp(`^${view}\\b`) })
		.first()
		.click()
	await expect(row(page, title)).toHaveCount(1, { timeout: 20_000 })
}

/**
 * Open a lead's page.
 *
 * @param page The page.
 * @param id The lead.
 */
async function openLead(page: Page, id: string): Promise<void> {
	await gotoAppRoute(page, `/leads/${id}`)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 30_000 })
}

/**
 * Close a lead through its lifecycle, the way Close as won / lost does.
 *
 * @param id The lead.
 * @param action win or lose.
 */
async function closeLead(id: string, action: 'win' | 'lose'): Promise<void> {
	const response = await api.post(
		`/index.php/apps/openregister/api/objects/${id}/transition`,
		{ data: { action } },
	)
	expect(
		response.ok(),
		`closing a lead: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
}

/**
 * Run one entry of the lead page's More menu and confirm it.
 *
 * @param page The page.
 * @param name The menu entry.
 * @return The confirm dialog's text.
 */
async function runMoreAction(page: Page, name: string): Promise<string> {
	await page
		.getByTestId('cn-detail-page')
		.getByRole('button', { name: 'More' })
		.first()
		.click()
	await page.getByRole('menuitem', { name }).click()
	const confirm = page.getByTestId('cn-confirm-dialog-confirm')
	await expect(confirm).toBeVisible({ timeout: 10_000 })
	const text = await page.getByRole('dialog').last().innerText()
	await confirm.click()
	return text
}

test.describe('lead management', () => {
	// Each test seeds, drives a page or two and reads the result back.
	test.describe.configure({ timeout: 90_000 })

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const response = await api.get(`${OR}/pipeline`, {
			params: { _limit: '50' },
		})
		expect(
			response.ok(),
			`reading the pipelines: ${response.status()}`,
		).toBeTruthy()
		const pipelines: Pipeline[] = (await response.json()).results ?? []
		// A pipeline whose stages run New, Contacted, Qualified, Proposal, Won, Lost
		// when the demo set is there; otherwise any pipeline with a won stage.
		const withWon = pipelines.filter(
			(p) =>
				(p.stages ?? []).some((s) => s.isWon)
				&& (p.stages ?? []).length >= 4,
		)
		pipeline =
			withWon.find((p) =>
				(p.stages ?? []).some((s) => stageName(s) === 'Qualified'),
			) ?? withWon[0]
		expect(pipeline, 'the instance has a pipeline with a won stage').toBeTruthy()
	})

	test.afterAll(async () => {
		for (const id of made) {
			await api.delete(`${OR}/lead/${id}`)
		}
		await api.dispose()
	})

	/*
	 * @e2e lead-management::1-create-a-minimal-lead
	 * @e2e lead-management::1b-create-a-lead-without-a-client
	 * @e2e lead-management::43-default-priority
	 */
	test('a lead made with only a title lands on the first stage, priority normal, no client', async ({
		page,
	}) => {
		const title = `${RUN} Website redesign project`
		const dialog = await openNewLead(page)

		// The client may stay empty, and the form says so.
		await expect(dialog.getByTestId('lead-form-client-hint')).toHaveText(
			/Leave empty to save the lead without a client/,
		)
		await expect(dialog.getByTestId('lead-form-client')).not.toContainText('*')
		// Priority starts at Normal and the pipeline is already chosen.
		await expect(
			dialog
				.getByRole('combobox', { name: 'Priority' })
				.locator('xpath=ancestor::div[contains(@class,"v-select")]'),
		).toContainText('Normal')
		await expect(dialog.getByTestId('lead-form-stage')).not.toContainText(
			'Select pipeline first',
		)

		await dialog.getByLabel('Title').fill(title)
		await dialog.getByTestId('lead-create-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		const lead = await findLead(title)
		expect(lead, 'the lead was stored').toBeTruthy()
		expect(lead!.priority).toBe('normal')
		expect(lead!.client ?? null).toBeNull()
		expect(lead!.pipeline).toBeTruthy()
		expect(lead!.stage).toBeTruthy()
		expect(lead!.status ?? 'open').toBe('open')

		// The list shows it with an empty client.
		await openLeadList(page, title)
		await expect(row(page, title)).toHaveCount(1, { timeout: 20_000 })
		// No client and no source: the row carries no client line under the title.
		await expect(row(page, title).getByTestId('cn-cell-secondary')).toHaveCount(
			0,
		)
	})

	/*
	 * @e2e lead-management::2-create-a-lead-with-full-sales-fields
	 * @e2e lead-management::26-set-lead-source-on-creation
	 * @e2e lead-management::40-set-expected-close-date
	 * @e2e lead-management::42-set-priority-on-creation
	 */
	test('a lead made with all its sales fields stores them and shows them', async ({
		page,
	}) => {
		const title = `${RUN} Gemeente ABC digital transformation`
		const dialog = await openNewLead(page)

		await dialog.getByLabel('Title').fill(title)
		await dialog.getByLabel('Category').fill('Consulting')
		await dialog.getByLabel('Value').fill('25000')
		await dialog.getByLabel('Currency').fill('EUR')
		await pick(page, 'Source', 'Referral')
		await pick(page, 'Priority', 'Urgent')
		await dialog.locator('input[type="date"]').fill('2027-06-01')
		await dialog.getByTestId('lead-create-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		const lead = await findLead(title)
		expect(lead, 'the lead was stored').toBeTruthy()
		expect(Number(lead!.value)).toBe(25000)
		expect(lead!.currency ?? 'EUR').toBe('EUR')
		expect(lead!.source).toBe('referral')
		expect(lead!.priority).toBe('urgent')
		expect(String(lead!.expectedCloseDate)).toContain('2027-06-01')

		await openLeadList(page, title)
		const line = row(page, title)
		await expect(line).toHaveCount(1, { timeout: 20_000 })
		await expect(line).toContainText('25,000')
		await expect(line).toContainText('Urgent')
		await expect(line).toContainText(/Jun 1/)

		await openLead(
			page,
			String(lead!.id ?? (lead!['@self'] as Record<string, unknown>)?.id),
		)
		await expect(page.getByTestId('cn-detail-page')).toContainText('Referral')
		await expect(page.getByTestId('cn-detail-page')).toContainText(
			'June 1, 2027',
		)
	})

	/*
	 * @e2e lead-management::7-reject-lead-without-title
	 * @e2e lead-management::8-reject-negative-value
	 */
	test('the form refuses an empty title and a negative value', async ({
		page,
	}) => {
		const dialog = await openNewLead(page)
		const save = dialog.getByTestId('lead-create-save')

		const titleField = dialog.getByLabel('Title')
		await titleField.fill('x')
		await titleField.fill('')
		await titleField.blur()
		await expect(dialog).toContainText('Title is required')
		await expect(save).toBeDisabled()

		await titleField.fill(`${RUN} never saved`)
		const value = dialog.getByLabel('Value')
		await value.fill('-5000')
		await value.blur()
		await expect(dialog).toContainText('Value must be non-negative')
		await expect(save).toBeDisabled()

		await value.fill('5000')
		await expect(dialog).not.toContainText('Value must be non-negative')
		await expect(save).toBeEnabled()
		await dialog.getByTestId('lead-create-cancel').click()
		await expect(dialog).toBeHidden()
		expect(await findLead(`${RUN} never saved`)).toBeUndefined()
	})

	/*
	 * @e2e lead-management::27-source-dropdown-shows-all-options
	 */
	test('the source field offers every configured source', async ({ page }) => {
		await openNewLead(page)
		await page
			.getByRole('dialog')
			.last()
			.getByRole('combobox', { name: 'Source' })
			.click()
		const options = page.getByRole('option')
		for (const label of [
			'Website',
			'Email',
			'Phone',
			'Referral',
			'Partner',
			'Campaign',
			'Other',
		]) {
			await expect(options.filter({ hasText: label }).first()).toBeVisible()
		}
		await expect(options.filter({ hasText: /Social\s*media/ })).toHaveCount(1)
		await expect(options.filter({ hasText: /Event/ })).toHaveCount(1)
	})

	/*
	 * @e2e lead-management::13-search-leads-by-title-and-description
	 */
	test('a search narrows the list to the matching lead', async ({ page }) => {
		await seedLead({
			title: 'Gemeente ABC deal',
			description: 'Digital transformation consulting',
		})
		await seedLead({
			title: 'TechCorp website',
			description: 'New corporate website',
		})

		await openLeadList(page, `${RUN} gemeente abc`)
		await expect(row(page, `${RUN} Gemeente ABC deal`)).toHaveCount(1, {
			timeout: 20_000,
		})
		await expect(row(page, `${RUN} TechCorp website`)).toHaveCount(0)

		await page
			.getByPlaceholder('Filter by title or client')
			.fill(`${RUN} TECHCORP`)
		await expect(row(page, `${RUN} TechCorp website`)).toHaveCount(1, {
			timeout: 20_000,
		})
		await expect(row(page, `${RUN} Gemeente ABC deal`)).toHaveCount(0)
	})

	/*
	 * @e2e lead-management::17-sort-leads-by-value-descending
	 */
	test('sorting on value puts the biggest deal first', async ({ page }) => {
		await seedLead({ title: 'sort five', value: 5000 })
		await seedLead({ title: 'sort twentyfive', value: 25000 })
		await seedLead({ title: 'sort twelve', value: 12000 })

		await openLeadList(page, `${RUN} sort`)
		await expect(page.getByTestId('cn-object-row')).toHaveCount(3, {
			timeout: 20_000,
		})

		const header = page
			.getByRole('columnheader', { name: /Value/ })
			.getByTestId('cn-table-header-sort')
		const order = async () =>
			(await page.getByTestId('cn-object-row').allInnerTexts()).map(
				(t) => (t.match(/sort (five|twentyfive|twelve)/) ?? [])[1],
			)
		await sortUntil(header, order, ['twentyfive', 'twelve', 'five'])
	})

	/*
	 * @e2e lead-management::auto-calculate-qualification-score-on-lead-save
	 */
	test('saving a lead stores the score its fields add up to, and an update recalculates it', async () => {
		const clients = await api.get(`${OR}/client`, { params: { _limit: '1' } })
		expect(clients.ok()).toBeTruthy()
		const client = ((await clients.json()).results ?? [])[0]
		test.skip(!client, 'the instance has no client to link')
		const inFifteenDays = new Date(Date.now() + 15 * 86_400_000)
			.toISOString()
			.slice(0, 10)
		const id = await seedLead({
			title: 'Gemeente XYZ digitalisering',
			value: 50000,
			currency: 'EUR',
			client: String(client.id ?? client['@self']?.id),
			source: 'referral',
			priority: 'high',
			expectedCloseDate: inFifteenDays,
		})
		// 10 value + 20 above the threshold + 15 client + 15 referral
		// + 10 close date + 10 high priority.
		expect(Number((await readLead(id))!.qualificationScore)).toBe(80)

		const lead = (await readLead(id))!
		const updated = await api.put(`${OR}/lead/${id}`, {
			data: { ...lead, priority: 'normal' },
		})
		expect(updated.ok(), `updating: ${updated.status()}`).toBeTruthy()
		expect(Number((await readLead(id))!.qualificationScore)).toBe(70)
	})

	/*
	 * @e2e lead-management::sort-leads-by-qualification-score
	 */
	test('sorting on score puts the highest score first', async ({ page }) => {
		// The score is calculated on save from the lead's fields. The titles
		// sort differently by name, so a sort on another column cannot pass.
		const high = await seedLead({
			title: 'score zulu',
			value: 20000,
			source: 'referral',
			priority: 'high',
		})
		const low = await seedLead({ title: 'score alpha', value: 500 })
		const none = await seedLead({ title: 'score mike' })
		const scores = await Promise.all(
			[high, low, none].map(async (id) =>
				Number((await readLead(id))!.qualificationScore ?? 0),
			),
		)
		expect(scores[0]).toBeGreaterThan(scores[1])
		expect(scores[1]).toBeGreaterThan(scores[2])

		await openLeadList(page, `${RUN} score`)
		await expect(page.getByTestId('cn-object-row')).toHaveCount(3, {
			timeout: 20_000,
		})
		const header = page
			.getByRole('columnheader', { name: /Score/ })
			.getByTestId('cn-table-header-sort')
		const order = async () =>
			(await page.getByTestId('cn-object-row').allInnerTexts()).map(
				(t) => (t.match(/score (zulu|alpha|mike)/) ?? [])[1],
			)
		// Click the Score head until it reports descending, then read the rows:
		// the order must come from that column, not from a list default.
		const scoreHead = page.getByRole('columnheader', { name: /Score/ })
		for (let click = 0; click < 3; click++) {
			if ((await scoreHead.getAttribute('aria-sort')) === 'descending') {
				break
			}
			await header.click()
			await page.waitForTimeout(500)
		}
		await expect(scoreHead).toHaveAttribute('aria-sort', 'descending')
		await expect
			.poll(order, { timeout: 15_000 })
			.toEqual(['zulu', 'alpha', 'mike'])
	})

	/*
	 * @e2e lead-management::21-view-lead-detail-core-information
	 * @e2e lead-management::37-display-value-with-currency
	 */
	test('the lead page shows the deal facts formatted', async ({ page }) => {
		const id = await seedLead({
			title: 'Acme Corp deal',
			value: 5000,
			currency: 'EUR',
			source: 'website',
			priority: 'normal',
			category: 'Consulting',
			expectedCloseDate: '2027-03-05',
		})
		await openLead(page, id)
		const detail = page.getByTestId('cn-detail-page')
		await expect(detail).toContainText(`${RUN} Acme Corp deal`)
		await expect(detail).toContainText('€5,000')
		await expect(detail).toContainText('Normal')
		await expect(detail).toContainText('Website')
		await expect(detail).toContainText('March 5, 2027')
	})

	/*
	 * @e2e lead-management::38-lead-with-zero-value
	 */
	test('a lead worth nothing shows a zero amount, not a dash', async ({
		page,
	}) => {
		const id = await seedLead({ title: 'Free pilot', value: 0, currency: 'EUR' })
		expect(Number((await readLead(id))!.value)).toBe(0)
		await openLeadList(page, `${RUN} Free pilot`)
		await expect(row(page, `${RUN} Free pilot`)).toContainText('€0', {
			timeout: 20_000,
		})
		await openLead(page, id)
		await expect(page.getByTestId('cn-detail-page')).toContainText('€0')
	})

	/*
	 * @e2e lead-management::39-lead-without-value
	 */
	test('a lead saved without a value stores none and its value cell stays empty', async ({
		page,
	}) => {
		const title = `${RUN} No value yet`
		const dialog = await openNewLead(page)
		await dialog.getByLabel('Title').fill(title)
		await dialog.getByTestId('lead-create-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		const lead = await findLead(title)
		expect(lead, 'the lead was stored').toBeTruthy()
		// Absent or null, never 0: an unknown value is not a deal worth nothing.
		expect(lead!.value ?? null).toBeNull()

		await openLeadList(page, title)
		const line = row(page, title)
		await expect(line).toHaveCount(1, { timeout: 20_000 })
		const headers = await page.getByRole('columnheader').allInnerTexts()
		const valueAt = headers.findIndex((h) => /^\s*Value/.test(h))
		expect(valueAt, 'the list has a Value column').toBeGreaterThanOrEqual(0)
		const cell = line.getByRole('cell').nth(valueAt)
		await expect(cell).toHaveText(/^\s*(—|-|–)?\s*$/)
		await expect(line).not.toContainText('€0')
	})

	/*
	 * @e2e lead-management::22-view-lead-detail-pipeline-progress-indicator
	 */
	test('the stage bars mark the stages done, the current one, and those still to come', async ({
		page,
	}) => {
		const stages = pipeline.stages.filter((s) => !s.isClosed)
		test.skip(stages.length < 3, 'the pipeline needs three open stages')
		const current = stages[2]
		const id = await seedLead({
			title: 'Stage progress',
			stage: stageName(current),
			stageOrder: 3,
		})
		await openLead(page, id)

		const bar = (s: Stage) =>
			page.getByTestId(`cn-stages-widget-bar-${stageName(s)}`)
		await expect(bar(stages[0])).toHaveClass(/--done/, { timeout: 20_000 })
		await expect(bar(stages[1])).toHaveClass(/--done/)
		await expect(bar(current)).toHaveClass(/--current/)
		await expect(bar(current)).toHaveAttribute('aria-current', 'step')
		if (stages[3]) {
			await expect(bar(stages[3])).not.toHaveClass(/--done|--current/)
		}
		await expect(page.getByTestId('cn-detail-page-next-step')).toContainText(
			/Stage 3 of \d+/,
		)
	})

	/*
	 * @e2e lead-management::23-view-lead-detail-client-and-contact-links
	 */
	test('the client card names the client and links to its page', async ({
		page,
	}) => {
		const clients = await api.get(`${OR}/client`, { params: { _limit: '20' } })
		expect(clients.ok()).toBeTruthy()
		const client = ((await clients.json()).results ?? []).find(
			(c: Record<string, unknown>) => c.name || c.title,
		)
		test.skip(!client, 'the instance has no client to link')
		const clientId = String(client.id ?? client['@self']?.id)
		const id = await seedLead({ title: 'Linked to a client', client: clientId })
		await openLead(page, id)

		const card = page.getByTestId('cn-detail-page-side-side-client')
		await expect(card).toContainText(String(client.name ?? client.title), {
			timeout: 20_000,
		})
		await card.getByTestId('cn-facts-link').click()
		await expect(page).toHaveURL(new RegExp(`/clients/${clientId}`), {
			timeout: 20_000,
		})
	})

	/*
	 * @e2e lead-management::4-update-a-lead
	 */
	test('editing the value and priority shows the new values on the page and the list', async ({
		page,
	}) => {
		const id = await seedLead({
			title: 'Update me',
			value: 25000,
			currency: 'EUR',
			priority: 'normal',
		})
		await openLead(page, id)
		await page.getByTestId('cn-detail-page-edit').click()
		const dialog = page.getByRole('dialog').last()
		await expect(dialog).toBeVisible({ timeout: 20_000 })

		const valueField = dialog.locator('input[type="number"]').first()
		await valueField.fill('30000')
		const priority = dialog.getByRole('combobox', { name: /Priority/ })
		await priority.click()
		await page
			.getByRole('option', { name: /^High$/ })
			.first()
			.click()
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		await expect
			.poll(
				async () => {
					const lead = await readLead(id)
					return [Number(lead!.value), lead!.priority]
				},
				{ timeout: 15_000 },
			)
			.toEqual([30000, 'high'])
		await expect(page.getByTestId('cn-detail-page')).toContainText('€30,000', {
			timeout: 20_000,
		})
		await expect(page.getByTestId('cn-detail-page')).toContainText('High')

		await openLeadList(page, `${RUN} Update me`)
		await expect(row(page, `${RUN} Update me`)).toContainText('€30,000', {
			timeout: 20_000,
		})
		await expect(row(page, `${RUN} Update me`)).toContainText('High')
	})

	/*
	 * @e2e lead-management::a-user-edits-a-lead
	 * @e2e lead-management::editing-keeps-a-stored-probability
	 */
	test('the edit form has no score or probability input, and saving keeps the stored probability', async ({
		page,
	}) => {
		const id = await seedLead({
			title: 'Keeps its chance',
			value: 8000,
			currency: 'EUR',
			probability: 40,
			qualificationScore: 65,
		})
		expect(Number((await readLead(id))!.probability)).toBe(40)
		await openLead(page, id)
		await page.getByTestId('cn-detail-page-edit').click()
		const dialog = page.getByRole('dialog').last()
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		await expect(dialog.getByLabel('Title')).toHaveValue(
			`${RUN} Keeps its chance`,
		)

		await expect(dialog.getByLabel(/score/i)).toHaveCount(0)
		await expect(dialog.getByLabel(/probability|win chance/i)).toHaveCount(0)
		await expect(dialog).not.toContainText(/qualification score/i)

		await dialog.locator('input[type="number"]').first().fill('9000')
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		await expect
			.poll(
				async () => {
					const lead = await readLead(id)
					return [Number(lead!.value), Number(lead!.probability)]
				},
				{ timeout: 15_000 },
			)
			.toEqual([9000, 40])
	})

	/*
	 * @e2e lead-management::33-move-lead-to-won-stage
	 */
	test('closing a lead as won after confirming marks it won', async ({ page }) => {
		const id = await seedLead({
			title: 'Gemeente ABC won deal',
			value: 25000,
			currency: 'EUR',
		})
		await openLead(page, id)
		await page.getByTestId('cn-detail-page-quick-close-won').click()
		await expect(page.getByTestId('cn-confirm-sentence')).toBeVisible()
		await page.getByTestId('cn-confirm-dialog-confirm').click()

		await expect
			.poll(async () => (await readLead(id))!.status, { timeout: 20_000 })
			.toBe('won')
		// A closed lead offers no close actions any more.
		await expect(page.getByTestId('cn-detail-page-quick-close-won')).toHaveCount(
			0,
			{ timeout: 20_000 },
		)
		await expect(
			page.getByTestId('cn-detail-page-quick-close-lost'),
		).toHaveCount(0)

		// It leaves the Open view and shows under Won.
		await closedView(page, `${RUN} Gemeente ABC won deal`, 'Won')
	})

	/*
	 * @e2e lead-management::34-move-lead-to-lost-stage
	 */
	test('closing a lead as lost after confirming marks it lost', async ({
		page,
	}) => {
		const id = await seedLead({
			title: 'Failed deal',
			value: 10000,
			currency: 'EUR',
		})
		await openLead(page, id)
		await page.getByTestId('cn-detail-page-quick-close-lost').click()
		// The lose transition asks why (reason and note, both optional).
		const confirm = page.getByTestId('cn-transition-input-confirm')
		await expect(confirm).toBeVisible()
		const note = page.getByRole('dialog').last().locator('textarea').first()
		await note.fill('Budget went elsewhere')
		await confirm.click()

		await expect
			.poll(async () => (await readLead(id))!.status, { timeout: 20_000 })
			.toBe('lost')
		expect((await readLead(id))!.lostReasonNote).toBe('Budget went elsewhere')
		await expect(
			page.getByTestId('cn-detail-page-quick-close-lost'),
		).toHaveCount(0, { timeout: 20_000 })
		await expect(page.getByTestId('cn-detail-page-quick-close-won')).toHaveCount(
			0,
		)
		await closedView(page, `${RUN} Failed deal`, 'Lost')
	})

	/*
	 * @e2e lead-management::5-delete-a-lead
	 */
	test('deleting a lead from its row removes it from the list', async ({
		page,
	}) => {
		const id = await seedLead({ title: 'Cancelled project' })
		await openLeadList(page, `${RUN} Cancelled project`)
		const line = row(page, `${RUN} Cancelled project`)
		await expect(line).toHaveCount(1, { timeout: 20_000 })
		await line.getByTestId('cn-row-actions').click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		const dialog = page.getByRole('dialog').last()
		await dialog.getByRole('button', { name: /^(Delete|Confirm)$/ }).click()

		await expect(line).toHaveCount(0, { timeout: 20_000 })
		await expect.poll(async () => readLead(id), { timeout: 15_000 }).toBeNull()
		made.delete(id)
	})

	/*
	 * @e2e lead-management::12-display-lead-list-with-key-columns
	 */
	test('the leads list shows its key columns and a row opens the lead', async ({
		page,
	}) => {
		const id = await seedLead({
			title: 'Columns',
			value: 7000,
			currency: 'EUR',
			priority: 'high',
			expectedCloseDate: '2027-04-10',
		})
		await openLeadList(page, `${RUN} Columns`)
		for (const column of [
			'Lead',
			'Stage',
			'Value',
			'Expected close',
			'Priority',
			'Owner',
		]) {
			await expect(
				page.getByRole('columnheader', { name: new RegExp(column) }).first(),
			).toBeVisible()
		}
		const line = row(page, `${RUN} Columns`)
		await expect(line).toContainText('€7,000', { timeout: 20_000 })
		await expect(line).toContainText('High')
		await expect(line).toContainText('Apr 10')
		await expect(page.getByTestId('cn-pagination')).toBeVisible()
		await line.getByText(`${RUN} Columns`).click()
		await expect(page).toHaveURL(new RegExp(`/leads/${id}`), { timeout: 20_000 })
	})

	/*
	 * @e2e lead-management::18-sort-leads-by-expected-close-date
	 */
	test('sorting on expected close puts the soonest date first', async ({
		page,
	}) => {
		await seedLead({ title: 'close march', expectedCloseDate: '2027-03-01' })
		await seedLead({ title: 'close june', expectedCloseDate: '2027-06-15' })
		await seedLead({ title: 'close february', expectedCloseDate: '2027-02-20' })
		await openLeadList(page, `${RUN} close`)
		await expect(page.getByTestId('cn-object-row')).toHaveCount(3, {
			timeout: 20_000,
		})

		const header = page
			.getByRole('columnheader', { name: /Expected close/ })
			.getByTestId('cn-table-header-sort')
		const order = async () =>
			(await page.getByTestId('cn-object-row').allInnerTexts()).map(
				(t) => (t.match(/close (march|june|february)/) ?? [])[1],
			)
		await sortUntil(header, order, ['february', 'march', 'june'])
	})

	/*
	 * @e2e lead-management::14-filter-leads-by-source
	 */
	test('filtering on a source shows only the leads from it and counts the filter', async ({
		page,
	}) => {
		for (const [n, source] of [
			[1, 'website'],
			[2, 'website'],
			[3, 'referral'],
			[4, 'referral'],
			[5, 'referral'],
			[6, 'phone'],
		] as const) {
			await seedLead({ title: `source ${n} ${source}`, source })
		}
		await openLeadList(page, `${RUN} source`)
		await expect(page.getByTestId('cn-object-row')).toHaveCount(6, {
			timeout: 20_000,
		})
		await expect(page.getByTestId('cn-actions-bar-filter-badge')).toHaveCount(0)

		await page.getByTestId('cn-actions-bar-filter-button').click()
		await page
			.getByRole('checkbox', { name: /^referral\b/ })
			.first()
			.check({ force: true })
		await expect(page.getByTestId('cn-object-row')).toHaveCount(3, {
			timeout: 20_000,
		})
		for (const text of await page.getByTestId('cn-object-row').allInnerTexts()) {
			expect(text).toMatch(/source \d referral/)
		}
		await expect(page.getByTestId('cn-actions-bar-filter-badge')).toHaveText('1')
	})

	/*
	 * @e2e lead-management::15-filter-leads-by-stage
	 */
	test('filtering on stages shows only the leads in them, and takes more than one stage', async ({
		page,
	}) => {
		const open = pipeline.stages.filter((s) => !s.isClosed)
		test.skip(open.length < 3, 'the pipeline needs three open stages')
		const [a, b, c] = [
			stageName(open[0]),
			stageName(open[1]),
			stageName(open[2]),
		]
		for (const [n, stage] of [
			[1, a],
			[2, b],
			[3, b],
			[4, c],
			[5, c],
			[6, c],
		] as const) {
			await seedLead({ title: `stagefilter ${n}`, stage })
		}
		await openLeadList(page, `${RUN} stagefilter`)
		await expect(page.getByTestId('cn-object-row')).toHaveCount(6, {
			timeout: 20_000,
		})

		await page.getByTestId('cn-actions-bar-filter-button').click()
		await page
			.getByRole('checkbox', { name: new RegExp(`^${c}\\b`) })
			.first()
			.check({ force: true })
		await expect(page.getByTestId('cn-object-row')).toHaveCount(3, {
			timeout: 20_000,
		})
		await page
			.getByRole('checkbox', { name: new RegExp(`^${b}\\b`) })
			.first()
			.check({ force: true })
		await expect(page.getByTestId('cn-object-row')).toHaveCount(5, {
			timeout: 20_000,
		})
	})

	/*
	 * @e2e lead-management::45-quick-move-stage-from-kanban-card
	 */
	test('a card on the board moves to another stage from its menu', async ({
		page,
	}) => {
		const open = pipeline.stages.filter((s) => !s.isClosed)
		test.skip(open.length < 3, 'the pipeline needs three open stages')
		const id = await seedLead({
			title: 'Board move',
			value: 1000,
			currency: 'EUR',
		})
		const card = await openBoardCard(page, `${RUN} Board move`)

		await card.getByRole('button', { name: 'Card actions' }).click()
		await page.getByRole('menuitem', { name: 'Move to stage' }).click()
		const picker = page.getByRole('dialog').filter({ hasText: 'Move to stage' })
		await expect(picker).toBeVisible()
		for (const stage of pipeline.stages) {
			await expect(
				picker.getByRole('button', { name: stageName(stage), exact: true }),
			).toBeVisible()
		}
		await picker
			.getByRole('button', { name: stageName(open[2]), exact: true })
			.click()

		await expect
			.poll(async () => (await readLead(id))!.stage, { timeout: 20_000 })
			.toBe(stageName(open[2]))
		// The card now sits under the new stage's column heading.
		const moved = page
			.locator('.pipeline-card')
			.filter({ hasText: `${RUN} Board move` })
		await expect(moved).toHaveCount(1, { timeout: 20_000 })
		await expect(
			moved.locator('xpath=ancestor::*[.//*[@data-testid="column-count"]][1]'),
		).toContainText(stageName(open[2]))
	})

	/*
	 * @e2e lead-management::47-quick-set-priority-from-kanban-card
	 */
	test('a card on the board gets a priority from its menu', async ({ page }) => {
		const id = await seedLead({ title: 'Board priority', priority: 'normal' })
		const card = await openBoardCard(page, `${RUN} Board priority`)

		await card.getByRole('button', { name: 'Card actions' }).click()
		await page.getByRole('menuitem', { name: 'Priority' }).click()
		const picker = page.getByRole('dialog').filter({ hasText: 'Set priority' })
		for (const label of ['Low', 'Normal', 'High', 'Urgent']) {
			await expect(
				picker.getByRole('button', { name: label, exact: true }),
			).toBeVisible()
		}
		await picker.getByRole('button', { name: 'Urgent', exact: true }).click()
		await expect
			.poll(async () => (await readLead(id))!.priority, { timeout: 20_000 })
			.toBe('urgent')

		// Opening the picker again shows Urgent as the current priority.
		await card.getByRole('button', { name: 'Card actions' }).click()
		await page.getByRole('menuitem', { name: 'Priority' }).click()
		await expect(
			page
				.getByRole('dialog')
				.filter({ hasText: 'Set priority' })
				.getByRole('button', { name: 'Urgent', exact: true }),
		).toHaveClass(/button-vue--primary/)
	})

	/*
	 * @e2e lead-management::46-quick-assign-from-kanban-card
	 * @e2e lead-management::29-assign-lead-to-a-user
	 * @e2e lead-management::30-reassign-lead-to-a-different-user
	 * @e2e lead-management::31-unassign-a-lead
	 */
	test('a card on the board is assigned, reassigned and unassigned from its menu', async ({
		page,
	}) => {
		const users = [`${RUN}maria`, `${RUN}pieter`]
		const ocs = { 'OCS-APIRequest': 'true' }
		for (const uid of users) {
			const made = await api.post('/ocs/v2.php/cloud/users', {
				headers: ocs,
				form: {
					userid: uid,
					password: `Pw-${RUN}-x9!Long`,
					displayName: uid,
				},
			})
			expect(made.ok(), `creating user ${uid}: ${made.status()}`).toBeTruthy()
		}
		try {
			const id = await seedLead({ title: 'Board assign' })
			const card = await openBoardCard(page, `${RUN} Board assign`)

			/**
			 * Pick an assignee (or clear it) in the card's Assign dialog.
			 *
			 * @param uid The user, or null to clear.
			 */
			const pick = async (uid: string | null): Promise<void> => {
				await card.getByRole('button', { name: 'Card actions' }).click()
				await page.getByRole('menuitem', { name: 'Assign' }).click()
				const dialog = page
					.getByRole('dialog')
					.filter({ hasText: 'Assign user' })
				await expect(dialog).toBeVisible()
				if (uid === null) {
					await dialog
						.getByRole('button', { name: /Clear selected/ })
						.click()
				} else {
					await dialog.getByRole('combobox').click()
					await dialog.getByRole('combobox').fill(uid)
					await page
						.locator('.vs__dropdown-option', {
							hasText: new RegExp(`^\\s*${uid}\\s*$`),
						})
						.first()
						.click()
				}
				await dialog
					.getByRole('button', { name: 'Assign', exact: true })
					.click()
				await expect(dialog).toHaveCount(0, { timeout: 15_000 })
			}

			await pick(users[0])
			await expect
				.poll(async () => (await readLead(id))!.assignee, {
					timeout: 20_000,
				})
				.toBe(users[0])
			await expect(card.getByTestId('pipeline-card-owner')).toHaveAttribute(
				'title',
				users[0],
				{ timeout: 15_000 },
			)

			await pick(users[1])
			await expect
				.poll(async () => (await readLead(id))!.assignee, {
					timeout: 20_000,
				})
				.toBe(users[1])
			await expect(card.getByTestId('pipeline-card-owner')).toHaveAttribute(
				'title',
				users[1],
				{ timeout: 15_000 },
			)

			await pick(null)
			await expect
				.poll(async () => (await readLead(id))!.assignee || null, {
					timeout: 20_000,
				})
				.toBeNull()
			await expect(card.getByTestId('pipeline-card-owner')).toHaveCount(0)
		} finally {
			for (const uid of users) {
				await api
					.delete(`/ocs/v2.php/cloud/users/${uid}`, { headers: ocs })
					.catch(() => undefined)
			}
		}
	})

	/*
	 * @e2e lead-management::52-export-current-lead-list-to-csv
	 */
	test('Download gives a CSV of the leads with their columns', async ({
		page,
	}) => {
		await seedLead({
			title: 'Export me',
			value: 4200,
			currency: 'EUR',
			source: 'website',
		})
		await openLeadList(page, `${RUN} Export me`)
		await expect(row(page, `${RUN} Export me`)).toHaveCount(1, {
			timeout: 20_000,
		})

		const [download] = await Promise.all([
			page.waitForEvent('download', { timeout: 30_000 }),
			page.getByTestId('cn-index-header-button-export').click(),
		])
		expect(download.suggestedFilename()).toMatch(/\.csv$/)
		const path = await download.path()
		const csv = (await import('fs')).readFileSync(path!, 'utf8')
		const header = csv.split(/\r?\n/)[0].toLowerCase()
		for (const column of ['title', 'value', 'stage', 'priority']) {
			expect(header).toContain(column)
		}
		expect(csv.split(/\r?\n/).filter((l) => l.trim()).length).toBeGreaterThan(1)
	})

	/*
	 * @e2e lead-management::6-delete-a-lead-in-a-closed-stage
	 */
	test('a won lead is deleted from its own page after a warning that it is won', async ({
		page,
	}) => {
		const id = await seedLead({ title: 'Won deal to delete', value: 4000 })
		await closeLead(id, 'win')
		await openLead(page, id)
		const warning = await runMoreAction(page, 'Delete')
		expect(warning).toContain(
			'This lead is marked as Won. Are you sure you want to delete it?',
		)

		await expect(page).toHaveURL(/\/leads(\?|$)/, { timeout: 20_000 })
		await expect.poll(async () => readLead(id), { timeout: 15_000 }).toBeNull()
		made.delete(id)
	})

	/*
	 * @e2e lead-management::35-reopen-a-closed-lead
	 */
	test("a lost lead moved to an open stage on its stage bars is open again with that stage's probability", async ({
		page,
	}) => {
		const open = pipeline.stages.filter((s) => !s.isClosed)
		test.skip(open.length < 2, 'the pipeline needs two open stages')
		const target = open[1]
		const id = await seedLead({ title: 'Lost then reopened', value: 3000 })
		await closeLead(id, 'lose')
		expect((await readLead(id))!.status).toBe('lost')
		await openLead(page, id)

		const bar = page.getByTestId(`cn-stages-widget-bar-${stageName(target)}`)
		await expect(bar).not.toHaveAttribute('aria-disabled', 'true', {
			timeout: 20_000,
		})
		await bar.click()

		await expect
			.poll(async () => (await readLead(id))!.status, { timeout: 20_000 })
			.toBe('open')
		const lead = (await readLead(id))!
		expect(lead.stage).toBe(stageName(target))
		if (typeof target.probability === 'number') {
			expect(Number(lead.probability)).toBe(target.probability)
		}
		await expect(
			page.getByTestId('cn-detail-page-quick-close-lost'),
		).toBeVisible({ timeout: 20_000 })

		const trail = await api.get(`${OR}/lead/${id}/audit-trails`, {
			params: { _limit: '50' },
		})
		expect(trail.ok()).toBeTruthy()
		const entries = ((await trail.json()).results ?? []) as Array<{
			changed?: { status?: { old?: string; new?: string } }
		}>
		expect(
			entries.some(
				(e) =>
					e.changed?.status?.old === 'lost'
					&& e.changed?.status?.new === 'open',
			),
		).toBeTruthy()
	})

	/*
	 * @e2e lead-management::35-reopen-a-closed-lead
	 */
	test('Reopen in the More menu opens a lost lead again on its own stage', async ({
		page,
	}) => {
		const id = await seedLead({ title: 'Reopen from the menu' })
		await closeLead(id, 'lose')
		const stage = (await readLead(id))!.stage
		await openLead(page, id)
		await runMoreAction(page, 'Reopen')

		await expect
			.poll(async () => (await readLead(id))!.status, { timeout: 20_000 })
			.toBe('open')
		expect((await readLead(id))!.stage).toBe(stage)
		await expect(page.getByTestId('cn-detail-page-quick-close-won')).toBeVisible(
			{ timeout: 20_000 },
		)
	})

	/*
	 * @e2e lead-management::36-move-lead-to-closed-stage-from-detail-view
	 */
	test('clicking the won stage on the stage bars closes an open lead as won', async ({
		page,
	}) => {
		const won = pipeline.stages.find((s) => s.isClosed && s.isWon)!
		const id = await seedLead({ title: 'Won from the bars', value: 2500 })
		await openLead(page, id)

		const bar = page.getByTestId(`cn-stages-widget-bar-${stageName(won)}`)
		await expect(bar).not.toHaveAttribute('aria-disabled', 'true', {
			timeout: 20_000,
		})
		await bar.click()

		await expect
			.poll(async () => (await readLead(id))!.status, { timeout: 20_000 })
			.toBe('won')
		expect((await readLead(id))!.stage).toBe(stageName(won))
	})

	/*
	 * @e2e lead-management::19-sort-leads-by-priority
	 * @e2e lead-management::44-priority-sort-order
	 */
	test('sorting on priority ranks urgent above high above normal above low', async ({
		page,
	}) => {
		await seedLead({ title: 'rank low', priority: 'low' })
		await seedLead({ title: 'rank urgent', priority: 'urgent' })
		await seedLead({ title: 'rank normal', priority: 'normal' })
		await seedLead({ title: 'rank high', priority: 'high' })
		await openLeadList(page, `${RUN} rank`)
		await expect(page.getByTestId('cn-object-row')).toHaveCount(4, {
			timeout: 20_000,
		})

		const header = page
			.getByRole('columnheader', { name: /Priority/ })
			.getByTestId('cn-table-header-sort')
		const order = async () =>
			(await page.getByTestId('cn-object-row').allInnerTexts()).map(
				(t) => (t.match(/rank (low|urgent|normal|high)/) ?? [])[1],
			)
		// Descending is the ranked order, not the alphabetical one (high, low, normal, urgent).
		await sortUntil(header, order, ['urgent', 'high', 'normal', 'low'])
	})

	/*
	 * @e2e lead-management::41-overdue-lead-indicator
	 */
	test('an open lead past its close date is marked late on the list, one in the future is not', async ({
		page,
	}) => {
		await seedLead({ title: 'late deal', expectedCloseDate: '2020-01-15' })
		await seedLead({ title: 'later deal', expectedCloseDate: '2099-01-15' })
		await openLeadList(page, `${RUN} late`)
		await expect(page.getByTestId('cn-object-row')).toHaveCount(2, {
			timeout: 20_000,
		})

		const late = row(page, `${RUN} late deal`)
		await expect(late).toContainText('late', { timeout: 20_000 })
		await expect(late.locator('.lead-close-cell--overdue')).toHaveCount(1)
		await expect(late).toHaveClass(/lead-overdue/)
		const later = row(page, `${RUN} later deal`)
		await expect(later.locator('.lead-close-cell--overdue')).toHaveCount(0)
		await expect(later).not.toHaveClass(/lead-overdue/)
	})
})

test.describe('forecast category on the lead page', () => {
	test.describe.configure({ timeout: 90_000 })

	let forecastApi: APIRequestContext
	const forecastLeads = new Set<string>()

	test.beforeAll(async () => {
		forecastApi = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		for (const id of forecastLeads) {
			await forecastApi.delete(`${OR}/lead/${id}`)
		}
		await forecastApi.dispose()
	})

	/*
	 * @e2e forecast-roll-up-and-categories::selector-visible-in-deal-detail-view-req-frc-001-02
	 * @e2e forecast-roll-up-and-categories::category-change-persists-to-openregister-req-frc-001-03
	 * @e2e forecast-roll-up-and-categories::audit-log-visible-on-deal-req-frc-001-04
	 */
	test('the side column picks the forecast category, stores it and lists the change', async ({
		page,
	}) => {
		const pipelines = await forecastApi.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const first = ((await pipelines.json()).results ?? [])[0] as Pipeline
		const made = await forecastApi.post(`${OR}/lead`, {
			data: {
				title: `${RUN} Forecast pick`,
				pipeline: first.id,
				stage: stageName(first.stages[0]),
				status: 'open',
				value: 1200,
			},
		})
		expect(made.ok()).toBeTruthy()
		const id = String((await made.json()).id)
		forecastLeads.add(id)

		await gotoAppRoute(page, `/leads/${id}`)
		const card = page.getByTestId('cn-detail-page-side-side-forecast')
		await expect(card).toContainText('Forecast category', { timeout: 30_000 })
		await expect(card).toContainText('Pipeline')

		await card.getByRole('combobox', { name: 'Forecast category' }).click()
		await page.getByRole('option', { name: 'Best-case' }).click()

		await expect
			.poll(
				async () =>
					(await (await forecastApi.get(`${OR}/lead/${id}`)).json())
						.forecast_category,
				{ timeout: 20_000 },
			)
			.toBe('best_case')
		await expect(card.locator('.lead-forecast-tab__history')).toContainText(
			'Pipeline → Best-case',
			{ timeout: 20_000 },
		)
		await expect(card.locator('.lead-forecast-tab__history')).toContainText(
			'admin',
		)
	})
})

test.describe('the leads list Owner filter', () => {
	test.describe.configure({ timeout: 90_000 })

	let ownerApi: APIRequestContext
	const ownerLeads = new Set<string>()

	test.beforeAll(async () => {
		ownerApi = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		for (const id of ownerLeads) {
			await ownerApi.delete(`${OR}/lead/${id}`)
		}
		await ownerApi.dispose()
	})

	/*
	 * @e2e lead-management::16-filter-leads-by-assignee
	 */
	test('the Owner header filter finds an owner by name and offers Unassigned', async ({
		page,
	}) => {
		const pipelines = await ownerApi.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const first = ((await pipelines.json()).results ?? [])[0] as Pipeline
		for (const [title, assignee] of [
			['owned', ADMIN.username],
			['nobody', null],
		] as const) {
			const made = await ownerApi.post(`${OR}/lead`, {
				data: {
					title: `${RUN} Owner ${title}`,
					pipeline: first.id,
					stage: stageName(first.stages[0]),
					status: 'open',
					assignee,
				},
			})
			expect(made.ok()).toBeTruthy()
			ownerLeads.add(String((await made.json()).id))
		}

		await gotoAppRoute(page, '/leads')
		await page.getByPlaceholder('Filter by title or client').fill(`${RUN} Owner`)
		const owned = row(page, `${RUN} Owner owned`)
		const nobody = row(page, `${RUN} Owner nobody`)
		await expect(owned).toHaveCount(1, { timeout: 30_000 })
		await expect(nobody).toHaveCount(1)

		const header = page.getByRole('button', { name: /^Filter by Owner/ })
		await header.click()
		const panel = page.getByTestId('cn-column-filter')
		await panel.getByTestId('cn-column-filter-text').fill(ADMIN.username)
		await panel.getByTestId('cn-column-filter-apply').click()
		await expect(nobody).toHaveCount(0, { timeout: 20_000 })
		await expect(owned).toHaveCount(1)

		await header.click()
		await expect(panel.getByText('Unassigned')).toBeVisible()
		await panel.getByTestId('cn-column-filter-empty').check()
		await expect(panel.getByTestId('cn-column-filter-text')).toBeDisabled()
		await panel.getByTestId('cn-column-filter-apply').click()
		await expect(owned).toHaveCount(0, { timeout: 20_000 })
		await expect(nobody).toHaveCount(1)
	})
})
