/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pipeline board: a column header carries the summed value of its leads, and a lead moved to a
 * stage without a probability keeps its own probability.
 *
 * @e2e pipeline::49-revenue-per-stage-column
 * @e2e pipeline::44-stage-without-probability-does-not-override
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2epc${Date.now().toString(36)}`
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
	extra: Record<string, unknown> = {},
): Promise<string> {
	const response = await api.post(`${OR}/lead`, {
		data: {
			title: `${RUN} ${title}`,
			pipeline,
			stage,
			status: 'open',
			priority: 'normal',
			value: 1000,
			...extra,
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

test.describe('pipeline board values', () => {
	test.describe.configure({ timeout: 150_000 })

	test('a column header shows the summed value of its leads, per column', async ({
		page,
	}) => {
		const id = await seedPipeline('totals', [
			{ name: 'Qualified', order: 0, probability: 40 },
			{ name: 'Proposal', order: 1, probability: 60 },
			{ name: 'Won', order: 2, probability: 100, isClosed: true, isWon: true },
		])
		for (const [index, value] of [20000, 18000, 15000].entries()) {
			await seedLead(`q${index}`, id, 'Qualified', { value })
		}
		await seedLead('p0', id, 'Proposal', { value: 7500 })
		await seedLead('w0', id, 'Won', { value: 50000 })

		await openBoard(page, id)
		const total = (stage: string): Locator =>
			column(page, stage).locator('.column-value')
		await expect(
			column(page, 'Qualified').getByTestId('column-count'),
		).toHaveText(/3/, { timeout: 20_000 })
		await expect(total('Qualified')).toHaveText('53,000')
		await expect(total('Proposal')).toHaveText('7,500')
	})

	test('moving a lead to a stage without a probability leaves its probability alone', async ({
		page,
	}) => {
		const id = await seedPipeline('keepprob', [
			{ name: 'Fresh', order: 0, probability: 20 },
			{ name: 'Custom Review', order: 1 },
			{ name: 'Won', order: 2, probability: 100, isClosed: true, isWon: true },
		])
		const lead = await seedLead('keep card', id, 'Fresh', { probability: 60 })
		const title = `${RUN} keep card`

		await openBoard(page, id)
		const card = page.locator('.pipeline-card', { hasText: title })
		await expect(
			column(page, 'Fresh').locator('.pipeline-card', { hasText: title }),
		).toHaveCount(1, { timeout: 20_000 })
		await card.getByRole('button', { name: 'Card actions' }).click()
		await page.getByRole('menuitem', { name: 'Move to stage' }).click()
		const picker = page.getByRole('dialog').filter({ hasText: 'Move to stage' })
		await picker
			.getByRole('button', { name: 'Custom Review', exact: true })
			.click()

		await expect(
			column(page, 'Custom Review').locator('.pipeline-card', {
				hasText: title,
			}),
		).toHaveCount(1, { timeout: 20_000 })
		await expect
			.poll(async () => (await read('lead', lead)).stage, { timeout: 20_000 })
			.toBe('Custom Review')
		expect((await read('lead', lead)).probability).toBe(60)
	})
})
