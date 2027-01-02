/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A client's page lists the quotes made for that client in its Quotes tab:
 * each with its number, the title of the lead it was made on, its status and
 * its total, and a row opens the quote. Another client's quote stays out.
 *
 *   @e2e product-catalog-quoting::client-quote-history
 *
 * The clients, the lead, the quotes and their lines are made through
 * OpenRegister's object API and removed afterwards; one quote is sent, so the
 * list shows two statuses.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-search-and-integration-enterprise
 */

import type { APIRequestContext } from '@playwright/test'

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
 * A quote for a client on a lead, with one line, its total rolled up.
 *
 * @param data The quote's fields.
 * @param price The line's price.
 * @return The quote's id and number.
 */
async function quoteWithLine(
	data: Record<string, unknown>,
	price: number,
): Promise<{ id: string; number: string }> {
	const id = await create('salesQuote', { vatRate: 21, ...data })
	await create('salesQuoteLine', {
		quote: id,
		kind: 'own',
		description: `Regel ${RUN}`,
		quantity: 1,
		unitPrice: price,
	})
	let quote: Record<string, unknown> = {}
	await expect
		.poll(
			async () => {
				const response = await api.get(`${OR}/salesQuote/${id}`)
				quote = await response.json()
				return Number(quote.lineCount ?? 0)
			},
			{ timeout: 15_000 },
		)
		.toBe(1)
	expect(quote.number, 'the quote got a number').toBeTruthy()
	return { id, number: String(quote.number) }
}

test.describe("a client's quotes on the client page", () => {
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

	test('the Quotes tab lists number, lead, status and total of each quote for the client', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const clientId = await create('client', {
			name: `${RUN} Bakkerij Smit`,
			type: 'organization',
			contactsUid: `e2e-cqh-${RUN}`,
		})
		const otherId = await create('client', {
			name: `${RUN} Garage Peters`,
			type: 'organization',
			contactsUid: `e2e-cqh-${RUN}-o`,
		})
		const leadTitle = `${RUN} Nieuwe winkelinrichting`
		const leadId = await createLead(leadTitle)
		const first = await quoteWithLine(
			{ title: `${RUN} Inrichting`, lead: leadId, client: clientId },
			1000,
		)
		const second = await quoteWithLine(
			{ title: `${RUN} Onderhoud`, lead: leadId, client: clientId },
			200,
		)
		const other = await quoteWithLine(
			{ title: `${RUN} Elders`, lead: leadId, client: otherId },
			50,
		)
		await transition(first.id, 'send')

		await gotoAppRoute(page, `/clients/${clientId}`)
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 60_000,
		})
		const tab = page.getByRole('tab', { name: /^Quotes/ })
		if (await tab.isVisible()) {
			await tab.click()
		} else {
			await page.getByTestId('cn-tabs-fit-more').click()
			await page
				.getByRole('menuitem', { name: /^Quotes/ })
				.or(page.getByRole('option', { name: /^Quotes/ }))
				.first()
				.click()
		}
		const panel = page.getByRole('tabpanel', { name: /^Quotes/ })

		const sent = panel.getByRole('row', { name: new RegExp(first.number) })
		await expect(sent).toBeVisible({ timeout: 30_000 })
		await expect(sent).toContainText(leadTitle)
		await expect(sent).toContainText('Sent')
		await expect(sent).toContainText('€1,210.00')
		const draft = panel.getByRole('row', { name: new RegExp(second.number) })
		await expect(draft).toBeVisible()
		await expect(draft).toContainText(leadTitle)
		await expect(draft).toContainText('Draft')
		await expect(draft).toContainText('€242.00')
		await expect(
			panel.getByRole('row', { name: new RegExp(other.number) }),
		).toHaveCount(0)

		await sent.click()
		await expect(page).toHaveURL(new RegExp(`/quotes/${first.id}`), {
			timeout: 30_000,
		})
	})
})
