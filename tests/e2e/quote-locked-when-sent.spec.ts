/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A quote that is no longer a draft is read-only on the quote page: its lines
 * offer no "Add product" or "Add own line" and no edit or delete per row, and
 * a note above the lines says why and what to do instead.
 *
 *   @e2e product-catalog-quoting::editing-locked-for-non-concept-quotes
 *
 * The lead, the quote and its line are made through OpenRegister's object API
 * and removed afterwards; the quote is sent through its lifecycle. The draft
 * the same quote was before is checked first, so the test fails when the page
 * never offered editing at all.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-with-btw-calculation
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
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
const LOCKED =
	'This quote is sent and cannot be edited. Create a new version to make changes.'

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * The id of an object as OpenRegister returns it.
 *
 * @param row The object.
 * @return Its id.
 */
function idOf(row: Record<string, unknown>): string {
	return String(
		row.id ?? (row['@self'] as Record<string, unknown>)?.id ?? row.uuid,
	)
}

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
	const id = idOf(await response.json())
	made.push({ schema, id })
	return id
}

/**
 * A lead on the instance's first pipeline.
 *
 * @param title The lead's title.
 * @return The lead's id.
 */
async function createLead(title: string): Promise<string> {
	const pipelines = await api.get(`${OR}/pipeline`, { params: { _limit: '1' } })
	const pipeline = ((await pipelines.json()).results ?? [])[0]
	expect(pipeline, 'the instance has a pipeline to put the lead on').toBeTruthy()
	return create('lead', { title, status: 'open', pipeline: idOf(pipeline) })
}

/**
 * Run a lifecycle transition on an object (a quote is created as a draft).
 *
 * @param id The object.
 * @param action The transition, e.g. send.
 */
async function transition(id: string, action: string): Promise<void> {
	const response = await api.post(
		`/index.php/apps/openregister/api/objects/${id}/transition`,
		{ data: { action } },
	)
	expect(
		response.ok(),
		`${action} on the quote: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
}

/**
 * Open the quote page and wait for its Lines list.
 *
 * @param page The page.
 * @param quoteId The quote.
 * @return The page's main area.
 */
async function openQuote(page: Page, quoteId: string): Promise<Locator> {
	await gotoAppRoute(page, `/quotes/${quoteId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	const main = page.locator('main')
	await expect(main.getByRole('heading', { name: 'Lines' })).toBeVisible({
		timeout: 60_000,
	})
	return main
}

test.describe('a sent quote cannot be edited', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('the lines of a sent quote are read-only and a note points to a new version', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const title = `E2E locked ${RUN}`
		const lineName = `Regel ${RUN}`
		const leadId = await createLead(`E2E-QLOCK-${RUN}`)
		const id = await create('salesQuote', { title, lead: leadId, vatRate: 21 })
		await create('salesQuoteLine', {
			quote: id,
			kind: 'own',
			name: lineName,
			description: lineName,
			quantity: 2,
			unitPrice: 150,
		})
		await expect
			.poll(
				async () => {
					const response = await api.get(`${OR}/salesQuote/${id}`)
					return Number((await response.json()).lineCount ?? 0)
				},
				{ timeout: 15_000 },
			)
			.toBe(1)

		// As a draft the lines take additions and the row can be changed.
		let main = await openQuote(page, id)
		let row = main.getByRole('row', { name: new RegExp(lineName) })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(main.getByRole('button', { name: 'Add product' })).toBeVisible()
		await expect(
			main.getByRole('button', { name: 'Add own line' }),
		).toBeVisible()
		await expect(row.getByRole('button')).not.toHaveCount(0)
		await expect(main.getByText(LOCKED)).toHaveCount(0)

		await transition(id, 'send')
		main = await openQuote(page, id)
		row = main.getByRole('row', { name: new RegExp(lineName) })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(main.getByText(LOCKED)).toBeVisible({ timeout: 30_000 })
		await expect(main.getByRole('button', { name: 'Add product' })).toHaveCount(
			0,
		)
		await expect(main.getByRole('button', { name: 'Add own line' })).toHaveCount(
			0,
		)
		// No action on the line itself: nothing to open an edit or delete from.
		await expect(row.getByRole('button')).toHaveCount(0)
		await expect(row.getByRole('cell', { name: '€300.00' })).toBeVisible()
	})
})
