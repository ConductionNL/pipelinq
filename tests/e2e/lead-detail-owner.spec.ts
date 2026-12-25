/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The owner of a lead on its detail page: an assigned lead shows its owner's
 * display name and an Edit Owner action, the action opens a user picker, and choosing
 * another user stores the new assignee and shows it on the page.
 *
 *   @e2e lead-management::32-assign-lead-from-user-picker
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2elo${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const OCS = { 'OCS-APIRequest': 'true' }
const JAN = `${RUN}jan`
const PIETER = `${RUN}pieter`

let api: APIRequestContext
let pipelineId = ''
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

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: ADMIN,
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	for (const [uid, name] of [
		[JAN, 'Jan de Vries'],
		[PIETER, 'Pieter Jansen'],
	]) {
		const made = await api.post('/ocs/v2.php/cloud/users', {
			headers: OCS,
			form: { userid: uid, password: `Pw-${RUN}-x9!Long`, displayName: name },
		})
		expect(made.ok(), `creating user ${uid}: ${made.status()}`).toBeTruthy()
	}
	const pipeline = await api.post(`${OR}/pipeline`, {
		data: {
			title: `${RUN} sales`,
			totalsLabel: 'EUR',
			propertyMappings: [
				{
					schemaSlug: 'lead',
					columnProperty: 'stage',
					totalsProperty: 'value',
				},
			],
			stages: [
				{ name: 'New', order: 0, probability: 10 },
				{
					name: 'Won',
					order: 1,
					probability: 100,
					isClosed: true,
					isWon: true,
				},
			],
		},
	})
	expect(pipeline.ok(), `seeding the pipeline: ${pipeline.status()}`).toBeTruthy()
	pipelineId = idOf(await pipeline.json())
	const lead = await api.post(`${OR}/lead`, {
		data: {
			title: `${RUN} owner deal`,
			pipeline: pipelineId,
			stage: 'New',
			status: 'open',
			priority: 'normal',
			assignee: JAN,
		},
	})
	expect(lead.ok(), `seeding the lead: ${lead.status()}`).toBeTruthy()
	leadId = idOf(await lead.json())
})

test.afterAll(async () => {
	test.setTimeout(120_000)
	await api.delete(`${OR}/lead/${leadId}`).catch(() => undefined)
	await api.delete(`${OR}/pipeline/${pipelineId}`).catch(() => undefined)
	for (const uid of [JAN, PIETER]) {
		await api
			.delete(`/ocs/v2.php/cloud/users/${uid}`, { headers: OCS })
			.catch(() => undefined)
	}
	await api.dispose()
})

test.describe('the owner on the lead page', () => {
	test.describe.configure({ timeout: 150_000 })

	// @e2e lead-management::32-assign-lead-from-user-picker
	test('an assigned lead shows its owner, and Edit Owner picks another user', async ({
		page,
	}) => {
		await gotoAppRoute(page, `/leads/${leadId}`)
		const detail = page.getByTestId('cn-detail-page')
		await expect(detail).toBeVisible({ timeout: 30_000 })
		await expect(detail.getByRole('button', { name: 'Edit Owner' })).toBeVisible(
			{
				timeout: 30_000,
			},
		)
		await expect(detail).toContainText(/Owner\s*Jan de Vries/)

		await detail.getByRole('button', { name: 'Edit Owner' }).click()
		const editor = detail.locator('.cn-object-data-widget__editor')
		await expect(editor).toBeVisible({ timeout: 10_000 })
		const picker = editor.getByRole('combobox')
		await picker.click()
		await picker.fill(PIETER)
		await page
			.locator('.vs__dropdown-option', { hasText: 'Pieter Jansen' })
			.first()
			.click()
		await expect(editor).toHaveCount(0, { timeout: 20_000 })
		await expect
			.poll(
				async () =>
					(await (await api.get(`${OR}/lead/${leadId}`)).json()).assignee,
				{ timeout: 20_000 },
			)
			.toBe(PIETER)
		await expect(detail).toContainText(/Owner\s*Pieter Jansen/)
	})
})
