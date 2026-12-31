/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A rejected quote gets a new version from the quote page's More menu ("New
 * version"): a new draft quote opens with the same lead, client and lines,
 * one version higher and with a number of its own; the original stays as it
 * was. A draft quote does not offer it.
 *
 *   @e2e product-catalog-quoting::duplicate-quote-as-new-version
 *
 * The lead, the quote and its lines are made through OpenRegister's object
 * API, the quote sent and rejected through its lifecycle; the new version is
 * chosen on the page.
 *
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
	const leadId = await createLead(`E2E-QVERSION-${title}`)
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
 * A stored object.
 *
 * @param schema The pipelinq schema slug.
 * @param id The object.
 * @return Its data.
 */
async function read(schema: string, id: string): Promise<Record<string, unknown>> {
	const response = await api.get(`${OR}/${schema}/${id}`)
	expect(
		response.ok(),
		`reading ${schema} ${id}: ${response.status()}`,
	).toBeTruthy()
	return response.json()
}

/**
 * The lines stored on a quote.
 *
 * @param quoteId The quote.
 * @return The lines.
 */
async function linesOf(quoteId: string): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/salesQuoteLine`, {
		params: { quote: quoteId, _limit: '50' },
	})
	return (await response.json()).results ?? []
}

test.describe('a new version of a quote', () => {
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

	test('"New version" on a rejected quote opens a new draft with the same lead and lines, one version up', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const title = `E2E version ${RUN}`
		const { id, leadId } = await quoteWithLine(title)
		await transition(id, 'send')
		await transition(id, 'reject')
		const original = await read('salesQuote', id)

		await openQuote(page, id)
		await page.getByRole('button', { name: 'More' }).click()
		await page
			.getByRole('menuitem', { name: 'New version', exact: true })
			.click()

		// The page moves to the new quote.
		await expect(page).toHaveURL(/\/quotes\/[0-9a-f-]{36}/, { timeout: 30_000 })
		await expect.poll(() => page.url(), { timeout: 30_000 }).not.toContain(id)
		const newId = (page.url().match(/\/quotes\/([0-9a-f-]{36})/) ?? [])[1]
		expect(newId).toBeTruthy()
		made.push({ schema: 'salesQuote', id: newId })

		const main = page.locator('main')
		await expect(main.getByRole('heading', { name: 'Lines' })).toBeVisible({
			timeout: 60_000,
		})
		await expect(
			page.getByText('Version 2', { exact: true }).first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(main.getByText(`Regel ${title}`).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			page.getByRole('button', { name: 'Send to client' }),
		).toBeVisible()

		const copy = await read('salesQuote', newId)
		expect(copy.status).toBe('draft')
		expect(Number(copy.version)).toBe(2)
		expect(copy.lead).toBe(leadId)
		expect(copy.title).toBe(title)
		expect(copy.number).toBeTruthy()
		expect(copy.number).not.toBe(original.number)
		const lines = await linesOf(newId)
		for (const line of lines) {
			made.push({ schema: 'salesQuoteLine', id: idOf(line) })
		}
		expect(lines.map((line) => line.description)).toEqual([`Regel ${title}`])
		// The original is untouched.
		expect((await read('salesQuote', id)).status).toBe('rejected')
		expect((await linesOf(id)).length).toBe(1)
	})

	test('a draft quote offers no new version', async ({ page }) => {
		test.setTimeout(120_000)
		const { id } = await quoteWithLine(`E2E version draft ${RUN}`)
		await openQuote(page, id)
		await page.getByRole('button', { name: 'More' }).click()
		await expect(
			page.getByRole('menuitem', { name: 'Delete', exact: true }),
		).toBeVisible()
		await expect(
			page.getByRole('menuitem', { name: 'New version', exact: true }),
		).toHaveCount(0)
	})
})
