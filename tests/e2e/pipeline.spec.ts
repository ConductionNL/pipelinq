/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pipelines in the browser: the pipeline list on the admin settings page
 * (create, validate, edit, delete), and the board (column headers with
 * count and value, empty columns, collapsed closed stages, the switch
 * between the board and the list, and the pipeline selector).
 *
 * The board tests read a pipeline seeded through OpenRegister's object API,
 * with a run tag in its title; the admin tests make their pipelines through
 * the form. Everything is removed afterwards.
 *
 * @spec openspec/specs/pipeline/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2epl${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const BOARD_TITLE = `${RUN} board`
const OTHER_TITLE = `${RUN} other`

let api: APIRequestContext
let boardId = ''
let otherId = ''
const leads: string[] = []
const pipelines = new Set<string>()

/**
 * The id an OpenRegister object answer carries.
 *
 * @param body The answer.
 * @return The id.
 */
function idOf(body: Record<string, unknown>): string {
	const self = body['@self'] as { id?: string } | undefined
	return String(body.id ?? self?.id ?? body.uuid)
}

/**
 * Seed a pipeline.
 *
 * @param title Its title.
 * @param stages Its stages.
 * @return Its id.
 */
async function seedPipeline(
	title: string,
	stages: Record<string, unknown>[],
): Promise<string> {
	const response = await api.post(`${OR}/pipeline`, {
		data: {
			title,
			totalsLabel: 'EUR',
			propertyMappings: [
				{
					schemaSlug: 'lead',
					columnProperty: 'stage',
					totalsProperty: 'value',
				},
			],
			stages,
		},
	})
	expect(
		response.ok(),
		`seeding a pipeline: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const id = idOf(await response.json())
	pipelines.add(id)
	return id
}

/**
 * Seed a lead on the board pipeline.
 *
 * @param title Its title (the run tag is added).
 * @param stage Its stage.
 * @param value Its value.
 * @param pipeline The pipeline it is on.
 * @return Its id.
 */
async function seedLead(
	title: string,
	stage: string,
	value: number,
	pipeline = boardId,
): Promise<string> {
	const response = await api.post(`${OR}/lead`, {
		data: {
			title: `${RUN} ${title}`,
			pipeline,
			stage,
			status: 'open',
			priority: 'normal',
			value,
		},
	})
	expect(
		response.ok(),
		`seeding a lead: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const id = idOf(await response.json())
	leads.push(id)
	return id
}

/**
 * Find the stored pipelines with a title.
 *
 * @param title The title.
 * @return Their ids.
 */
async function pipelinesTitled(title: string): Promise<string[]> {
	const response = await api.get(`${OR}/pipeline?_limit=200`)
	const body = await response.json()
	return (body.results ?? [])
		.filter((p: Record<string, unknown>) => p.title === title)
		.map((p: Record<string, unknown>) => idOf(p))
}

/**
 * A stage column on the board.
 *
 * @param page The page.
 * @param stage The stage name.
 * @return The column.
 */
function column(page: Page, stage: string): Locator {
	return page.locator('.kanban-column').filter({
		has: page.locator('.column-title', {
			hasText: new RegExp(`^\\s*${stage}\\s*$`),
		}),
	})
}

/**
 * Open the board on a pipeline.
 *
 * @param page The page.
 * @param id The pipeline.
 */
async function openBoard(page: Page, id = boardId): Promise<void> {
	await gotoAppRoute(page, '/pipeline')
	const select = page.getByTestId('pipeline-select').locator('select')
	await expect(select).toBeVisible({ timeout: 30_000 })
	await select.selectOption(id)
	await expect(
		page.locator('.kanban-column, .pipeline-board__list').first(),
	).toBeVisible({ timeout: 30_000 })
}

/**
 * Open the pipeline list on the admin settings page.
 *
 * @param page The page.
 * @return The Pipelines section.
 */
async function openAdmin(page: Page): Promise<Locator> {
	await page.goto('/settings/admin/pipelinq')
	const section = page.locator('.pipeline-list').first()
	await expect(section).toBeVisible({ timeout: 45_000 })
	return section
}

/**
 * The admin card of a pipeline.
 *
 * @param page The page.
 * @param title The pipeline's title.
 * @return The card.
 */
function adminCard(page: Page, title: string): Locator {
	return page
		.locator('.pipeline-list .pipeline-card')
		.filter({ has: page.locator('strong', { hasText: title }) })
}

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: ADMIN,
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	boardId = await seedPipeline(BOARD_TITLE, [
		{ name: 'Intake', order: 0, probability: 10 },
		{ name: 'Qualified', order: 1, probability: 40 },
		{ name: 'Negotiation', order: 2, probability: 80 },
		{ name: 'Won', order: 3, probability: 100, isClosed: true, isWon: true },
		{ name: 'Lost', order: 4, probability: 0, isClosed: true, isWon: false },
	])
	otherId = await seedPipeline(OTHER_TITLE, [
		{ name: 'Elsewhere', order: 0, probability: 10 },
		{ name: 'Done', order: 1, isClosed: true, isWon: true },
	])
	await seedLead('alpha', 'Qualified', 20000)
	await seedLead('beta', 'Qualified', 18000)
	await seedLead('gamma', 'Qualified', 15000)
	await seedLead('delta', 'Intake', 5000)
	await seedLead('won one', 'Won', 7000)
	await seedLead('won two', 'Won', 3000)
	await seedLead('lost one', 'Lost', 1000)
	await seedLead('elsewhere', 'Elsewhere', 2500, otherId)
})

test.afterAll(async () => {
	// Deleting a dozen objects one by one can outlast the default hook budget.
	test.setTimeout(180_000)
	for (const id of leads) {
		await api.delete(`${OR}/lead/${id}`).catch(() => undefined)
	}
	for (const title of [`${RUN} created`, `${RUN} created (Q2)`, `${RUN} empty`]) {
		for (const id of await pipelinesTitled(title).catch(() => [])) {
			pipelines.add(id)
		}
	}
	for (const id of pipelines) {
		await api.delete(`${OR}/pipeline/${id}`).catch(() => undefined)
	}
	await api.dispose()
})

test.describe('pipeline board', () => {
	test.describe.configure({ timeout: 120_000 })

	// @e2e pipeline::35-column-header-with-item-count-and-value
	// @e2e pipeline-insights::stage-header-shows-total-value
	test('a column header shows the stage, its item count and the summed value', async ({
		page,
	}) => {
		await openBoard(page)
		const qualified = column(page, 'Qualified')
		await expect(qualified.getByTestId('column-count')).toHaveText('3')
		await expect(qualified.locator('.column-value')).toHaveText(
			/^(EUR\s*)?53[,.]000$/,
		)
		await expect(qualified.locator('.pipeline-card')).toHaveCount(3)
	})

	// @e2e pipeline::36-column-header-with-zero-items
	// @e2e pipeline-insights::stage-header-shows-total-value
	test('an empty stage still gets its column, reading 0 items and 0 value', async ({
		page,
	}) => {
		await openBoard(page)
		const negotiation = column(page, 'Negotiation')
		await expect(negotiation).toBeVisible()
		await expect(negotiation.getByTestId('column-count')).toHaveText('0')
		await expect(negotiation.locator('.column-value')).toHaveText(/^(EUR\s*)?0$/)
		await expect(negotiation.locator('.pipeline-card')).toHaveCount(0)
	})

	// @e2e pipeline::34-collapsed-closed-stages
	// @e2e pipeline::16-mark-stage-as-closed-and-won
	// @e2e pipeline::17-mark-stage-as-closed-but-not-won
	test('closed stages are collapsed with their count, and a click opens one', async ({
		page,
	}) => {
		await openBoard(page)
		const won = page
			.locator('.kanban-closed-column')
			.filter({ has: page.locator('.closed-title', { hasText: /^WON$/ }) })
		const lost = page
			.locator('.kanban-closed-column')
			.filter({ has: page.locator('.closed-title', { hasText: /^LOST$/ }) })
		await expect(won.locator('.closed-count')).toHaveText('2')
		await expect(lost.locator('.closed-count')).toHaveText('1')
		await expect(column(page, 'Won')).toHaveCount(0)
		await expect(won.locator('.pipeline-card')).toHaveCount(0)
		await expect(won).toHaveAttribute('aria-expanded', 'false')
		await won.click()
		await expect(won).toHaveAttribute('aria-expanded', 'true')
		await expect(won.locator('.pipeline-card')).toHaveCount(2)
		await expect(
			won.locator('.pipeline-card', { hasText: `${RUN} won one` }),
		).toBeVisible()
		const openBox = await column(page, 'Qualified').boundingBox()
		const lostBox = await lost.boundingBox()
		expect(
			lostBox && openBox && lostBox.width < openBox.width,
			'a collapsed column is narrower than an open one',
		).toBeTruthy()
	})

	// @e2e pipeline::32-toggle-from-kanban-to-list-view
	// @e2e pipeline::60-toggle-between-views
	// @e2e pipeline::61-list-view-content
	// @e2e pipeline::62-list-view-preserves-filters
	test('the list view shows the same pipeline as a table whose rows open the lead', async ({
		page,
	}) => {
		await openBoard(page)
		await page
			.getByRole('button', { name: /^(Table|Tabel)$/ })
			.first()
			.click()
		const table = page.locator('.pipeline-board__list table')
		await expect(table).toBeVisible()
		const headers = table.locator('thead th')
		for (const label of [
			'Title',
			'Type',
			'Stage',
			'Assignee',
			'Value',
			'Due Date',
			'Priority',
		]) {
			await expect(headers.filter({ hasText: label })).toHaveCount(1)
		}
		await expect(
			page.getByTestId('pipeline-select').locator('select'),
		).toHaveValue(boardId)
		const alpha = table.locator('tr.list-row', { hasText: `${RUN} alpha` })
		await expect(alpha).toContainText('Qualified')
		await expect(alpha).toContainText('LEAD')
		await expect(alpha).toContainText(/20[,.]000/)
		await expect(
			table.locator('tr.list-row', { hasText: `${RUN} elsewhere` }),
		).toHaveCount(0)

		// Sortable by its headers: value descending puts the biggest first.
		await headers.filter({ hasText: 'Value' }).getByRole('button').click()
		const sorted = headers.filter({ hasText: 'Value' })
		const direction = await sorted.getAttribute('aria-sort')
		if (direction !== 'descending') {
			await sorted.getByRole('button').click()
		}
		await expect(sorted).toHaveAttribute('aria-sort', 'descending')
		await expect(table.locator('tr.list-row').first()).toContainText(
			`${RUN} alpha`,
		)

		await alpha.click()
		await expect(page).toHaveURL(/\/leads\//, { timeout: 20_000 })
		await expect(page.getByText(`${RUN} alpha`).first()).toBeVisible({
			timeout: 20_000,
		})
	})

	// @e2e pipeline::33-toggle-from-list-to-kanban-view
	test('switching back from the list gives the board on the same pipeline', async ({
		page,
	}) => {
		await openBoard(page)
		await page
			.getByRole('button', { name: /^(Table|Tabel)$/ })
			.first()
			.click()
		await expect(page.locator('.pipeline-board__list table')).toBeVisible()
		await page
			.getByRole('button', { name: /^(Board|Bord)$/ })
			.first()
			.click()
		await expect(page.locator('.pipeline-board__list')).toHaveCount(0)
		await expect(
			column(page, 'Qualified').getByTestId('column-count'),
		).toHaveText('3')
		await expect(
			page.getByTestId('pipeline-select').locator('select'),
		).toHaveValue(boardId)
	})

	// @e2e pipeline::search-by-title-within-pipeline
	test('searching by title, in any case, keeps only matching cards, updates the counts and keeps empty columns', async ({
		page,
	}) => {
		await openBoard(page)
		const search = page.getByRole('searchbox', { name: 'Search the pipeline' })
		await search.fill(`${RUN} ALPHA`.toUpperCase())

		const qualified = column(page, 'Qualified')
		await expect(qualified.locator('.pipeline-card')).toHaveCount(1)
		await expect(qualified.locator('.pipeline-card')).toContainText(
			`${RUN} alpha`,
		)
		await expect(qualified.getByTestId('column-count')).toHaveText('1')
		await expect(qualified.locator('.column-value')).toHaveText(
			/^(EUR\s*)?20[,.]000$/,
		)

		// A column with nothing matching stays on the board, reading zero.
		const intake = column(page, 'Intake')
		await expect(intake).toBeVisible()
		await expect(intake.locator('.pipeline-card')).toHaveCount(0)
		await expect(intake.getByTestId('column-count')).toHaveText('0')

		// The list view filters the same way.
		await page
			.getByRole('button', { name: /^(Table|Tabel)$/ })
			.first()
			.click()
		const rows = page.locator('.pipeline-board__list table tr.list-row')
		await expect(rows).toHaveCount(1)
		await expect(rows.first()).toContainText(`${RUN} alpha`)

		// Clearing the search brings the whole pipeline back.
		await search.fill('')
		await expect(rows).toHaveCount(7)
	})

	// @e2e pipeline::58-switch-between-pipelines
	test('choosing another pipeline in the selector shows its stages and cards', async ({
		page,
	}) => {
		await openBoard(page)
		await expect(column(page, 'Qualified')).toBeVisible()
		await page
			.getByTestId('pipeline-select')
			.locator('select')
			.selectOption(otherId)
		await expect(column(page, 'Elsewhere')).toBeVisible({ timeout: 20_000 })
		await expect(
			column(page, 'Elsewhere').locator('.pipeline-card', {
				hasText: `${RUN} elsewhere`,
			}),
		).toBeVisible()
		await expect(column(page, 'Qualified')).toHaveCount(0)
	})
})

test.describe.serial('pipeline settings', () => {
	test.describe.configure({ timeout: 150_000 })

	// @e2e pipeline::56-display-pipeline-list-in-admin-settings
	test('the settings page lists each pipeline with its stages', async ({
		page,
	}) => {
		await openAdmin(page)
		const card = adminCard(page, BOARD_TITLE)
		await expect(card).toBeVisible()
		await expect(card.locator('.pipeline-meta')).toContainText('5')
		await expect(card.locator('.pipeline-meta')).toContainText('Intake')
		await expect(
			card.getByRole('button', { name: `Edit pipeline ${BOARD_TITLE}` }),
		).toBeVisible()
		await expect(
			card.getByRole('button', { name: `Delete pipeline ${BOARD_TITLE}` }),
		).toBeVisible()
	})

	// @e2e pipeline::51-create-pipeline-without-title
	// @e2e pipeline::52-create-pipeline-without-stages
	// @e2e pipeline::23-stage-title-is-required
	// @e2e pipeline::24-stage-probability-range
	// @e2e pipeline::22-iswon-requires-isclosed
	// @e2e pipeline::21-pipeline-must-have-at-least-one-non-closed-stage
	test('the pipeline form refuses a missing title, no stages, a nameless stage, a bad probability and only closed stages', async ({
		page,
	}) => {
		await openAdmin(page)
		await page.getByRole('button', { name: 'Add pipeline' }).click()
		const dialog = page.getByRole('dialog').filter({ hasText: 'New pipeline' })
		await expect(dialog).toBeVisible()
		const create = dialog.getByRole('button', { name: 'Create' })

		// No title, no stages.
		await expect(dialog.getByText('Pipeline title is required')).toBeVisible()
		await expect(
			dialog.getByText('No stages yet. Add at least one stage.'),
		).toBeVisible()
		await expect(create).toBeDisabled()
		await dialog.getByLabel('Title', { exact: true }).fill(`${RUN} refused`)
		await expect(dialog.getByText('Pipeline title is required')).toHaveCount(0)
		await expect(
			create,
			'a pipeline without stages cannot be made',
		).toBeDisabled()

		// A stage without a name.
		await dialog.getByRole('button', { name: 'Add stage' }).click()
		await expect(dialog.getByText('Stage name is required')).toBeVisible()
		await expect(create).toBeDisabled()
		await dialog.getByLabel('Stage name').fill('Only')
		await expect(dialog.getByText('Stage name is required')).toHaveCount(0)
		await expect(create).toBeEnabled()

		// A probability over 100.
		await dialog.getByLabel('Probability %').fill('120')
		await expect(
			dialog.getByText('Probability must be between 0 and 100'),
		).toBeVisible()
		await expect(create).toBeDisabled()
		await dialog.getByLabel('Probability %').fill('50')
		await expect(
			dialog.getByText('Probability must be between 0 and 100'),
		).toHaveCount(0)

		// Won can only be set on a closed stage.
		const stageRow = dialog.locator('.stage-row').first()
		const won = stageRow
			.locator('.stage-flags .checkbox-radio-switch')
			.filter({ hasText: 'Won' })
		await expect(won.locator('input')).toBeDisabled()

		// Every stage closed is refused.
		await stageRow
			.locator('.stage-flags .checkbox-radio-switch')
			.filter({ hasText: 'Closed' })
			.locator('label, .checkbox-radio-switch__content')
			.first()
			.click()
		await expect(
			dialog.getByText('Pipeline must have at least one non-closed stage'),
		).toBeVisible()
		await expect(create).toBeDisabled()
		await expect(won.locator('input')).toBeEnabled()

		await dialog.getByRole('button', { name: 'Cancel' }).click()
		await expect(dialog).toHaveCount(0)
		expect(await pipelinesTitled(`${RUN} refused`)).toHaveLength(0)
	})

	// @e2e pipeline::1-create-a-pipeline-with-title-and-entity-types
	// @e2e pipeline::13-create-a-new-stage
	test('a pipeline made in the settings appears in the list and in the board selector', async ({
		page,
	}) => {
		await openAdmin(page)
		await page.getByRole('button', { name: 'Add pipeline' }).click()
		const dialog = page.getByRole('dialog').filter({ hasText: 'New pipeline' })
		await dialog.getByLabel('Title', { exact: true }).fill(`${RUN} created`)
		await dialog.getByLabel('Description').fill('For large government deals')
		for (const [index, name] of ['First', 'Second'].entries()) {
			await dialog.getByRole('button', { name: 'Add stage' }).click()
			await dialog.getByLabel('Stage name').nth(index).fill(name)
		}
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toHaveCount(0, { timeout: 20_000 })
		await expect(adminCard(page, `${RUN} created`)).toBeVisible({
			timeout: 20_000,
		})
		await expect(
			adminCard(page, `${RUN} created`).locator('.pipeline-meta'),
		).toContainText('First')

		const ids = await pipelinesTitled(`${RUN} created`)
		expect(ids).toHaveLength(1)
		const stored = await (await api.get(`${OR}/pipeline/${ids[0]}`)).json()
		expect(stored.description).toBe('For large government deals')
		expect((stored.stages ?? []).map((s: { name: string }) => s.name)).toEqual([
			'First',
			'Second',
		])

		await gotoAppRoute(page, '/pipeline')
		const select = page.getByTestId('pipeline-select').locator('select')
		await expect(
			select.locator('option', { hasText: `${RUN} created` }),
		).toHaveCount(1, { timeout: 30_000 })
		await select.selectOption(ids[0])
		await expect(column(page, 'First')).toBeVisible()
		await expect(column(page, 'Second')).toBeVisible()
	})

	// @e2e pipeline::3-edit-pipeline-title-and-description
	test('renaming a pipeline shows the new title in the settings and the board selector', async ({
		page,
	}) => {
		await openAdmin(page)
		await adminCard(page, `${RUN} created`)
			.getByRole('button', { name: `Edit pipeline ${RUN} created` })
			.click()
		const dialog = page.getByRole('dialog').filter({ hasText: 'Edit pipeline' })
		await expect(dialog).toBeVisible()
		await expect(dialog.getByLabel('Title', { exact: true })).toHaveValue(
			`${RUN} created`,
		)
		await dialog.getByLabel('Title', { exact: true }).fill(`${RUN} created (Q2)`)
		await dialog.getByLabel('Description').fill('Updated for Q2')
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toHaveCount(0, { timeout: 20_000 })
		await expect(adminCard(page, `${RUN} created (Q2)`)).toBeVisible({
			timeout: 20_000,
		})

		const ids = await pipelinesTitled(`${RUN} created (Q2)`)
		expect(ids).toHaveLength(1)
		expect(
			(await (await api.get(`${OR}/pipeline/${ids[0]}`)).json()).description,
		).toBe('Updated for Q2')

		await gotoAppRoute(page, '/pipeline')
		const select = page.getByTestId('pipeline-select').locator('select')
		await expect(
			select.locator('option', { hasText: `${RUN} created (Q2)` }),
		).toHaveCount(1, { timeout: 30_000 })
		await expect(
			select.locator('option', { hasText: new RegExp(`^${RUN} created$`) }),
		).toHaveCount(0)
	})

	// @e2e pipeline::2-create-a-mixed-entity-pipeline
	test('a pipeline mapped for leads and requests lists both kinds and keeps both mappings', async ({
		page,
	}) => {
		const title = `${RUN} mixed`
		await openAdmin(page)
		await page.getByRole('button', { name: 'Add pipeline' }).click()
		const dialog = page.getByRole('dialog').filter({ hasText: 'New pipeline' })
		await dialog.getByLabel('Title', { exact: true }).fill(title)
		await dialog.getByRole('button', { name: 'Add stage' }).click()
		await dialog.getByLabel('Stage name').fill('Open')
		for (const [index, [schema, column]] of [
			['lead', 'stage'],
			['request', 'status'],
		].entries()) {
			await dialog.getByRole('button', { name: 'Add mapping' }).click()
			await dialog.getByLabel('Schema slug').nth(index).fill(schema)
			await dialog.getByLabel('Column property').nth(index).fill(column)
		}
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toHaveCount(0, { timeout: 20_000 })

		const card = adminCard(page, title)
		await expect(card).toBeVisible({ timeout: 20_000 })
		await expect(card.locator('.entity-type-badge')).toHaveText('lead, request')

		const ids = await pipelinesTitled(title)
		expect(ids).toHaveLength(1)
		pipelines.add(ids[0])
		const stored = await (await api.get(`${OR}/pipeline/${ids[0]}`)).json()
		expect(
			(stored.propertyMappings ?? []).map(
				(m: { schemaSlug: string }) => m.schemaSlug,
			),
		).toEqual(['lead', 'request'])

		await gotoAppRoute(page, '/pipeline')
		await expect(
			page
				.getByTestId('pipeline-select')
				.locator('select')
				.locator('option', { hasText: title }),
		).toHaveCount(1, { timeout: 30_000 })
	})

	// @e2e pipeline::54-admin-deletes-last-non-closed-stage
	test('removing the last open stage is refused and the stored pipeline keeps it', async ({
		page,
	}) => {
		const title = `${RUN} last open`
		const id = await seedPipeline(title, [
			{ name: 'Active', order: 0, probability: 10 },
			{ name: 'Finished', order: 1, isClosed: true, isWon: true },
		])
		await openAdmin(page)
		await adminCard(page, title)
			.getByRole('button', { name: `Edit pipeline ${title}` })
			.click()
		const dialog = page.getByRole('dialog').filter({ hasText: 'Edit pipeline' })
		await expect(dialog).toBeVisible()
		await expect(dialog.getByLabel('Stage name')).toHaveCount(2)
		await dialog.getByRole('button', { name: 'Remove stage Active' }).click()
		await expect(dialog.getByLabel('Stage name')).toHaveCount(1)
		await expect(
			dialog.getByText('Pipeline must have at least one non-closed stage'),
		).toBeVisible()
		await expect(dialog.getByRole('button', { name: 'Save' })).toBeDisabled()
		await dialog.getByRole('button', { name: 'Cancel' }).click()
		await expect(dialog).toHaveCount(0)

		const stored = await (await api.get(`${OR}/pipeline/${id}`)).json()
		expect((stored.stages ?? []).map((st: { name: string }) => st.name)).toEqual(
			['Active', 'Finished'],
		)
	})

	// @e2e pipeline::57-set-default-pipeline
	test('making another pipeline the default moves the star and clears the old default', async ({
		page,
	}) => {
		const before = await api.get(`${OR}/pipeline?_limit=200`)
		const previous = ((await before.json()).results ?? [])
			.filter((p: Record<string, unknown>) => p.isDefault === true)
			.map((p: Record<string, unknown>) => idOf(p))
		const makeDefault = async (title: string): Promise<void> => {
			await adminCard(page, title)
				.getByRole('button', { name: `Edit pipeline ${title}` })
				.click()
			const dialog = page
				.getByRole('dialog')
				.filter({ hasText: 'Edit pipeline' })
			await expect(dialog).toBeVisible()
			await dialog.getByText('Default pipeline', { exact: true }).click()
			await dialog.getByRole('button', { name: 'Save' }).click()
			await expect(dialog).toHaveCount(0, { timeout: 20_000 })
		}
		try {
			await openAdmin(page)
			await makeDefault(BOARD_TITLE)
			await expect(
				adminCard(page, BOARD_TITLE).locator('.default-star'),
			).toBeVisible({ timeout: 20_000 })
			await makeDefault(OTHER_TITLE)
			await expect(
				adminCard(page, OTHER_TITLE).locator('.default-star'),
			).toBeVisible({ timeout: 20_000 })
			await expect(
				adminCard(page, BOARD_TITLE).locator('.default-star'),
			).toHaveCount(0, { timeout: 20_000 })
			await expect(page.locator('.pipeline-list .default-star')).toHaveCount(1)

			await expect
				.poll(
					async () =>
						(await (await api.get(`${OR}/pipeline/${otherId}`)).json())
							.isDefault,
				)
				.toBe(true)
			expect(
				(await (await api.get(`${OR}/pipeline/${boardId}`)).json())
					.isDefault,
			).toBeFalsy()
		} finally {
			// Hand the default back so the run leaves the install as it found it.
			for (const id of previous) {
				const stored = await (await api.get(`${OR}/pipeline/${id}`)).json()
				await api.put(`${OR}/pipeline/${id}`, {
					data: { ...stored, isDefault: true },
				})
			}
			for (const id of [boardId, otherId]) {
				if (previous.includes(id)) continue
				const stored = await (await api.get(`${OR}/pipeline/${id}`)).json()
				await api.put(`${OR}/pipeline/${id}`, {
					data: { ...stored, isDefault: false },
				})
			}
		}
	})

	// @e2e pipeline::5-delete-a-pipeline-with-no-items
	test('deleting a pipeline without items, after confirming, removes it everywhere', async ({
		page,
	}) => {
		await openAdmin(page)
		const title = `${RUN} created (Q2)`
		await adminCard(page, title)
			.getByRole('button', { name: `Delete pipeline ${title}` })
			.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Delete pipeline' })
		await expect(dialog).toContainText(
			`Are you sure you want to delete "${title}"?`,
		)
		await expect(dialog).toContainText(
			'This pipeline has 2 stages. All stage configuration will be lost.',
		)
		await expect(dialog).not.toContainText('on this pipeline')
		await dialog.getByRole('button', { name: 'Delete' }).click()
		await expect(adminCard(page, title)).toHaveCount(0, { timeout: 20_000 })
		await expect.poll(() => pipelinesTitled(title)).toHaveLength(0)

		await gotoAppRoute(page, '/pipeline')
		const select = page.getByTestId('pipeline-select').locator('select')
		await expect(select.locator('option', { hasText: BOARD_TITLE })).toHaveCount(
			1,
			{ timeout: 30_000 },
		)
		await expect(select.locator('option', { hasText: title })).toHaveCount(0)
	})

	// @e2e pipeline::6-delete-a-pipeline-with-active-items
	test('deleting a pipeline with items warns how many leads are on it and keeps the leads', async ({
		page,
	}) => {
		await openAdmin(page)
		await adminCard(page, OTHER_TITLE)
			.getByRole('button', { name: `Delete pipeline ${OTHER_TITLE}` })
			.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Delete pipeline' })
		await expect(dialog).toContainText(
			'1 lead or request is on this pipeline. It will be removed from the pipeline but not deleted.',
		)
		await dialog.getByRole('button', { name: 'Delete' }).click()
		await expect(adminCard(page, OTHER_TITLE)).toHaveCount(0, {
			timeout: 20_000,
		})
		const lead = await api.get(`${OR}/lead/${leads[leads.length - 1]}`)
		expect(
			lead.ok(),
			'the lead on the deleted pipeline still exists',
		).toBeTruthy()
		pipelines.delete(otherId)
	})
})
