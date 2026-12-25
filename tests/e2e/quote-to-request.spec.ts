/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An accepted quote is converted from the quote page's "Convert to order"
 * card ("Omzetten naar verzoek" in the spec): a request (ticket of type
 * request) is made with the quote's client, contact and lead, a reference to
 * the quote and a description of the quote's title and lines; the quote
 * becomes an order and its page links to the request. Converting it again
 * warns that the quote has already been converted, points at the existing
 * request and makes a second one only after confirmation. A quote that is not
 * accepted offers no conversion.
 *
 *   @e2e product-catalog-quoting::convert-accepted-quote-to-a-request
 *   @e2e product-catalog-quoting::prevent-duplicate-conversion
 *
 * The client, contact, lead, quote and line are made through OpenRegister's
 * object API, the quote sent and accepted through its lifecycle; the
 * conversion is chosen on the page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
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
 * An accepted quote with one line on a fresh lead with a client and contact.
 *
 * @param title The quote's title.
 * @param accept Whether to accept it (otherwise it stays sent).
 * @return The quote and the parties it carries.
 */
async function acceptedQuote(
	title: string,
	accept = true,
): Promise<{ id: string; leadId: string; clientId: string; contactId: string }> {
	const clientId = await create('client', {
		name: `${RUN} ${title} BV`,
		type: 'organization',
		contactsUid: `e2e-qr-${RUN}-${made.length}`,
	})
	const contactId = await create('contact', {
		name: `${RUN} Petra Jansen`,
		client: clientId,
		contactsUid: `e2e-qr-${RUN}-c${made.length}`,
	})
	const pipelines = await api.get(`${OR}/pipeline`, { params: { _limit: '1' } })
	const pipeline = ((await pipelines.json()).results ?? [])[0]
	expect(pipeline, 'the instance has a pipeline to put the lead on').toBeTruthy()
	const leadId = await create('lead', {
		title: `E2E-QREQUEST-${title}`,
		status: 'open',
		pipeline: idOf(pipeline),
		client: clientId,
		contact: contactId,
	})
	const id = await create('salesQuote', {
		title,
		lead: leadId,
		client: clientId,
		contact: contactId,
		vatRate: 21,
	})
	await create('salesQuoteLine', {
		quote: id,
		kind: 'own',
		description: `Inrichting ${title}`,
		quantity: 2,
		unitPrice: 150,
	})
	await expect
		.poll(async () => Number((await read('salesQuote', id)).lineCount ?? 0), {
			timeout: 15_000,
		})
		.toBe(1)
	await transition(id, 'send')
	if (accept) {
		await transition(id, 'accept')
	}
	return { id, leadId, clientId, contactId }
}

/**
 * The requests made from a quote.
 *
 * @param quoteId The quote.
 * @return The requests.
 */
async function requestsOf(quoteId: string): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/ticket`, {
		params: { quote: quoteId, _limit: '20' },
	})
	const rows: Array<Record<string, unknown>> =
		(await response.json()).results ?? []
	for (const row of rows) {
		if (!made.some((m) => m.id === idOf(row))) {
			made.push({ schema: 'ticket', id: idOf(row) })
		}
	}
	return rows.filter((row) => row.quote === quoteId)
}

/**
 * The quote page's side column, where the "Convert to order" card sits under the status list.
 *
 * @param page The page.
 * @return The page's main region.
 */
function orderCard(page: Page): Locator {
	return page.locator('main')
}

test.describe('converting an accepted quote to an order and a request', () => {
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

	test('"Convert to order" makes a request with client, contact, lead, quote and lines, and the quote links to it', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const title = `E2E order ${RUN}`
		const { id, leadId, clientId, contactId } = await acceptedQuote(title)
		const quote = await read('salesQuote', id)

		await openQuote(page, id)
		const card = orderCard(page)
		await expect(
			card.getByRole('link', { name: 'Open the request' }),
		).toHaveCount(0)
		await card
			.getByRole('button', { name: 'Convert to order', exact: true })
			.click()
		await expect(
			page.getByText('The quote is now an order. A request was made for it.', {
				exact: true,
			}),
		).toBeVisible({ timeout: 30_000 })

		await expect
			.poll(async () => (await requestsOf(id)).length, { timeout: 30_000 })
			.toBe(1)
		const [made1] = await requestsOf(id)
		expect(made1.ticketType).toBe('request')
		expect(made1.status).toBe('new')
		expect(made1.client, "the request carries the quote's client").toBe(clientId)
		expect(made1.contact, "the request carries the quote's contact").toBe(
			contactId,
		)
		expect(made1.lead, 'the request is linked to the original lead').toBe(leadId)
		expect(made1.title).toBe(`${title} (${quote.number})`)
		expect(String(made1.description)).toBe(
			`${title}\n- 2 x Inrichting ${title}: EUR 300,00`,
		)
		await expect
			.poll(async () => (await read('salesQuote', id)).request, {
				timeout: 30_000,
			})
			.toBe(idOf(made1))
		expect(
			(await read('salesQuote', id)).status,
			'the accepted quote is now an order',
		).toBe('ordered')

		// The quote page links to the request it made.
		await expect(page.getByText('Ordered').first()).toBeVisible({
			timeout: 30_000,
		})
		await card.getByRole('link', { name: 'Open the request' }).click()
		await expect(page).toHaveURL(new RegExp(`/tickets/${idOf(made1)}`), {
			timeout: 30_000,
		})
		await expect(
			page.getByText(`${title} (${quote.number})`).first(),
		).toBeVisible({ timeout: 60_000 })
	})

	test('converting again warns, links the existing request and only makes a second one when confirmed', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const title = `E2E order twice ${RUN}`
		const { id } = await acceptedQuote(title)
		await openQuote(page, id)
		await orderCard(page)
			.getByRole('button', { name: 'Convert to order', exact: true })
			.click()
		await expect
			.poll(async () => (await requestsOf(id)).length, { timeout: 30_000 })
			.toBe(1)
		const first = idOf((await requestsOf(id))[0])
		await expect
			.poll(async () => (await read('salesQuote', id)).request, {
				timeout: 30_000,
			})
			.toBe(first)

		await page.reload()
		await openQuote(page, id)
		const card = orderCard(page)
		await expect(
			card.getByRole('button', { name: 'Convert to order', exact: true }),
		).toHaveCount(0)
		await card.getByRole('button', { name: 'Convert again' }).click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'This quote has already been converted' })
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await expect(
			dialog.getByText('Open the request', { exact: false }),
		).toBeVisible()
		// Cancelling makes nothing.
		await dialog.getByRole('button', { name: 'Cancel' }).click()
		await expect(dialog).toBeHidden()
		expect((await requestsOf(id)).length).toBe(1)
		// The existing request is one click away.
		await expect(
			card.getByRole('link', { name: 'Open the request' }),
		).toBeVisible()

		// Confirming makes a second request.
		await card.getByRole('button', { name: 'Convert again' }).click()
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await dialog.getByRole('button', { name: 'Make another request' }).click()
		await expect
			.poll(async () => (await requestsOf(id)).length, { timeout: 30_000 })
			.toBe(2)
	})

	test('a quote that is not accepted offers no conversion', async ({ page }) => {
		test.setTimeout(180_000)
		const { id } = await acceptedQuote(`E2E order sent ${RUN}`, false)
		await openQuote(page, id)
		const card = orderCard(page)
		await expect(
			card.getByText(
				'Convert to order is available once the client accepts the quote.',
			),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			card.getByRole('button', { name: 'Convert to order', exact: true }),
		).toHaveCount(0)
		await expect(
			card.getByRole('button', { name: 'Convert again' }),
		).toHaveCount(0)
		const refused = await api.post(
			`/index.php/apps/pipelinq/api/quotes/${id}/request`,
			{ data: {} },
		)
		expect(refused.status()).toBe(409)
		expect((await requestsOf(id)).length).toBe(0)
	})
})
