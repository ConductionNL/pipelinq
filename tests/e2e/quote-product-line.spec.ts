/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The quote page of a draft: "Add product" on its Lines list, picking a
 * catalogue product, pre-fills the line from that product (name and
 * description from its name, price per unit from its price) with quantity 1
 * and no discount; saving stores a catalogue line that points at the product
 * and shows it in the Lines table.
 *
 *   @e2e product-catalog-quoting::add-product-based-line-item
 *
 * The lead, product and quote are made through OpenRegister's object API and
 * removed afterwards; the line is added on the quote page.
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

test.describe('a product line on a draft quote', () => {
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

	test('picking a product on "Add product" pre-fills the line from the product and stores it with quantity 1 and no discount', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const product = `Zaaksysteem licentie ${RUN}`
		const productId = await create('product', {
			name: product,
			type: 'product',
			unitPrice: 1250,
		})
		const leadId = await createLead(`E2E-QPROD-${RUN}`)
		const quoteId = await create('salesQuote', {
			title: `E2E product line ${RUN}`,
			lead: leadId,
			vatRate: 21,
		})
		const main = await openLines(page, quoteId)
		await expect(main.getByText('No lines yet.', { exact: false })).toBeVisible()

		await main.getByRole('button', { name: 'Add product', exact: true }).click()
		const dialog = page.getByRole('dialog').last()
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		const pick = dialog.getByRole('combobox', { name: /^Product/ }).first()
		await pick.click()
		await pick.pressSequentially(product)
		// The existing product, not the picker's offer to create one by that name.
		await page
			.getByRole('option')
			.filter({ hasText: product })
			.filter({ hasNotText: /create|new|nieuw/i })
			.first()
			.click()

		// The line is pre-filled from the product before it is saved.
		await expect(dialog.getByLabel(/^Description/).first()).toHaveValue(
			product,
			{ timeout: 15_000 },
		)
		await expect(
			dialog.getByLabel(/^(Unit price|Price per unit)/).first(),
		).toHaveValue(/^1250(\.0+)?$/)
		await expect(dialog.getByLabel(/^Quantity/).first()).toHaveValue('1')
		await dialog.getByRole('button', { name: /^(Save|Create|Add)$/ }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		// The row is in the Lines table, and stored as a catalogue line on the product.
		await expect(
			main.getByRole('row').filter({ hasText: product }).first(),
		).toBeVisible({ timeout: 30_000 })
		await expect
			.poll(async () => (await linesOf(quoteId)).length, { timeout: 15_000 })
			.toBe(1)
		const [line] = await linesOf(quoteId)
		expect(line.product).toBe(productId)
		expect(line.kind).toBe('catalogue')
		expect(line.description).toBe(product)
		expect(Number(line.unitPrice)).toBe(1250)
		expect(Number(line.quantity)).toBe(1)
		expect(Number(line.discount ?? 0)).toBe(0)
	})
})
