/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two rates on the quote page: a line of 1,000 at 21% and one of 500 at 9%.
 * Under the Lines table the totals show the VAT per rate, "Of which 9%"
 * 45.00 and "Of which 21%" 210.00, total excl. VAT 1,500.00 and total incl.
 * VAT 1,755.00. Removing the 9% line leaves one rate, and the per-rate rows
 * go away.
 *
 *   @e2e product-catalog-quoting::two-rates
 *
 * The lead and the quote are made through the OpenRegister API and removed
 * afterwards with their lines; the lines are added on the page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-two-rates
 */

import type { APIRequestContext, Page } from '@playwright/test'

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
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return id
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
 * Add one own line on the quote page.
 *
 * @param page The page.
 * @param line The line's description, quantity, unit price and VAT rate.
 * @param line.description The description.
 * @param line.quantity The quantity.
 * @param line.unitPrice The unit price.
 * @param line.vatRate The line's own VAT rate in percent, if any.
 */
async function addOwnLine(
	page: Page,
	line: {
		description: string
		quantity: string
		unitPrice: string
		vatRate?: string
	},
): Promise<void> {
	await page.locator('main').getByRole('button', { name: 'Add own line' }).click()
	const dialog = page.getByRole('dialog').filter({ hasText: 'Create Quote line' })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await dialog.locator('#cn-form-description').fill(line.description)
	await dialog.locator('#cn-form-quantity').fill(line.quantity)
	await dialog.locator('#cn-form-unitPrice').fill(line.unitPrice)
	if (line.vatRate !== undefined) {
		await dialog.locator('#cn-form-vatRate').fill(line.vatRate)
	}
	await dialog.getByRole('button', { name: /^(Create|Save)$/ }).click()
	await expect(dialog).toHaveCount(0, { timeout: 30_000 })
}

test.describe('a quote with lines at two VAT rates', () => {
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

	test('the totals show the VAT per rate, and one rate shows none', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		expect(
			pipeline,
			'the instance has a pipeline to put the lead on',
		).toBeTruthy()
		const leadId = await create('lead', {
			title: `E2E-QRATES-${RUN}`,
			status: 'open',
			pipeline: String(pipeline.id ?? pipeline['@self']?.id),
		})
		const quoteId = await create('salesQuote', {
			title: `E2E two rates ${RUN}`,
			lead: leadId,
			vatRate: 21,
		})

		await gotoAppRoute(page, `/quotes/${quoteId}`)
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		const main = page.locator('main')
		await expect(main.getByRole('button', { name: 'Add own line' })).toBeVisible(
			{ timeout: 60_000 },
		)

		await addOwnLine(page, {
			description: `Advieswerk ${RUN}`,
			quantity: '1',
			unitPrice: '1000',
		})
		await addOwnLine(page, {
			description: `Leermiddelen ${RUN}`,
			quantity: '1',
			unitPrice: '500',
			vatRate: '9',
		})

		const created = await api.get(`${OR}/salesQuoteLine`, {
			params: { quote: quoteId, _limit: '10' },
		})
		const lines = ((await created.json()).results ?? []) as Array<
			Record<string, unknown>
		>
		for (const row of lines) {
			made.push({
				schema: 'salesQuoteLine',
				id: String(row.id ?? (row['@self'] as Record<string, unknown>)?.id),
			})
		}
		await expect
			.poll(() => totalsOf(quoteId), { timeout: 20_000 })
			.toEqual([1500, 255, 1755])

		await page.reload()
		await expect(
			main.getByRole('row').filter({ hasText: `Leermiddelen ${RUN}` }),
		).toBeVisible({ timeout: 60_000 })
		const totals = main.getByRole('definition')
		await expect(
			main.getByRole('term').filter({ hasText: /^\s*Of which 9%\s*$/ }),
		).toBeVisible()
		await expect(
			main.getByRole('term').filter({ hasText: /^\s*Of which 21%\s*$/ }),
		).toBeVisible()
		const box = main.locator('.cn-object-list-widget__totals')
		await expect(box).toContainText(/Of which 9%\s*€45\.00/)
		await expect(box).toContainText(/Of which 21%\s*€210\.00/)
		await expect(totals.filter({ hasText: '€1,500.00' })).toBeVisible()
		await expect(totals.filter({ hasText: '€1,755.00' })).toBeVisible()

		// Back to one rate: the 9% line goes, and so do the per-rate rows.
		const nine = lines.find((row) =>
			String(row.description).startsWith('Leermiddelen'),
		)
		expect(nine, 'the 9% line was stored').toBeTruthy()
		const removed = await api.delete(
			`${OR}/salesQuoteLine/${String(nine!.id ?? (nine!['@self'] as Record<string, unknown>)?.id)}`,
		)
		expect(removed.ok()).toBeTruthy()
		await expect
			.poll(() => totalsOf(quoteId), { timeout: 20_000 })
			.toEqual([1000, 210, 1210])
		await page.reload()
		await expect(
			main.getByRole('row').filter({ hasText: `Advieswerk ${RUN}` }),
		).toBeVisible({ timeout: 60_000 })
		await expect(box).toContainText(/VAT 21%\s*€210\.00/)
		await expect(
			main.getByRole('term').filter({ hasText: /Of which/ }),
		).toHaveCount(0)
	})
})
