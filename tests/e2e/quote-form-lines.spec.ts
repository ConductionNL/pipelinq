/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The quote form edits the quote's lines as a table: a line comes from the
 * product search, its quantity and discount change in place, the line total
 * and the subtotal excl. VAT follow, and saving writes the lines as their own
 * quote line objects. Removing the last line in that table brings the
 * quote's stored totals back to zero.
 *
 *   @e2e product-catalog-quoting::a-discounted-line
 *   @e2e product-catalog-quoting::the-subtotal
 *   @e2e product-catalog-quoting::the-last-line-is-removed
 *
 * The lead, the product and the quote are made through the OpenRegister API
 * and removed afterwards; the lines are added, changed and removed in the
 * quote form reached from the Quotes list (row actions, Edit).
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-the-quote-form-edits-the-lines-as-a-table
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-the-server-keeps-the-quote-totals-with-its-lines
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
 * The quote's stored totals.
 *
 * @param id The quote.
 * @return Subtotal, VAT and total.
 */
async function totalsOf(id: string): Promise<Array<unknown>> {
	const response = await api.get(`${OR}/salesQuote/${id}`)
	expect(response.ok()).toBeTruthy()
	const quote = await response.json()
	return [quote.subtotal, quote.vatAmount, quote.total]
}

/**
 * Open the quote's form from the Quotes list: the row's actions, Edit.
 *
 * @param page The page.
 * @param title The quote's title.
 * @return The form dialog.
 */
async function openQuoteForm(page: Page, title: string): Promise<Locator> {
	await gotoAppRoute(page, '/quotes')
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	const actions = page
		.locator('main')
		.getByRole('button', { name: `Actions for ${title}` })
	await expect(actions).toBeVisible({ timeout: 60_000 })
	await actions.click()
	await page.getByRole('menuitem', { name: 'Edit' }).click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.getByRole('columnheader', { name: 'Line total' }) })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	return dialog
}

/**
 * The input in a line's column.
 *
 * @param row The table row.
 * @param column The column's position (0 = Description).
 * @return The input.
 */
function cell(row: Locator, column: number): Locator {
	return row.locator('td').nth(column).locator('input')
}

test.describe('the quote form edits its lines as a table', () => {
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

	test('a product line at 2 x 100 less 10% reads 180,00, the subtotal adds the next line, and the line is stored with its total', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const product = `Adviesuur ${RUN}`
		await create('product', {
			name: product,
			unitPrice: 100,
			type: 'service',
			status: 'active',
		})
		const leadId = await createLead(`E2E-QFORM-${RUN}`)
		const title = `E2E form lines ${RUN}`
		const quoteId = await create('salesQuote', {
			title,
			lead: leadId,
			vatRate: 21,
		})

		const dialog = await openQuoteForm(page, title)
		await expect(dialog.getByRole('cell', { name: 'No rows yet.' })).toBeVisible(
			{ timeout: 30_000 },
		)

		// The line comes from the product search, at the product's price.
		const pick = dialog.getByRole('combobox', { name: 'Add product' })
		await pick.click()
		await pick.pressSequentially(product.slice(0, 12))
		await page
			.getByRole('option', { name: new RegExp(product) })
			.first()
			.click()
		// The cells' inputs carry no accessible name (CnChildRecordsField puts
		// the label outside), so they are found by column: Description,
		// Quantity, Unit price, Discount %, Line total.
		const rows = dialog.locator('[data-testid="cn-child-records-row"]')
		const first = rows.first()
		await expect(first).toBeVisible()
		await cell(first, 1).fill('2')
		// The resolver prices the picked product at its catalogue price.
		await expect(cell(first, 2)).toHaveValue('100', { timeout: 15_000 })
		await cell(first, 3).fill('10')
		await expect(
			first.locator('[data-testid="cn-child-records-computed"]'),
		).toHaveText(/€\s?180[.,]00/)

		// A second line of 45,00 of our own: the subtotal adds both.
		await dialog.getByRole('button', { name: 'Add row' }).click()
		await expect(rows).toHaveCount(2)
		const second = rows.nth(1)
		await cell(second, 0).fill(`Kabel ${RUN}`)
		await cell(second, 1).fill('1')
		await cell(second, 2).fill('45')
		await expect(
			second.locator('[data-testid="cn-child-records-computed"]'),
		).toHaveText(/€\s?45[.,]00/)
		const subtotal = dialog
			.locator('[data-testid="cn-child-records-total"]')
			.filter({ hasText: 'Subtotal excl. VAT' })
		await expect(
			subtotal.locator('[data-testid="cn-child-records-total-value"]'),
		).toHaveText(/€\s?225[.,]00/)

		await dialog.getByRole('button', { name: /^(Save|Update)$/ }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		// Saved as their own quote lines, the line total stored on the line.
		await expect
			.poll(async () => (await linesOf(quoteId)).length, { timeout: 15_000 })
			.toBe(2)
		const lines = await linesOf(quoteId)
		const advies = lines.find(
			(l) => l.description === product || l.name === product,
		)
		expect(
			advies,
			`a stored line for ${product}: ${JSON.stringify(lines)}`,
		).toBeTruthy()
		expect(Number(advies?.total)).toBe(180)
		expect(String(advies?.quote)).toBe(quoteId)
		// Not asserted here: the quote's own totals. The form writes its lines
		// through OpenRegister's bulk save, which dispatches no object events,
		// so the server roll-up does not run for them (queued for OpenRegister
		// and nextcloud-vue). a-line-is-added covers the roll-up from a single save.
	})

	test('removing the only line in the form brings subtotal, VAT and total back to 0,00', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const leadId = await createLead(`E2E-QLAST-${RUN}`)
		const title = `E2E last line ${RUN}`
		const quoteId = await create('salesQuote', {
			title,
			lead: leadId,
			vatRate: 21,
		})
		await create('salesQuoteLine', {
			quote: quoteId,
			kind: 'own',
			description: `Enige regel ${RUN}`,
			quantity: 1,
			unitPrice: 50,
		})
		await expect
			.poll(() => totalsOf(quoteId), { timeout: 15_000 })
			.toEqual([50, 10.5, 60.5])

		const dialog = await openQuoteForm(page, title)
		const rows = dialog.locator('[data-testid="cn-child-records-row"]')
		await expect(rows).toHaveCount(1, { timeout: 30_000 })
		await dialog.getByRole('button', { name: 'Remove row 1' }).click()
		await expect(
			dialog.getByRole('cell', { name: 'No rows yet.' }),
		).toBeVisible()
		await dialog.getByRole('button', { name: /^(Save|Update)$/ }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		await expect
			.poll(async () => (await linesOf(quoteId)).length, { timeout: 15_000 })
			.toBe(0)
		await expect
			.poll(() => totalsOf(quoteId), { timeout: 15_000 })
			.toEqual([0, 0, 0])

		// And the quote page says so under its (now empty) Lines table.
		await gotoAppRoute(page, `/quotes/${quoteId}`)
		const main = page.locator('main')
		await expect(main.getByText('Total excl. VAT')).toBeVisible({
			timeout: 60_000,
		})
		await expect(main.getByText('No lines yet.', { exact: false })).toBeVisible()
		await expect(
			main.getByRole('definition').filter({ hasText: /€\s?0[.,]00/ }),
		).toHaveCount(3)
	})
})
