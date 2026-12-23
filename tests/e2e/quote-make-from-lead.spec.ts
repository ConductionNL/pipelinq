/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Making a quote on a lead: the lead page's "Make quote" opens the quote form
 * with the lead's title, and saving it gives a draft quote on that lead with
 * the next quote number in the admin's format, the lead's client and contact,
 * listed on the lead's Quotes tab and opened as a draft on the quote page.
 *
 *   @e2e product-catalog-quoting::create-a-quote-from-a-lead
 *   @e2e product-catalog-quoting::quote-number-generation
 *
 * The client, contact and lead are made through OpenRegister's object API;
 * the quotes are made on the page. Everything is removed afterwards.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-and-lifecycle-enterprise
 */

import type { APIRequestContext, Page } from '@playwright/test'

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
 * The quotes on a lead, newest first.
 *
 * @param leadId The lead.
 * @return The quotes.
 */
async function quotesOf(leadId: string): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/salesQuote`, {
		params: { lead: leadId, _limit: '20' },
	})
	expect(
		response.ok(),
		`reading the lead's quotes: ${response.status()}`,
	).toBeTruthy()
	return (await response.json()).results ?? []
}

/**
 * On the lead page, make a quote through "Make quote" and wait until it is
 * stored.
 *
 * @param page The page.
 * @param leadId The lead.
 * @param title The quote title to expect prefilled.
 * @param count How many quotes the lead holds afterwards.
 * @return The new quote.
 */
async function makeQuote(
	page: Page,
	leadId: string,
	title: string,
	count: number,
): Promise<Record<string, unknown>> {
	await gotoAppRoute(page, `/leads/${leadId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	await clickHeaderAction(page, 'Make quote')
	const dialog = page.getByRole('dialog').filter({ hasText: 'Make quote' }).last()
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await expect(dialog.getByRole('textbox', { name: /^Title/ })).toHaveValue(title)
	await dialog
		.getByRole('button', { name: /^(Save|Create|Make quote)$/ })
		.last()
		.click()
	await expect(page.getByText('Quote made.').first()).toBeVisible({
		timeout: 30_000,
	})
	await expect
		.poll(async () => (await quotesOf(leadId)).length, { timeout: 30_000 })
		.toBe(count)
	const quotes = await quotesOf(leadId)
	const quote = quotes.find((q) => !made.some((m) => m.id === idOf(q)))
	expect(quote, 'the new quote').toBeTruthy()
	made.push({ schema: 'salesQuote', id: idOf(quote!) })
	return quote!
}

test.describe('making a quote on a lead', () => {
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

	test('"Make quote" gives a numbered draft on the lead with its title, client and contact', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const clientName = `${RUN} Gemeente ABC`
		const clientId = await create('client', {
			name: clientName,
			type: 'organization',
			contactsUid: `e2e-mq-${RUN}-abc`,
		})
		const contactName = `${RUN} Petra Jansen`
		const contactId = await create('contact', {
			name: contactName,
			client: clientId,
			contactsUid: `e2e-mq-${RUN}-petra`,
		})
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		expect(
			pipeline,
			'the instance has a pipeline to put the lead on',
		).toBeTruthy()
		const title = `${RUN} Gemeente ABC digital transformation`
		const leadId = await create('lead', {
			title,
			status: 'open',
			pipeline: idOf(pipeline),
			client: clientId,
			contact: contactId,
			value: 25000,
		})

		const first = await makeQuote(page, leadId, title, 1)
		expect(first.status).toBe('draft')
		expect(first.title).toBe(title)
		expect(first.lead).toBe(leadId)
		expect(first.client, "the quote takes the lead's client").toBe(clientId)
		expect(first.contact, "the quote takes the lead's contact").toBe(contactId)
		const year = new Date().getFullYear()
		const match = String(first.number ?? '').match(
			new RegExp(`^OFF-${year}-(\\d{4})$`),
		)
		expect(
			match,
			`quote number ${first.number} reads OFF-${year}-NNNN`,
		).toBeTruthy()

		// The next quote takes the next number.
		const second = await makeQuote(page, leadId, title, 2)
		expect(second.number).toBe(
			`OFF-${year}-${String(Number(match![1]) + 1).padStart(4, '0')}`,
		)

		// The quote page opens it as a draft with its number, client and contact.
		await gotoAppRoute(page, `/quotes/${idOf(first)}`)
		const main = page.locator('main')
		await expect(main.getByText(String(first.number)).first()).toBeVisible({
			timeout: 60_000,
		})
		await expect(main.getByText(clientName).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(main.getByText(contactName).first()).toBeVisible({
			timeout: 30_000,
		})
	})

	test('a lead without a contact still makes a quote, with the client and no contact', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const clientId = await create('client', {
			name: `${RUN} Bakkerij Noord`,
			type: 'organization',
			contactsUid: `e2e-mq-${RUN}-noord`,
		})
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		const title = `${RUN} Bakkerij Noord ovens`
		const leadId = await create('lead', {
			title,
			status: 'open',
			pipeline: idOf(pipeline),
			client: clientId,
		})

		const quote = await makeQuote(page, leadId, title, 1)
		expect(quote.status).toBe('draft')
		expect(quote.client).toBe(clientId)
		expect(
			quote.contact ?? null,
			'no contact on the lead, none on the quote',
		).toBeNull()
	})
})
