/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A sent quote the client accepted (the quote page's More menu, Accept) sets
 * its lead's value to the quote subtotal, excluding VAT: the spec's worked
 * example, 24,500 excl. VAT (29,645 incl.), on a lead that was worth 1,000.
 *
 *   @e2e product-catalog-quoting::accept-quote-updates-lead
 *
 * The lead, the quote and its line are made through OpenRegister's object API
 * and removed afterwards, the quote sent through its lifecycle; the accept is
 * chosen on the page and the value read on the lead page. Moving the lead to
 * the next stage is a SHOULD behind an admin setting that does not exist yet;
 * the activity event and assignee notification have no quote implementation
 * yet (quote-accepted-notification stays uncovered).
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
 * @return The quote's id.
 */
async function quoteWithLine(title: string, leadId: string): Promise<string> {
	const id = await create('salesQuote', { title, lead: leadId, vatRate: 21 })
	await create('salesQuoteLine', {
		quote: id,
		kind: 'own',
		description: `Regel ${title}`,
		quantity: 245,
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
	return id
}

/**
 * The quote page reads the quote in a status: the pill in the header and the
 * Status list's "you are here".
 *
 * @param main The page's main area.
 * @param label The status as the page names it.
 */
async function expectStatus(main: Locator, label: string): Promise<void> {
	await expect(
		main
			.locator('.cn-detail-page__header, header, [class*="header"]')
			.getByText(label, { exact: true })
			.first(),
	).toBeVisible({ timeout: 30_000 })
	const status = main.getByRole('list', { name: 'Quote status' })
	await expect(
		status
			.getByRole('listitem')
			.filter({ hasText: label })
			.filter({ hasText: 'you are here' }),
	).toBeVisible({ timeout: 30_000 })
}

/**
 * An object as stored.
 *
 * @param schema The pipelinq schema slug.
 * @param id The object.
 * @return Its data.
 */
async function read(schema: string, id: string): Promise<Record<string, unknown>> {
	const response = await api.get(`${OR}/${schema}/${id}`)
	expect(response.ok()).toBeTruthy()
	return response.json()
}

/**
 * Run a lifecycle transition on an object.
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

test.describe('accepting a quote', () => {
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

	test('Accept on a sent quote sets the lead value to the quote subtotal, excluding VAT', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const leadId = await createLead(`E2E-QACCEPT Gemeente ABC deal ${RUN}`)
		const valued = await api.patch(`${OR}/lead/${leadId}`, {
			data: { value: 1000 },
		})
		expect(valued.ok(), `valuing the lead: ${valued.status()}`).toBeTruthy()
		const id = await quoteWithLine(`E2E accept ${RUN}`, leadId)
		await expect
			.poll(async () => Number((await read('salesQuote', id)).subtotal ?? 0), {
				timeout: 15_000,
			})
			.toBe(24500)
		await transition(id, 'send')

		const main = await openQuote(page, id)
		await expectStatus(main, 'Sent')
		await page.getByRole('button', { name: 'More' }).click()
		await page.getByRole('menuitem', { name: 'Accept', exact: true }).click()
		const dialog = page.getByRole('dialog').last()
		if (await dialog.isVisible({ timeout: 3_000 }).catch(() => false)) {
			await dialog
				.getByRole('button', { name: /^(Accept|Confirm|OK|Yes|Continue)$/ })
				.last()
				.click()
		}
		await expect
			.poll(async () => (await read('salesQuote', id)).status, {
				timeout: 30_000,
			})
			.toBe('accepted')

		// The lead is now worth the subtotal (24,500), not the total incl. VAT (29,645).
		await expect
			.poll(async () => Number((await read('lead', leadId)).value ?? 0), {
				timeout: 30_000,
			})
			.toBe(24500)
		await gotoAppRoute(page, `/leads/${leadId}`)
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await expect(
			page
				.locator('main')
				.getByText(/24[.,\s]?500/)
				.first(),
		).toBeVisible({ timeout: 60_000 })
		await expect(page.locator('main').getByText(/29[.,\s]?645/)).toHaveCount(0)
	})
})
