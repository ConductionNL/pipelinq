/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A sent quote's Lines list is read-only: the line is shown, the add
 * buttons ("Add product", "Add own line") are gone and the locked note says
 * why; a draft quote keeps the buttons and shows no note.
 *
 *   @e2e product-catalog-quoting::editing-locked-for-non-concept-quotes
 *
 * The lead and the quotes are made through OpenRegister's object API and
 * removed afterwards (the sent one is sent through its lifecycle); the lock is
 * read on the quote page. Needs nextcloud-vue with the card Add following
 * `editableWhen` (CnDetailWidgetHost).
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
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
 * The quote's stored status.
 *
 * @param id The quote.
 * @return Its status.
 */
async function statusOf(id: string): Promise<unknown> {
	const response = await api.get(`${OR}/salesQuote/${id}`)
	expect(response.ok()).toBeTruthy()
	return (await response.json()).status
}

/**
 * Open the quote page and wait for its Lines list.
 *
 * @param page The page.
 * @param quoteId The quote.
 * @return The Lines section.
 */
async function openLines(page: Page, quoteId: string): Promise<Locator> {
	await gotoAppRoute(page, `/quotes/${quoteId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	const main = page.locator('main')
	await expect(main.getByRole('heading', { name: 'Lines' })).toBeVisible({
		timeout: 60_000,
	})
	return main
}

test.describe("a sent quote's lines", () => {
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

	test('a sent quote shows its lines read-only, without the add buttons, under the locked note; a draft one does not', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const leadId = await createLead(`E2E-QLOCK-${RUN}`)
		const sent = await create('salesQuote', {
			title: `E2E locked ${RUN}`,
			lead: leadId,
			vatRate: 21,
		})
		await create('salesQuoteLine', {
			quote: sent,
			kind: 'own',
			description: `Verzonden regel ${RUN}`,
			quantity: 1,
			unitPrice: 40,
		})
		await expect
			.poll(
				async () => {
					const response = await api.get(`${OR}/salesQuote/${sent}`)
					return Number((await response.json()).lineCount ?? 0)
				},
				{ timeout: 15_000 },
			)
			.toBe(1)
		await transition(sent, 'send')
		await expect.poll(() => statusOf(sent), { timeout: 15_000 }).toBe('sent')
		const draft = await create('salesQuote', {
			title: `E2E open ${RUN}`,
			lead: leadId,
			vatRate: 21,
		})
		await create('salesQuoteLine', {
			quote: draft,
			kind: 'own',
			description: `Open regel ${RUN}`,
			quantity: 1,
			unitPrice: 40,
		})

		// The draft: the add buttons are there and the note is not.
		let main = await openLines(page, draft)
		await expect(
			main.getByRole('row').filter({ hasText: `Open regel ${RUN}` }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			main.getByRole('button', { name: 'Add own line' }),
		).toBeVisible()
		await expect(main.getByText(LOCKED)).toHaveCount(0)

		// The sent quote: the line is shown, the add buttons are gone, the note says why.
		main = await openLines(page, sent)
		await expect(
			main.getByRole('row').filter({ hasText: `Verzonden regel ${RUN}` }),
		).toBeVisible({ timeout: 30_000 })
		await expect(main.getByText(LOCKED)).toBeVisible()
		await expect(main.getByRole('button', { name: 'Add product' })).toHaveCount(
			0,
		)
		await expect(main.getByRole('button', { name: 'Add own line' })).toHaveCount(
			0,
		)
		// No row offers an edit.
		const row = main
			.getByRole('row')
			.filter({ hasText: `Verzonden regel ${RUN}` })
		await expect(
			row.getByRole('button', { name: /^(Edit|Actions)/ }),
		).toHaveCount(0)
	})
})
