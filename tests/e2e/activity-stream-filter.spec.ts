/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Pipelinq filter of the Nextcloud activity stream.
 *
 *   @e2e activity-timeline::nextcloud-activity-filter-shows-only-pipelinq-events
 *
 * A lead is made and moved to another stage through OpenRegister's object
 * API as the admin. That leaves a Pipelinq event for each step and an
 * OpenRegister event for each step. The stream shows all four; its Pipelinq
 * filter keeps the two Pipelinq events and drops the other two.
 *
 * @spec openspec/specs/activity-timeline/spec.md#requirement-nextcloud-activity-integration-must-remain-the-notification-backbone
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let api: APIRequestContext
let leadId = ''

test.describe('the Pipelinq filter of the activity stream', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
	})

	test.afterAll(async () => {
		if (leadId !== '') {
			await api.delete(`${OR}/lead/${leadId}`)
		}
		await api.dispose()
	})

	test('keeps the events of Pipelinq and drops those of other apps', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const pipelines = await (await api.get(`${OR}/pipeline?_limit=1`)).json()
		const pipeline = pipelines.results[0]
		const [first, second] = pipeline.stages.map(
			(stage: { name: string }) => stage.name,
		)
		const title = `${RUN} Enterprise deal`
		const data = {
			title,
			pipeline: pipeline.id,
			stage: first,
			value: 5000,
			assignee: ADMIN.username,
		}
		const created = await api.post(`${OR}/lead`, { data })
		expect(created.ok(), `creating the lead: ${created.status()}`).toBeTruthy()
		leadId = String((await created.json()).id)
		const moved = await api.put(`${OR}/lead/${leadId}`, {
			data: { ...data, stage: second },
		})
		expect(moved.ok(), `moving the lead: ${moved.status()}`).toBeTruthy()

		await page.goto('/apps/activity/', { waitUntil: 'domcontentloaded' })
		await expect(page.getByText(`Lead created: ${title}`)).toBeVisible({
			timeout: 60_000,
		})
		await expect(page.getByText(`${title} moved to ${second}`)).toBeVisible()
		await expect(page.getByText(`Lead ${title} created`)).toBeVisible()
		await expect(page.getByText(`Lead ${title} updated`)).toBeVisible()

		await page.getByRole('link', { name: 'Pipelinq', exact: true }).click()
		await expect(page).toHaveURL(/\/apps\/activity\/pipelinq/)

		await expect(page.getByText(`Lead created: ${title}`)).toBeVisible({
			timeout: 60_000,
		})
		await expect(page.getByText(`${title} moved to ${second}`)).toBeVisible()
		await expect(page.getByText(`Lead ${title} created`)).toHaveCount(0)
		await expect(page.getByText(`Lead ${title} updated`)).toHaveCount(0)
	})
})
