/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pipeline board's card marks: a lead past its close date has an overdue
 * card, and a lead touched today carries no stale badge.
 *
 * Leads are seeded through OpenRegister's object API on the instance's own
 * pipeline with a run tag in every title, and removed afterwards.
 *
 * @spec openspec/specs/pipeline-insights/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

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

type Stage = { name?: string; title?: string; isWon?: boolean }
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
 * Seed one lead in the first stage of the test pipeline.
 *
 * @param data The lead's own fields; title gets the run tag.
 */
async function seedLead(data: Record<string, unknown>): Promise<void> {
	const response = await api.post(`${OR}/lead`, {
		data: {
			pipeline: pipeline.id,
			stage: stageName(pipeline.stages[0]),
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
	made.add(String(body.id ?? body['@self']?.id ?? body.uuid))
}

/**
 * Open the board on the test pipeline.
 *
 * @param page The page.
 */
async function openBoard(page: Page): Promise<void> {
	await gotoAppRoute(page, '/pipeline')
	await expect(page.getByTestId('pipeline-select')).toBeVisible({
		timeout: 30_000,
	})
	const select = page.getByTestId('pipeline-select').locator('select')
	if (await select.count()) {
		await select.selectOption(String(pipeline.id))
	}
}

test.describe('pipeline board card marks', () => {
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
		pipeline = pipelines.filter(
			(p) =>
				(p.stages ?? []).some((s) => s.isWon)
				&& (p.stages ?? []).length >= 4,
		)[0]
		expect(pipeline, 'the instance has a pipeline with a won stage').toBeTruthy()
	})

	test.afterAll(async () => {
		for (const id of made) {
			await api.delete(`${OR}/lead/${id}`)
		}
		await api.dispose()
	})

	/*
	 * @e2e pipeline-insights::overdue-card-styling-on-kanban-board
	 * @e2e pipeline-insights::non-stale-items-show-no-badge
	 */
	test('a lead past its close date has an overdue card, and a fresh lead has no stale mark', async ({
		page,
	}) => {
		await seedLead({ title: 'mark overdue', expectedCloseDate: '2020-01-15' })
		await seedLead({ title: 'mark upcoming', expectedCloseDate: '2099-01-15' })
		await openBoard(page)
		await page.getByPlaceholder('Search the pipeline').fill(`${RUN} mark`)
		const late = page
			.locator('.pipeline-card')
			.filter({ hasText: `${RUN} mark overdue` })
		const later = page
			.locator('.pipeline-card')
			.filter({ hasText: `${RUN} mark upcoming` })
		await expect(late).toHaveCount(1, { timeout: 20_000 })
		await expect(later).toHaveCount(1)
		await expect(late).toHaveClass(/pipeline-card--overdue/)
		await expect(later).not.toHaveClass(/pipeline-card--overdue/)
		// Both were saved a moment ago: neither is stale.
		await expect(late).not.toHaveClass(/pipeline-card--stale/)
		await expect(later).not.toHaveClass(/pipeline-card--stale/)
		await expect(late.locator('.stale-badge')).toHaveCount(0)
		await expect(later.locator('.stale-badge')).toHaveCount(0)
	})
})
