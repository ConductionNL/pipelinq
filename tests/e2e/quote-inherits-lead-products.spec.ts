/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A quote made from a lead with product lines offers to take those lines
 * over: the draft quote's More menu holds "Copy the lead's products" while the
 * quote has no lines of its own. Taking it puts the lead's three lines on the
 * quote, in the lead's order, and the offer is gone; leaving it keeps the
 * quote empty and the offer standing. A lead without products offers nothing.
 *
 *   @e2e product-catalog-quoting::quote-inherits-lead-products
 *
 * The client, lead, product and lead lines are made through OpenRegister's
 * object API; the quote is made on the lead page. Everything is removed afterwards.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-and-lifecycle-enterprise
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
	clickHeaderAction,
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
const OFFER = "Copy the lead's products"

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
 * An open lead on the first pipeline, for a fresh client.
 *
 * @param title The lead's title.
 * @return The lead id.
 */
async function createLead(title: string): Promise<string> {
	const clientId = await create('client', {
		name: `${title} client`,
		type: 'organization',
		contactsUid: `e2e-qilp-${RUN}-${made.length}`,
	})
	const pipelines = await api.get(`${OR}/pipeline`, { params: { _limit: '1' } })
	const pipeline = ((await pipelines.json()).results ?? [])[0]
	expect(pipeline, 'the instance has a pipeline to put the lead on').toBeTruthy()
	return create('lead', {
		title,
		status: 'open',
		pipeline: idOf(pipeline),
		client: clientId,
	})
}

/**
 * The lines stored on a quote, in their order.
 *
 * @param quoteId The quote.
 * @return The lines.
 */
async function linesOf(quoteId: string): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/salesQuoteLine`, {
		params: { quote: quoteId, _limit: '50' },
	})
	expect(
		response.ok(),
		`reading the quote's lines: ${response.status()}`,
	).toBeTruthy()
	const rows: Array<Record<string, unknown>> =
		(await response.json()).results ?? []
	return rows.sort((a, b) => Number(a.sortOrder ?? 0) - Number(b.sortOrder ?? 0))
}

/**
 * On the lead page, make a quote through "Make quote" and return it once stored.
 *
 * @param page The page.
 * @param leadId The lead.
 * @return The new quote's id.
 */
async function makeQuote(page: Page, leadId: string): Promise<string> {
	await gotoAppRoute(page, `/leads/${leadId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	await clickHeaderAction(page, 'Make quote')
	const dialog = page.getByRole('dialog').filter({ hasText: 'Make quote' }).last()
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await dialog
		.getByRole('button', { name: /^(Save|Create|Make quote)$/ })
		.last()
		.click()
	await expect(page.getByText('Quote made.').first()).toBeVisible({
		timeout: 30_000,
	})
	let quotes: Array<Record<string, unknown>> = []
	await expect
		.poll(
			async () => {
				const response = await api.get(`${OR}/salesQuote`, {
					params: { lead: leadId, _limit: '5' },
				})
				quotes = (await response.json()).results ?? []
				return quotes.length
			},
			{ timeout: 30_000 },
		)
		.toBe(1)
	const id = idOf(quotes[0])
	made.push({ schema: 'salesQuote', id })
	return id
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

/**
 * Open the quote page's More menu.
 *
 * @param page The page.
 * @return void
 */
async function openMore(page: Page): Promise<void> {
	await page.getByRole('button', { name: 'More' }).click()
	await expect(page.getByRole('menuitem').first()).toBeVisible({ timeout: 10_000 })
}

test.describe('a quote made from a lead takes over its products on request', () => {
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

	test('"Copy the lead\'s products" puts the lead\'s three lines on the new quote, then the offer is gone', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const title = `${RUN} Gemeente ABC zaaksysteem`
		const leadId = await createLead(title)
		const productId = await create('product', {
			name: `${RUN} Zaaksysteem licentie`,
			type: 'product',
			unitPrice: 1200,
		})
		const serviceId = await create('product', {
			name: `${RUN} Implementatie`,
			type: 'service',
			unitPrice: 95,
		})
		const trainingId = await create('product', {
			name: `${RUN} Training`,
			type: 'service',
			unitPrice: 500,
		})
		await create('leadProduct', {
			lead: leadId,
			product: productId,
			name: `${RUN} Zaaksysteem licentie`,
			quantity: 2,
			unitPrice: 1200,
			discount: 10,
			discountType: 'percent',
		})
		await create('leadProduct', {
			lead: leadId,
			product: serviceId,
			name: `${RUN} Implementatie`,
			quantity: 40,
			unitPrice: 95,
		})
		await create('leadProduct', {
			lead: leadId,
			product: trainingId,
			name: `${RUN} Training`,
			quantity: 1,
			unitPrice: 500,
			discount: 100,
			discountType: 'amount',
		})

		const quoteId = await makeQuote(page, leadId)
		expect(
			await linesOf(quoteId),
			'a new quote starts without lines',
		).toHaveLength(0)

		await openQuote(page, quoteId)
		await openMore(page)
		await page.getByRole('menuitem', { name: OFFER, exact: true }).click()
		await expect(
			page.getByText("The lead's products are on the quote.").first(),
		).toBeVisible({ timeout: 30_000 })

		// The three lines are stored on the quote in the lead's order, with their products and prices.
		await expect
			.poll(async () => (await linesOf(quoteId)).length, { timeout: 30_000 })
			.toBe(3)
		const lines = await linesOf(quoteId)
		expect(lines.map((line) => line.name)).toEqual([
			`${RUN} Zaaksysteem licentie`,
			`${RUN} Implementatie`,
			`${RUN} Training`,
		])
		expect(lines[0].product).toBe(productId)
		expect(lines[0].kind).toBe('catalogue')
		expect(Number(lines[0].discount)).toBe(10)
		expect(Number(lines[1].quantity)).toBe(40)
		expect(Number(lines[1].unitPrice)).toBe(95)
		expect(lines[1].product).toBe(serviceId)
		expect(Number(lines[2].discount), 'a flat 100 off 500 is 20 percent').toBe(
			20,
		)

		// The quote page shows them, and no longer offers the copy.
		const reopened = await openQuote(page, quoteId)
		for (const name of ['Zaaksysteem licentie', 'Implementatie', 'Training']) {
			await expect(reopened.getByText(`${RUN} ${name}`).first()).toBeVisible({
				timeout: 30_000,
			})
		}
		await openMore(page)
		await expect(
			page.getByRole('menuitem', { name: 'Delete', exact: true }),
		).toBeVisible()
		await expect(
			page.getByRole('menuitem', { name: OFFER, exact: true }),
		).toHaveCount(0)
	})

	test('leaving the offer keeps the quote empty, and a lead without products offers nothing', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const withProducts = await createLead(`${RUN} Bakkerij Noord ovens`)
		const ovenId = await create('product', {
			name: `${RUN} Oven`,
			type: 'product',
			unitPrice: 8000,
		})
		await create('leadProduct', {
			lead: withProducts,
			product: ovenId,
			name: `${RUN} Oven`,
			quantity: 1,
			unitPrice: 8000,
		})
		const skipped = await makeQuote(page, withProducts)

		await openQuote(page, skipped)
		await openMore(page)
		await expect(
			page.getByRole('menuitem', { name: OFFER, exact: true }),
		).toBeVisible()
		await page.keyboard.press('Escape')
		await openQuote(page, skipped)
		expect(await linesOf(skipped), 'skipping copies nothing').toHaveLength(0)

		const withoutProducts = await createLead(`${RUN} Bakkerij Zuid`)
		const plain = await makeQuote(page, withoutProducts)
		await openQuote(page, plain)
		await openMore(page)
		await expect(
			page.getByRole('menuitem', { name: 'Delete', exact: true }),
		).toBeVisible()
		await expect(
			page.getByRole('menuitem', { name: OFFER, exact: true }),
		).toHaveCount(0)
	})
})
