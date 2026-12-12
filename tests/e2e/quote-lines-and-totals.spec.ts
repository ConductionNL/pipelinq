/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A quote's lines and totals on the quote page (product-catalog-quoting,
 * requirement Quote line items). The figures are the spec's own example:
 * Implementatie OpenRegister 1 x 15,000 less 10%, Training beheerders
 * 2 x 2,500 and Support pakket 12 x 500, at 21% VAT.
 *
 * WHAT WOULD MAKE THIS PASS FOR THE WRONG REASON. The quote's totals are
 * summed on the server from each line, so totals can be right while every
 * line's own total is missing (the Line total column read a field nothing
 * wrote). So each line total is read in its own row, not only the sums.
 */
import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { dismissSupportDialog, dismissWalkthrough, gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let api: APIRequestContext
const made: Array<{ schema: string, id: string }> = []

/**
 * Create an object and remember it for cleanup.
 *
 * @param schema The schema slug.
 * @param data The object.
 * @return Its id.
 */
async function create(schema: string, data: Record<string, unknown>): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(response.ok(), `creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return id
}

/**
 * A quote on a fresh lead.
 *
 * @param title The quote title.
 * @return The quote id.
 */
async function quoteOnALead(title: string): Promise<string> {
	const pipelines = await api.get(`${OR}/pipeline`, { params: { _limit: '1' } })
	const pipeline = ((await pipelines.json()).results ?? [])[0]
	expect(pipeline, 'the instance has a pipeline to put the lead on').toBeTruthy()
	const lead = await create('lead', {
		title: `E2E-QLT-${RUN}`,
		status: 'open',
		pipeline: String(pipeline.id ?? pipeline['@self']?.id),
	})
	return create('salesQuote', { title, lead, vatRate: 21 })
}

/**
 * Open a quote page.
 *
 * @param page The page.
 * @param id The quote id.
 * @return The page's main region.
 */
async function openQuote(page: Page, id: string): Promise<Locator> {
	await gotoAppRoute(page, `/quotes/${id}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	const main = page.locator('main')
	await expect(main.getByRole('button', { name: 'Add own line' })).toBeVisible({ timeout: 60_000 })
	return main
}

/**
 * The table row of one line, found by its description.
 *
 * @param main The page's main region.
 * @param description The line description.
 */
function lineRow(main: Locator, description: string): Locator {
	return main.getByRole('row').filter({ hasText: description })
}

test.describe('a quote\'s lines and totals', () => {
	test.beforeAll(async () => {
		api = await request.newContext({ baseURL: BASE_URL, httpCredentials: ADMIN, extraHTTPHeaders: HEADERS })
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	// @e2e product-catalog-quoting::add-custom-line-item-without-product
	// @e2e product-catalog-quoting::line-item-discount-calculation
	test('an own line with a discount shows its price, its discount and its total', async ({ page }) => {
		test.setTimeout(150_000)
		const quoteId = await quoteOnALead(`E2E own line ${RUN}`)
		const main = await openQuote(page, quoteId)

		const description = `Implementatie OpenRegister ${RUN}`
		await main.getByRole('button', { name: 'Add own line' }).click()
		const dialog = page.getByRole('dialog').filter({ hasText: 'Create Quote line' })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await dialog.locator('#cn-form-description').fill(description)
		await dialog.locator('#cn-form-quantity').fill('1')
		await dialog.locator('#cn-form-unitPrice').fill('15000')
		await dialog.locator('#cn-form-discount').fill('10')
		await dialog.getByRole('button', { name: /^(Create|Save)$/ }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		// The stored line is an own line with no product, and carries its total.
		const listed = await api.get(`${OR}/salesQuoteLine`, { params: { quote: quoteId, _limit: '10' } })
		const lines = ((await listed.json()).results ?? []) as Array<Record<string, any>>
		expect(lines).toHaveLength(1)
		const line = lines[0]
		made.push({ schema: 'salesQuoteLine', id: String(line.id ?? line['@self']?.id) })
		expect(line.kind).toBe('own')
		expect(line.product ?? '').toBe('')
		expect(line.total).toBe(13500)

		await page.reload()
		const row = lineRow(main, description)
		await expect(row).toBeVisible({ timeout: 60_000 })
		await expect(row).toContainText('€15,000.00')
		await expect(row.getByRole('cell', { name: '10', exact: true })).toBeVisible()
		await expect(row).toContainText('€13,500.00')
	})

	// @e2e product-catalog-quoting::quote-totals-recalculation
	test('three lines add up to the subtotal, the VAT and the total under the lines', async ({ page }) => {
		test.setTimeout(150_000)
		const quoteId = await quoteOnALead(`E2E totals ${RUN}`)
		const lines = [
			{ description: `Implementatie OpenRegister ${RUN}`, quantity: 1, unitPrice: 15000, discount: 10, total: '€13,500.00' },
			{ description: `Training beheerders ${RUN}`, quantity: 2, unitPrice: 2500, discount: 0, total: '€5,000.00' },
			{ description: `Support pakket ${RUN}`, quantity: 12, unitPrice: 500, discount: 0, total: '€6,000.00' },
		]
		for (const [order, { total: _total, ...line }] of lines.entries()) {
			await create('salesQuoteLine', { quote: quoteId, kind: 'own', sortOrder: order, ...line })
		}

		const main = await openQuote(page, quoteId)
		await expect(main.getByText('Total excl. VAT')).toBeVisible({ timeout: 30_000 })
		for (const { description, total } of lines) {
			await expect(lineRow(main, description)).toContainText(total, { timeout: 30_000 })
		}
		await expect(main.getByText('€24,500.00')).toBeVisible()
		await expect(main.getByText('VAT 21%')).toBeVisible()
		await expect(main.getByText('€5,145.00')).toBeVisible()
		await expect(main.getByText('€29,645.00')).toBeVisible()
	})
})
