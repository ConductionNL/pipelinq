/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Lines list of a draft quote reorders: dragging line 3 onto line 1 puts
 * it first on the page and renumbers the stored sortOrder of every line it
 * moved past, so everything that reads the lines in order (the list, the
 * quote PDF) follows. A sent quote's lines cannot be dragged.
 *
 *   @e2e product-catalog-quoting::reorder-line-items
 *
 * The PDF half reads the same sortOrder; rendering it needs filinq and a
 * template (quote-pdf-board.spec.ts covers the PDF itself).
 *
 * The lead, quotes and lines are made through OpenRegister's object API and
 * removed afterwards; the reorder goes through the quote page.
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

/**
 * The line names in the order the page shows them.
 *
 * @param main The page's main area.
 * @return The names.
 */
async function shownOrder(main: Locator): Promise<string[]> {
	const rows = main.locator('[data-testid="cn-object-row"]')
	const texts = await rows.allInnerTexts()
	return texts
		.map((text) => (text.match(/Regel [A-D]/) ?? [''])[0])
		.filter((name) => name !== '')
}

/**
 * A quote with four lines, Regel A to D, stored in that order.
 *
 * @param title The quote's title.
 * @return The quote's id.
 */
async function quoteWithFourLines(title: string): Promise<string> {
	const leadId = await createLead(`E2E-QREORDER-${title}`)
	const quoteId = await create('salesQuote', { title, lead: leadId, vatRate: 21 })
	let order = 0
	for (const name of ['Regel A', 'Regel B', 'Regel C', 'Regel D']) {
		order++
		await create('salesQuoteLine', {
			quote: quoteId,
			kind: 'own',
			name,
			description: `${name} ${RUN}`,
			quantity: 1,
			unitPrice: 10 * order,
			sortOrder: order,
		})
	}
	return quoteId
}

test.describe('reordering the lines of a quote', () => {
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

	test('dragging line 3 onto line 1 puts it first and renumbers the stored order', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const quoteId = await quoteWithFourLines(`E2E reorder ${RUN}`)
		const main = await openLines(page, quoteId)
		await expect
			.poll(() => shownOrder(main), { timeout: 30_000 })
			.toEqual(['Regel A', 'Regel B', 'Regel C', 'Regel D'])

		const rows = main.locator('[data-testid="cn-object-row"]')
		await expect(rows.nth(2).getByTestId('cn-row-reorder-handle')).toBeVisible()
		await rows.nth(2).dragTo(rows.nth(0))

		// The page shows the new order at once, and keeps it after a reload.
		await expect
			.poll(() => shownOrder(main), { timeout: 30_000 })
			.toEqual(['Regel C', 'Regel A', 'Regel B', 'Regel D'])
		// Every line it moved past is renumbered: four distinct places, C first.
		await expect
			.poll(
				async () => {
					const lines = await linesOf(quoteId)
					const orders = lines.map((line) => Number(line.sortOrder))
					if (new Set(orders).size !== lines.length) {
						return ['not renumbered yet', ...orders.map(String)]
					}
					return lines
						.sort((a, b) => Number(a.sortOrder) - Number(b.sortOrder))
						.map((line) => line.name)
				},
				{ timeout: 30_000 },
			)
			.toEqual(['Regel C', 'Regel A', 'Regel B', 'Regel D'])

		const reopened = await openLines(page, quoteId)
		await expect
			.poll(() => shownOrder(reopened), { timeout: 30_000 })
			.toEqual(['Regel C', 'Regel A', 'Regel B', 'Regel D'])
	})

	test('the lines of a sent quote cannot be dragged', async ({ page }) => {
		test.setTimeout(180_000)
		const quoteId = await quoteWithFourLines(`E2E reorder sent ${RUN}`)
		const sent = await api.post(
			`/index.php/apps/openregister/api/objects/${quoteId}/transition`,
			{ data: { action: 'send' } },
		)
		expect(
			sent.ok(),
			`sending the quote: ${sent.status()} ${(await sent.text()).slice(0, 200)}`,
		).toBeTruthy()
		const main = await openLines(page, quoteId)
		await expect
			.poll(() => shownOrder(main), { timeout: 30_000 })
			.toEqual(['Regel A', 'Regel B', 'Regel C', 'Regel D'])
		await expect(main.getByTestId('cn-row-reorder-handle')).toHaveCount(0)
	})
})
