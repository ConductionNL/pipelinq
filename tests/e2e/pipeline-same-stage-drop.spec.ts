/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Dropping a card back into the stage it came from changes nothing: no
 * stage-change save goes out and the stored lead keeps its stage and its
 * last-modified time. A drop into another stage does save, so the silence
 * is the board's, not a test that never listens.
 *
 * @e2e pipeline::53-drag-to-same-stage-duplicate-event-prevention
 *
 * @spec openspec/specs/pipeline/spec.md
 */

import type { APIRequestContext, Locator, Page, Request } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2essd${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
let pipelineId = ''
const leadIds: string[] = []

/**
 * The id an OpenRegister answer carries.
 *
 * @param body The answer.
 * @return The id.
 */
function idOf(body: Record<string, unknown>): string {
	const self = body['@self'] as { id?: string } | undefined
	return String(body.id ?? self?.id ?? body.uuid)
}

/**
 * Read a stored lead.
 *
 * @param id The lead.
 * @return Its stored stage and last-modified stamp.
 */
async function stored(id: string): Promise<{ stage: string; updated: string }> {
	const body = await (await api.get(`${OR}/lead/${id}`)).json()
	const self = (body['@self'] ?? {}) as { updated?: string }
	return { stage: String(body.stage ?? ''), updated: String(self.updated ?? '') }
}

/**
 * A board column.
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
 * Drag a card with real mouse steps (the columns are SortableJS lists).
 *
 * @param page The page.
 * @param card The card.
 * @param target The column to drop on.
 * @param y Where in the column body to release, from its top.
 */
async function drag(
	page: Page,
	card: Locator,
	target: Locator,
	y: number,
): Promise<void> {
	const from = await card.boundingBox()
	const to = await target.locator('.kanban-column__body').boundingBox()
	expect(from && to, 'card and column are on screen').toBeTruthy()
	if (!from || !to) {
		return
	}
	await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2)
	await page.mouse.down()
	await page.mouse.move(
		from.x + from.width / 2 + 10,
		from.y + from.height / 2 + 10,
		{ steps: 5 },
	)
	await page.mouse.move(to.x + to.width / 2, to.y + y, { steps: 20 })
	await page.mouse.move(to.x + to.width / 2, to.y + y + 5, { steps: 5 })
	await page.mouse.up()
}

/**
 * Whether a request writes a lead.
 *
 * @param req The request.
 * @return True for a write to a lead object.
 */
function leadWrite(req: Request): boolean {
	return (
		['PUT', 'PATCH', 'POST'].includes(req.method())
		&& req.url().includes('/objects/pipelinq/lead')
	)
}

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: ADMIN,
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	const made = await api.post(`${OR}/pipeline`, {
		data: {
			title: `${RUN} board`,
			totalsLabel: 'EUR',
			propertyMappings: [
				{
					schemaSlug: 'lead',
					columnProperty: 'stage',
					totalsProperty: 'value',
				},
			],
			stages: [
				{ name: 'Qualified', order: 0, probability: 40 },
				{ name: 'Proposal', order: 1, probability: 60 },
				{
					name: 'Won',
					order: 2,
					probability: 100,
					isClosed: true,
					isWon: true,
				},
			],
		},
	})
	expect(made.ok(), `seeding the pipeline: ${made.status()}`).toBeTruthy()
	pipelineId = idOf(await made.json())
	for (const [title, stage] of [
		['first', 'Qualified'],
		['second', 'Qualified'],
	]) {
		const lead = await api.post(`${OR}/lead`, {
			data: {
				title: `${RUN} ${title}`,
				pipeline: pipelineId,
				stage,
				status: 'open',
				priority: 'normal',
				value: 1000,
			},
		})
		expect(lead.ok(), `seeding a lead: ${lead.status()}`).toBeTruthy()
		leadIds.push(idOf(await lead.json()))
	}
})

test.afterAll(async () => {
	for (const id of leadIds) {
		await api.delete(`${OR}/lead/${id}`).catch(() => undefined)
	}
	if (pipelineId) {
		await api.delete(`${OR}/pipeline/${pipelineId}`).catch(() => undefined)
	}
	await api.dispose()
})

test.describe('dropping a card on its own stage', () => {
	test.describe.configure({ timeout: 120_000 })

	async function openBoard(page: Page): Promise<void> {
		await gotoAppRoute(page, '/pipeline')
		const select = page.getByTestId('pipeline-select').locator('select')
		await expect(select).toBeVisible({ timeout: 30_000 })
		await select.selectOption(pipelineId)
		await expect(
			column(page, 'Qualified').locator('.pipeline-card'),
		).toHaveCount(2, { timeout: 30_000 })
	}

	test('sends no save and leaves the stored lead untouched, while a drop on another stage does save', async ({
		page,
	}) => {
		await openBoard(page)
		const before = await stored(leadIds[0])
		expect(before.stage).toBe('Qualified')

		const writes: string[] = []
		page.on('request', (req) => {
			if (leadWrite(req)) {
				writes.push(`${req.method()} ${req.url()}`)
			}
		})

		const qualified = column(page, 'Qualified')
		const card = qualified.locator('.pipeline-card', { hasText: `${RUN} first` })
		await expect(card).toBeVisible()
		// Release below the other card of the same column: the card is dropped in its own stage.
		const other = await qualified
			.locator('.pipeline-card', { hasText: `${RUN} second` })
			.boundingBox()
		expect(other, 'the other card is on screen').toBeTruthy()
		await drag(
			page,
			card,
			qualified,
			(other?.y ?? 0)
				+ (other?.height ?? 0)
				- (await qualified.locator('.kanban-column__body').boundingBox())!.y,
		)
		await page.waitForTimeout(2500)

		expect(writes, 'a drop on the same stage must not send a save').toEqual([])
		await expect(qualified.locator('.pipeline-card')).toHaveCount(2)
		await expect(qualified.getByTestId('column-count')).toHaveText('2')
		const after = await stored(leadIds[0])
		expect(after).toEqual(before)

		// The same drag towards Proposal is saved: the listener above would have heard it.
		// A busy SQLite can refuse one save and the board then puts the card back, so a
		// refused attempt is repeated.
		let moved = false
		for (let attempt = 0; attempt < 3 && !moved; attempt++) {
			const source = column(page, 'Qualified').locator('.pipeline-card', {
				hasText: `${RUN} first`,
			})
			await expect(source).toBeVisible({ timeout: 20_000 })
			await drag(page, source, column(page, 'Proposal'), 60)
			await expect
				.poll(() => writes.length, { timeout: 20_000 })
				.toBeGreaterThan(attempt)
			await page.waitForTimeout(1500)
			moved = (await stored(leadIds[0])).stage === 'Proposal'
		}
		expect(moved, 'the drop on another stage is stored').toBeTruthy()
		await expect(
			column(page, 'Proposal').locator('.pipeline-card', {
				hasText: `${RUN} first`,
			}),
		).toBeVisible()
	})
})
