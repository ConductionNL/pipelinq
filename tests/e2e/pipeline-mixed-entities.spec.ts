/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A pipeline mapped for leads and requests shows both on one board: a
 * stage column holds the leads and the requests side by side, its header
 * counts all of them and sums the value of the leads only (a request has
 * no value), and the type filter narrows the board to leads or to requests.
 *
 * @e2e pipeline::mixed-entity-kanban
 *
 * @spec openspec/specs/pipeline/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2emix${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
let pipelineId = ''
const made: Array<[string, string]> = []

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
 * Create an object and remember it for the clean-up.
 *
 * @param schema The object type.
 * @param data Its fields.
 */
async function seed(schema: string, data: Record<string, unknown>): Promise<void> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`seeding a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	made.push([schema, idOf(await response.json())])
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
			hasText: new RegExp(`^\\s*${stage}\\s*$`, 'i'),
		}),
	})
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
				{ name: 'new', order: 0, probability: 10 },
				{ name: 'in_progress', order: 1, probability: 50 },
				{
					name: 'closed',
					order: 2,
					probability: 100,
					isClosed: true,
					isWon: true,
				},
			],
		},
	})
	expect(pipeline.ok(), `seeding the pipeline: ${pipeline.status()}`).toBeTruthy()
	pipelineId = idOf(await pipeline.json())
	for (const [title, value] of [
		['lead a', 20000],
		['lead b', 18000],
		['lead c', 15000],
	] as const) {
		await seed('lead', {
			title: `${RUN} ${title}`,
			pipeline: pipelineId,
			stage: 'new',
			status: 'open',
			priority: 'normal',
			value,
		})
	}
	for (const [title, priority] of [
		['request a', 'urgent'],
		['request b', 'normal'],
	] as const) {
		await seed('ticket', {
			title: `${RUN} ${title}`,
			ticketType: 'request',
			pipeline: pipelineId,
			status: 'new',
			priority,
		})
	}
})

test.afterAll(async () => {
	test.setTimeout(120_000)
	for (const [schema, id] of made) {
		await api.delete(`${OR}/${schema}/${id}`).catch(() => undefined)
	}
	if (pipelineId) {
		await api.delete(`${OR}/pipeline/${pipelineId}`).catch(() => undefined)
	}
	await api.dispose()
})

test.describe('a pipeline of leads and requests', () => {
	test.describe.configure({ timeout: 120_000 })

	test('one column holds both kinds, counts all five and sums only the leads, and the type filter narrows it', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/pipeline')
		const select = page.getByTestId('pipeline-select').locator('select')
		await expect(select).toBeVisible({ timeout: 30_000 })
		await select.selectOption(pipelineId)

		const newColumn = column(page, 'new')
		await expect(newColumn.locator('.pipeline-card')).toHaveCount(5, {
			timeout: 30_000,
		})
		await expect(newColumn.getByTestId('column-count')).toHaveText('5')
		// 20,000 + 18,000 + 15,000: the two requests add nothing to the value.
		await expect(newColumn.locator('.column-value')).toHaveText(
			/^(EUR\s*)?53[,.]000$/,
		)
		await expect(
			newColumn.locator('.pipeline-card', { hasText: `${RUN} request a` }),
		).toBeVisible()
		await expect(
			newColumn.locator('.pipeline-card', { hasText: `${RUN} lead a` }),
		).toBeVisible()

		const open = page.getByTestId('pipeline-filter-menu')
		// The menu may stay open after a choice, so it is opened only when the option is not showing.
		const choose = async (name: string): Promise<void> => {
			const option = page.getByRole('menuitemradio', { name })
			if (!(await option.isVisible())) {
				await open.click()
			}
			await option.click()
		}
		await choose('Leads')
		await expect(newColumn.locator('.pipeline-card')).toHaveCount(3)
		await expect(
			newColumn.locator('.pipeline-card', { hasText: `${RUN} request` }),
		).toHaveCount(0)

		await choose('Requests')
		await expect(newColumn.locator('.pipeline-card')).toHaveCount(2)
		await expect(
			newColumn.locator('.pipeline-card', { hasText: `${RUN} lead` }),
		).toHaveCount(0)

		await choose('All')
		await expect(newColumn.locator('.pipeline-card')).toHaveCount(5)
	})
})
