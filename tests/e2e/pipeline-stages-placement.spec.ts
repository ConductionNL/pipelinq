/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pipelines in the browser, second part: editing, reordering and removing
 * stages on the admin settings page and seeing the board follow (a stage that
 * holds items asks first and moves them); putting a lead on a pipeline and
 * stage from the New lead form, and moving it to another pipeline from its
 * edit form; the pipeline dropdown naming each board's entity types; and the
 * quick actions on a board card, which change the card in place without
 * opening the lead and take the stage's probability.
 *
 * Every pipeline and lead is seeded through OpenRegister's object API with a
 * run tag in its title, and removed afterwards.
 *
 * @spec openspec/specs/pipeline/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2eps${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

type Stage = {
	name: string
	order: number
	probability?: number | null
	color?: string | null
	isClosed?: boolean
	isWon?: boolean
}

let api: APIRequestContext
const leads = new Set<string>()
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
 * Seed a lead pipeline.
 *
 * @param title Its title (the run tag is added).
 * @param stages Its stages.
 * @return Its id.
 */
async function seedPipeline(title: string, stages: Stage[]): Promise<string> {
	const response = await api.post(`${OR}/pipeline`, {
		data: {
			title: `${RUN} ${title}`,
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
 * Seed a lead.
 *
 * @param title Its title (the run tag is added).
 * @param pipeline The pipeline it is on.
 * @param stage Its stage.
 * @return Its id.
 */
async function seedLead(
	title: string,
	pipeline: string,
	stage: string,
): Promise<string> {
	const response = await api.post(`${OR}/lead`, {
		data: {
			title: `${RUN} ${title}`,
			pipeline,
			stage,
			status: 'open',
			priority: 'normal',
			value: 1000,
		},
	})
	expect(
		response.ok(),
		`seeding a lead: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const id = idOf(await response.json())
	leads.add(id)
	return id
}

/**
 * Read an object back.
 *
 * @param type The schema slug.
 * @param id The object.
 * @return The stored object.
 */
async function read(type: string, id: string): Promise<Record<string, unknown>> {
	const response = await api.get(`${OR}/${type}/${id}`)
	expect(response.ok(), `reading ${type} ${id}: ${response.status()}`).toBeTruthy()
	return response.json()
}

/**
 * The stored stages of a pipeline, in order, as name/order pairs.
 *
 * @param id The pipeline.
 * @return The stages.
 */
async function storedStages(id: string): Promise<Stage[]> {
	const stages = ((await read('pipeline', id)).stages ?? []) as Stage[]
	return [...stages].sort((a, b) => a.order - b.order)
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
		leads.add(idOf(lead))
	}
	return lead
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
async function openBoard(page: Page, id: string): Promise<void> {
	await gotoAppRoute(page, '/pipeline')
	const select = page.getByTestId('pipeline-select').locator('select')
	await expect(select).toBeVisible({ timeout: 30_000 })
	await expect(select.locator(`option[value="${id}"]`)).toHaveCount(1, {
		timeout: 30_000,
	})
	await select.selectOption(id)
	await expect(page.locator('.kanban-column').first()).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * The open column titles on the board, left to right.
 *
 * @param page The page.
 * @return The titles.
 */
async function columnTitles(page: Page): Promise<string[]> {
	return (await page.locator('.kanban-column .column-title').allInnerTexts()).map(
		(t) => t.trim(),
	)
}

/**
 * Open the edit dialog of a pipeline on the admin settings page.
 *
 * @param page The page.
 * @param title The pipeline's title (with the run tag).
 * @return The dialog.
 */
async function editPipeline(page: Page, title: string): Promise<Locator> {
	await page.goto('/settings/admin/pipelinq')
	const card = page
		.locator('.pipeline-list .pipeline-card')
		.filter({ has: page.locator('strong', { hasText: title }) })
	await expect(card).toBeVisible({ timeout: 45_000 })
	await card.getByRole('button', { name: `Edit pipeline ${title}` }).click()
	const dialog = page.getByRole('dialog').filter({ hasText: 'Edit pipeline' })
	await expect(dialog).toBeVisible()
	return dialog
}

/**
 * The row of a stage in the pipeline dialog.
 *
 * @param dialog The dialog.
 * @param name The stage name.
 * @return The row.
 */
async function stageRow(dialog: Locator, name: string): Promise<Locator> {
	const rows = dialog.locator('.stage-row')
	const count = await rows.count()
	for (let i = 0; i < count; i++) {
		if ((await rows.nth(i).getByLabel('Stage name').inputValue()) === name) {
			return rows.nth(i)
		}
	}
	throw new Error(`no stage row named ${name}`)
}

/**
 * Save the pipeline dialog.
 *
 * @param dialog The dialog.
 */
async function save(dialog: Locator): Promise<void> {
	await dialog.getByRole('button', { name: 'Save' }).click()
	await expect(dialog).toHaveCount(0, { timeout: 20_000 })
}

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: ADMIN,
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	for (const id of leads) {
		await api.delete(`${OR}/lead/${id}`).catch(() => undefined)
	}
	for (const id of pipelines) {
		await api.delete(`${OR}/pipeline/${id}`).catch(() => undefined)
	}
	await api.dispose()
})

test.describe('stages on the settings page', () => {
	test.describe.configure({ timeout: 150_000 })

	/*
	 * @e2e pipeline::14-edit-stage-properties
	 */
	test('a stage given a new probability and colour is stored and the board column shows both', async ({
		page,
	}) => {
		const id = await seedPipeline('colour', [
			{ name: 'Contacted', order: 0, probability: 20 },
			{ name: 'Qualified', order: 1, probability: 40, color: null },
			{ name: 'Won', order: 2, probability: 100, isClosed: true, isWon: true },
		])
		const dialog = await editPipeline(page, `${RUN} colour`)
		const row = await stageRow(dialog, 'Qualified')
		await expect(row.getByLabel('Probability %')).toHaveValue('40')
		await row.getByLabel('Probability %').fill('50')
		await row.locator('input[type="color"]').fill('#f59e0b')
		await save(dialog)

		await expect
			.poll(
				async () => {
					const qualified = (await storedStages(id)).find(
						(s) => s.name === 'Qualified',
					)
					return [
						qualified?.probability,
						String(qualified?.color ?? '').toLowerCase(),
					]
				},
				{ timeout: 20_000 },
			)
			.toEqual([50, '#f59e0b'])

		await openBoard(page, id)
		const header = column(page, 'Qualified').locator('.kanban-column__header')
		await expect(header).toHaveCSS('border-top-color', 'rgb(245, 158, 11)')
		// The other stage kept the theme colour.
		await expect(
			column(page, 'Contacted').locator('.kanban-column__header'),
		).not.toHaveCSS('border-top-color', 'rgb(245, 158, 11)')
	})

	/*
	 * @e2e pipeline::15-reorder-stages-via-drag-and-drop
	 */
	test('dragging a stage to another place renumbers the stages and the board takes the new column order', async ({
		page,
	}) => {
		const id = await seedPipeline('reorder', [
			{ name: 'New', order: 0, probability: 10 },
			{ name: 'Contacted', order: 1, probability: 20 },
			{ name: 'Qualified', order: 2, probability: 40 },
			{ name: 'Proposal', order: 3, probability: 60 },
			{ name: 'Won', order: 4, probability: 100, isClosed: true, isWon: true },
		])
		const dialog = await editPipeline(page, `${RUN} reorder`)
		const proposal = (await stageRow(dialog, 'Proposal')).locator('.drag-handle')
		const qualified = (await stageRow(dialog, 'Qualified')).locator(
			'.drag-handle',
		)
		await proposal.dragTo(qualified)
		const names = async (): Promise<string[]> => {
			const rows = dialog.locator('.stage-row')
			const out: string[] = []
			for (let i = 0; i < (await rows.count()); i++) {
				out.push(await rows.nth(i).getByLabel('Stage name').inputValue())
			}
			return out
		}
		await expect
			.poll(names, { timeout: 10_000 })
			.toEqual(['New', 'Contacted', 'Proposal', 'Qualified', 'Won'])
		await expect(dialog.locator('.stage-row .order-number')).toHaveText([
			'0',
			'1',
			'2',
			'3',
			'4',
		])
		await save(dialog)

		await expect
			.poll(
				async () =>
					(await storedStages(id)).map((s) => `${s.order}:${s.name}`),
				{ timeout: 20_000 },
			)
			.toEqual(['0:New', '1:Contacted', '2:Proposal', '3:Qualified', '4:Won'])
		await openBoard(page, id)
		await expect
			.poll(() => columnTitles(page))
			.toEqual(['New', 'Contacted', 'Proposal', 'Qualified'])
	})

	/*
	 * @e2e pipeline::18-delete-a-stage-with-no-items
	 */
	test('removing an empty stage drops it and leaves the stage orders without a gap', async ({
		page,
	}) => {
		const id = await seedPipeline('remove', [
			{ name: 'New', order: 0, probability: 10 },
			{ name: 'Demo', order: 1, probability: 30 },
			{ name: 'Proposal', order: 2, probability: 60 },
			{ name: 'Won', order: 3, probability: 100, isClosed: true, isWon: true },
		])
		const dialog = await editPipeline(page, `${RUN} remove`)
		await dialog.getByRole('button', { name: 'Remove stage Demo' }).click()
		await expect(dialog.locator('.stage-row')).toHaveCount(3)
		await expect(dialog.locator('.stage-row .order-number')).toHaveText([
			'0',
			'1',
			'2',
		])
		await save(dialog)

		await expect
			.poll(
				async () =>
					(await storedStages(id)).map((s) => `${s.order}:${s.name}`),
				{ timeout: 20_000 },
			)
			.toEqual(['0:New', '1:Proposal', '2:Won'])
		await openBoard(page, id)
		await expect.poll(() => columnTitles(page)).toEqual(['New', 'Proposal'])
		await expect(column(page, 'Demo')).toHaveCount(0)
	})

	/*
	 * @e2e pipeline::19-delete-a-stage-with-items
	 */
	test('removing a stage that holds a lead warns, and on confirmation the lead moves to the previous stage', async ({
		page,
	}) => {
		const id = await seedPipeline('remove-items', [
			{ name: 'Contacted', order: 0, probability: 20 },
			{ name: 'Qualified', order: 1, probability: 40 },
			{ name: 'Won', order: 2, probability: 100, isClosed: true, isWon: true },
		])
		const lead = await seedLead('stage removal', id, 'Qualified')
		const dialog = await editPipeline(page, `${RUN} remove-items`)
		await dialog.getByRole('button', { name: 'Remove stage Qualified' }).click()
		const warning = dialog.getByTestId('pipeline-stage-removal-warning')
		await expect(warning).toContainText(
			'This stage has 1 item. It will be moved to the previous stage (Contacted).',
			{ timeout: 20_000 },
		)
		await expect(dialog.locator('.stage-row')).toHaveCount(3)
		await dialog.getByTestId('pipeline-stage-removal-confirm').click()
		await expect(dialog.locator('.stage-row')).toHaveCount(2)
		expect((await read('lead', lead)).stage, 'nothing moves before Save').toBe(
			'Qualified',
		)
		await save(dialog)

		await expect
			.poll(
				async () =>
					(await storedStages(id)).map((s) => `${s.order}:${s.name}`),
				{ timeout: 20_000 },
			)
			.toEqual(['0:Contacted', '1:Won'])
		await expect
			.poll(async () => (await read('lead', lead)).stage, { timeout: 20_000 })
			.toBe('Contacted')
		await openBoard(page, id)
		await expect(
			column(page, 'Contacted').locator('.pipeline-card', {
				hasText: `${RUN} stage removal`,
			}),
		).toHaveCount(1, { timeout: 20_000 })
	})

	/*
	 * @e2e pipeline::59-pipeline-dropdown-shows-entity-type-labels
	 */
	test('the pipeline dropdown names each pipeline with the entity types it carries', async ({
		page,
	}) => {
		const leadsOnly = await seedPipeline('labels', [{ name: 'Open', order: 0 }])
		await openBoard(page, leadsOnly)
		await expect(
			page
				.getByTestId('pipeline-select')
				.locator(`option[value="${leadsOnly}"]`),
		).toHaveText(`${RUN} labels (Leads)`)
	})
})

test.describe.serial('a lead on a pipeline', () => {
	test.describe.configure({ timeout: 150_000 })

	let enterprise = ''
	let sales = ''

	test.beforeAll(async () => {
		sales = await seedPipeline('sales', [
			{ name: 'Lead', order: 0, probability: 10 },
			{ name: 'Proposal', order: 1, probability: 60 },
			{ name: 'Won', order: 2, probability: 100, isClosed: true, isWon: true },
		])
		enterprise = await seedPipeline('enterprise', [
			{ name: 'Intake', order: 0, probability: 10 },
			{ name: 'Qualified', order: 1, probability: 40 },
			{ name: 'Won', order: 2, probability: 100, isClosed: true, isWon: true },
		])
	})

	/**
	 * Open the New lead form.
	 *
	 * @param page The page.
	 * @return The dialog.
	 */
	async function openNewLead(page: Page): Promise<Locator> {
		await gotoAppRoute(page, '/leads')
		await page.getByTestId('cn-index-header-button-add').click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.getByTestId('lead-create-save') })
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		return dialog
	}

	/**
	 * Choose an option in one of the form's selects.
	 *
	 * @param page The page.
	 * @param dialog The dialog.
	 * @param name The select's name.
	 * @param option The option.
	 */
	async function choose(
		page: Page,
		dialog: Locator,
		name: string,
		option: string,
	): Promise<void> {
		await dialog.getByRole('combobox', { name }).click()
		await page.getByRole('option', { name: option, exact: true }).first().click()
	}

	/*
	 * @e2e pipeline::39-assign-lead-to-pipeline-on-creation
	 */
	test('a new lead without a chosen pipeline lands on the default lead pipeline, first open stage', async ({
		page,
	}) => {
		const all =
			(
				await (
					await api.get(`${OR}/pipeline`, { params: { _limit: '200' } })
				).json()
			).results ?? []
		// A pipeline applies to leads when it maps the lead schema, names leads
		// in its legacy entityType, or declares no scope at all.
		const forLeads = all.filter((p: Record<string, unknown>) => {
			const slugs = ((p.propertyMappings ?? []) as { schemaSlug?: string }[])
				.map((m) => m?.schemaSlug)
				.filter(Boolean)
			if (slugs.length > 0) {
				return slugs.includes('lead')
			}
			if (p.entityType) {
				return p.entityType === 'lead' || p.entityType === 'both'
			}
			return true
		})
		const fallback =
			forLeads.find((p: Record<string, unknown>) => p.isDefault) ?? forLeads[0]
		expect(fallback, 'the instance has a lead pipeline').toBeTruthy()
		const firstOpen = [...((fallback.stages ?? []) as Stage[])]
			.sort((a, b) => a.order - b.order)
			.find((s) => !s.isClosed)

		const title = `${RUN} default placement`
		const dialog = await openNewLead(page)
		await expect(dialog.getByTestId('lead-form-pipeline')).toContainText(
			String(fallback.title),
		)
		await expect(dialog.getByTestId('lead-form-stage')).toContainText(
			String(firstOpen?.name),
		)
		await dialog.getByLabel('Title').fill(title)
		await dialog.getByTestId('lead-create-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		await expect
			.poll(
				async () => {
					const lead = await findLead(title)
					return [lead?.pipeline, lead?.stage]
				},
				{ timeout: 20_000 },
			)
			.toEqual([idOf(fallback), firstOpen?.name])
	})

	/*
	 * @e2e pipeline::40-assign-lead-to-specific-pipeline-and-stage
	 */
	test('a new lead put on another pipeline and stage is stored there and shows in that board column', async ({
		page,
	}) => {
		const title = `${RUN} enterprise deal`
		const dialog = await openNewLead(page)
		await dialog.getByLabel('Title').fill(title)
		await choose(page, dialog, 'Pipeline', `${RUN} enterprise`)
		// Choosing the pipeline puts the form on its first open stage.
		await expect(dialog.getByTestId('lead-form-stage')).toContainText('Intake')
		await choose(page, dialog, 'Stage', 'Qualified')
		await dialog.getByTestId('lead-create-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		await expect
			.poll(
				async () => {
					const lead = await findLead(title)
					return [lead?.pipeline, lead?.stage]
				},
				{ timeout: 20_000 },
			)
			.toEqual([enterprise, 'Qualified'])

		await openBoard(page, enterprise)
		await expect(
			column(page, 'Qualified').locator('.pipeline-card', { hasText: title }),
		).toHaveCount(1, { timeout: 20_000 })
		await expect(
			column(page, 'Intake').locator('.pipeline-card', { hasText: title }),
		).toHaveCount(0)
	})

	/*
	 * @e2e pipeline::41-move-entity-between-pipelines
	 */
	test("changing a lead's pipeline in its edit form puts it on the first open stage of the new board", async ({
		page,
	}) => {
		const id = await seedLead('TechCorp deal', sales, 'Proposal')
		const title = `${RUN} TechCorp deal`
		await openBoard(page, sales)
		await expect(
			column(page, 'Proposal').locator('.pipeline-card', { hasText: title }),
		).toHaveCount(1, { timeout: 20_000 })

		await gotoAppRoute(page, `/leads/${id}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		await page.getByTestId('cn-detail-page-edit').click()
		const dialog = page.getByRole('dialog').last()
		await choose(page, dialog, 'Pipeline', `${RUN} enterprise`)
		await expect(dialog.locator('.option-list-field')).toContainText('Intake', {
			timeout: 20_000,
		})
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		await expect
			.poll(
				async () => {
					const lead = await read('lead', id)
					return [lead.pipeline, lead.stage, lead.probability]
				},
				{ timeout: 20_000 },
			)
			.toEqual([enterprise, 'Intake', 10])

		await openBoard(page, sales)
		await expect(page.locator('.pipeline-card', { hasText: title })).toHaveCount(
			0,
			{ timeout: 20_000 },
		)
		await openBoard(page, enterprise)
		await expect(
			column(page, 'Intake').locator('.pipeline-card', { hasText: title }),
		).toHaveCount(1, { timeout: 20_000 })
	})
})

test.describe('quick actions on a board card', () => {
	test.describe.configure({ timeout: 150_000 })

	/*
	 * @e2e pipeline::63-quick-stage-change
	 * @e2e pipeline::64-quick-assign
	 * @e2e pipeline::65-actions-dont-navigate
	 * @e2e pipeline::43-auto-populate-probability-on-stage-change
	 */
	test('a card changes stage and assignee from its menu, and the board stays open', async ({
		page,
	}) => {
		const id = await seedPipeline('quick', [
			{ name: 'Fresh', order: 0, probability: 10 },
			{ name: 'Warm', order: 1, probability: 50 },
			{ name: 'Hot', order: 2, probability: 80 },
			{ name: 'Won', order: 3, probability: 100, isClosed: true, isWon: true },
		])
		const lead = await seedLead('quick card', id, 'Fresh')
		const title = `${RUN} quick card`
		const uid = `${RUN}anna`
		const ocs = { 'OCS-APIRequest': 'true' }
		const made = await api.post('/ocs/v2.php/cloud/users', {
			headers: ocs,
			form: { userid: uid, password: `Pw-${RUN}-x9!Long`, displayName: uid },
		})
		expect(made.ok(), `creating user ${uid}: ${made.status()}`).toBeTruthy()
		try {
			await openBoard(page, id)
			const boardUrl = page.url()
			const card = page.locator('.pipeline-card', { hasText: title })
			await expect(
				column(page, 'Fresh').locator('.pipeline-card', { hasText: title }),
			).toHaveCount(1, { timeout: 20_000 })

			// Stage: the picker offers this pipeline's stages only.
			await card.getByRole('button', { name: 'Card actions' }).click()
			await page.getByRole('menuitem', { name: 'Move to stage' }).click()
			const picker = page
				.getByRole('dialog')
				.filter({ hasText: 'Move to stage' })
			for (const stage of ['Fresh', 'Warm', 'Hot', 'Won']) {
				await expect(
					picker.getByRole('button', { name: stage, exact: true }),
				).toBeVisible()
			}
			await expect(picker.getByRole('button')).not.toContainText([
				/^Qualified$/,
			])
			await picker.getByRole('button', { name: 'Hot', exact: true }).click()
			await expect(
				column(page, 'Hot').locator('.pipeline-card', { hasText: title }),
			).toHaveCount(1, { timeout: 20_000 })
			await expect(
				column(page, 'Fresh').locator('.pipeline-card', { hasText: title }),
			).toHaveCount(0)
			await expect(column(page, 'Hot').getByTestId('column-count')).toHaveText(
				'1',
			)
			await expect
				.poll(async () => (await read('lead', lead)).stage, {
					timeout: 20_000,
				})
				.toBe('Hot')
			// The lead takes the stage's probability (pipeline 43).
			expect((await read('lead', lead)).probability).toBe(80)
			expect(page.url(), 'moving a card does not open the lead').toBe(boardUrl)

			// Assignee: the picker offers the instance's users.
			await card.getByRole('button', { name: 'Card actions' }).click()
			await page.getByRole('menuitem', { name: 'Assign' }).click()
			const assign = page
				.getByRole('dialog')
				.filter({ hasText: 'Assign user' })
			await expect(assign).toBeVisible()
			await assign.getByRole('combobox').click()
			await assign.getByRole('combobox').fill(uid)
			await page
				.locator('.vs__dropdown-option', {
					hasText: new RegExp(`^\\s*${uid}\\s*$`),
				})
				.first()
				.click()
			await assign.getByRole('button', { name: 'Assign', exact: true }).click()
			await expect(assign).toHaveCount(0, { timeout: 15_000 })
			await expect(card.getByTestId('pipeline-card-owner')).toHaveAttribute(
				'title',
				uid,
				{ timeout: 15_000 },
			)
			await expect
				.poll(async () => (await read('lead', lead)).assignee, {
					timeout: 20_000,
				})
				.toBe(uid)
			expect(page.url(), 'assigning a card does not open the lead').toBe(
				boardUrl,
			)
			await expect(page.getByTestId('cn-detail-page')).toHaveCount(0)
		} finally {
			await api
				.delete(`/ocs/v2.php/cloud/users/${uid}`, { headers: ocs })
				.catch(() => undefined)
		}
	})
})
