/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A quote is deleted from the quote page's More menu: a confirmation dialog
 * asks first (an accepted quote adds that deleting it leaves the lead's value
 * alone), the quote and every one of its lines are gone afterwards, and the
 * page returns to the Quotes list.
 *
 *   @e2e product-catalog-quoting::quote-deletion
 *
 * The lead, the quotes and their lines are made through OpenRegister's object
 * API; the delete is chosen and confirmed on the page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-permissions-and-audit-enterprise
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
const ACCEPTED_WARNING =
	'This quote has been accepted. Deleting it will not affect the linked lead value.'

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
 * @return The Lines section.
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

/**
 * A draft quote with one line on a fresh lead, its line total rolled up.
 *
 * @param title The quote's title.
 * @return The quote, its lead and its line.
 */
async function quoteWithLine(
	title: string,
): Promise<{ id: string; leadId: string; lineId: string }> {
	const leadId = await createLead(`E2E-QDELETE-${title}`)
	const id = await create('salesQuote', { title, lead: leadId, vatRate: 21 })
	const lineId = await create('salesQuoteLine', {
		quote: id,
		kind: 'own',
		description: `Regel ${title}`,
		quantity: 1,
		unitPrice: 100,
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
	return { id, leadId, lineId }
}

/**
 * Whether an object still exists.
 *
 * @param schema The pipelinq schema slug.
 * @param id The object.
 * @return The GET status.
 */
async function statusCode(schema: string, id: string): Promise<number> {
	return (await api.get(`${OR}/${schema}/${id}`)).status()
}

/**
 * Choose Delete in the page's More menu and return the confirmation dialog.
 *
 * @param page The page.
 * @return The dialog.
 */
async function askDelete(page: Page): Promise<Locator> {
	await page.getByRole('button', { name: 'More' }).click()
	await page.getByRole('menuitem', { name: 'Delete', exact: true }).click()
	const dialog = page.getByRole('dialog').filter({ hasText: 'Delete quote' })
	await expect(dialog).toBeVisible({ timeout: 15_000 })
	return dialog
}

test.describe('deleting a quote', () => {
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

	test('Delete asks first, then removes the quote and its lines and returns to the Quotes list', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const { id, lineId } = await quoteWithLine(`E2E delete ${RUN}`)

		await openQuote(page, id)
		let dialog = await askDelete(page)
		await expect(
			dialog.getByText('The quote and its lines are deleted.', {
				exact: false,
			}),
		).toBeVisible()
		await expect(dialog.getByText(ACCEPTED_WARNING)).toHaveCount(0)
		// Cancelling keeps the quote.
		await dialog.getByRole('button', { name: 'Cancel' }).click()
		await expect(dialog).toBeHidden()
		expect(await statusCode('salesQuote', id)).toBe(200)

		dialog = await askDelete(page)
		await dialog.getByRole('button', { name: 'Delete', exact: true }).click()
		await expect(page).toHaveURL(/\/quotes\/?(\?.*)?$/, { timeout: 30_000 })
		await expect
			.poll(() => statusCode('salesQuote', id), { timeout: 30_000 })
			.toBe(404)
		// The cascade took the line with it.
		await expect
			.poll(() => statusCode('salesQuoteLine', lineId), { timeout: 30_000 })
			.toBe(404)
	})

	test('an accepted quote warns that the lead value stays, and deleting it leaves the lead value as it was', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const { id, leadId, lineId } = await quoteWithLine(
			`E2E delete accepted ${RUN}`,
		)
		await transition(id, 'send')
		await transition(id, 'accept')
		const valueBefore =
			(await (await api.get(`${OR}/lead/${leadId}`)).json()).value ?? null

		await openQuote(page, id)
		const dialog = await askDelete(page)
		await expect(
			dialog.getByText(ACCEPTED_WARNING, { exact: false }),
		).toBeVisible()
		await dialog.getByRole('button', { name: 'Delete', exact: true }).click()

		await expect
			.poll(() => statusCode('salesQuote', id), { timeout: 30_000 })
			.toBe(404)
		await expect
			.poll(() => statusCode('salesQuoteLine', lineId), { timeout: 30_000 })
			.toBe(404)
		const lead = await (await api.get(`${OR}/lead/${leadId}`)).json()
		expect(lead.value ?? null).toEqual(valueBefore)
	})
})
