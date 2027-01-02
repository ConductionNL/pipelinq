/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Tax rate flexibility on the quote page: on a quote at 21% a line of 1,000
 * without a rate of its own and a line of 500 given 9% in the line form are
 * taxed at their own rates. VAT 210 + 45 = 255.00, total incl. VAT 1,755.00,
 * and the totals row names both rates ("VAT 9%, 21%"), under the Lines table
 * and on the stored quote.
 *
 *   @e2e product-catalog-quoting::tax-rate-flexibility
 *
 * The lead and the quote are made through the OpenRegister API and removed
 * afterwards with their lines; the lines are added on the page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-tax-rate-flexibility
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

test.describe('a quote line with a VAT rate of its own', () => {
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

	test('a 9% line on a 21% quote is taxed at 9% and the totals name both rates', async ({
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
			title: `E2E-QVAT-${RUN}`,
			status: 'open',
			pipeline: String(pipeline.id ?? pipeline['@self']?.id),
		})
		const quoteId = await create('salesQuote', {
			title: `E2E mixed VAT ${RUN}`,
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
			.toEqual([1500, 255, 1755])

		await page.reload()
		await expect(
			main.getByRole('row').filter({ hasText: `Leermiddelen ${RUN}` }),
		).toBeVisible({ timeout: 60_000 })
		await expect(
			main.getByRole('definition').filter({ hasText: '€1,500.00' }),
		).toBeVisible()
		await expect(main.getByText('VAT 9%, 21%')).toBeVisible()
		await expect(
			main.getByRole('definition').filter({ hasText: '€255.00' }),
		).toBeVisible()
		await expect(
			main.getByRole('definition').filter({ hasText: '€1,755.00' }),
		).toBeVisible()
	})
})
