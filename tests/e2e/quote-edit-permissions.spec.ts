/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Quote edit permissions: a draft quote the administrator made and is
 * assigned to is edited by a salesperson (a plain account in the sales group,
 * not the quote's assignee). Adding a line of her own on the quote page is
 * allowed (no role-based edit restriction), the line is stored and the totals
 * follow, and the quote's History names the salesperson for that change.
 *
 *   @e2e product-catalog-quoting::quote-edit-permissions
 *
 * The lead and the quote are made through the OpenRegister API as the
 * administrator and removed afterwards with their lines.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-quote-edit-permissions
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { login } from './helpers/auth.ts'
import {
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const SALES_USER = process.env.E2E_SALES_USER || 'e2e-sales'
const SALES_PASS = process.env.E2E_SALES_PASS || 'e2e-Sales-pass-2026'

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * Create one object and remember it for the clean-up.
 *
 * @param schema The pipelinq schema slug.
 * @param data The object.
 * @return The new object's id.
 */
async function create(
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return id
}

/**
 * A browser page signed in as the salesperson.
 *
 * @param browser The browser.
 * @return The page.
 */
async function salesPage(browser: Browser): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await login(page, SALES_USER, SALES_PASS)
	return page
}

test.describe('quote edit permissions', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		// OCS answers 102 for an account or group that already exists.
		await api.post('/ocs/v2.php/cloud/users?format=json', {
			form: {
				userid: SALES_USER,
				password: SALES_PASS,
				displayName: SALES_USER,
			},
		})
		await api.post('/ocs/v2.php/cloud/groups?format=json', {
			form: { groupid: 'sales' },
		})
		const joined = await api.post(
			`/ocs/v2.php/cloud/users/${encodeURIComponent(SALES_USER)}/groups?format=json`,
			{ form: { groupid: 'sales' } },
		)
		expect(
			joined.ok(),
			`add ${SALES_USER} to sales: ${await joined.text()}`,
		).toBeTruthy()
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('a salesperson adds a line to a draft quote of the administrator and the History names her', async ({
		browser,
	}) => {
		test.setTimeout(240_000)
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		expect(
			pipeline,
			'the instance has a pipeline to put the lead on',
		).toBeTruthy()
		const leadId = await create('lead', {
			title: `E2E-QEDIT-${RUN}`,
			status: 'open',
			pipeline: String(pipeline.id ?? pipeline['@self']?.id),
			assignee: ADMIN.username,
		})
		const quoteId = await create('salesQuote', {
			title: `E2E edit ${RUN}`,
			lead: leadId,
			assignee: ADMIN.username,
			vatRate: 21,
		})

		const page = await salesPage(browser)
		await gotoAppRoute(page, `/quotes/${quoteId}`)
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		const main = page.locator('main')
		await expect(main.getByRole('button', { name: 'Add own line' })).toBeVisible(
			{ timeout: 60_000 },
		)

		await main.getByRole('button', { name: 'Add own line' }).click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Create Quote line' })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await dialog
			.locator('#cn-form-description')
			.fill(`Werk van de verkoper ${RUN}`)
		await dialog.locator('#cn-form-quantity').fill('2')
		await dialog.locator('#cn-form-unitPrice').fill('250')
		await dialog.getByRole('button', { name: /^(Create|Save)$/ }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		const lines = await api.get(`${OR}/salesQuoteLine`, {
			params: { quote: quoteId, _limit: '10' },
		})
		const rows = ((await lines.json()).results ?? []) as Array<
			Record<string, unknown>
		>
		for (const row of rows) {
			made.push({
				schema: 'salesQuoteLine',
				id: String(row.id ?? (row['@self'] as Record<string, unknown>)?.id),
			})
		}
		expect(rows, "the salesperson's line is stored on the quote").toHaveLength(1)
		await expect
			.poll(
				async () =>
					Number(
						(await (await api.get(`${OR}/salesQuote/${quoteId}`)).json())
							.subtotal ?? 0,
					),
				{ timeout: 20_000 },
			)
			.toBe(500)

		await page.reload()
		await expect(
			main.getByRole('row').filter({ hasText: `Werk van de verkoper ${RUN}` }),
		).toBeVisible({ timeout: 60_000 })
		await expect(
			main.getByRole('definition').filter({ hasText: '€500.00' }),
		).toBeVisible()
		await expect(
			page.getByRole('heading', { name: 'History', exact: true }),
		).toBeVisible({ timeout: 30_000 })
		const history = page
			.getByRole('list')
			.filter({
				has: page
					.getByRole('listitem')
					.filter({ hasText: `Created by ${ADMIN.username}` }),
			})
			.last()
		const stamp = new RegExp(
			`[A-Z][a-z]{2} \\d{1,2} \\d{1,2}:\\d{2} · ${SALES_USER}`,
		)
		await expect(
			history
				.getByRole('listitem')
				.filter({ hasText: /^Updated/ })
				.filter({ hasText: stamp })
				.first(),
		).toBeVisible({ timeout: 30_000 })
		await page.context().close()
	})
})
