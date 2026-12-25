/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A quote is made from the Quotes list without a lead: "New quote" opens a
 * short form (title, client, contact, lead, VAT rate) in which the lead is
 * optional and the client is picked by hand; the quote is stored as a draft
 * with a number, and its page offers no way back to a lead it does not have.
 *
 *   @e2e product-catalog-quoting::create-quote-without-a-lead
 *
 * The client is made through OpenRegister's object API; the quote is made on
 * the page and removed afterwards.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-enterprise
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
 * The quotes with a title.
 *
 * @param title The title.
 * @return The quotes.
 */
async function quotesTitled(title: string): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/salesQuote`, {
		params: { title, _limit: '10' },
	})
	return ((await response.json()).results ?? []).filter(
		(row: Record<string, unknown>) => row.title === title,
	)
}

test.describe('a quote without a lead', () => {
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

	test('"New quote" on the Quotes list makes a draft for a hand-picked client, with no lead', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const clientName = `E2E QNOLEAD client ${RUN}`
		const clientId = await create('client', {
			name: clientName,
			type: 'organization',
			contactsUid: `e2e-qnolead-${RUN}`,
		})
		const title = `E2E no lead ${RUN}`

		await gotoAppRoute(page, '/quotes')
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await page.locator('main').getByRole('button', { name: 'New quote' }).click()
		const dialog = page.getByRole('dialog').filter({ hasText: 'Create Quote' })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		// The lead is optional; the form asks only what a quote is about.
		await expect(dialog.getByText('Lead (optional)')).toBeVisible()
		await expect(dialog.getByText('Accepted at (optional)')).toHaveCount(0)

		await dialog.getByLabel(/^Title/).fill(title)
		const client = dialog.locator('#cn-form-client')
		await client.click()
		await client.fill(clientName)
		await page
			.getByRole('option', { name: new RegExp(clientName) })
			.first()
			.click()
		await dialog.getByRole('button', { name: 'Create', exact: true }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		let quotes: Array<Record<string, unknown>> = []
		await expect
			.poll(
				async () => {
					quotes = await quotesTitled(title)
					return quotes.length
				},
				{ timeout: 30_000 },
			)
			.toBe(1)
		const quote = quotes[0]
		const id = idOf(quote)
		made.push({ schema: 'salesQuote', id })
		expect(quote.status).toBe('draft')
		expect(quote.client).toBe(clientId)
		expect(quote.lead ?? null).toBeNull()
		expect(String(quote.number ?? '')).toMatch(/\S/)

		// The list shows it as a draft, and its page has no lead to go back to.
		const row = page.locator('main').getByRole('row').filter({ hasText: title })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row.getByText('Draft')).toBeVisible()
		await openQuote(page, id)
		await expect(
			page.getByRole('button', { name: 'Send to client' }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			page.getByRole('button', { name: 'Back to the lead' }),
		).toHaveCount(0)
		await expect(
			page.getByRole('menuitem', { name: 'Back to the lead' }),
		).toHaveCount(0)
	})
})
