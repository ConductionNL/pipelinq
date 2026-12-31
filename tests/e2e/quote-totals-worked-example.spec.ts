/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The spec's worked example on the quote page: three lines added with
 * "Add own line" (1 x 15,000 less 10%, 2 x 2,500 and 12 x 500) give a quote at
 * 21% VAT a total excl. VAT of 24,500.00, VAT of 5,145.00 and a total incl.
 * VAT of 29,645.00, under the Lines table and on the stored quote.
 *
 *   @e2e product-catalog-quoting::quote-totals-recalculation
 *
 * The lead and the quote are made through the OpenRegister API and removed
 * afterwards with their lines; the lines are added on the page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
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
 * @param line The line's description, quantity, unit price and discount.
 * @param line.description The description.
 * @param line.quantity The quantity.
 * @param line.unitPrice The unit price.
 * @param line.discount The discount in percent, if any.
 */
async function addOwnLine(
	page: Page,
	line: {
		description: string
		quantity: string
		unitPrice: string
		discount?: string
	},
): Promise<void> {
	await page.locator('main').getByRole('button', { name: 'Add own line' }).click()
	const dialog = page.getByRole('dialog').filter({ hasText: 'Create Quote line' })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await dialog.locator('#cn-form-description').fill(line.description)
	await dialog.locator('#cn-form-quantity').fill(line.quantity)
	await dialog.locator('#cn-form-unitPrice').fill(line.unitPrice)
	if (line.discount !== undefined) {
		await dialog.locator('#cn-form-discount').fill(line.discount)
	}
	await dialog.getByRole('button', { name: /^(Create|Save)$/ }).click()
	await expect(dialog).toHaveCount(0, { timeout: 30_000 })
}

test.describe('the quote totals of the worked example', () => {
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

	test('three lines on the quote page give 24,500.00 excl. VAT, 5,145.00 VAT and 29,645.00 incl. VAT', async ({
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
			title: `E2E-QSUM-${RUN}`,
			status: 'open',
			pipeline: String(pipeline.id ?? pipeline['@self']?.id),
		})
		const quoteId = await create('salesQuote', {
			title: `E2E worked example ${RUN}`,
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
			description: `Implementatie OpenRegister ${RUN}`,
			quantity: '1',
			unitPrice: '15000',
			discount: '10',
		})
		await addOwnLine(page, {
			description: `Training beheerders ${RUN}`,
			quantity: '2',
			unitPrice: '2500',
		})
		await addOwnLine(page, {
			description: `Support pakket ${RUN}`,
			quantity: '12',
			unitPrice: '500',
		})

		const created = await api.get(`${OR}/salesQuoteLine`, {
			params: { quote: quoteId, _limit: '10' },
		})
		for (const row of ((await created.json()).results ?? []) as Array<
			Record<string, unknown>
		>) {
			made.push({
				schema: 'salesQuoteLine',
				id: String(row.id ?? (row['@self'] as Record<string, unknown>)?.id),
			})
		}
		await expect
			.poll(() => totalsOf(quoteId), { timeout: 20_000 })
			.toEqual([24500, 5145, 29645])

		await page.reload()
		await expect(
			main.getByRole('row').filter({ hasText: `Support pakket ${RUN}` }),
		).toBeVisible({ timeout: 60_000 })
		await expect(
			main
				.getByRole('row')
				.filter({ hasText: `Implementatie OpenRegister ${RUN}` }),
		).toContainText('13,500.00')
		await expect(main.getByText('Total excl. VAT')).toBeVisible()
		await expect(
			main.getByRole('definition').filter({ hasText: '€24,500.00' }),
		).toBeVisible()
		await expect(main.getByText('VAT 21%')).toBeVisible()
		await expect(
			main.getByRole('definition').filter({ hasText: '€5,145.00' }),
		).toBeVisible()
		await expect(
			main.getByRole('definition').filter({ hasText: '€29,645.00' }),
		).toBeVisible()
	})
})
