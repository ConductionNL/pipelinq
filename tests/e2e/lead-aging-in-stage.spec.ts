/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A board card says how long its lead has been in the stage, and the count
 * starts again when the lead is moved to another stage. The browser clock is
 * moved forward so a lead made a moment ago reads as one that waited days.
 *
 *   @e2e lead-management::50-display-days-in-current-stage
 *   @e2e lead-management::51-aging-resets-on-stage-change
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2eage${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const DAY = 86_400_000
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
	await page.mouse.move(to.x + to.width / 2, to.y + 60, { steps: 20 })
	await page.mouse.move(to.x + to.width / 2, to.y + 65, { steps: 5 })
	await page.mouse.up()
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
	const lead = await api.post(`${OR}/lead`, {
		data: {
			title: `${RUN} waiting`,
			pipeline: pipelineId,
			stage: 'Qualified',
			status: 'open',
			priority: 'normal',
			value: 1000,
		},
	})
	expect(lead.ok(), `seeding a lead: ${lead.status()}`).toBeTruthy()
	leadIds.push(idOf(await lead.json()))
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

test.describe('how long a lead has been in its stage', () => {
	test.describe.configure({ timeout: 150_000 })

	// @e2e lead-management::50-display-days-in-current-stage
	// @e2e lead-management::51-aging-resets-on-stage-change
	test('shows the days on the card and counts again from a stage change', async ({
		page,
	}) => {
		// Five days on: the lead made just now has been in its stage for five days.
		await page.clock.install({ time: Date.now() + 5 * DAY })
		await gotoAppRoute(page, '/pipeline')
		const select = page.getByTestId('pipeline-select').locator('select')
		await expect(select).toBeVisible({ timeout: 30_000 })
		await select.selectOption(pipelineId)

		const card = column(page, 'Qualified').locator('.pipeline-card', {
			hasText: `${RUN} waiting`,
		})
		await expect(card).toBeVisible({ timeout: 30_000 })
		await expect(card.locator('.pipeline-card__age')).toHaveText(
			/^\s*5 days in stage\s*$/,
		)

		// Move it to another stage; the board runs on the same moved clock, so a
		// count that did not start again would still read five days or more.
		let moved = false
		for (let attempt = 0; attempt < 3 && !moved; attempt++) {
			const source = column(page, 'Qualified').locator('.pipeline-card', {
				hasText: `${RUN} waiting`,
			})
			await expect(source).toBeVisible({ timeout: 20_000 })
			await drag(page, source, column(page, 'Proposal'))
			await page.waitForTimeout(2000)
			const stored = await (await api.get(`${OR}/lead/${leadIds[0]}`)).json()
			moved = stored.stage === 'Proposal'
		}
		expect(moved, 'the drop on another stage is stored').toBeTruthy()

		const after = column(page, 'Proposal').locator('.pipeline-card', {
			hasText: `${RUN} waiting`,
		})
		await expect(after).toBeVisible({ timeout: 20_000 })
		await expect(after.locator('.pipeline-card__age')).not.toHaveText(
			/5 days in stage/,
		)
		await expect(after.locator('.pipeline-card__age')).toHaveText(
			/^\s*[0-4] days? in stage\s*$/,
		)
	})
})
