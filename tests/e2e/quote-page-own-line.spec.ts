/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The quote page of a draft: its Lines list takes a line of its own (no
 * catalogue product) through "Add own line", and "Send to client" on a quote
 * without lines is refused with the lifecycle's message while the quote
 * stays a draft.
 *
 *   @e2e product-catalog-quoting::add-custom-line-item-without-product
 *   @e2e product-catalog-quoting::cannot-send-empty-quote
 *
 * The lead and the quotes are made through OpenRegister's object API and
 * removed afterwards; adding the line and sending go through the quote page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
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
 * The quote's lines as stored, remembered for the clean-up.
 *
 * @param quoteId The quote.
 * @return The lines.
 */
async function linesOf(quoteId: string): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/salesQuoteLine`, {
		params: { quote: quoteId, _limit: '20' },
	})
	expect(response.ok()).toBeTruthy()
	const rows = ((await response.json()).results ?? []) as Array<
		Record<string, unknown>
	>
	for (const row of rows) {
		if (!made.some((m) => m.id === idOf(row))) {
			made.push({ schema: 'salesQuoteLine', id: idOf(row) })
		}
	}
	return rows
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

test.describe('the quote page of a draft', () => {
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

	test('"Add own line" on a draft quote stores a line with its own description and price and no product', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const leadId = await createLead(`E2E-QOWN-${RUN}`)
		const quoteId = await create('salesQuote', {
			title: `E2E own line ${RUN}`,
			lead: leadId,
			vatRate: 21,
		})
		const main = await openLines(page, quoteId)
		await expect(main.getByText('No lines yet.', { exact: false })).toBeVisible()

		await main.getByRole('button', { name: 'Add own line' }).click()
		const dialog = page.getByRole('dialog').last()
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		const description = `Montage op locatie ${RUN}`
		await dialog
			.getByLabel(/^Description/)
			.first()
			.fill(description)
		await dialog
			.getByLabel(/^Quantity/)
			.first()
			.fill('2')
		await dialog
			.getByLabel(/^(Unit price|Price per unit)/)
			.first()
			.fill('75')
		await dialog.getByRole('button', { name: /^(Save|Create|Add)$/ }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		// The row is on the page, and stored without a product reference.
		await expect(
			main.getByRole('row').filter({ hasText: description }),
		).toBeVisible({ timeout: 30_000 })
		await expect
			.poll(async () => (await linesOf(quoteId)).length, { timeout: 15_000 })
			.toBe(1)
		const [line] = await linesOf(quoteId)
		expect(line.description).toBe(description)
		expect(line.kind).toBe('own')
		expect(line.product ?? null).toBeNull()
		expect(Number(line.unitPrice)).toBe(75)
	})

	test('"Send to client" on a quote without lines is refused with a message and the quote stays a draft', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const leadId = await createLead(`E2E-QEMPTY-${RUN}`)
		const quoteId = await create('salesQuote', {
			title: `E2E empty ${RUN}`,
			lead: leadId,
			vatRate: 21,
		})
		const main = await openLines(page, quoteId)
		await expect(main.getByText('No lines yet.', { exact: false })).toBeVisible()

		await page.getByRole('button', { name: 'Send to client' }).click()
		// The action asks first; the confirm dialog's own button sends.
		const confirm = page.getByRole('dialog').last()
		await expect(confirm).toBeVisible({ timeout: 15_000 })
		await confirm
			.getByRole('button', {
				name: /^(Send to client|Confirm|OK|Yes|Continue)$/,
			})
			.click()

		await expect(
			page
				.getByText('Cannot send a quote without line items')
				.filter({ visible: true })
				.first(),
		).toBeVisible({ timeout: 30_000 })
		expect(await statusOf(quoteId)).toBe('draft')
		await page.reload()
		await expect(
			page.locator('main').getByRole('heading', { name: 'Lines' }),
		).toBeVisible({ timeout: 60_000 })
		await expect(
			page.getByRole('button', { name: 'Send to client' }),
		).toBeVisible()
	})
})
