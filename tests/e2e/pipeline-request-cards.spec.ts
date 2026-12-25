/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A request on a mixed pipeline: the board card shows its title and owner and
 * no value or chance line, the list view tells it from a lead by its REQU
 * badge and shows its priority, and dragging it to another column writes the
 * new status.
 *
 *   @e2e pipeline::kanban-card-display-request-card
 *   @e2e pipeline::drag-and-drop-request-between-stages
 *
 * The board look of the card carries no type badge or priority mark (those are
 * in the list view), so the badge and priority assertions run on the list.
 *
 * @spec openspec/specs/pipeline/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2erc${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
let pipelineId = ''
let requestId = ''
let leadId = ''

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
 * Open the board on the seeded pipeline.
 *
 * @param page The page.
 */
async function openBoard(page: Page): Promise<void> {
	await gotoAppRoute(page, '/pipeline')
	const select = page.getByTestId('pipeline-select').locator('select')
	await expect(select).toBeVisible({ timeout: 30_000 })
	await select.selectOption(pipelineId)
}

/**
 * Drag a card with real mouse steps (the columns are SortableJS lists).
 *
 * @param page The page.
 * @param card The card.
 * @param target The column to drop on.
 */
async function drag(page: Page, card: Locator, target: Locator): Promise<void> {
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
	await page.mouse.move(to.x + to.width / 2, to.y + 40, { steps: 20 })
	await page.mouse.move(to.x + to.width / 2, to.y + 50, { steps: 5 })
	await page.mouse.up()
}

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: ADMIN,
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	const pipeline = await api.post(`${OR}/pipeline`, {
		data: {
			title: `${RUN} mixed`,
			totalsLabel: 'EUR',
			propertyMappings: [
				{
					schemaSlug: 'lead',
					columnProperty: 'stage',
					totalsProperty: 'value',
				},
				{ schemaSlug: 'request', columnProperty: 'status' },
			],
			stages: [
				{ name: 'new', order: 0 },
				{ name: 'in_progress', order: 1 },
				{ name: 'closed', order: 2, isClosed: true, isWon: true },
			],
		},
	})
	expect(pipeline.ok(), `seeding the pipeline: ${pipeline.status()}`).toBeTruthy()
	pipelineId = idOf(await pipeline.json())
	const req = await api.post(`${OR}/ticket`, {
		data: {
			title: `${RUN} IT support request`,
			ticketType: 'request',
			pipeline: pipelineId,
			status: 'new',
			priority: 'urgent',
			assignee: ADMIN.username,
		},
	})
	expect(req.ok(), `seeding the request: ${req.status()}`).toBeTruthy()
	requestId = idOf(await req.json())
	const lead = await api.post(`${OR}/lead`, {
		data: {
			title: `${RUN} a lead`,
			pipeline: pipelineId,
			stage: 'new',
			status: 'open',
			priority: 'normal',
			value: 9000,
		},
	})
	expect(lead.ok(), `seeding the lead: ${lead.status()}`).toBeTruthy()
	leadId = idOf(await lead.json())
})

test.afterAll(async () => {
	test.setTimeout(120_000)
	await api.delete(`${OR}/ticket/${requestId}`).catch(() => undefined)
	await api.delete(`${OR}/lead/${leadId}`).catch(() => undefined)
	await api.delete(`${OR}/pipeline/${pipelineId}`).catch(() => undefined)
	await api.dispose()
})

test.describe('a request on a mixed pipeline', () => {
	test.describe.configure({ mode: 'serial', timeout: 150_000 })

	// @e2e pipeline::kanban-card-display-request-card
	test('the board card shows title and owner but no value, and the list marks it as a request', async ({
		page,
	}) => {
		await openBoard(page)
		const col = column(page, 'new')
		const card = col.locator('.pipeline-card', {
			hasText: `${RUN} IT support request`,
		})
		await expect(card).toBeVisible({ timeout: 30_000 })
		await expect(card.locator('.pipeline-card__title')).toHaveText(
			`${RUN} IT support request`,
		)
		await expect(card.getByTestId('pipeline-card-owner')).toHaveText('A')
		// A request has no value: no value line on its card, while the lead's has one.
		await expect(card.locator('.pipeline-card__value')).toHaveCount(0)
		await expect(
			col
				.locator('.pipeline-card', { hasText: `${RUN} a lead` })
				.locator('.pipeline-card__value'),
		).toHaveCount(1)

		await page
			.getByRole('button', { name: /^(Table|Tabel)$/ })
			.first()
			.click()
		const rows = page.locator('.pipeline-board__list table tr.list-row')
		const reqRow = rows.filter({ hasText: `${RUN} IT support request` })
		const leadRow = rows.filter({ hasText: `${RUN} a lead` })
		await expect(reqRow).toHaveCount(1, { timeout: 20_000 })
		await expect(reqRow.locator('.entity-badge')).toHaveText('REQU')
		await expect(reqRow.locator('.entity-badge')).toHaveClass(/badge--request/)
		await expect(leadRow.locator('.entity-badge')).toHaveText('LEAD')
		await expect(leadRow.locator('.entity-badge')).toHaveClass(/badge--lead/)
		await expect(reqRow).toContainText(/urgent/i)
		await expect(reqRow).toContainText(ADMIN.username)
	})

	// @e2e pipeline::drag-and-drop-request-between-stages
	test('dragging a request to another column writes its new status', async ({
		page,
	}) => {
		await openBoard(page)
		const card = column(page, 'new').locator('.pipeline-card', {
			hasText: `${RUN} IT support request`,
		})
		await expect(card).toBeVisible({ timeout: 30_000 })
		await drag(page, card, column(page, 'in_progress'))
		await expect(
			column(page, 'in_progress').locator('.pipeline-card', {
				hasText: `${RUN} IT support request`,
			}),
		).toHaveCount(1, { timeout: 20_000 })
		await expect(
			column(page, 'new').locator('.pipeline-card', {
				hasText: `${RUN} IT support request`,
			}),
		).toHaveCount(0)
		await expect
			.poll(
				async () =>
					(await (await api.get(`${OR}/ticket/${requestId}`)).json())
						.status,
				{ timeout: 20_000 },
			)
			.toBe('in_progress')
	})
})
